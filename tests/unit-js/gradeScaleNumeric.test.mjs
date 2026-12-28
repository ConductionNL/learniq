// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// grading: an examinations officer can declare a numeric scale from 1 to 10
// with a pass limit of 5.5 and activate it, and a curriculum plan and a grade
// entry can name a scale by id. The register declares all of it.
//
// @spec openspec/specs/grading/spec.md#scenario-a-school-sets-up-the-dutch-1-to-10
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { test } from 'node:test'

const schemas = JSON.parse(
	readFileSync(new URL('../../lib/Settings/learniq_register.json', import.meta.url), 'utf8'),
).components.schemas
const scale = schemas.GradeScale

test('a numeric scale takes a range and a pass limit that fit 1 to 10 with 5.5', () => {
	assert.ok(scale.properties.kind.enum.includes('numeric'))
	for (const key of ['min', 'max', 'passThreshold']) {
		assert.equal(scale.properties[key].type, 'number', key)
		assert.equal(scale.properties[key].nullable, true, `${key} is optional for band scales`)
	}
	assert.ok(scale.properties.roundingRule.enum.includes('half-up-1dp'))
})

test('a scale is created by an examinations officer and published through activate', () => {
	assert.deepEqual(scale.authorization.create, ['compliance-officers', 'team-leads'])
	const lifecycle = scale['x-openregister-lifecycle']
	assert.equal(lifecycle.initial, 'draft')
	assert.equal(lifecycle.transitions.activate.from, 'draft')
	assert.equal(lifecycle.transitions.activate.to, 'active')
})

test('a curriculum plan and a grade entry both name a scale by id', () => {
	for (const name of ['CurriculumPlan', 'GradeEntry']) {
		const prop = schemas[name].properties.gradeScaleId
		assert.equal(prop.type, 'string', name)
		assert.equal(prop.format, 'uuid', name)
		assert.equal(prop.$ref, 'GradeScale', name)
	}
})
