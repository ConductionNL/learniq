/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * school-structure, "CohortDetail's header already names the cohort": the
 * library's CnDetailPage heads a detail page with the object's own name unless
 * the page sets a titleTemplate, a titleField or a header of its own. This
 * pins those conditions for CohortDetail and that every cohort has a name.
 *
 * @spec openspec/specs/school-structure/spec.md#scenario-a-coordinator-opens-a-cohort-and-sees-its-name-in-the-header
 */

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { test } from 'node:test'

function read(path) {
	return JSON.parse(
		readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8'),
	)
}

const page = read('src/manifest.d/learning.json').pages.find(
	(p) => p.id === 'CohortDetail',
)
const cohort = read('lib/Settings/learniq_register.json').components.schemas.Cohort

test('CohortDetail leaves the header to the cohort name', () => {
	assert.ok(page, 'CohortDetail is declared')
	assert.equal(page.type, 'detail')
	for (const key of ['component', 'headerComponent']) {
		assert.equal(page[key], undefined, `CohortDetail sets no ${key}`)
	}
	for (const key of ['titleTemplate', 'titleField']) {
		assert.equal(
			page.config[key],
			undefined,
			`CohortDetail sets no ${key}, so the header reads the name`,
		)
	}
})

test('every cohort has a name for the header to show', () => {
	assert.ok(cohort.required.includes('name'), 'Cohort.name is required')
	assert.equal(cohort.properties.name.type, 'string')
})
