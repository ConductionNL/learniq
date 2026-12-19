/**
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A coordinator opens the teacher availability list in Dutch: the row reads the
 * round's name, the teacher's name and the free block as a weekday, date and
 * time range, without a uuid, user id or JSON.
 *
 * Covers:
 *   @e2e openspec/specs/parent-conferences/spec.md#scenario-a-coordinator-reads-the-teacher-availability-list
 */
import { expect, test } from './fixtures.ts'
import { LiveFixtures } from './live-fixtures.ts'

const UUID = /[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/i

test.describe('conference teacher availability reads words', () => {
	test.describe.configure({ mode: 'serial', timeout: 180_000 })
	// The list prints the block in the browser's time zone: pin it so the
	// Amsterdam evening reads the same on every runner.
	test.use({ timezoneId: 'Europe/Amsterdam' })

	const fx = new LiveFixtures()
	let originalLanguage = 'en'

	test.beforeAll(async () => {
		const api = await fx.api()
		const me = await api.get('/ocs/v2.php/cloud/user?format=json')
		originalLanguage = (await me.json())?.ocs?.data?.language || 'en'
	})

	test.afterAll(async () => {
		const api = await fx.api()
		await api.put('/ocs/v2.php/cloud/users/admin?format=json', {
			data: { key: 'language', value: originalLanguage },
		})
		await fx.teardown()
	})

	test('a coordinator reads the teacher availability list', async ({ page }) => {
		// @e2e parent-conferences::a-coordinator-reads-the-teacher-availability-list
		const api = await fx.api()
		const put = await api.put('/ocs/v2.php/cloud/users/admin?format=json', {
			data: { key: 'language', value: 'nl' },
		})
		expect(put.ok(), await put.text()).toBe(true)

		const teacher = await fx.user('daan', ['instructors'])
		const named = await api.put(
			`/ocs/v2.php/cloud/users/${teacher.id}?format=json`,
			{
				data: { key: 'displayname', value: 'Meester Daan' },
			},
		)
		expect(named.ok(), await named.text()).toBe(true)

		const roundName = `Najaarsronde ${fx.run}`
		const round = await fx.object('conference-round', {
			name: roundName,
			cohortIds: [],
			teacherIds: [],
			slotDurationMinutes: 10,
			bufferMinutes: 2,
			bookingOpensAt: '2026-10-01T08:00:00+02:00',
			bookingClosesAt: '2026-11-05T08:00:00+01:00',
		})
		await fx.object('teacher-availability', {
			conferenceRoundId: round,
			teacherId: teacher.id,
			blocks: [
				{
					startsAt: '2026-11-10T18:30:00+01:00',
					endsAt: '2026-11-10T20:00:00+01:00',
				},
			],
		})

		await page.goto('/index.php/apps/learniq/conferences/availability')
		const row = page.getByRole('row').filter({ hasText: 'Meester Daan' })
		await expect(row).toBeVisible({ timeout: 60_000 })
		await expect(row).toContainText(roundName)
		await expect(row).toContainText('di 10 nov, 18:30–20:00')
		const text = await row.innerText()
		expect(text).not.toMatch(UUID)
		expect(text).not.toContain(teacher.id)
		expect(text).not.toContain('{')
		expect(text).not.toContain('2026-11-10T')
	})
	test("a coordinator opens a teacher's availability", async ({ page }) => {
		// @e2e parent-conferences::a-coordinator-opens-a-teachers-availability
		const api = await fx.api()
		const put = await api.put('/ocs/v2.php/cloud/users/admin?format=json', {
			data: { key: 'language', value: 'nl' },
		})
		expect(put.ok(), await put.text()).toBe(true)

		const teacher = await fx.user('daan2', ['instructors'])
		const round = await fx.object('conference-round', {
			name: `Herfstronde ${fx.run}`,
			cohortIds: [],
			teacherIds: [],
			slotDurationMinutes: 10,
			bufferMinutes: 2,
			bookingOpensAt: '2026-10-01T08:00:00+02:00',
			bookingClosesAt: '2026-10-20T08:00:00+02:00',
		})
		const id = await fx.object('teacher-availability', {
			conferenceRoundId: round,
			teacherId: teacher.id,
			blocks: [
				{
					startsAt: '2026-10-22T18:00:00+02:00',
					endsAt: '2026-10-22T20:00:00+02:00',
				},
			],
		})

		await page.goto(`/index.php/apps/learniq/conferences/availability/${id}`)
		const main = page.getByRole('main')
		await expect(main).toContainText('do 22 okt, 18:00\u201320:00', {
			timeout: 60_000,
		})
		const text = await main.innerText()
		expect(text).not.toContain('2026-10-22T')
		expect(text).not.toContain('startsAt')
	})
})
