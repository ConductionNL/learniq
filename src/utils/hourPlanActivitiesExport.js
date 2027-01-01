// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The Teaching activities page: its two CSV export header actions
// (timetabling-multi-year-hour-plan). A header action of the manifest page only
// navigates inside the router or calls a registered function, and a file
// download needs neither, so the handlers here send the browser to the CSV
// endpoint.
//
// @spec openspec/specs/school-structure/spec.md#scenario-a-timetabler-exports-next-year-s-activities

/** Where the teaching activities of a school year come as a CSV file. */
export const ACTIVITIES_CSV_PATH = '/apps/learniq/api/hour-plans/activities.csv'

/**
 * Build the two export handlers of the Teaching activities page.
 *
 * @param {{generateUrl: function(string): string, assign: function(string): void}} deps Builds the instance URL and navigates to it.
 * @return {{exportNextYearActivities: function(): void, exportCurrentYearActivities: function(): void}} The handlers, keyed by their manifest names.
 * @spec openspec/specs/school-structure/spec.md#scenario-a-timetabler-exports-next-year-s-activities
 */
export function createHourPlanActivitiesHandlers({ generateUrl, assign }) {
	return {
		/**
		 * Download the activities of the next school year (the endpoint's default).
		 *
		 * @return {void}
		 * @spec openspec/specs/school-structure/spec.md#scenario-a-timetabler-exports-next-year-s-activities
		 */
		exportNextYearActivities() {
			assign(generateUrl(ACTIVITIES_CSV_PATH))
		},

		/**
		 * Download the activities of this school year.
		 *
		 * @return {void}
		 * @spec openspec/specs/school-structure/spec.md#scenario-a-timetabler-exports-next-year-s-activities
		 */
		exportCurrentYearActivities() {
			assign(generateUrl(ACTIVITIES_CSV_PATH) + '?academicYear=current')
		},
	}
}
