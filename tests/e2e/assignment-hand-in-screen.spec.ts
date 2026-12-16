/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The learner's side of an assignment, in a browser: a pupil in no staff
 * group reads a published assignment with its instructions and date, does
 * not find a draft one, and hands in on the hand-in screen: a file from the
 * device (submitted), from their own Nextcloud files (submitted, the file
 * attached), late work after the deadline of an assignment that accepts it
 * (late, and `submit` on a draft refused), and work after the deadline of an
 * assignment that does not (refused, the submission stays draft).
 *
 * Every title carries this run's id; everything seeded, every submission the
 * pupil makes and the temporary pupil are removed in afterAll.
 *
 * @spec openspec/specs/assignments/spec.md
 */

import type { Page } from '@playwright/test'
import type { TempUser } from './live-fixtures.ts'

import { expect, test } from './fixtures.ts'
import { apiAs, LiveFixtures, signInAs } from './live-fixtures.ts'

const APP = '/index.php/apps/learniq'
const OBJECTS = '/index.php/apps/openregister/api/objects'
const NOT_LATE =
	'The deadline has passed and this assignment does not accept late work.'

/**
 * Open the hand-in screen of an assignment and wait for its dialog.
 *
 * @param page A signed-in page.
 * @param id The assignment uuid.
 * @param title The assignment title.
 * @return The dialog.
 */
async function openHandIn(page: Page, id: string, title: string) {
	await page.goto(`${APP}/assignments/${id}/submit`, {
		waitUntil: 'domcontentloaded',
	})
	const dialog = page.getByRole('dialog').filter({ hasText: `Hand in: ${title}` })
	await expect(dialog).toBeVisible({ timeout: 60_000 })
	return dialog
}

