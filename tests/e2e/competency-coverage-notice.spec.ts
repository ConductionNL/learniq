/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The curriculum coverage page for a framework nobody has worked coverage out
 * for: it says coverage fills in on the next save and draws no matrix.
 *
 * Saving a framework makes OpenRegister's rollup write an empty coverage row,
 * so the spec removes that row first: the framework then has none.
 *
 * Covers:
 *   @e2e competency::a-framework-without-coverage-yet-explains-itself
 *
 * @spec openspec/specs/competency/spec.md
 */

import { expect, test } from './fixtures.ts'
import { LiveFixtures } from './live-fixtures.ts'

const APP = '/index.php/apps/learniq'

test.describe('competency: a framework without coverage yet', () => {
	test.describe.configure({ mode: 'serial', timeout: 180_000 })

	const fx = new LiveFixtures()

	test.afterAll(async () => {
		await fx.teardown()
	})

	test('the page shows the notice and no matrix', async ({
		loggedInPage: page,
	}) => {
		const name = `Rekenen zonder dekking ${fx.run}`
		const frameworkId = await fx.object('competency-framework', {
			name,
			sourceAuthority: 'school-defined',
			proficiencyLevels: [
				{ levelId: 'basic', label: 'basic', order: 1 },
				{ levelId: 'master', label: 'master', order: 2 },
			],
		})
		await fx.object('competency', {
			frameworkId,
			code: 'K1',
			title: `Getallen ${fx.run}`,
		})

		// Remove whatever coverage the rollup wrote when the framework was saved.
		const api = await fx.api()
		const base =
			'/index.php/apps/openregister/api/objects/learniq/curriculum-coverage'
		const rows = await api.get(`${base}?frameworkId=${frameworkId}&_limit=100`)
		for (const row of (await rows.json()).results ?? []) {
			const gone = await api.delete(`${base}/${row.id}`)
			expect(gone.ok(), 'remove the empty coverage row').toBeTruthy()
		}
		const left = await api.get(`${base}?frameworkId=${frameworkId}&_limit=100`)
		expect((await left.json()).results ?? []).toHaveLength(0)

		await page.goto(`${APP}/curriculum/coverage?framework=${frameworkId}`)
		await expect(
			page.getByRole('heading', { name: 'Curriculum coverage' }).first(),
		).toBeVisible({ timeout: 60_000 })
		await expect(
			page.getByText(
				'No coverage has been worked out for this framework yet. It fills in as soon as a goal, lesson, course, assignment or assessment in it is saved.',
			),
		).toBeVisible({ timeout: 30_000 })
		await expect(page.getByText('Goals by year')).toHaveCount(0)
		await expect(page.getByText('Gaps per subject and year')).toHaveCount(0)
	})
})
