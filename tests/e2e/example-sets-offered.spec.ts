/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The example data step of the setup wizard, as an administrator sees it:
 * which sets it offers, in which order, and the object count on each card.
 * The count on a card is compared with the objects actually in the shipped
 * descriptor file, read from disk here, not with the count the file declares
 * about itself: a stale `objectCount` in a descriptor must turn this red.
 *
 * Covers:
 *   @e2e openspec/specs/example-sets/spec.md#scenario-two-sets-on-disk
 *   @e2e openspec/specs/example-sets/spec.md#scenario-the-set-is-offered-with-its-true-size
 */

import type { Page } from '@playwright/test'

import { readdirSync, readFileSync } from 'node:fs'
import { join } from 'node:path'
import { expect, test } from './fixtures.ts'

const APP = '/index.php/apps/learniq'
const SETTINGS = join(__dirname, '..', '..', 'lib', 'Settings')
const PROFILES = join(SETTINGS, 'profiles')

interface ShippedSet {
	id: string
	label: string
	order: number
	objectsInFile: number
}

/** Every shipped descriptor with its profile block and the objects it really carries. */
function shippedSets(): ShippedSet[] {
	return readdirSync(PROFILES)
		.filter((file) => file.endsWith('.json'))
		.map((file) => {
			const data = JSON.parse(readFileSync(join(PROFILES, file), 'utf8'))
			const profile = data['x-openregister'].profile
			const objects: Record<string, unknown[]> =
				data['x-openregister'].seedData.objects
			const objectsInFile = Object.values(objects).reduce(
				(sum, rows) => sum + rows.length,
				0,
			)
			return {
				id: profile.id,
				label: profile.label,
				order: profile.order,
				objectsInFile,
			}
		})
		.sort((a, b) => a.order - b.order)
}

/** The wizard dialog, opened by address at the example data step. */
async function openExampleDataStep(page: Page) {
	await page.goto(`${APP}/?setup=example-set`, { waitUntil: 'domcontentloaded' })
	const wizard = page
		.getByRole('dialog')
		.filter({ has: page.locator('.cn-stepper__item') })
	await expect(wizard).toBeVisible({ timeout: 30_000 })
	await expect(
		wizard.locator('[data-step-id="example-set"][aria-current="step"]'),
	).toBeVisible()
	await expect(wizard.locator('.cn-choice-cards__cell').first()).toBeVisible({
		timeout: 30_000,
	})
	return wizard
}

test.describe('the example data step', () => {
	test('offers None first, then every shipped set in its order, then the generated set', async ({
		loggedInPage: page,
	}) => {
		const sets = shippedSets()
		expect(sets.length).toBeGreaterThanOrEqual(2)

		const wizard = await openExampleDataStep(page)
		const offered = await wizard
			.locator('input.cn-choice-cards__input')
			.evaluateAll((inputs) =>
				inputs.map((input) => (input as HTMLInputElement).value),
			)

		const expected = ['none', ...sets.map((set) => set.id)]
		// The generated set is offered only while its register file ships.
		if (readdirSync(SETTINGS).includes('learniq_mock_register.json')) {
			expected.push('demo')
		}
		expect(offered).toEqual(expected)
	})

	test('every shipped set shows the number of objects its file carries', async ({
		loggedInPage: page,
	}) => {
		const wizard = await openExampleDataStep(page)

		for (const set of shippedSets()) {
			const card = wizard.locator('.cn-choice-cards__cell').filter({
				has: page.locator(`input.cn-choice-cards__input[value="${set.id}"]`),
			})
			await expect(card, `card for ${set.id}`).toHaveCount(1)
			await expect(
				card.locator('.cn-card__title, .cn-card__header').first(),
			).toContainText(set.label)
			const stat = card
				.locator('.cn-card__stat')
				.filter({ hasText: 'Objects' })
			await expect(
				stat.locator('.cn-card__stat-value'),
				`object count of ${set.id}`,
			).toHaveText(String(set.objectsInFile))
		}

		// Declining imports nothing, so its card carries no count at all.
		const none = wizard.locator('.cn-choice-cards__cell').filter({
			has: page.locator('input.cn-choice-cards__input[value="none"]'),
		})
		await expect(none.locator('.cn-card__stat')).toHaveCount(0)
	})
})
