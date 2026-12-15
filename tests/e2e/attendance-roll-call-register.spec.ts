/**
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The group teacher's day register ("Today's register", attendance-roll-call).
 * A teacher opens the register of their own group, marks one pupil late by 10
 * minutes and one absent without permission, and saves; the records the page
 * wrote are checked afterwards. The same page refuses a group that is not the
 * teacher's, and a coordinator picks any group.
 *
 * Covers:
 *   @e2e openspec/specs/attendance/spec.md#scenario-the-teacher-marks-one-pupil-late-and-one-absent-without-permission
 *   @e2e openspec/specs/attendance/spec.md#scenario-a-teacher-marks-a-learner-late
 *   @e2e openspec/specs/attendance/spec.md#scenario-a-teacher-cannot-open-another-group
 *   @e2e openspec/specs/attendance/spec.md#scenario-a-coordinator-opens-any-group
 */
import type { TempUser } from './live-fixtures.ts'

import { expect, test } from './fixtures.ts'
import { LiveFixtures, signInAs } from './live-fixtures.ts'

const REGISTER = '/index.php/apps/learniq/attendance/roll-call'
const REGISTER_API = '/index.php/apps/learniq/api/attendance/roll-call'

test.describe('the day register of a group', () => {
	const fx = new LiveFixtures()
	let teacher: TempUser
	let coordinator: TempUser
	let vera: TempUser
	let daan: TempUser
	let sam: TempUser
	let ownGroup = ''
	let otherGroup = ''
	let ownName = ''
	let otherName = ''

	test.beforeAll(async () => {
		teacher = await fx.user('regteacher', ['instructors'])
		coordinator = await fx.user('regcoord', ['coordinators'])
		vera = await fx.user('regvera', ['learners'])
		daan = await fx.user('regdaan', ['learners'])
		sam = await fx.user('regsam', ['learners'])
		ownName = `Groep 7 ${fx.run}`
		otherName = `Groep 3 ${fx.run}`
		ownGroup = await fx.object('cohort', {
			name: ownName,
			period: 'Periode 1',
			academicYear: '2026-2027',
			teacherIds: [teacher.id],
			learnerIds: [vera.id, daan.id, sam.id],
		})
		otherGroup = await fx.object('cohort', {
			name: otherName,
			period: 'Periode 1',
			academicYear: '2026-2027',
			teacherIds: [],
			learnerIds: [],
		})
	})

	test.afterAll(async () => {
		await fx.teardown()
	})

	// @e2e openspec/specs/attendance/spec.md#scenario-the-teacher-marks-one-pupil-late-and-one-absent-without-permission
	// @e2e openspec/specs/attendance/spec.md#scenario-a-teacher-marks-a-learner-late
	test('the teacher marks one pupil late and one absent without permission', async ({
		browser,
	}) => {
		test.setTimeout(180_000)
		const page = await signInAs(browser, teacher)
		await page.goto(REGISTER)
		const list = page.getByTestId('cn-row-mark-list')
		await expect(list).toBeVisible({ timeout: 60_000 })
		await expect(page.getByTestId('cn-row-mark-list-heading')).toContainText(
			ownName,
		)

		// Everyone starts present.
		for (const pupil of [vera, daan, sam]) {
			await expect(
				page.getByTestId(`cn-row-mark-list-mark-${pupil.id}-present`),
			).toHaveAttribute('aria-pressed', 'true')
		}

		await page.getByTestId(`cn-row-mark-list-mark-${vera.id}-late`).click()
		await page
			.getByTestId(`cn-row-mark-list-row-${vera.id}`)
			.getByRole('button', { name: '10', exact: true })
			.click()
		await page
			.getByTestId(`cn-row-mark-list-mark-${daan.id}-absent-unexcused`)
			.click()
		await expect(page.getByTestId('cn-row-mark-list-counts')).toContainText(
			'1 late',
		)

		await page.getByTestId('cn-row-mark-list-save').click()
		await expect(page.getByTestId('cn-row-mark-list-saved')).toBeVisible({
			timeout: 60_000,
		})

		const records = await fx.find('attendance-record', {})
		const mine = records.filter((r) =>
			[vera.id, daan.id, sam.id].includes(String(r.learnerId)),
		)
		// The page wrote these, not the fixture: hand them to teardown.
		for (const record of mine) {
			fx.adopt('attendance-record', String(record.id ?? record['@self']?.id))
		}
		const byLearner = new Map(mine.map((r) => [String(r.learnerId), r]))
		expect(byLearner.get(vera.id)?.status).toBe('late')
		expect(Number(byLearner.get(vera.id)?.lateMinutes)).toBe(10)
		expect(byLearner.get(daan.id)?.status).toBe('absent-unexcused')
		expect(byLearner.get(sam.id)?.status).toBe('present')

		const session = String(byLearner.get(vera.id)?.sessionId ?? '')
		if (session !== '') {
			fx.adopt('session', session)
		}
		await page.context().close()
	})

	// @e2e openspec/specs/attendance/spec.md#scenario-a-teacher-cannot-open-another-group
	test('a teacher cannot open the register of another group', async ({
		browser,
	}) => {
		test.setTimeout(120_000)
		const page = await signInAs(browser, teacher)
		await page.goto(REGISTER)
		await expect(page.getByTestId('cn-row-mark-list')).toBeVisible({
			timeout: 60_000,
		})
		const res = await page.request.get(
			`${REGISTER_API}?cohortId=${otherGroup}&date=2026-10-05`,
			{ headers: { 'OCS-APIREQUEST': 'true' } },
		)
		expect(res.status()).toBe(403)
		expect(await res.text()).not.toContain(otherName)
		await page.context().close()
	})

	// @e2e openspec/specs/attendance/spec.md#scenario-a-coordinator-opens-any-group
	test('a coordinator can open the register of any group', async ({
		browser,
	}) => {
		test.setTimeout(120_000)
		const page = await signInAs(browser, coordinator)
		await page.goto(REGISTER)
		await expect(page.getByTestId('cn-row-mark-list')).toBeVisible({
			timeout: 60_000,
		})
		const headers = { 'OCS-APIREQUEST': 'true' }
		const own = await page.request.get(`${REGISTER_API}?cohortId=${ownGroup}`, {
			headers,
		})
		expect(own.status()).toBe(200)
		const other = await page.request.get(
			`${REGISTER_API}?cohortId=${otherGroup}`,
			{ headers },
		)
		expect(other.status()).toBe(200)
		expect(JSON.stringify(await other.json())).toContain(otherName)
		await page.context().close()
	})
})
