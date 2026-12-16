/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from './fixtures.ts'

/**
 * A video material carries its captions (WCAG 2.1 SC 1.2.2).
 *
 * Admin creates a lesson with one media block per video material, one with a
 * WebVTT captions file and no language, one without, then opens the lesson
 * in the lesson player. Every object it made is deleted afterwards.
 *
 * @e2e openspec/specs/accessibility-evidence/spec.md#scenario-a-learner-who-cannot-hear-the-video-reads-its-captions
 * @e2e openspec/specs/accessibility-evidence/spec.md#scenario-a-video-without-a-captions-file
 * @e2e accessibility-evidence::a-learner-who-cannot-see-the-video-opens-the-described-version
 * @e2e accessibility-evidence::a-video-without-alternatives
 */

const OBJECTS = '/index.php/apps/openregister/api/objects/learniq'
const CAPTIONS = 'https://media.example.org/les1.nl.vtt'
const TRANSCRIPT = 'https://media.example.org/les1.nl.html'
const DESCRIBED = 'https://media.example.org/les1.ad.mp4'

/**
 * Create an object and return it.
 *
 * @param api The request context.
 * @param schema The schema slug.
 * @param body The object.
 * @return The created object.
 */
async function create(
	api: APIRequestContext,
	schema: string,
	body: Record<string, unknown>,
): Promise<any> {
	const res = await api.post(`${OBJECTS}/${schema}`, {
		data: body,
		headers: { 'OCS-APIRequest': 'true' },
	})
	expect(res.ok(), `create ${schema}: ${res.status()} ${await res.text()}`).toBe(
		true,
	)
	return res.json()
}

test.describe('lesson player: a video material carries its captions, transcript and described version', () => {
	const made: Array<[string, string]> = []

	test.afterAll(async ({ playwright, baseURL }) => {
		const api = await playwright.request.newContext({
			baseURL,
			storageState: 'test-results/.auth/admin.json',
		})
		for (const [schema, id] of made.reverse()) {
			await api.delete(`${OBJECTS}/${schema}/${id}`, {
				headers: { 'OCS-APIRequest': 'true' },
				failOnStatusCode: false,
			})
		}
		await api.dispose()
	})

	test('a captioned video plays with its captions on; an uncaptioned one has no track', async ({
		loggedInPage: page,
	}) => {
		const api = page.request
		const list = await (await api.get(`${OBJECTS}/course?_limit=1`)).json()
		const course = (list.results ?? [])[0]
		test.skip(!course, 'no course in the seeded set')
		const tenant = course.tenant_id

		const lesson = await create(api, 'lesson', {
			courseId: course.id,
			name: 'E2E captions lesson',
			order: 999,
			contentType: 'text',
			tenant_id: tenant,
		})
		made.push(['lesson', lesson.id])
		const captioned = await create(api, 'material', {
			title: 'E2E captioned video',
			kind: 'video',
			url: 'https://media.example.org/les1.mp4',
			captionsUrl: CAPTIONS,
			transcriptUrl: TRANSCRIPT,
			describedVersionUrl: DESCRIBED,
			lessonId: lesson.id,
			tenant_id: tenant,
		})
		made.push(['material', captioned.id])
		const plain = await create(api, 'material', {
			title: 'E2E plain video',
			kind: 'video',
			url: 'https://media.example.org/les2.mp4',
			lessonId: lesson.id,
			tenant_id: tenant,
		})
		made.push(['material', plain.id])
		const put = await api.put(`${OBJECTS}/lesson/${lesson.id}`, {
			data: {
				...lesson,
				blocks: [
					{
						blockId: 'b1',
						type: 'media',
						order: 1,
						materialId: captioned.id,
					},
					{ blockId: 'b2', type: 'media', order: 2, materialId: plain.id },
				],
			},
			headers: { 'OCS-APIRequest': 'true' },
		})
		expect(put.ok(), `lesson blocks: ${put.status()}`).toBe(true)

		await page.goto(
			`/index.php/apps/learniq/courses/${course.id}/lessons/${lesson.id}/play`,
			{ waitUntil: 'domcontentloaded' },
		)
		const videos = page.locator('video.lesson-player__block-video')
		await expect(videos).toHaveCount(2, { timeout: 30_000 })

		const track = videos.nth(0).locator('track')
		await expect(track).toHaveAttribute('kind', 'captions')
		await expect(track).toHaveAttribute('src', CAPTIONS)
		await expect(track).toHaveAttribute('srclang', 'nl')
		await expect(track).toHaveAttribute('label', /nl/)
		await expect(track).toHaveAttribute('default', /.*/)

		await expect(videos.nth(1).locator('track')).toHaveCount(0)

		// WCAG 1.2.1, 1.2.3 and 1.2.5: the transcript and the described version, linked under the video.
		const alternatives = page
			.locator('.lesson-player__block-media')
			.nth(0)
			.locator('.lesson-player__block-media-alternatives a')
		await expect(alternatives).toHaveCount(2)
		await expect(alternatives.nth(0)).toHaveAttribute('href', TRANSCRIPT)
		await expect(alternatives.nth(0)).toHaveText('Transcript')
		await expect(alternatives.nth(1)).toHaveAttribute('href', DESCRIBED)
		await expect(alternatives.nth(1)).toHaveText(
			'Version with audio description',
		)
		await expect(
			page
				.locator('.lesson-player__block-media')
				.nth(1)
				.locator('.lesson-player__block-media-alternatives'),
		).toHaveCount(0)
	})
})
