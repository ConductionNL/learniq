/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Teacher notes in the lesson composer (course-management, teacher notes in
 * the staff store). A teacher in `instructors` opens a lesson with two text
 * blocks A and B, adds a teacher note after B and saves: the lesson keeps A
 * and B only and one lesson-teacher-note anchored after B is stored. On the
 * next visit the composer shows the note in place after B (the teacher reads
 * it back), and removing it and saving deletes the stored note.
 *
 * Runs as a temporary instructor; the user and every object are removed in
 * afterAll.
 *
 * @e2e course-management::a-teacher-adds-a-note-after-the-second-block
 * @e2e course-management::a-teacher-reads-the-notes-of-a-lesson
 * @e2e course-management::a-teacher-deletes-a-note
 * @spec openspec/specs/course-management/spec.md
 */

import type { Page } from '@playwright/test'

import { expect, test } from './fixtures.ts'
import { LiveFixtures, signInAs } from './live-fixtures.ts'

const APP = '/index.php/apps/learniq'
const NOTE = 'Sem heeft hier extra uitleg nodig'

/**
 * Open the composer of a lesson and wait for its blocks.
 *
 * @param page A signed-in page.
 * @param courseId The course.
 * @param lessonId The lesson.
 * @return The block list items.
 */
async function openComposer(page: Page, courseId: string, lessonId: string) {
	await page.goto(`${APP}/courses/${courseId}/lessons/${lessonId}/compose`, {
		waitUntil: 'domcontentloaded',
	})
	const blocks = page.locator('[data-testid="cn-block-list-block"]')
	await expect(blocks.first()).toBeVisible({ timeout: 60_000 })
	return blocks
}

/**
 * Save the lesson and wait for the confirmation.
 *
 * @param page The composer page.
 */
async function saveLesson(page: Page): Promise<void> {
	await page.getByRole('button', { name: 'Save lesson' }).click()
	await expect(page.getByText('Lesson saved.')).toBeVisible({ timeout: 30_000 })
}

test.describe('lesson composer: teacher notes live in the staff store', () => {
	test.describe.configure({ mode: 'serial', timeout: 240_000 })

	const fx = new LiveFixtures()
	let courseId = ''
	let lessonId = ''

	test.afterAll(async () => {
		await fx.teardown()
	})

	test('a teacher adds a note after block B, reads it back in place, and deletes it', async ({
		browser,
	}) => {
		courseId = await fx.object('course', {
			code: `NOTES-${Date.now().toString(36)}`,
			name: 'Excel basis',
			level: 'corporate',
			language: 'nl',
		})
		lessonId = await fx.object('lesson', {
			courseId,
			name: 'Formules',
			order: 1,
			contentType: 'text',
			blocks: [
				{
					blockId: 'a',
					type: 'richText',
					order: 1,
					text: 'Blok A: wat is een formule',
				},
				{
					blockId: 'b',
					type: 'richText',
					order: 2,
					text: 'Blok B: SOM en GEMIDDELDE',
				},
			],
		})
		const user = await fx.user('teacher', ['instructors'])
		const page = await signInAs(browser, user)
		try {
			// Add: pick "Teacher note" in the palette, add it after B, type, save.
			let blocks = await openComposer(page, courseId, lessonId)
			await expect(blocks).toHaveCount(2)
			const palette = page.locator('[data-testid="cn-block-list-palette"]')
			await palette.locator('.v-select, [role="combobox"]').first().click()
			await page
				.getByRole('option')
				.filter({ hasText: /Teache\s*r note/ })
				.click()
			await palette.getByRole('button', { name: 'Add block' }).click()
			await expect(blocks).toHaveCount(3)
			const editor = blocks
				.nth(2)
				.locator('textarea, [contenteditable="true"]')
				.first()
			await editor.click()
			await editor.fill(NOTE)
			await saveLesson(page)

			const lesson = await fx.read('lesson', lessonId)
			expect(
				(lesson.blocks ?? []).map((b: { blockId: string }) => b.blockId),
			).toEqual(['a', 'b'])
			let notes = await fx.find('lesson-teacher-note', { lessonId })
			expect(notes).toHaveLength(1)
			expect(notes[0]).toMatchObject({ afterBlockId: 'b', text: NOTE })

			// Read: the next visit shows the note in place, after B, as a teacher note.
			blocks = await openComposer(page, courseId, lessonId)
			await expect(blocks).toHaveCount(3)
			await expect(blocks.nth(1)).toContainText('Blok B')
			await expect(blocks.nth(2)).toContainText(
				'Only staff can read this note.',
			)
			await expect(
				blocks.nth(2).locator('textarea, [contenteditable="true"]').first(),
			)
				.toHaveValue(NOTE)
				.catch(async () => {
					await expect(blocks.nth(2)).toContainText(NOTE)
				})

			// Delete: remove the note block and save; the stored note is gone.
			await blocks.nth(2).locator('[data-action="remove"]').click()
			await expect(blocks).toHaveCount(2)
			await saveLesson(page)
			notes = await fx.find('lesson-teacher-note', { lessonId })
			expect(notes).toHaveLength(0)
			blocks = await openComposer(page, courseId, lessonId)
			await expect(blocks).toHaveCount(2)
		} finally {
			await page.close()
		}
	})
})
