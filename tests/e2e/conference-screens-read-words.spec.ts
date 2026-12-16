/**
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The conference screens read words, not codes: the conference slots list shows
 * time, teacher, status, start and location without a tenant id, uuid or user
 * id; a round whose lifecycle is `booking-closed` reads "Boeken gesloten" in
 * Dutch; the school calendar shows its start as a date.
 *
 * Covers:
 *   @e2e openspec/specs/parent-conferences/spec.md#scenario-a-teacher-reads-the-list-of-conference-slots
 *   @e2e openspec/specs/parent-conferences/spec.md#scenario-a-rounds-status-reads-as-a-word
 *   @e2e openspec/specs/parent-conferences/spec.md#scenario-the-school-calendar-reads-dates
 */
import { randomUUID } from 'node:crypto'
import { expect, test } from './fixtures.ts'
import { LiveFixtures } from './live-fixtures.ts'

const UUID = /[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/i

test.describe('conference screens read words', () => {
	const fx = new LiveFixtures()
	let originalLanguage = 'en'

	test.beforeAll(async () => {
		const api = await fx.api()
		const me = await api.get('/ocs/v2.php/cloud/user?format=json')
		originalLanguage = (await me.json())?.ocs?.data?.language || 'en'
	})

	test.afterAll(async () => {
		const api = await fx.api()
		await api.put('/ocs/v2.php/cloud/users/admin?format=json', {
			data: { key: 'language', value: originalLanguage },
		})
		await fx.teardown()
	})

	/**
	 * Set the admin's interface language.
	 *
	 * @param language A Nextcloud language code.
	 */
	async function speak(language: string): Promise<void> {
		const api = await fx.api()
		const res = await api.put('/ocs/v2.php/cloud/users/admin?format=json', {
			data: { key: 'language', value: language },
		})
		expect(res.ok(), await res.text()).toBe(true)
	}

	test('a teacher reads the list of conference slots', async ({ page }) => {
		// @e2e parent-conferences::a-teacher-reads-the-list-of-conference-slots
		await speak('en')
		const round = await fx.object('conference-round', {
			name: `Slots round ${fx.run}`,
			cohortIds: [],
			teacherIds: [],
			slotDurationMinutes: 10,
			bufferMinutes: 2,
			bookingOpensAt: '2026-10-01T08:00:00+02:00',
			bookingClosesAt: '2026-10-20T08:00:00+02:00',
		})
		const label = `Slot ${fx.run}`
		await fx.object('conference-slot', {
			conferenceRoundId: round,
			teacherId: `teacher-${fx.run}`,
			teacherName: 'Meester Daan',
			slotLabel: label,
			startsAt: '2026-11-10T18:30:00+01:00',
			endsAt: '2026-11-10T18:40:00+01:00',
			location: `Lokaal ${fx.run}`,
		})

		await page.goto('/index.php/apps/learniq/conferences/slots')
		const row = page.getByRole('row').filter({ hasText: label })
		await expect(row).toBeVisible({ timeout: 60_000 })
		const table = page.getByRole('table').first()
		for (const header of ['Time', 'Teacher', 'Status', 'Starts', 'Location']) {
			await expect(
				table.getByRole('columnheader', { name: header }),
			).toBeVisible()
		}
		await expect(row).toContainText('Meester Daan')
		await expect(row).toContainText(`Lokaal ${fx.run}`)
		const text =
			(await row.innerText()) + (await table.locator('thead').innerText())
		expect(text).not.toMatch(UUID)
		expect(text).not.toContain(`teacher-${fx.run}`)
		expect(text.toLowerCase()).not.toContain('tenant')
	})

	test("a round's status reads as a word", async ({ page }) => {
		// @e2e parent-conferences::a-rounds-status-reads-as-a-word
		const name = `Closed round ${fx.run}`
		const round = await fx.object('conference-round', {
			name,
			cohortIds: [],
			teacherIds: [],
			slotDurationMinutes: 10,
			bufferMinutes: 2,
			bookingOpensAt: '2026-10-01T08:00:00+02:00',
			bookingClosesAt: '2026-10-20T08:00:00+02:00',
		})
		// The lifecycle only moves along its declared transitions.
		const api = await fx.api()
		for (const step of ['invitations-sent', 'booking-open', 'booking-closed']) {
			const moved = await api.patch(
				`/index.php/apps/openregister/api/objects/learniq/conference-round/${round}`,
				{ data: { lifecycle: step } },
			)
			expect(
				moved.ok(),
				`moving the round to ${step}: ${await moved.text()}`,
			).toBe(true)
		}
		await speak('nl')
		await page.goto('/index.php/apps/learniq/conferences/rounds')
		const row = page.getByRole('row').filter({ hasText: name })
		await expect(row).toBeVisible({ timeout: 60_000 })
		await expect(row).toContainText('Boeken gesloten')
		await expect(row).not.toContainText('booking-closed')
	})

	test('the school calendar reads dates', async ({ page }) => {
		// @e2e parent-conferences::the-school-calendar-reads-dates
		await speak('en')
		const title = `Kerstviering ${fx.run}`
		await fx.object('school-event', {
			title,
			kind: 'celebration',
			audience: 'school',
			schoolId: randomUUID(),
			startsAt: '2025-12-18T17:30:00+01:00',
			endsAt: '2025-12-18T19:00:00+01:00',
		})
		await page.goto('/index.php/apps/learniq/school-calendar')
		const row = page.getByRole('row').filter({ hasText: title })
		await expect(row).toBeVisible({ timeout: 60_000 })
		await expect(row).not.toContainText('2025-12-18T17:30:00')
		await expect(row).toContainText(/18|Dec/)
	})
})
