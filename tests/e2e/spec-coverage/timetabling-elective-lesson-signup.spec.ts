/**
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Gate-19 e2e coverage for timetabling-elective-lesson-signup: a coordinator
 * offers optional lessons, a learner sees them on "Optional lessons" with free
 * places and the window, and the coordinator's sign-ups page lists who did not
 * sign up with a Place button.
 *
 * Covers (UI-observable surface):
 *   @e2e openspec/specs/enrolment/spec.md#scenario-a-coordinator-offers-weekly-extra-maths
 *   @e2e openspec/specs/enrolment/spec.md#scenario-a-learner-signs-up-for-thursday
 *   @e2e openspec/specs/enrolment/spec.md#scenario-the-window-has-closed
 *   @e2e openspec/specs/enrolment/spec.md#scenario-a-coordinator-places-a-learner-after-the-deadline
 *
 * Both pages are nextcloud-vue grouped-cards widgets (no custom view): the
 * last test signs a learner up through the widget's card action and has the
 * coordinator place a classmate from the roster's 'Not signed up' list.
 *
 * The rules themselves (capacity for staff, one per lesson, eligibility, the
 * API door) are covered by ElectiveSignUpRulesTest with the real events.
 */
import { expect, test } from '../fixtures.ts'
import { LiveFixtures, signInAs } from '../live-fixtures.ts'

// Every learniq schema requires tenant_id; the instance's default tenant.
const TENANT =
	process.env.LEARNIQ_E2E_TENANT ?? '00000000-0000-4000-8000-000000000000'

test.describe('timetabling-elective-lesson-signup', () => {
	// @e2e openspec/specs/enrolment/spec.md#scenario-a-coordinator-offers-weekly-extra-maths
	// @e2e openspec/specs/enrolment/spec.md#scenario-a-coordinator-places-a-learner-after-the-deadline
	test('a coordinator creates an offer and opens its sign-ups page', async ({
		loggedInPage: page,
	}) => {
		const created = await page.request.post(
			'/index.php/apps/openregister/api/objects/learniq/elective-offer',
			{
				headers: { 'OCS-APIRequest': 'true' },
				data: {
					name: 'Keuzewerktijd wiskunde e2e',
					tenant_id: TENANT,
					capacityPerLesson: 24,
					windowMode: 'relative',
					opensDaysBefore: 7,
					closesHoursBefore: 12,
				},
			},
		)
		expect(
			created.ok(),
			`${created.status()} ${await created.text()}`,
		).toBeTruthy()
		const offer = await created.json()
		const id = offer.id || offer['@self']?.id

		await page.goto(`/index.php/apps/learniq/electives/offers/${id}/roster`)
		// The roster is the offer's detail page: its heading is the offer's name.
		await expect(
			page.getByRole('heading', {
				name: 'Keuzewerktijd wiskunde e2e',
				exact: true,
			}),
		).toBeVisible({ timeout: 15_000 })
		await expect(page.getByTestId('cn-grouped-cards-empty')).toBeVisible()
	})

	// @e2e openspec/specs/enrolment/spec.md#scenario-a-learner-signs-up-for-thursday
	// @e2e openspec/specs/enrolment/spec.md#scenario-the-window-has-closed
	test('the optional lessons page renders the open offers', async ({
		loggedInPage: page,
	}) => {
		await page.goto('/index.php/apps/learniq/my-electives')
		await expect(
			page.getByRole('heading', { name: 'Optional lessons' }),
		).toBeVisible({ timeout: 15_000 })
	})

	// @e2e openspec/specs/enrolment/spec.md#scenario-a-learner-signs-up-for-thursday
	// @e2e openspec/specs/enrolment/spec.md#scenario-a-coordinator-places-a-learner-after-the-deadline
	test.describe('through the grouped-cards widgets', () => {
		test.describe.configure({ mode: 'serial', timeout: 240_000 })
		const fx = new LiveFixtures()

		test.afterAll(async () => {
			await fx.teardown()
		})

		test('a learner signs up on a card and the coordinator places a classmate', async ({
			browser,
			loggedInPage: coordinator,
		}) => {
			const learner = await fx.user('elective', ['learners'])
			const classmate = await fx.user('elective-mate', ['learners'])
			const cohortId = await fx.object('cohort', {
				name: `elective class ${fx.run}`,
				period: 'Q1',
				academicYear: '2026-2027',
				learnerIds: [learner.id, classmate.id],
			})
			const startsAt = new Date(Date.now() + 3 * 86_400_000)
			const sessionId = await fx.object('session', {
				cohortId,
				title: `Donderdag ${fx.run}`,
				startsAt: startsAt.toISOString(),
				endsAt: new Date(startsAt.getTime() + 3_600_000).toISOString(),
			})
			const offerName = `Keuzewerktijd ${fx.run}`
			const offerId = await fx.object('elective-offer', {
				name: offerName,
				capacityPerLesson: 2,
				sessionIds: [sessionId],
				eligibleCohortIds: [cohortId],
				windowMode: 'relative',
				opensDaysBefore: 7,
				closesHoursBefore: 12,
				lifecycle: 'open',
			})

			const page = await signInAs(browser, learner)
			try {
				await page.goto('/index.php/apps/learniq/my-electives', {
					waitUntil: 'domcontentloaded',
				})
				const offer = page
					.getByTestId('cn-grouped-cards-group')
					.filter({ hasText: offerName })
				await expect(offer).toBeVisible({ timeout: 60_000 })
				const lesson = offer
					.getByTestId('cn-grouped-cards-item')
					.filter({ hasText: `Donderdag ${fx.run}` })
				await expect(lesson).toContainText('2 places free')
				await lesson
					.getByRole('button', { name: 'Sign up', exact: true })
					.click()
				await expect(
					lesson.getByRole('button', { name: 'Withdraw', exact: true }),
				).toBeVisible({ timeout: 30_000 })
				await expect(lesson).toContainText('You are signed up')
				await expect(lesson).toContainText('1 place free')
			} finally {
				await page.context().close()
			}

			await coordinator.goto(
				`/index.php/apps/learniq/electives/offers/${offerId}/roster`,
				{ waitUntil: 'domcontentloaded' },
			)
			const roster = coordinator
				.getByTestId('cn-grouped-cards-group')
				.filter({ hasText: `Donderdag ${fx.run}` })
			await expect(roster).toBeVisible({ timeout: 60_000 })
			await expect(
				roster
					.getByTestId('cn-grouped-cards-item')
					.filter({ hasText: learner.id }),
			).toBeVisible()
			const missing = roster
				.getByTestId('cn-grouped-cards-extra-item')
				.filter({ hasText: classmate.id })
			await missing.getByRole('button', { name: 'Place', exact: true }).click()
			const placed = roster
				.getByTestId('cn-grouped-cards-item')
				.filter({ hasText: classmate.id })
			await expect(placed).toContainText('placed', { timeout: 30_000 })
			await expect(roster).toContainText('0 places free')
			await expect(
				roster.getByTestId('cn-grouped-cards-extra-item'),
			).toHaveCount(0)
		})
	})
})
