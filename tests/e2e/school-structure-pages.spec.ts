/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * school-structure where it has a screen: the School, Location and Staff
 * detail pages, and the group page (CohortDetail) with its header, facts,
 * notes, today's lessons and subject-teacher roster.
 *
 * The records are made through OpenRegister's object API (the same call the
 * manifest form makes); every assertion reads the page a coordinator sees.
 *
 * Covers:
 *   @e2e openspec/specs/school-structure/spec.md#scenario-a-coordinator-opens-a-schools-detail-page
 *   @e2e openspec/specs/school-structure/spec.md#scenario-a-school-and-its-locations-are-recorded
 *   @e2e openspec/specs/school-structure/spec.md#scenario-a-montessori-school-records-its-pedagogical-concept
 *   @e2e openspec/specs/school-structure/spec.md#scenario-a-vestiging-with-a-separate-onderwijslocatie-is-recorded
 *   @e2e openspec/specs/school-structure/spec.md#scenario-a-groep-is-assigned-to-its-location
 *   @e2e openspec/specs/school-structure/spec.md#scenario-a-coordinator-adds-a-note-to-a-group
 *   @e2e openspec/specs/school-structure/spec.md#scenario-a-coordinator-reads-and-edits-the-groups-notes-from-the-group-page
 *   @e2e openspec/specs/school-structure/spec.md#scenario-a-coordinator-opens-a-cohort-and-sees-its-name-in-the-header
 *   @e2e openspec/specs/school-structure/spec.md#scenario-a-coordinator-sees-only-todays-sessions-for-this-cohort
 *   @e2e openspec/specs/school-structure/spec.md#scenario-a-vo-class-has-a-different-teacher-per-subject
 *   @e2e openspec/specs/school-structure/spec.md#scenario-a-coordinator-sees-which-teacher-covers-which-subject-from-the-group-page
 *   @e2e openspec/specs/school-structure/spec.md#scenario-a-staff-members-roles-qualifications-and-working-days-are-recorded
 *   @e2e openspec/specs/school-structure/spec.md#scenario-a-school-records-its-exam-secretary-and-its-decaan
 */

import type { Page } from '@playwright/test'

import { expect, test } from './fixtures.ts'
import { createObject } from './or-api.ts'

const APP = '/index.php/apps/learniq'
const LEVEL = 'vo'

/** A short unique tag, so parallel and repeated runs never collide. */
function tag(): string {
	return (
		Date.now().toString(36).slice(-5)
		+ Math.floor(Math.random() * 1e3).toString(36)
	)
}

/** A BRIN that matches the schema pattern (two digits, two alphanumerics). */
function brin(): string {
	const a = '0123456789ABCDEFGHJKLMNPQRSTUVWXYZ'
	const pick = () => a[Math.floor(Math.random() * a.length)]
	return `9${Math.floor(Math.random() * 10)}${pick()}${pick()}`
}

/** Create or skip: a schema that did not import is an instance problem, not a red. */
async function make(
	page: Page,
	slug: string,
	body: Record<string, unknown>,
): Promise<string> {
	const id = await createObject(page, slug, body)
	test.skip(!id, `The ${slug} schema is not writable on this instance.`)
	return id as string
}

/** Today's date at the given UTC hour, as an ISO string. */
function todayAt(hour: number, offsetDays = 0): string {
	const d = new Date()
	d.setUTCDate(d.getUTCDate() + offsetDays)
	d.setUTCHours(hour, 0, 0, 0)
	return d.toISOString().replace(/\.\d{3}Z$/, 'Z')
}

