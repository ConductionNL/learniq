/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The curriculum coverage matrix for groep 5: a coordinator picks a framework
 * and reads, per goal, whether it is planned and assessed.
 *
 * Covers:
 *   @e2e competency::a-coordinator-sees-which-goals-of-groep-5-are-taught-and-tested
 *
 * @spec openspec/specs/competency/spec.md
 */

import { expect, test } from './fixtures.ts'
import { LiveFixtures } from './live-fixtures.ts'

const APP = '/index.php/apps/learniq'

test.describe('competency: the groep 5 coverage matrix', () => {
	test.describe.configure({ mode: 'serial', timeout: 180_000 })

	const fx = new LiveFixtures()

	test.afterAll(async () => {
		await fx.teardown()
	})

	test('a goal reads planned and assessed, planned, or not covered', async ({
		loggedInPage: page,
	}) => {
		const frameworkId = await fx.object('competency-framework', {
			name: `Rekenen groep 5 ${fx.run}`,
			sourceAuthority: 'school-defined',
			proficiencyLevels: [
				{ levelId: 'basic', label: 'basic', order: 1 },
				{ levelId: 'master', label: 'master', order: 2 },
			],
		})
		const domain = await fx.object('competency', {
			frameworkId,
			code: 'D1',
			title: `Getallen ${fx.run}`,
		})
		const k1 = await fx.object('competency', {
			frameworkId,
			parentId: domain,
			code: 'K1',
			title: `Tellen tot 1000 ${fx.run}`,
			applicableYears: ['groep 5'],
		})
		const k2 = await fx.object('competency', {
			frameworkId,
			parentId: domain,
			code: 'K2',
			title: `Splitsen ${fx.run}`,
			applicableYears: ['groep 5'],
		})
		await fx.object('competency', {
			frameworkId,
			code: 'K3',
			title: `Schatten ${fx.run}`,
		})

		// A lesson plans K1 and K2; an assignment assesses K1 at its deepest level.
		const course = await fx.object('course', {
			name: `Rekenen ${fx.run}`,
			code: `REK-${fx.run}`,
			level: 'po',
			language: 'nl',
		})
		await fx.object('lesson', {
			courseId: course,
			name: `Les ${fx.run}`,
			order: 1,
			contentType: 'text',
			competencyAlignments: [
				{ competencyId: k1, depth: null },
				{ competencyId: k2, depth: null },
			],
		})
		await fx.object('assignment', {
			title: `Toets ${fx.run}`,
			maxPoints: 10,
			competencyAlignments: [{ competencyId: k1, depth: 'master' }],
		})

		await page.goto(`${APP}/curriculum/coverage?framework=${frameworkId}`)
		await expect(page.getByText('Goals by year')).toBeVisible({
			timeout: 60_000,
		})
		const matrix = page.getByRole('table').first()
		await expect(matrix).toContainText(`Getallen ${fx.run}`, { timeout: 60_000 })
		const row = (title: string) =>
			matrix.getByRole('row').filter({ hasText: `${title} ${fx.run}` })

		// The requirement adds the deepest depth's level label to a covered cell.
		await expect(row('Tellen tot 1000')).toContainText(
			'Planned and assessed (master)',
			{ timeout: 60_000 },
		)
		await expect(row('Splitsen')).toContainText('Planned')
		await expect(row('Splitsen')).not.toContainText('Assessed')
		await expect(row('Schatten')).toContainText('Not covered')
		await expect(
			matrix.getByRole('columnheader', { name: 'groep 5' }),
		).toBeVisible()
	})
})
