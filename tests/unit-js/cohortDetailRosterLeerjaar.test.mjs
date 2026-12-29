/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * enrolment, "CohortDetail's roster surfaces leerjaar": the enrolments widget
 * of CohortDetail lists the leerjaar of each enrolment next to the learner and
 * course columns, and the column reads a property Enrolment really declares.
 *
 * @spec openspec/specs/enrolment/spec.md#scenario-a-coordinator-sees-each-pupils-leerjaar-on-the-group-roster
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
const enrolment = read('lib/Settings/learniq_register.json').components.schemas.Enrolment

/**
 * The roster widget: the object-list on Enrolment filtered to the cohort.
 *
 * @param {object} node Any part of the page config.
 * @return {object|undefined} The widget, or undefined when none is found.
 */
function findRoster(node) {
	if (Array.isArray(node)) {
		for (const item of node) {
			const found = findRoster(item)
			if (found) return found
		}
		return undefined
	}
	if (node && typeof node === 'object') {
		if (node.type === 'object-list' && node.content?.schema === 'Enrolment'
			&& node.content?.filter?.cohortId === '@objectId') {
			return node
		}
		for (const value of Object.values(node)) {
			const found = findRoster(value)
			if (found) return found
		}
	}
	return undefined
}

test('the CohortDetail enrolment roster has a leerjaar column beside the learner and course', () => {
	assert.ok(page, 'CohortDetail is declared')
	const widget = findRoster(page.config)
	assert.ok(widget, 'the roster widget lists the Enrolments of the cohort')

	const keys = widget.content.columns.map((column) => column.key)
	assert.ok(keys.includes('leerjaar'), 'a leerjaar column is listed')
	assert.ok(keys.includes('learnerId'), 'the learner column is still there')
	assert.ok(keys.includes('courseId'), 'the course column is still there')
})

test('the leerjaar column reads a property Enrolment declares', () => {
	assert.ok(enrolment.properties.leerjaar, 'Enrolment declares leerjaar')
	assert.equal(enrolment.properties.leerjaar.type, 'integer')
})
