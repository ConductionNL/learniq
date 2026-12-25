/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A school defines its own grade scale in the app: the Grade scales page's
 * create form, the scale's Activate action, and a curriculum plan that names
 * the scale, whose marks the grade dialog then reads on it.
 *
 * Covers:
 *   @e2e openspec/specs/grading/spec.md#scenario-a-school-sets-up-the-dutch-1-to-10
 */

import type { Locator, Page } from '@playwright/test'

import { expect, test } from './fixtures.ts'
import { createObject } from './or-api.ts'

const APP = '/index.php/apps/learniq'
const OBJECTS = '/index.php/apps/openregister/api/objects'

function tag(): string {
	return (
		Date.now().toString(36).slice(-5)
		+ Math.floor(Math.random() * 1e3).toString(36)
	)
}

/** Pick an option in a vue-select by typing its label. */
async function choose(
	scope: Locator,
	input: Locator,
	label: string | RegExp,
): Promise<void> {
	await input.click()
	if (typeof label === 'string') {
		await input.fill(label)
	}
	await scope.page().getByRole('option', { name: label }).first().click()
}

/** The uuid of the grade scale with this exact name. */
async function scaleIdByName(page: Page, name: string): Promise<string> {
	let id: string | undefined
	await expect
		.poll(
			async () => {
				const res = await page.request.get(
					`${OBJECTS}/learniq/grade-scale?name=${encodeURIComponent(name)}`,
					{
						headers: { 'OCS-APIRequest': 'true' },
					},
				)
				const rows = (await res.json().catch(() => ({})))?.results ?? []
				id = rows.find((r: Record<string, unknown>) => r.name === name)
					?.id as string | undefined
				return Boolean(id)
			},
			{ timeout: 20_000 },
		)
		.toBe(true)
	return id as string
}

test('an examinations officer sets up the Dutch 1 to 10 and a plan reads its marks on it', async ({
	loggedInPage: page,
}) => {
	const name = `Cijfer 1 tot 10 ${tag()}`

	// Add the scale on the Grade scales page.
	await page.goto(`${APP}/grades/scales`)
	await page
		.getByRole('button', { name: /^Add GradeScale$/ })
		.first()
		.click()
	const dialog = page.getByRole('dialog').first()
	await expect(dialog.locator('#cn-form-name')).toBeVisible({ timeout: 30_000 })
	await dialog.locator('#cn-form-name').fill(name)
	await choose(dialog, dialog.locator('#cn-form-kind'), 'Numbers')
	await dialog.locator('#cn-form-min').fill('1')
	await dialog.locator('#cn-form-max').fill('10')
	await dialog.locator('#cn-form-passThreshold').fill('5.5')
	await dialog.getByRole('button', { name: /^Create$/ }).click()
	await expect(dialog).toBeHidden({ timeout: 30_000 })

	// Publish it: the scale's Activate action.
	const scaleId = await scaleIdByName(page, name)
	await page.goto(`${APP}/grades/scales/${scaleId}`)
	const menu = page
		.getByRole('main')
		.getByRole('button', { name: /^(More|Actions)$/ })
		.first()
	await expect(menu).toBeVisible({ timeout: 60_000 })
	await menu.click()
	await page.getByRole('menuitem', { name: /^Activate$/ }).click()
	const confirm = page.getByTestId('cn-transition-input-confirm')
	if (await confirm.isVisible({ timeout: 5_000 }).catch(() => false)) {
		await confirm.click()
	}
	await page.reload()
	const header = page.getByRole('main')
	await expect(header.getByText('Active', { exact: true }).first()).toBeVisible({
		timeout: 30_000,
	})
	const scale = page.getByRole('region', { name: 'The scale' })
	await expect(
		scale
			.locator('dt', { hasText: /^Range$/ })
			.locator('xpath=following-sibling::dd[1]'),
	).toHaveText(/^\s*1 to 10\s*$/)
	await expect(
		scale
			.locator('dt', { hasText: /^Pass from$/ })
			.locator('xpath=following-sibling::dd[1]'),
	).toHaveText(/^\s*5\.5\s*$/)

	// A curriculum plan names it; entering a mark on that plan reads it on this scale.
	const planName = `Wiskunde ${tag()}`
	const planId = await createObject(page, 'curriculum-plan', {
		name: planName,
		kind: 'generic',
		formula: 'weighted-average',
		gradeScaleId: scaleId,
		components: [
			{
				componentId: 'toets-1',
				label: 'Toets 1',
				weight: 1,
				period: '1',
				kind: 'assessment',
			},
		],
	})
	test.skip(
		!planId,
		'The curriculum-plan schema is not writable on this instance.',
	)

	await page.goto(`${APP}/grades/entries`)
	await page
		.getByRole('button', { name: /^Enter grade$/ })
		.first()
		.click()
	const enter = page.getByRole('dialog').first()
	await expect(enter.getByText('Curriculum plan').first()).toBeVisible({
		timeout: 30_000,
	})
	const planSelect = enter
		.locator('.v-select', { has: page.getByText('Curriculum plan') })
		.locator('input')
		.first()
	await choose(
		enter,
		planSelect
			.or(enter.getByRole('combobox', { name: /Curriculum plan/ }))
			.first(),
		planName,
	)
	const scaleSelect = enter
		.locator('.v-select', { has: page.getByText('Grade scale') })
		.first()
	await expect(scaleSelect).toContainText(name, { timeout: 15_000 })
})
