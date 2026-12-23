/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A mentor opens the skills-gap view of a class and sees how many of its
 * learners have not reached the framework's target level on a required
 * competency. Five learners, two of them at the target level: the page says
 * "3 of 5 learners below the target level".
 *
 * Covers:
 *   @e2e competency::a-teacher-opens-the-skills-gap-of-a-class
 *
 * @spec openspec/specs/competency/spec.md
 */

import { expect, test } from './fixtures.ts'
import { LiveFixtures } from './live-fixtures.ts'

const APP = '/index.php/apps/learniq'

test.describe('competency: the skills gap of a class', () => {
	test.describe.configure({ mode: 'serial', timeout: 180_000 })

	const fx = new LiveFixtures()

	test.afterAll(async () => {
		await fx.teardown()
	})

	test('lists the required goal with the learners below the target level', async ({
		loggedInPage: page,
	}) => {
		const frameworkId = await fx.object('competency-framework', {
			name: `Vaardigheden ${fx.run}`,
			sourceAuthority: 'school-defined',
			targetLevelId: 'master',
			proficiencyLevels: [
				{ levelId: 'basic', label: 'basic', order: 1 },
				{ levelId: 'master', label: 'master', order: 2 },
			],
		})
		const title = `Argumenteren ${fx.run}`
		const competencyId = await fx.object('competency', {
			frameworkId,
			code: 'ARG',
			title,
		})
		const programmeId = await fx.object('programme', {
			code: `GAP-${fx.run}`,
			name: `Programma ${fx.run}`,
			level: 'corporate',
			requiredCompetencyIds: [competencyId],
		})
		const learners = [1, 2, 3, 4, 5].map((i) => `gap-${fx.run}-${i}`)
		const cohortId = await fx.object('cohort', {
			name: `3HV-B ${fx.run}`,
			period: 'year',
			academicYear: '2026-2027',
			learnerIds: learners,
			teacherIds: [],
			programmeId,
		})
		// Two learners reached the target level, one only the basic level.
		const levels = ['master', 'master', 'basic']
		for (const [i, proficiencyLevelId] of levels.entries()) {
			await fx.object('competency-attainment', {
				learnerId: learners[i],
				competencyId,
				frameworkId,
				proficiencyLevelId,
			})
		}

		await page.goto(`${APP}/competencies/skills-gap?cohortId=${cohortId}`)
		await expect(page.getByText(title).first()).toBeVisible({
			timeout: 60_000,
		})
		await expect(
			page.getByText('3 of 5 learners below the target level'),
		).toBeVisible({ timeout: 30_000 })
	})
})
