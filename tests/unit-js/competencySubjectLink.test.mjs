// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// competency, "A rekenen-wiskunde goal is linked to the school's rekenen course":
// the declared shape that lets a Competency point at a Course. The register
// types `subjectId` as a nullable UUID reference to Course, and the Competency
// detail page carries a Related panel. Read from the JSON files themselves, so
// the test needs no installed dependencies. That OpenRegister then stores the
// value and the panel resolves it at runtime is not asserted here.
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { test } from 'node:test'

const readJson = (path) => JSON.parse(readFileSync(new URL(path, import.meta.url), 'utf8'))
const REGISTER = readJson('../../lib/Settings/learniq_register.json')
const PROGRESS = readJson('../../src/manifest.d/progress.json')

test('a Competency can reference a Course through subjectId, and may leave it empty', () => {
	const subject = REGISTER.components.schemas.Competency.properties.subjectId

	assert.equal(subject.type, 'string')
	assert.equal(subject.format, 'uuid')
	assert.equal(subject.$ref, 'Course')
	assert.equal(subject.nullable, true)
	assert.equal(subject.default, null)
})

test('the Competency detail page has a Related panel that resolves its references', () => {
	const page = PROGRESS.pages.find((candidate) => candidate.id === 'CompetencyDetail')

	assert.equal(page.config.schema, 'competency')
	assert.ok(
		page.config.widgets.some((widget) => widget.type === 'related'),
		'a related widget',
	)
})
