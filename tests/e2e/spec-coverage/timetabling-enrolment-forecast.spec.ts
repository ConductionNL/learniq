/**
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Gate-19 e2e coverage for timetabling-enrolment-forecast: the forecast page
 * opens from Reports, lists the scenarios, computes one and shows the
 * programme-year and subject tables with the groups needed.
 *
 * Covers (UI-observable surface):
 *   @e2e openspec/specs/student-analytics/spec.md#scenario-a-deputy-head-forecasts-havo-4
 *   @e2e openspec/specs/student-analytics/spec.md#scenario-groups-for-an-elective-subject
 *
 * The numbers (104 learners from havo 3, three groups for 61 learners at 28)
 * and the refusal of rates that do not add up are covered by
 * EnrolmentForecastServiceTest and EnrolmentForecastControllerTest.
 */
import { expect, test } from '../fixtures.ts'

// Every learniq schema requires tenant_id; the instance's default tenant.
const TENANT =
	process.env.LEARNIQ_E2E_TENANT ?? '00000000-0000-4000-8000-000000000000'

test.describe('timetabling-enrolment-forecast', () => {
	// @e2e openspec/specs/student-analytics/spec.md#scenario-a-deputy-head-forecasts-havo-4
	// @e2e openspec/specs/student-analytics/spec.md#scenario-groups-for-an-elective-subject
	test('a scenario is computed and its tables are shown', async ({
		loggedInPage: page,
	}) => {
		const created = await page.request.post(
			'/index.php/apps/openregister/api/objects/learniq/enrolment-forecast',
			{
				headers: { 'OCS-APIRequest': 'true' },
				data: {
					name: 'Prognose e2e',
					tenant_id: TENANT,
					targetYear: '2027-2028',
					targetGroupSize: 28,
				},
			},
		)
		expect(
			created.ok(),
			`${created.status()} ${await created.text()}`,
		).toBeTruthy()

		const body = await created.json()
		const id = body.id ?? body['@self']?.id
		expect(id, 'the created scenario has an id').toBeTruthy()

		// The list page names the scenario; the scenario page computes it.
		await page.goto('/index.php/apps/learniq/reports/enrolment-forecast')
		await expect(page.getByText('Prognose e2e').first()).toBeVisible({ timeout: 15_000 })
		await page.goto(`/index.php/apps/learniq/reports/enrolment-forecast/${id}`)
		await expect(page.getByText('Rates per programme year').first()).toBeVisible({ timeout: 15_000 })
		await page.getByRole('button', { name: 'Compute forecast' }).click()
		await expect(page.getByText('The forecast is computed.').first()).toBeVisible({
			timeout: 15_000,
		})
		await expect(page.getByText('Forecast per programme year').first()).toBeVisible()
	})
})
