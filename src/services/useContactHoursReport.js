// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

import { useEndpointSource } from '@conduction/nextcloud-vue'
import { inject, ref, watch } from 'vue'
import { rangeDays, reportSource } from './contactHoursCsv.js'
import { rememberContactHours } from './contactHoursExport.js'

/**
 * The value of an injected ref, or the value itself.
 *
 * @param {unknown} value A ref or a value.
 * @return {unknown}
 */
function unwrapped(value) {
	return value && typeof value === 'object' && 'value' in value
		? value.value
		: value
}

/**
 * Read the report for the dashboard's window and the typed group, and hand
 * what it shows to the page's Export CSV action.
 *
 * @param {object} props The component props, with `content.endpointSource`.
 * @return {object} The report state and the group ref.
 * @spec openspec/changes/declarative-pages-g3-1-contact-hours-report/specs/attendance/spec.md#requirement-the-contact-hours-report-is-a-declared-reports-page
 */
export function useContactHoursReport(props) {
	const rangeRaw = inject('cnDashboardDateRange', ref(null))
	const group = ref('')
	const days = () => rangeDays(unwrapped(rangeRaw))
	const source = () =>
		reportSource({
			declared: props.content?.endpointSource,
			...days(),
			group: group.value,
		})
	const { data, loading, error } = useEndpointSource(source, {})
	watch(data, (report) => rememberContactHours(report, days()), {
		immediate: true,
	})
	return { data, loading, error, group }
}
