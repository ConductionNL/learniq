/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The timetable with planninq as its source, on planninq's contract v2
 * (DECISIONS row 53): a lesson planninq holds carries its online meeting link
 * to My timetable, and two planninq electives that meet at the same time are
 * warned about in the picker. Covers task 1.10 of
 * timetabling-online-lesson-link and of timetabling-student-choice-placement.
 *
 * Needs planninq installed next to learniq (the resolver then reads lessons
 * from planninq); the suite skips itself when planninq's register is absent.
 * The lessons are written straight into planninq's `timetableSession`
 * schema, as planninq's own import does, and removed afterwards.
 *
 * Covers:
 *   @e2e openspec/changes/timetabling-online-lesson-link/specs/timetable-online-lesson-link/spec.md#scenario-a-learner-joins-from-the-timetable
 *   @e2e openspec/changes/timetabling-student-choice-placement/specs/timetable-student-choice/spec.md#scenario-two-electives-overlap
 */
import type { APIRequestContext, Page } from '@playwright/test'
import type { TempUser } from './live-fixtures.ts'

import { expect, test } from './fixtures.ts'
import { LiveFixtures, signInAs } from './live-fixtures.ts'

const TIMETABLE = '/index.php/apps/learniq/my-timetable'
const PICKER = '/index.php/apps/learniq/subject-choice/picker'
const PLANNINQ_LESSONS = '/index.php/apps/openregister/api/objects/planninq/timetableSession'
const MEETING = 'https://meet.example.org/lq-e2e-planninq-lesson'

/**
 * A moment on a weekday of next week: always ahead of now, so it is inside
 * the picker's window and the timetable's next-weeks view.
 *
 * @param weekday 1 is Monday.
 * @param hour The hour.
 * @param minute The minute.
 * @return The ISO timestamp.
 */
function nextWeek(weekday: number, hour: number, minute = 0): string {
	const day = new Date()
	day.setHours(hour, minute, 0, 0)
	day.setDate(day.getDate() - ((day.getDay() + 6) % 7) + weekday - 1 + 7)
	return day.toISOString()
}

/**
 * A moment on a weekday of this week.
 *
 * @param weekday 1 is Monday.
 * @param hour The hour.
 * @return The ISO timestamp.
 */
function thisWeek(weekday: number, hour: number): string {
	const day = new Date()
	day.setHours(hour, 0, 0, 0)
	day.setDate(day.getDate() - ((day.getDay() + 6) % 7) + weekday - 1)
	return day.toISOString()
}

/**
 * Pick one option of a picker select by typing its label.
 *
 * @param page The page.
 * @param name The select's accessible name.
 * @param option The option's label.
 */
async function pick(page: Page, name: string, option: string): Promise<void> {
	const box = page.getByRole('combobox', { name }).first()
	await box.click()
	await page.keyboard.type(option)
	await expect(page.getByRole('listbox').getByRole('option').filter({ hasText: option }).first()).toBeVisible()
	await page.keyboard.press('Enter')
}

