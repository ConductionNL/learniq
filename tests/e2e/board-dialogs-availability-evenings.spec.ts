/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A mentor opens the availability dialog of a parent-conference round: it
 * draws one block per evening of the round, headed with the day and offering
 * the half hours from the evening's start to its end.
 *
 * The round is created for this run and removed again.
 *
 * Covers:
 *   @e2e board-dialogs::the-availability-dialog-of-the-vo-mentor-round
 *
 * @spec openspec/specs/board-dialogs/spec.md
 */

import { randomUUID } from 'crypto'
import { expect, test } from './fixtures.ts'
import { LiveFixtures } from './live-fixtures.ts'

const APP = '/index.php/apps/learniq'

test.describe('board dialogs: a conference round lists its evenings', () => {
	test.describe.configure({ mode: 'serial', timeout: 180_000 })

	const fx = new LiveFixtures()

	test.afterAll(async () => {
		await fx.teardown()
	})

	test('the availability dialog shows each evening of the round with its half hours', async ({
		loggedInPage: page,
	}) => {
		const roundId = await fx.object('conference-round', {
			name: `Oudergesprekken 3HV-B ${fx.run}`,
			cohortIds: [randomUUID()],
			teacherIds: ['admin'],
			slotDurationMinutes: 10,
			bufferMinutes: 0,
			bookingOpensAt: '2026-10-01T08:00:00+00:00',
			bookingClosesAt: '2026-10-12T20:00:00+00:00',
			evenings: [
				{ date: '2026-10-13', from: '16:10', until: '17:20' },
				{ date: '2026-10-15', from: '18:30', until: '19:40' },
			],
		})

		await page.goto(`${APP}/conferences/rounds/${roundId}`)
		await page
			.getByRole('main')
			.getByRole('button', { name: /^(More|Actions)$/ })
			.first()
			.click({ timeout: 60_000 })
		await page.getByRole('menuitem', { name: 'My availability' }).click()

		const dialog = page.getByTestId('teacher-availability-dialog')
		await expect(dialog).toBeVisible({ timeout: 30_000 })

		// Tuesday, October 13: the half hours from 16:10 up to the end at 17:20.
		const tuesday = dialog.getByRole('group', {
			name: 'Free half hours on Tuesday, October 13',
		})
		await expect(tuesday).toBeVisible()
		const tuesdayTimes = await tuesday.getByRole('button').allTextContents()
		expect(tuesdayTimes.map((t) => t.trim())).toEqual([
			'16:10',
			'16:40',
			'17:10',
		])

		// Thursday, October 15: 18:30 up to the end at 19:40.
		const thursday = dialog.getByRole('group', {
			name: 'Free half hours on Thursday, October 15',
		})
		await expect(thursday).toBeVisible()
		const thursdayTimes = await thursday.getByRole('button').allTextContents()
		expect(thursdayTimes.map((t) => t.trim())).toEqual([
			'18:30',
			'19:00',
			'19:30',
		])
	})
})
