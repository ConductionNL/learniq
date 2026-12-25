// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * One request for GET /api/compliance/departments per burst.
 *
 * The Compliance dashboard mounts DepartmentComplianceWidget (the roll-up
 * table) and RegulationCoverageWidget (whose department filter is built from
 * the same roll-up) side by side. Both asked for the roll-up in the same tick,
 * so every Compliance load sent the request twice; the second one also queued
 * behind the first in the page's ~7-request burst. Callers that start while a
 * request is in flight now share it. The promise is forgotten as soon as it
 * settles, so a later reload (or a retry after an error) asks the server again:
 * this dedupes, it does not cache.
 *
 * @spec openspec/parity/capabilities.json#comp-roll-up-by-department
 */

let pending = null

/**
 * The department roll-up rows, shared with any concurrent caller.
 *
 * @param {() => Promise<object>} get Performs the GET and resolves to an axios-style
 *   response (`{ data: { departments: [...] } }`).
 * @return {Promise<object[]>} A fresh array of roll-up rows ([] when the
 *   answer carries none); rejects when the request fails.
 * @spec openspec/parity/capabilities.json#comp-roll-up-by-department
 */
export function fetchComplianceDepartments(get) {
	if (pending === null) {
		const request = Promise.resolve()
			.then(() => get())
			.then((response) => {
				const rows = response?.data?.departments
				return Array.isArray(rows) ? rows : []
			})
		pending = request
		const forget = () => {
			if (pending === request) {
				pending = null
			}
		}
		request.then(forget, forget)
	}
	// Each caller gets its own array, so one widget's state never aliases the other's.
	return pending.then((rows) => [...rows])
}
