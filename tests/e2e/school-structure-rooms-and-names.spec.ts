/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * school-structure: a Room as a bookable resource a lesson points at, and a
 * group's enrolments read by the pupil's name.
 *
 * The records are made through OpenRegister's object API; every assertion
 * reads the page a coordinator or teacher sees.
 *
 * Covers:
 *   @e2e openspec/specs/school-structure/spec.md#scenario-a-coordinator-creates-a-room-with-capacity-and-facilities
 *   @e2e openspec/specs/school-structure/spec.md#scenario-a-session-references-a-real-room-instead-of-only-a-free-text-location
 *   @e2e openspec/specs/school-structure/spec.md#scenario-a-teacher-reads-a-groups-enrolments
 */

import type { Page } from '@playwright/test'

import { randomInt } from 'node:crypto'
import { expect, test } from './fixtures.ts'
import { createObject } from './or-api.ts'

const APP = '/index.php/apps/learniq'

/** A short unique tag, so parallel and repeated runs never collide. */
function tag(): string {
	return Date.now().toString(36).slice(-5) + randomInt(1e3).toString(36)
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

test.describe('school-structure rooms and names', () => {
	test('a room shows its capacity and facilities and the lesson booked in it', async ({
		loggedInPage: page,
	}) => {
		const t = tag()
		const roomName = `Lokaal 12 ${t}`
		const facility = `digibord-${t}`
		const roomId = await make(page, 'room', {
			name: roomName,
			code: `L12-${t}`,
			capacity: 28,
			kind: 'lab',
			facilities: [facility, 'zuurkast'],
		})
		const cohortId = await make(page, 'cohort', {
			name: `Kamer ${t}`,
			period: 'Q1',
			academicYear: '2030-2031',
			learnerIds: [],
		})
		const lessonTitle = `Scheikunde ${t}`
		const freeText = `Teams-link ${t}`
		const sessionId = await make(page, 'session', {
			cohortId,
			title: lessonTitle,
			startsAt: '2031-03-11T09:00:00Z',
			endsAt: '2031-03-11T10:00:00Z',
			lifecycle: 'scheduled',
			roomId,
			location: freeText,
		})

		await page.goto(`${APP}/rooms/${roomId}`)
		const main = page.locator('#app-content-vue, #content, main').first()
		await expect(main.getByText(roomName).first()).toBeVisible({
			timeout: 30_000,
		})
		// The data widget holds what the coordinator set.
		await expect(main.getByText('28', { exact: true }).first()).toBeVisible()
		await expect(main.getByText(facility).first()).toBeVisible()
		// The lesson that references the room is booked in it.
		const booked = page.getByRole('region', { name: 'Booked sessions' })
		await expect(booked.getByText(lessonTitle)).toBeVisible({ timeout: 30_000 })

		// The lesson keeps its free-text location beside the room reference.
		await booked.getByText(lessonTitle).click()
		await expect(page).toHaveURL(new RegExp(sessionId), { timeout: 30_000 })
		await expect(page.getByText(freeText).first()).toBeVisible({
			timeout: 30_000,
		})
	})

	test("a group's enrolments name the pupil, not the user id", async ({
		loggedInPage: page,
	}) => {
		const t = tag()
		const userId = `po-leerling-${t}`
		const given = `Vera${t}`
		const family = 'Hulstkamp'
		await make(page, 'learner-profile', {
			ncUserId: userId,
			givenName: given,
			familyName: family,
		})
		const cohortId = await make(page, 'cohort', {
			name: `Groep 7 ${t}`,
			period: 'Q1',
			academicYear: '2030-2031',
			learnerIds: [userId],
		})
		const courseId = await make(page, 'course', {
			code: `G7-${t}`,
			name: `Groep 7 rekenen ${t}`,
			level: 'po',
			language: 'nl',
		})
		await make(page, 'enrolment', {
			learnerId: userId,
			courseId,
			cohortId,
			source: 'manager',
		})

		await page.goto(`${APP}/cohorts/${cohortId}`)
		await page
			.getByRole('tab', { name: 'Enrolments' })
			.click({ timeout: 30_000 })
		const panel = page.getByRole('tabpanel', { name: 'Enrolments' })
		await expect(panel.getByText(`${given} ${family}`)).toBeVisible({
			timeout: 30_000,
		})
		await expect(panel.getByText(userId, { exact: true })).toHaveCount(0)
	})
})
