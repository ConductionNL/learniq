/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * school-activities-create-close-supervise: the staff side creates a draft
 * activity, a third supervisor confirms the child who waited longest, and the
 * activity closes for sign-up, all through learniq's own routes. The records
 * live in portaliq's register (activityOffer, activitySignup), so the spec
 * needs portaliq installed next to learniq; it writes its sign-ups straight
 * through OpenRegister as admin and removes everything it made.
 *
 * Written for the nightly; not run in the build lane.
 *
 * @e2e openspec/specs/school-activities/spec.md#scenario-a-teacher-creates-the-chess-club
 * @e2e openspec/specs/school-activities/spec.md#scenario-an-activity-without-a-capacity-is-refused
 * @e2e openspec/specs/school-activities/spec.md#scenario-the-chess-club-closes
 * @e2e openspec/specs/school-activities/spec.md#scenario-a-third-supervisor-confirms-the-first-child-waiting
 * @e2e openspec/specs/school-activities/spec.md#scenario-one-supervisor-less-keeps-every-place
 * @e2e openspec/specs/school-activities/spec.md#scenario-a-trip-that-needs-consent-has-no-text-yet
 */

import { expect, test } from './fixtures.ts'
import { LiveFixtures } from './live-fixtures.ts'

const API = '/index.php/apps/learniq/api/school-activities'
const PORTALIQ = '/index.php/apps/openregister/api/objects/portaliq'

test.describe('school activities: create, close and supervisors', () => {
	test.describe.configure({ mode: 'serial', timeout: 240_000 })

	const fx = new LiveFixtures()
	const made: string[] = []

	test.afterAll(async () => {
		const api = await fx.api()
		for (const path of made.reverse()) {
			await api.delete(path)
		}
		await fx.teardown()
	})

	test('a draft without a capacity is refused with invalid_activity', async () => {
		const api = await fx.api()
		const res = await api.post(API, {
			data: {
				title: `e2e Knutselen ${fx.run}`,
				kind: 'club',
				target: { schoolRef: 'school-1' },
				termStart: '2026-09-07',
				capacity: 0,
			},
		})
		expect(res.status()).toBe(400)
		expect((await res.json()).error).toBe('invalid_activity')
	})

	test('create, open, a third supervisor confirms the longest waiting child, then close', async () => {
		const api = await fx.api()
		const title = `e2e Schaakclub ${fx.run}`

		const created = await api.post(API, {
			data: {
				title,
				kind: 'club',
				target: { schoolRef: 'school-1' },
				termStart: '2026-09-07',
				capacity: 3,
				childrenPerSupervisor: 1,
				supervisorRefs: ['e2e-juf-a'],
				waitlistEnabled: true,
			},
		})
		expect(created.status()).toBe(200)
		const draft = await created.json()
		expect(draft.status).toBe('draft')
		const id = String(draft.id ?? draft['@self']?.id)
		made.push(`${PORTALIQ}/activityOffer/${id}`)

		expect((await api.put(`${API}/${id}/open`)).status()).toBe(200)

		for (const [child, status, at] of [
			['e2e-kind-1', 'confirmed', '2026-09-01T08:00:00Z'],
			['e2e-kind-3', 'waitlisted', '2026-09-03T08:00:00Z'],
			['e2e-kind-2', 'waitlisted', '2026-09-02T08:00:00Z'],
		]) {
			const res = await api.post(`${PORTALIQ}/activitySignup`, {
				data: {
					activityRef: id,
					childRef: child,
					guardianRef: 'e2e-ouder',
					status,
					signedUpAt: at,
				},
			})
			expect(res.ok()).toBe(true)
			const row = await res.json()
			made.push(
				`${PORTALIQ}/activitySignup/${String(row.id ?? row['@self']?.id)}`,
			)
		}

		const supervised = await api.put(`${API}/${id}/supervisors`, {
			data: { supervisorRefs: ['e2e-juf-a', 'e2e-meester-b'] },
		})
		expect(supervised.status()).toBe(200)
		expect((await supervised.json()).promoted).toBe(1)
		const roster = await (await api.get(`${API}/${id}/roster`)).json()
		expect(
			roster.confirmed.map((s: { childRef: string }) => s.childRef).sort(),
		).toEqual(['e2e-kind-1', 'e2e-kind-2'])
		expect(roster.waitlist.map((s: { childRef: string }) => s.childRef)).toEqual(
			['e2e-kind-3'],
		)

		const fewer = await api.put(`${API}/${id}/supervisors`, {
			data: { supervisorRefs: ['e2e-juf-a'] },
		})
		expect((await fewer.json()).promoted).toBe(0)
		expect(
			(await (await api.get(`${API}/${id}/roster`)).json()).confirmed,
		).toHaveLength(2)

		const closed = await api.put(`${API}/${id}/close`)
		expect(closed.status()).toBe(200)
		expect((await closed.json()).status).toBe('closed')
		const board = (await (await api.get(API)).json()).results
		expect(board.find((row: { id: string }) => row.id === id)?.status).toBe(
			'closed',
		)
	})

	test('a trip that needs consent does not open without its text', async () => {
		const api = await fx.api()
		const created = await (
			await api.post(API, {
				data: {
					title: `e2e Uitje ${fx.run}`,
					kind: 'trip',
					target: { schoolRef: 'school-1' },
					termStart: '2026-09-07',
					capacity: 10,
					consentRequired: true,
				},
			})
		).json()
		const id = String(created.id ?? created['@self']?.id)
		made.push(`${PORTALIQ}/activityOffer/${id}`)

		const refused = await api.put(`${API}/${id}/open`)
		expect(refused.status()).toBe(422)
		expect((await refused.json()).error).toBe('no_consent_statement')
		const board = (await (await api.get(API)).json()).results
		expect(board.find((row: { id: string }) => row.id === id)?.status).toBe(
			'draft',
		)
	})

	test('the Activities page offers Close for sign-up on an open activity', async ({
		page,
	}) => {
		const api = await fx.api()
		const created = await (
			await api.post(API, {
				data: {
					title: `e2e Toneel ${fx.run}`,
					kind: 'culture',
					target: { schoolRef: 'school-1' },
					termStart: '2026-09-07',
					capacity: 10,
				},
			})
		).json()
		const id = String(created.id ?? created['@self']?.id)
		made.push(`${PORTALIQ}/activityOffer/${id}`)
		await api.put(`${API}/${id}/open`)

		// nextcloud-vue's first-open "Support <app>" note greets the admin on a fresh instance.
		await page.addLocatorHandler(
			page.locator('[data-testid-modal="cn-support-dialog"]'),
			async (dialog) => {
				await dialog.getByRole('button', { name: /close/i }).first().click()
			},
		)
		await page.goto('/index.php/apps/learniq/school-activities')
		const row = page.getByRole('row', {
			name: new RegExp(`e2e Toneel ${fx.run}`),
		})
		await expect(row).toBeVisible()
		await row.getByRole('button', { name: /actions|acties/i }).click()
		await page
			.getByRole('menuitem', {
				name: /Close for sign-up|Sluiten voor aanmelden/,
			})
			.click()
		await expect
			.poll(
				async () =>
					(await (await api.get(API)).json()).results.find(
						(r: { id: string }) => r.id === id,
					)?.status,
			)
			.toBe('closed')
	})
})
