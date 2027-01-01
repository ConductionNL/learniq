/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

import { expect, test } from './fixtures.ts'

/**
 * declarative-pages-mixed-my-timetable: My timetable is a declared dashboard
 * page that mounts the week widget, and the old page's controls are all there.
 *
 * @spec openspec/changes/declarative-pages-mixed-my-timetable/specs/personal-timetable/spec.md#scenario-the-week-loads-on-the-declared-page
 * @spec openspec/changes/declarative-pages-mixed-my-timetable/specs/personal-timetable/spec.md#scenario-every-function-of-the-old-page-is-still-reachable
 */
test.describe('My timetable as a declared page', () => {
	test('the week widget draws the week with its controls', async ({
		loggedInPage: page,
	}) => {
		await page.goto('/index.php/apps/learniq/my-timetable')
		await expect(page.getByTestId('timetable-this-week')).toBeVisible()
		await expect(page.getByRole('button', { name: 'Previous week' })).toBeVisible()
		await expect(page.getByRole('button', { name: 'Next week' })).toBeVisible()

		// The options menu holds the views and the calendar feed.
		await page.getByRole('button', { name: 'Timetable options' }).click()
		await expect(page.getByTestId('calendar-feed-open')).toBeVisible()
		await expect(page.getByTestId('timetable-mode-grid')).toBeVisible()
	})
})
