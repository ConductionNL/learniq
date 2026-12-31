/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A curriculum designer links a goal to the school's rekenen course by
 * setting its subjectId; the reference persists and the goal's detail page
 * resolves it to the course name.
 *
 * Covers:
 *   @e2e competency::a-rekenen-wiskunde-goal-is-linked-to-the-schools-rekenen-course
 *
 * @spec openspec/specs/competency/spec.md
 */

import { expect, test } from './fixtures.ts'
import { LiveFixtures } from './live-fixtures.ts'

const APP = '/index.php/apps/learniq'

test.describe('competency: a goal linked to the rekenen course', () => {
	test.describe.configure({ mode: 'serial', timeout: 180_000 })

	const fx = new LiveFixtures()

	test.afterAll(async () => {
		await fx.teardown()
	})

	test('the subject reference persists and the detail page names the course', async ({
		loggedInPage: page,
	}) => {
		const courseName = `Rekenen-wiskunde ${fx.run}`
		const courseId = await fx.object('course', {
			code: `REK-${fx.run}`,
			name: courseName,
			level: 'corporate',
			language: 'nl',
			selfEnrolment: 'open',
		})
		const frameworkId = await fx.object('competency-framework', {
			name: `Kerndoelen ${fx.run}`,
			sourceAuthority: 'school-defined',
			proficiencyLevels: [
				{ levelId: 'basic', label: 'basic', order: 1 },
				{ levelId: 'master', label: 'master', order: 2 },
			],
		})
		const goalId = await fx.object('competency', {
			frameworkId,
			code: 'R1',
			title: `Getallen en bewerkingen ${fx.run}`,
			subjectId: courseId,
		})

		const stored = await fx.read('competency', goalId)
		expect(stored.subjectId, 'the reference persists').toBe(courseId)

		await page.goto(`${APP}/competencies/${goalId}`)
		await expect(
			page.getByText(`Getallen en bewerkingen ${fx.run}`).first(),
		).toBeVisible({ timeout: 60_000 })
		await expect(page.getByText(courseName).first()).toBeVisible({
			timeout: 30_000,
		})
	})
})
