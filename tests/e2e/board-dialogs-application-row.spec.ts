/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The admissions list names every application row by its applicant: the
 * row's Actions menu is labelled "Actions for <given name> <family name>", so
 * a screen reader user can tell the rows apart.
 *
 * The application and its round are created for this run and removed again.
 *
 * Covers:
 *   @e2e board-dialogs::an-application-row
 *
 * @spec openspec/specs/board-dialogs/spec.md
 */

import { expect, test } from './fixtures.ts'
import { LiveFixtures } from './live-fixtures.ts'
import { firstObjectId } from './or-api.ts'

const APP = '/index.php/apps/learniq'

test.describe('board dialogs: a list row has a name', () => {
	test.describe.configure({ mode: 'serial' })

	const fx = new LiveFixtures()
	let given = ''
	let family = ''

	test.afterAll(async () => {
		await fx.teardown()
	})

	test('the Actions menu of an application row is labelled with the applicant', async ({
		loggedInPage: page,
	}) => {
		given = `Daan${fx.run}`
		family = `Visser${fx.run}`
		const programmeId = await firstObjectId(page, 'programme')
		test.skip(!programmeId, 'No programme on this instance to apply for.')
		const roundId = await fx.object('admissions-round', {
			name: `Ronde ${fx.run}`,
			kind: 'generic',
			level: 'vo',
			academicYear: '2026-2027',
		})
		const applicationId = await fx.object('admission', {
			admissionsRoundId: roundId,
			programmeId,
			applicantGivenName: given,
			applicantFamilyName: family,
			submittedAt: '2026-12-01T10:00:00+00:00',
		})
		expect(applicationId).toBeTruthy()

		await page.goto(`${APP}/admissions/applications`)
		const row = page
			.getByRole('row')
			.filter({ hasText: `${given} ${family}` })
		await expect(row).toBeVisible({ timeout: 60_000 })

		// The menu button carries the applicant's name, not a bare "Actions".
		const menu = row.getByRole('button', {
			name: `Actions for ${given} ${family}`,
		})
		await expect(menu).toBeVisible()
		await expect(menu).toHaveCount(1)
	})
})
