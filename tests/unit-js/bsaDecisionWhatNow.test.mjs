/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * nextcloud-app, "A decision page says what to do next": a BSA decision in
 * concept (lifecycle `drafted`) shows "Wat nu?" with three steps, each done
 * when its field on the decision is filled, and the line that the decision
 * goes to the examination board.
 *
 * @spec openspec/specs/nextcloud-app/spec.md#scenario-a-concept-bsa-decision
 */

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { test } from 'node:test'

function read(path) {
	return JSON.parse(
		readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8'),
	)
}

const page = read('src/manifest.d/progress-decisions.json').pages.find(
	(p) => p.id === 'BsaDecisionDetail',
)
const schema = read('lib/Settings/learniq_register.json').components.schemas
	.BsaDecision
const nl = read('l10n/source/nl.json').translations

test('a concept BSA decision lists its three steps, each done by a field of the decision', () => {
	assert.equal(page.config.stageField, 'lifecycle')
	assert.ok(
		schema.properties.lifecycle.enum.includes('drafted'),
		'drafted is the concept stage',
	)

	const card = page.config.nextStep.stages.drafted
	assert.ok(card, 'the concept stage has a What now card')
	assert.deepEqual(card.checklist, [
		{ label: 'Warning given', doneField: 'warningIds' },
		{ label: 'Student heard', doneField: 'studentHeardAt' },
		{ label: 'Rationale written', doneField: 'rationale' },
	])
	for (const { doneField } of card.checklist) {
		assert.ok(
			schema.properties[doneField],
			`${doneField} is a field of the decision`,
		)
	}
	assert.match(card.after, /examination board/)
})

test('the What now card reads in Dutch as the scenario says', () => {
	const card = page.config.nextStep.stages.drafted
	assert.equal(nl[card.title], 'Wat nu?')
	assert.deepEqual(
		card.checklist.map(({ label }) => nl[label]),
		['Waarschuwing gegeven', 'Student gehoord', 'Motivering geschreven'],
	)
	assert.match(nl[card.after], /examencommissie/)
})
