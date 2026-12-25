/**
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A teacher opens the availability dialog of a draft conference round, picks
 * the half hours of one evening and chooses "Submit availability": the
 * availability list then holds her block for that round, reading "Submitted".
 *
 * Covers:
 *   @e2e openspec/specs/parent-conferences/spec.md#scenario-a-teacher-submits-her-free-evening
 */
import { expect, test } from './fixtures.ts'
import { LiveFixtures } from './live-fixtures.ts'

test.describe('a teacher submits her free evening', () => {
	test.describe.configure({ mode: 'serial', timeout: 180_000 })
	// The list prints the block in the browser's time zone.
	test.use({ timezoneId: 'Europe/Amsterdam', locale: 'en-US' })

	const fx = new LiveFixtures()

	test.afterAll(async () => {
		await fx.teardown()
	})

	test('the submitted block shows in the availability list', async ({
		loggedInPage: page,
	}) => {
		// @e2e parent-conferences::a-teacher-submits-her-free-evening
		const roundName = `Oudergesprekken november ${fx.run}`
		const roundId = await fx.object('conference-round', {
			name: roundName,
			cohortIds: [],
			teacherIds: ['admin'],
			slotDurationMinutes: 10,
			bufferMinutes: 0,
			bookingOpensAt: '2026-10-01T08:00:00+02:00',
			bookingClosesAt: '2026-10-12T20:00:00+02:00',
			evenings: [{ date: '2026-10-15', from: '18:00', until: '20:00' }],
		})

		await page.goto(`/index.php/apps/learniq/conferences/rounds/${roundId}`)
		await page
			.getByRole('main')
			.getByRole('button', { name: /^(More|Actions)$/ })
			.first()
			.click({ timeout: 60_000 })
		await page.getByRole('menuitem', { name: 'My availability' }).click()

		const dialog = page.getByTestId('teacher-availability-dialog')
		await expect(dialog).toBeVisible({ timeout: 30_000 })
		// The dialog reads the round and the teacher's own availability on open;
		// picks made before that settles are overwritten. "Save as draft" stays
		// disabled until both reads have finished, so wait for it to enable.
		await expect(page.getByTestId('teacher-availability-draft')).toBeEnabled({
			timeout: 30_000,
		})
		const evening = dialog.getByRole('group', {
			name: 'Free half hours on Thursday, October 15',
		})
		for (const time of ['18:00', '18:30', '19:00', '19:30']) {
			const half = evening.getByRole('button', { name: time })
			await half.click()
			await expect(half).toHaveAttribute('aria-pressed', 'true')
		}
		for (const time of ['18:00', '18:30', '19:00', '19:30']) {
			await expect(
				evening.getByRole('button', { name: time }),
			).toHaveAttribute('aria-pressed', 'true')
		}
		await dialog.getByTestId('teacher-availability-submit').click()
		await expect(dialog).toBeHidden({ timeout: 30_000 })

		await page.goto('/index.php/apps/learniq/conferences/availability')
		const row = page.getByRole('row').filter({ hasText: roundName })
		await expect(row).toBeVisible({ timeout: 60_000 })
		await expect(row).toContainText('Thu, Oct 15, 06:00 PM\u201308:00 PM')
		await expect(row).toContainText('Submitted')
	})
})