test.describe('lessons from planninq', () => {
	const fx = new LiveFixtures()
	const lessons: string[] = []
	let admin: APIRequestContext
	let learner: TempUser
	const name = (subject: string) => `${subject} ${fx.run}`
	const course: Record<string, string> = {}

	/**
	 * Write one lesson into planninq, as its import does.
	 *
	 * @param lesson The lesson's fields beyond the contract's required ones.
	 */
	async function planninqLesson(lesson: Record<string, unknown>): Promise<void> {
		const res = await admin.post(PLANNINQ_LESSONS, {
			data: { sourceSystem: 'e2e', externalRef: `e2e-${fx.run}-${lessons.length}`, status: 'scheduled', ...lesson },
		})
		const text = await res.text()
		expect(res.status(), text).toBeLessThan(300)
		const body = JSON.parse(text)
		lessons.push(String(body.id ?? body['@self']?.id))
	}

	test.beforeAll(async () => {
		admin = await fx.api()
		const register = await admin.get(`${PLANNINQ_LESSONS}?_limit=1`)
		test.skip(!register.ok(), 'planninq is not installed on this instance')

		learner = await fx.user('learner', ['learners'])
		await fx.object('learner-profile', { ncUserId: learner.id, givenName: 'Planning', familyName: fx.run })
		const ownGroup = await fx.object('cohort', { name: `Planninq klas ${fx.run}`, period: 'year', academicYear: '2026-2027', learnerIds: [learner.id], teacherIds: [] })

		// An online lesson of her own group, held in planninq.
		await planninqLesson({
			subject: 'Engels',
			title: name('Online Engels'),
			cohortId: ownGroup,
			startsAt: thisWeek(3, 9),
			endsAt: thisWeek(3, 10),
			onlineMeetingUrl: MEETING,
		})

		// Two electives planninq schedules on Tuesday in the third hour.
		for (const subject of ['Scheikunde', 'Aardrijkskunde']) {
			course[subject] = await fx.object('course', {
				code: `${subject.slice(0, 3).toUpperCase()}-P-${fx.run}`,
				name: name(subject),
				level: 'vo',
				language: 'nl',
				lifecycle: 'published',
			})
			await planninqLesson({
				subject,
				title: name(subject),
				courseId: course[subject],
				groupReference: `keuze-${fx.run}`,
				startsAt: nextWeek(2, 10, 30),
				endsAt: nextWeek(2, 11, 20),
			})
		}
		await fx.object('curriculum-plan', {
			name: `Planninq profiel ${fx.run}`,
			kind: 'pta',
			formula: 'weighted-average',
			electiveCourseIds: [course.Scheikunde, course.Aardrijkskunde],
		})
	})

	test.afterAll(async () => {
		for (const id of lessons) {
			await admin?.delete(`${PLANNINQ_LESSONS}/${id}`)
		}
		await fx.teardown()
	})

	// @e2e openspec/changes/timetabling-online-lesson-link/specs/timetable-online-lesson-link/spec.md#scenario-a-learner-joins-from-the-timetable
	test('Join on a planninq lesson opens the meeting', async ({ browser }) => {
		const page = await signInAs(browser, learner)
		await page.context().route('https://meet.example.org/**', (route) => route.fulfill({ status: 200, contentType: 'text/html', body: '<title>Meeting</title>' }))
		await page.goto(TIMETABLE, { waitUntil: 'domcontentloaded' })
		const lesson = page.locator('.my-timetable__session', { hasText: name('Online Engels') })
		await expect(lesson).toHaveCount(1, { timeout: 30_000 })
		const join = lesson.getByTestId('session-join')
		await expect(join).toBeVisible()
		await expect(join).toHaveAttribute('target', '_blank')
		const [tab] = await Promise.all([page.context().waitForEvent('page'), join.click()])
		await tab.waitForLoadState('domcontentloaded').catch(() => undefined)
		expect(tab.url()).toContain('meet.example.org/lq-e2e-planninq-lesson')
		await page.context().close()
	})

	// @e2e openspec/changes/timetabling-student-choice-placement/specs/timetable-student-choice/spec.md#scenario-two-electives-overlap
	test('two overlapping planninq electives are warned about in the picker', async ({ browser }) => {
		test.setTimeout(120_000)
		const page = await signInAs(browser, learner)
		await page.goto(PICKER, { waitUntil: 'domcontentloaded' })
		await pick(page, 'Curriculum plan', `Planninq profiel ${fx.run}`)
		await pick(page, 'For which child (or yourself)', 'Planning')
		await pick(page, 'Electives', name('Scheikunde'))
		await pick(page, 'Electives', name('Aardrijkskunde'))
		const clash = page.getByTestId('elective-clash')
		await expect(clash).toHaveCount(1, { timeout: 30_000 })
		await expect(clash).toContainText(name('Scheikunde'))
		await expect(clash).toContainText(name('Aardrijkskunde'))
		await expect(clash).toContainText('meet at the same time')
		await page.context().close()
	})
})