test.describe('assignments: a pupil reads and hands in on the hand-in screen', () => {
	test.describe.configure({ mode: 'serial', timeout: 300_000 })

	const fx = new LiveFixtures()
	const run = fx.run
	const publishedTitle = `Betoog schrijven ${run}`
	const draftTitle = `Betoog concept ${run}`
	const lateTitle = `Betoog te laat ${run}`
	const closedTitle = `Betoog gesloten ${run}`
	const drivesTitle = `Verslag ${run}`
	let publishedId = ''
	let lateId = ''
	let closedId = ''
	let driveId = ''
	let pupil: TempUser

	/**
	 * The pupil's submissions for one assignment, adopted for teardown.
	 *
	 * @param assignmentId The assignment uuid.
	 * @return The rows.
	 */
	async function submissionsFor(assignmentId: string) {
		const rows = await fx.find('submission', { assignmentId })
		for (const row of rows) fx.adopt('submission', String(row.id))
		return rows.filter((row) => (row.learnerIds ?? []).includes(pupil.id))
	}

	test.beforeAll(async () => {
		pupil = await fx.user('handin', [])
		const courseId = await fx.object('course', {
			code: `NE-${run}`,
			name: `Nederlands ${run}`,
			level: 'vo',
			language: 'nl',
		})
		const cohortId = await fx.object('cohort', {
			name: `Klas 4b ${run}`,
			period: 'year',
			academicYear: '2026-2027',
			learnerIds: [pupil.id],
			teacherIds: [],
		})
		const base = { maxPoints: 10, courseId, cohortId }
		publishedId = await fx.object('assignment', {
			...base,
			title: publishedTitle,
			instructions: 'Schrijf een betoog van 600 woorden over de schooltijden.',
			dueAt: '2099-03-14T17:00:00Z',
			lifecycle: 'published',
		})
		await fx.object('assignment', {
			...base,
			title: draftTitle,
			instructions: 'Nog niet klaar.',
			dueAt: '2099-03-14T17:00:00Z',
		})
		lateId = await fx.object('assignment', {
			...base,
			title: lateTitle,
			instructions: 'Te laat mag, met een markering.',
			dueAt: '2024-03-14T17:00:00Z',
			allowLateSubmission: true,
			lifecycle: 'published',
		})
		closedId = await fx.object('assignment', {
			...base,
			title: closedTitle,
			instructions: 'Te laat telt niet.',
			dueAt: '2024-03-14T17:00:00Z',
			allowLateSubmission: false,
			lifecycle: 'published',
		})
		driveId = await fx.object('assignment', {
			...base,
			title: drivesTitle,
			instructions: 'Lever je verslag in.',
			dueAt: '2099-03-14T17:00:00Z',
			lifecycle: 'published',
		})
	})

	test.afterAll(async () => {
		for (const id of [publishedId, lateId, closedId, driveId]) {
			await submissionsFor(id).catch(() => [])
		}
		await fx.teardown()
	})

	// @e2e assignments::a-learner-sees-a-published-assignment-with-its-date
	test('the pupil reads the instructions and the hand-in date of a published assignment', async ({
		browser,
	}) => {
		const page = await signInAs(browser, pupil)
		try {
			await page.goto(`${APP}/assignments/${publishedId}`, {
				waitUntil: 'domcontentloaded',
			})
			const content = page
				.locator('#app-content-vue, #content-vue, main')
				.first()
			await expect(content).toContainText(publishedTitle, { timeout: 60_000 })
			await expect(content).toContainText(
				'Schrijf een betoog van 600 woorden over de schooltijden.',
			)
			// The date reads in the page's own format; 14 March 2099 in any of them.
			await expect(content).toContainText(
				/14[\s/.-]+(0?3|mrt|maart|mar|march)[\s/.-]+2099|(0?3|mar|march)[\s/.-]+14,?[\s/.-]+2099/i,
			)
		} finally {
			await page.context().close()
		}
	})

	// @e2e assignments::a-draft-assignment-stays-with-the-teacher
	test('the pupil lists assignments and finds the published one, not the draft', async ({
		browser,
	}) => {
		const page = await signInAs(browser, pupil)
		try {
			await page.goto(`${APP}/assignments`, { waitUntil: 'domcontentloaded' })
			await expect(page.getByText(publishedTitle).first()).toBeVisible({
				timeout: 60_000,
			})
			await expect(page.getByText(draftTitle)).toHaveCount(0)
			// Not by a direct question either.
			const api = await apiAs(pupil.id, pupil.password)
			const res = await api.get(
				`${OBJECTS}/learniq/assignment?_search=${encodeURIComponent(draftTitle)}`,
			)
			const rows = res.ok() ? ((await res.json()).results ?? []) : []
			expect(rows.map((r: Record<string, unknown>) => r.title)).not.toContain(
				draftTitle,
			)
			await api.dispose()
		} finally {
			await page.context().close()
		}
	})

	// @e2e assignments::a-learner-hands-in-work
	test('the pupil hands in a file from the device and the submission is submitted', async ({
		browser,
	}) => {
		const page = await signInAs(browser, pupil)
		try {
			const dialog = await openHandIn(page, publishedId, publishedTitle)
			await dialog
				.locator('input[type="file"]')
				.first()
				.setInputFiles({
					name: 'betoog.txt',
					mimeType: 'text/plain',
					buffer: Buffer.from('Schooltijden: een betoog.'),
				})
			await expect(dialog.getByText('betoog.txt')).toBeVisible()
			await dialog.getByRole('button', { name: 'Hand in' }).click()
			await expect(dialog.getByText('Your work is handed in.')).toBeVisible({
				timeout: 60_000,
			})

			const mine = await submissionsFor(publishedId)
			expect(mine).toHaveLength(1)
			expect(mine[0].lifecycle).toBe('submitted')
			expect(JSON.stringify(mine[0].attachmentRefs ?? [])).toContain(
				'betoog.txt',
			)
		} finally {
			await page.context().close()
		}
	})

	// @e2e assignments::a-learner-picks-a-report-from-their-drive
	test('the pupil picks verslag.docx from their own files and hands it in', async ({
		browser,
	}) => {
		const page = await signInAs(browser, pupil)
		try {
			const dav = await apiAs(pupil.id, pupil.password)
			const put = await dav.put(
				`/remote.php/dav/files/${pupil.id}/verslag.docx`,
				{
					data: Buffer.from('PK verslag'),
					headers: {
						'Content-Type':
							'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
					},
				},
			)
			expect(
				put.status(),
				'verslag.docx lands in the pupil files',
			).toBeLessThan(300)
			const listed = await dav.fetch(
				`/remote.php/dav/files/${pupil.id}/verslag.docx`,
				{
					method: 'PROPFIND',
					headers: { Depth: '0' },
				},
			)
			expect(listed.status(), 'verslag.docx is in the pupil files').toBe(207)
			await dav.dispose()

			const dialog = await openHandIn(page, driveId, drivesTitle)
			await dialog
				.getByRole('button', { name: 'Choose from my files' })
				.click()
			const picker = page.getByRole('dialog', { name: 'Choose your work' })
			await expect(picker).toBeVisible({ timeout: 30_000 })
			await picker
				.getByRole('row', { name: /verslag/ })
				.first()
				.click()
			await picker.getByRole('button', { name: 'Add to my hand-in' }).click()
			await expect(picker).toBeHidden()
			await expect(dialog.getByText('verslag.docx')).toBeVisible({
				timeout: 30_000,
			})
			await dialog.getByRole('button', { name: 'Hand in' }).click()
			await expect(dialog.getByText('Your work is handed in.')).toBeVisible({
				timeout: 60_000,
			})

			const mine = await submissionsFor(driveId)
			expect(mine).toHaveLength(1)
			expect(mine[0].lifecycle).toBe('submitted')
			expect(JSON.stringify(mine[0].attachmentRefs ?? [])).toContain(
				'verslag.docx',
			)
		} finally {
			await page.context().close()
		}
	})

	// @e2e assignments::a-learner-hands-in-late-work-after-the-deadline
	test('after the deadline of an assignment that takes late work the hand-in lands as late', async ({
		browser,
	}) => {
		const page = await signInAs(browser, pupil)
		try {
			const dialog = await openHandIn(page, lateId, lateTitle)
			await expect(
				dialog.getByText(
					'The deadline has passed. Your work will be marked as late.',
				),
			).toBeVisible()
			await dialog
				.locator('input[type="file"]')
				.first()
				.setInputFiles({
					name: 'laat.txt',
					mimeType: 'text/plain',
					buffer: Buffer.from('Te laat, maar ingeleverd.'),
				})
			await dialog.getByRole('button', { name: 'Hand in' }).click()
			await expect(dialog.getByText('Your work is handed in.')).toBeVisible({
				timeout: 60_000,
			})

			const mine = await submissionsFor(lateId)
			expect(mine).toHaveLength(1)
			expect(mine[0].lifecycle).toBe('late')
		} finally {
			await page.context().close()
		}

		// `submit` on a draft of the same assignment is refused with a reason.
		const api = await apiAs(pupil.id, pupil.password)
		const created = await api.post(`${OBJECTS}/learniq/submission`, {
			data: {
				assignmentId: lateId,
				learnerIds: [pupil.id],
				tenant_id: await fx.tenant(),
			},
		})
		const draft = await created.json()
		const draftId = String(draft?.['@self']?.uuid ?? draft?.uuid ?? draft?.id)
		fx.adopt('submission', draftId)
		const refused = await api.post(
			`/index.php/apps/openregister/api/objects/${draftId}/transition`,
			{
				data: { action: 'submit' },
			},
		)
		expect(refused.ok(), 'submit after the deadline is refused').toBe(false)
		expect(await refused.text()).toMatch(/deadline/i)
		expect((await fx.read('submission', draftId)).lifecycle).toBe('draft')
		await api.dispose()
	})

	// @e2e assignments::a-learner-tries-to-hand-in-after-the-deadline
	test('after the deadline of an assignment without late work the hand-in is refused and stays draft', async ({
		browser,
	}) => {
		const page = await signInAs(browser, pupil)
		try {
			const dialog = await openHandIn(page, closedId, closedTitle)
			await expect(dialog.getByText(NOT_LATE).first()).toBeVisible()
			await dialog
				.locator('input[type="file"]')
				.first()
				.setInputFiles({
					name: 'gesloten.txt',
					mimeType: 'text/plain',
					buffer: Buffer.from('Te laat.'),
				})
			await dialog.getByRole('button', { name: 'Hand in' }).click()
			// The form makes way for the result: the guard's own reason as an error.
			await expect(
				dialog.getByRole('button', { name: 'Hand in' }),
			).toHaveCount(0, { timeout: 60_000 })
			await expect(dialog.getByText(NOT_LATE)).toBeVisible()
			await expect(dialog.getByText('Your work is handed in.')).toHaveCount(0)

			const mine = await submissionsFor(closedId)
			expect(mine).toHaveLength(1)
			expect(mine[0].lifecycle).toBe('draft')
		} finally {
			await page.context().close()
		}
	})
})
