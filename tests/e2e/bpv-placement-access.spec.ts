/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Who sees which BPV placement, read in a browser by real accounts: a
 * coordinator-only stagecoördinator sees the placements on the BPV
 * placements list; a school coach in no learniq group opens the placement
 * that names her and does not see one naming another coach; a learner in no
 * group lists only his own placement; and that learner finds no workplace
 * supervisor on the Praktijkopleiders list while one exists.
 *
 * Every company name carries this run's id. The temporary users and the
 * seeded placements and supervisor are removed in afterAll.
 *
 * @spec openspec/specs/bpv/spec.md
 */

import type { APIRequestContext, Page } from '@playwright/test'
import type { TempUser } from './live-fixtures.ts'

import { expect, test } from './fixtures.ts'
import { LiveFixtures, signInAs } from './live-fixtures.ts'

const APP = '/index.php/apps/learniq'
const OBJECTS = '/index.php/apps/openregister/api/objects/learniq'

/**
 * The uuid of the first object of a schema, read as admin.
 *
 * @param api The admin request context.
 * @param slug The schema slug.
 * @return The uuid.
 */
async function firstId(api: APIRequestContext, slug: string): Promise<string> {
	const res = await api.get(`${OBJECTS}/${slug}?_limit=1`)
	expect(res.status(), await res.text()).toBe(200)
	const row = (await res.json()).results?.[0]
	const id = String(row?.id ?? row?.['@self']?.id ?? '')
	expect(id, `a seeded ${slug} (ci-seed.sh)`).not.toBe('')
	return id
}

/**
 * Open the BPV placements list as a signed-in user.
 *
 * @param page A signed-in page.
 */
async function openPlacements(page: Page): Promise<void> {
	await page.goto(`${APP}/bpv/placements`, { waitUntil: 'domcontentloaded' })
	await expect(
		page.getByRole('heading', { name: 'BPV placements' }).first(),
	).toBeVisible({
		timeout: 60_000,
	})
}

test.describe('bpv: placement and supervisor access in the browser', () => {
	test.describe.configure({ mode: 'serial', timeout: 240_000 })

	const fx = new LiveFixtures()
	const run = fx.run
	const companyOf = (who: string) => `Leerbedrijf ${who} ${run}`
	let coordinator: TempUser
	let coach: TempUser
	let learner: TempUser
	let coachPlacement = ''
	let otherPlacement = ''

	test.beforeAll(async () => {
		const api = await fx.api()
		const learnerRef = await firstId(api, 'learner-profile')
		const curriculumPlanId = await firstId(api, 'curriculum-plan')
		coordinator = await fx.user('stagecoord', ['coordinators'])
		coach = await fx.user('coach', [])
		learner = await fx.user('leerling', [])
		const placement = (who: string, learnerId: string, schoolCoachId: string) =>
			fx.object('bpv-placement', {
				learnerId,
				learnerRef,
				curriculumPlanId,
				schoolCoachId,
				periodFrom: '2098-09-01',
				periodTo: '2099-01-31',
				trainingCompanyName: companyOf(who),
				trainingCompanyKvkNumber: '11223344',
			})
		// The coach's and the learner's own placement, and one of somebody else.
		coachPlacement = await placement('eigen', learner.id, coach.id)
		otherPlacement = await placement(
			'ander',
			`ander-${run}`,
			`andere-coach-${run}`,
		)
		await fx.object('praktijkopleider', {
			givenName: 'Karin',
			familyName: `de Wit ${run}`,
			email: `karin.dewit.${run}@leerbedrijf.example`,
			trainingCompanyName: companyOf('eigen'),
			trainingCompanyKvkNumber: '11223344',
			active: true,
		})
	})

	test.afterAll(async () => {
		await fx.teardown()
	})

	// @e2e bpv::a-coordinator-only-stagecordinator-sees-the-placements
	test('a coordinator-only stagecoördinator sees the placements', async ({
		browser,
	}) => {
		const page = await signInAs(browser, coordinator)
		try {
			await openPlacements(page)
			await page
				.getByPlaceholder(/Search/)
				.first()
				.fill(run)
			for (const who of ['eigen', 'ander']) {
				await expect(
					page.locator('tbody tr').filter({ hasText: companyOf(who) }),
				).toHaveCount(1, {
					timeout: 60_000,
				})
			}
		} finally {
			await page.context().close()
		}
	})

	// @e2e bpv::the-named-coach-reads-their-own-placement
	test('the named coach opens her placement, and not one naming another coach', async ({
		browser,
	}) => {
		const page = await signInAs(browser, coach)
		try {
			await page.goto(`${APP}/bpv/placements/${coachPlacement}`, {
				waitUntil: 'domcontentloaded',
			})
			await expect(
				page.getByText(`${companyOf('eigen')}, KvK 11223344`).first(),
			).toBeVisible({
				timeout: 60_000,
			})

			await openPlacements(page)
			await expect(
				page.locator('tbody tr').filter({ hasText: companyOf('eigen') }),
			).toHaveCount(1, {
				timeout: 60_000,
			})
			const listed = await page.locator('tbody tr').allTextContents()
			expect(listed.some((row) => row.includes(companyOf('ander')))).toBe(
				false,
			)

			// Judge the absence after the page's read of the placement answered.
			const placementRead = page.waitForResponse(
				(response) =>
					response.request().method() === 'GET'
					&& response.url().includes('/api/')
					&& response.url().includes(otherPlacement),
				{ timeout: 60_000 },
			)
			await page.goto(`${APP}/bpv/placements/${otherPlacement}`, {
				waitUntil: 'domcontentloaded',
			})
			await placementRead
			await expect(page.getByText(companyOf('ander'))).toHaveCount(0)
		} finally {
			await page.context().close()
		}
	})

	// @e2e bpv::a-learner-reads-their-own-placement-only
	test('a learner lists only his own placement', async ({ browser }) => {
		const page = await signInAs(browser, learner)
		try {
			await openPlacements(page)
			await expect(
				page.locator('tbody tr').filter({ hasText: companyOf('eigen') }),
			).toHaveCount(1, {
				timeout: 60_000,
			})
			const listed = await page.locator('tbody tr').allTextContents()
			expect(listed.some((row) => row.includes(companyOf('ander')))).toBe(
				false,
			)
		} finally {
			await page.context().close()
		}
	})

	// @e2e bpv::a-learner-cannot-read-supervisor-contact-details
	test('the learner finds no supervisor on the Praktijkopleiders list', async ({
		browser,
	}) => {
		// She exists: the admin reads her by her address.
		const api = await fx.api()
		const stored = await api.get(
			`${OBJECTS}/praktijkopleider?email=${encodeURIComponent(`karin.dewit.${run}@leerbedrijf.example`)}`,
		)
		expect((await stored.json()).results ?? []).toHaveLength(1)

		const page = await signInAs(browser, learner)
		try {
			await page.goto(`${APP}/bpv/praktijkopleiders`, {
				waitUntil: 'domcontentloaded',
			})
			await expect(
				page.getByRole('heading', { name: 'Praktijkopleiders' }).first(),
			).toBeVisible({
				timeout: 60_000,
			})
			await expect(page.getByText('No items found').first()).toBeVisible({
				timeout: 60_000,
			})
			await expect(
				page.getByText(`karin.dewit.${run}@leerbedrijf.example`),
			).toHaveCount(0)
			await expect(page.getByText(`de Wit ${run}`)).toHaveCount(0)
		} finally {
			await page.context().close()
		}
	})
})