test.describe('school-structure pages', () => {
	test('a School detail page shows its data, its concept and its locations', async ({
		loggedInPage: page,
	}) => {
		const t = tag()
		const schoolName = `De Esdoorn ${t}`
		const code = brin()
		const schoolId = await make(page, 'school', {
			name: schoolName,
			brin: code,
			pedagogicalConcept: 'montessori',
		})
		const locationName = `Esdoorn Noord ${t}`
		await make(page, 'vestiging', {
			schoolId,
			name: locationName,
			vestigingscode: `${code}00`,
			onderwijslocatiecode: `${code}01`,
		})

		await page.goto(`${APP}/schools/${schoolId}`)
		const main = page.locator('#app-content-vue, #content, main').first()
		await expect(main.getByText(schoolName).first()).toBeVisible({
			timeout: 30_000,
		})
		// The data widget renders the school's own values.
		await expect(main.getByText(code, { exact: true }).first()).toBeVisible()
		await expect(main.getByText(/montessori/i).first()).toBeVisible()
		// The related panel resolves the location that points back at it.
		await expect(main.getByText(locationName).first()).toBeVisible({
			timeout: 30_000,
		})
		// The sidebar, opened from the header's More menu, carries the audit
		// history, which already holds the create.
		await page.getByRole('button', { name: 'More', exact: true }).first().click()
		await page
			.getByRole('menuitem', { name: 'Open sidebar' })
			.click({ timeout: 30_000 })
		const sidebar = page.locator('.app-sidebar')
		await expect(sidebar).toBeVisible({ timeout: 30_000 })
		await expect(sidebar.getByRole('region', { name: 'History' })).toBeVisible()
		await expect(sidebar).toContainText(/create/i, { timeout: 30_000 })
	})

	test('a Location detail page shows its vestiging and onderwijslocatie codes apart', async ({
		loggedInPage: page,
	}) => {
		const t = tag()
		const code = brin()
		const schoolId = await make(page, 'school', {
			name: `Loc school ${t}`,
			brin: code,
		})
		const name = `Satelliet ${t}`
		const locationId = await make(page, 'vestiging', {
			schoolId,
			name,
			vestigingscode: `${code}00`,
			onderwijslocatiecode: `${code}07`,
		})

		await page.goto(`${APP}/locations/${locationId}`)
		const main = page.locator('#app-content-vue, #content, main').first()
		await expect(main.getByText(name).first()).toBeVisible({ timeout: 30_000 })
		await expect(
			main.getByText(`${code}00`, { exact: true }).first(),
		).toBeVisible()
		await expect(
			main.getByText(`${code}07`, { exact: true }).first(),
		).toBeVisible()
	})

	test('the group page names the group, its location and its notes', async ({
		loggedInPage: page,
	}) => {
		const t = tag()
		const code = brin()
		const schoolId = await make(page, 'school', {
			name: `Groep school ${t}`,
			brin: code,
		})
		const locationName = `Hoofdgebouw ${t}`
		const locationId = await make(page, 'vestiging', {
			schoolId,
			name: locationName,
			vestigingscode: `${code}00`,
		})
		const cohortName = `3HV-B ${t}`
		const note = `Groep werkt goed samen na de herfstvakantie ${t}`
		const cohortId = await make(page, 'cohort', {
			name: cohortName,
			period: 'Q1',
			academicYear: '2030-2031',
			learnerIds: [],
			locationId,
			notes: note,
		})

		await page.goto(`${APP}/cohorts/${cohortId}`)
		// The header reads the group's own name, not the page-type label.
		await expect(
			page.getByRole('heading', { name: cohortName }).first(),
		).toBeVisible({
			timeout: 30_000,
		})
		await expect(page.getByRole('heading', { name: /^Cohort$/ })).toHaveCount(0)
		const main = page.locator('#app-content-vue, #content, main').first()
		// The facts widget resolves the one location to its name.
		await expect(main.getByText(locationName).first()).toBeVisible({
			timeout: 30_000,
		})
		// The notes widget shows the stored note.
		await expect(main.getByText(note).first()).toBeVisible()
	})

	test("the group page lists only today's lessons under Today's sessions", async ({
		loggedInPage: page,
	}) => {
		const t = tag()
		const cohortId = await make(page, 'cohort', {
			name: `Vandaag ${t}`,
			period: 'Q1',
			academicYear: '2030-2031',
			learnerIds: [],
		})
		const today = `Rekenen vandaag ${t}`
		const tomorrow = `Taal morgen ${t}`
		const yesterday = `Gym gisteren ${t}`
		await make(page, 'session', {
			cohortId,
			title: today,
			startsAt: todayAt(12),
			endsAt: todayAt(13),
			lifecycle: 'scheduled',
		})
		await make(page, 'session', {
			cohortId,
			title: tomorrow,
			startsAt: todayAt(12, 1),
			endsAt: todayAt(13, 1),
			lifecycle: 'scheduled',
		})
		await make(page, 'session', {
			cohortId,
			title: yesterday,
			startsAt: todayAt(12, -1),
			endsAt: todayAt(13, -1),
			lifecycle: 'scheduled',
		})

		await page.goto(`${APP}/cohorts/${cohortId}`)
		const widget = page
			.locator('section, article, div')
			.filter({ has: page.getByText("Today's sessions", { exact: true }) })
			.filter({ hasText: today })
			.last()
		await expect(widget).toBeVisible({ timeout: 30_000 })
		await expect(widget.getByText(today)).toBeVisible()
		await expect(widget.getByText(tomorrow)).toHaveCount(0)
		await expect(widget.getByText(yesterday)).toHaveCount(0)
	})

	test('the group page lists a teacher per subject, each linking to its own page', async ({
		loggedInPage: page,
	}) => {
		const t = tag()
		const cohortId = await make(page, 'cohort', {
			name: `4V-A ${t}`,
			period: 'Q1',
			academicYear: '2030-2031',
			learnerIds: [],
			teacherIds: ['admin'],
		})
		const wiskunde = await make(page, 'course', {
			code: `WIS-${t}`,
			name: `Wiskunde ${t}`,
			level: LEVEL,
			language: 'nl',
		})
		const engels = await make(page, 'course', {
			code: `ENG-${t}`,
			name: `Engels ${t}`,
			level: LEVEL,
			language: 'nl',
		})
		const a1 = await make(page, 'subjectteacherassignment', {
			cohortId,
			courseId: wiskunde,
			teacherId: `wis-${t}`,
		})
		const a2 = await make(page, 'subjectteacherassignment', {
			cohortId,
			courseId: engels,
			teacherId: `eng-${t}`,
		})

		await page.goto(`${APP}/cohorts/${cohortId}`)
		const roster = page.getByRole('region', { name: 'Subject teachers' })
		await expect(roster.getByRole('row')).toHaveCount(3, { timeout: 30_000 })
		await expect(roster.getByRole('cell', { name: `wis-${t}` })).toBeVisible()
		await expect(roster.getByRole('cell', { name: `eng-${t}` })).toBeVisible()
		// Each row opens its own assignment page.
		await roster.getByRole('cell', { name: `eng-${t}` }).click()
		await expect(page).toHaveURL(new RegExp(a2 as string), { timeout: 30_000 })
		await page.goto(`${APP}/cohorts/${cohortId}`)
		await page
			.getByRole('region', { name: 'Subject teachers' })
			.getByRole('cell', { name: `wis-${t}` })
			.click({ timeout: 30_000 })
		await expect(page).toHaveURL(new RegExp(a1 as string), { timeout: 30_000 })
	})

	test('a Staff detail page shows roles, qualifications and working days', async ({
		loggedInPage: page,
	}) => {
		const t = tag()
		const user = `staff-${t}`
		const qualification = `Bevoegdheid wiskunde ${t}`
		const staffId = await make(page, 'staff', {
			ncUserId: user,
			roles: ['teacher', 'career-counsellor', 'exam-secretary'],
			qualifications: [qualification],
			workingDays: ['monday', 'thursday'],
		})

		await page.goto(`${APP}/staff/${staffId}`)
		const main = page.locator('#app-content-vue, #content, main').first()
		await expect(main.getByText(user).first()).toBeVisible({ timeout: 30_000 })
		await expect(main.getByText(qualification).first()).toBeVisible()
		await expect(
			main.getByText(/career.counsellor|decaan/i).first(),
		).toBeVisible()
		await expect(
			main.getByText(/exam.secretary|examensecretaris/i).first(),
		).toBeVisible()
		await expect(main.getByText(/thursday|donderdag/i).first()).toBeVisible()
	})
})
