/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The file picker of a media block in the lesson composer (course-management).
 * A designer opens "Upload a new file…" on a media block and closes the picker
 * without choosing: no Material is created, no error is shown and the block
 * can be used again.
 *
 * Runs as admin; the course, the lesson and the objects are removed in
 * afterAll.
 *
 * @e2e course-management::the-designer-closes-the-picker
 * @spec openspec/specs/course-management/spec.md
 */
import { expect, test } from './fixtures.ts'
import { LiveFixtures } from './live-fixtures.ts'

const APP = '/index.php/apps/learniq'

test.describe('lesson composer: the file picker of a media block', () => {
	test.describe.configure({ mode: 'serial', timeout: 240_000 })

	const fx = new LiveFixtures()

	test.afterAll(async () => {
		await fx.teardown()
	})

	test('closing the picker without a file creates no material and shows no error', async ({
		loggedInPage: page,
	}) => {
		const courseId = await fx.object('course', {
			code: `PICK-${fx.run}`,
			name: `Mediablok ${fx.run}`,
			level: 'corporate',
			language: 'nl',
		})
		const lessonId = await fx.object('lesson', {
			courseId,
			name: 'Introductie',
			order: 1,
			contentType: 'text',
			blocks: [{ blockId: 'm', type: 'media', order: 1 }],
		})

		await page.goto(`${APP}/courses/${courseId}/lessons/${lessonId}/compose`, {
			waitUntil: 'domcontentloaded',
		})
		const block = page.locator('[data-testid="cn-block-list-block"]').first()
		await expect(block).toBeVisible({ timeout: 60_000 })

		const upload = block.getByRole('button', { name: 'Upload a new file…' })
		await upload.click()
		const picker = page.getByRole('dialog', { name: 'Choose a file for this block' })
		await expect(picker).toBeVisible({ timeout: 30_000 })

		await picker.getByRole('button', { name: 'Close' }).click()
		await expect(picker).toBeHidden({ timeout: 30_000 })

		await expect(page.getByRole('alert')).toHaveCount(0)
		await expect(block).toBeVisible()
		// The button is usable again and no Material was written for the lesson.
		await expect(upload).toBeEnabled()
		expect(await fx.find('material', { lessonId })).toHaveLength(0)
	})
})
