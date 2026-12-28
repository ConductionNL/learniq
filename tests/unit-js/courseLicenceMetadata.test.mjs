// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// course-management: a Course carries the four sharing fields (license,
// author, subject, educationalLevels), and each licence value has a label
// whose English text has a Dutch value in the nl catalogue.
//
// @spec openspec/specs/course-management/spec.md#scenario-a-teacher-marks-a-course-as-openly-licensed
// @spec openspec/specs/course-management/spec.md#scenario-a-dutch-teacher-picks-a-licence
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { test } from 'node:test'

function readJson (path) {
	return JSON.parse(readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8'))
}
const props = readJson('lib/Settings/learniq_register.json').components.schemas.Course.properties
const nl = readJson('l10n/source/nl.json').translations

test('a course takes a licence, author, subject and levels', () => {
	assert.ok(props.license.enum.includes('CC-BY-SA-4.0'))
	assert.equal(props.author.type, 'string')
	assert.equal(props.subject.type, 'string')
	assert.equal(props.educationalLevels.type, 'array')
	const levels = props.educationalLevels.items.enum
	assert.ok(levels.includes('havo') && levels.includes('vwo'))
	// "Sectie wiskunde, OSG De Vaart" and "Rekenen/wiskunde" fit their limits.
	assert.ok('Sectie wiskunde, OSG De Vaart'.length <= props.author.maxLength)
	assert.ok('Rekenen/wiskunde'.length <= props.subject.maxLength)
})

test('every licence value has a label, and the Dutch one reads for all-rights-reserved', () => {
	const labels = props.license['x-enum-labels']
	for (const value of props.license.enum) {
		assert.ok(labels[value], `${value} has a label`)
	}
	assert.equal(labels['all-rights-reserved'], 'All rights reserved')
	assert.equal(nl['All rights reserved'], 'Alle rechten voorbehouden')
})
