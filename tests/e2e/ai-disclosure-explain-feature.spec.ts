/*!
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A compliance officer or an administrator explains one AI feature from its
 * row on the AI processing disclosure page. The explanation is saved under the
 * feature's slug in the school's disclosure text, and the row shows it.
 *
 * The test instance usually has no Hermiq, so the page's read is intercepted
 * and given one feature row. That row's note comes from the real stored text,
 * and the save goes to the real endpoint, so the row shows what was saved.
 * The note is removed afterwards.
 *
 * Covers:
 *   @e2e openspec/changes/declarative-pages-g1-1/specs/declarative-pages/spec.md#scenario-a-school-explains-one-ai-feature-from-its-row
 */

import { expect, test } from './fixtures.ts'

const APP = '/index.php/apps/learniq'
const HEADERS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }
const SLUG = 'e2e-explain-feature'

test.describe('AI processing disclosure: a school explains one AI feature', () => {
	test('saving an explanation on a feature row stores it and shows it on the row', async ({
		loggedInPage: page,
	}) => {
		const note = `Staff read every draft (${Date.now().toString(36)}).`

		await page.route(
			'**/apps/learniq/api/ai-processing-disclosure',
			async (route) => {
				const response = await route.fetch()
				const body = await response.json()
				body.features = [
					{
						slug: SLUG,
						name: 'Essay feedback',
						lifecycle: 'enabled',
						locality: 'eu',
						verdict: 'compliant',
						evidence: null,
						note: body.disclosureText?.featureNotes?.[SLUG] ?? null,
						mayExplain: body.canEdit === true,
					},
				]
				await route.fulfill({ response, json: body })
			},
		)

		try {
			await page.goto(`${APP}/ai-processing-disclosure`)
			const row = page.getByRole('row').filter({ hasText: 'Essay feedback' })
			await expect(row).toBeVisible({ timeout: 30_000 })

			// With one row action the actions menu shows it as a button on the row.
			await row.getByRole('button', { name: 'Explain' }).click()
			const dialog = page.getByRole('dialog', {
				name: 'Explain this AI feature',
			})
			await expect(dialog).toBeVisible()
			await dialog.getByLabel("The school's explanation").fill(note)
			await dialog.getByRole('button', { name: 'Save' }).click()
			await expect(dialog).toBeHidden({ timeout: 30_000 })

			await expect(row).toContainText(note)
		} finally {
			const cleared = await page.request.put(
				`${APP}/api/ai-processing-disclosure/features/${SLUG}/note`,
				{ headers: HEADERS, data: { note: '' } },
			)
			expect(cleared.ok(), 'remove the test explanation').toBeTruthy()
		}
	})

	test('a name that is not an AI feature is refused by the endpoint', async ({
		loggedInPage: page,
	}) => {
		// The refusal for roles other than compliance officer and administrator
		// is covered by AiFeatureNoteControllerTest::testATeacherIsRefused.
		const refused = await page.request.put(
			`${APP}/api/ai-processing-disclosure/features/..%2Fother/note`,
			{ headers: HEADERS, data: { note: 'A note.' } },
		)
		expect(refused.ok()).toBeFalsy()
	})
})
