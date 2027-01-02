// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The skills gap dashboard is a declared dashboard page over the skills gap
// endpoint, not a routed custom view.
//
// @spec openspec/specs/competency/spec.md#requirement-skills-gap-view-compares-required-competencies-by-programme-and-by-role-against-attained-ones
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).

import assert from 'node:assert/strict'
import { existsSync, readFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { test } from 'node:test'
import { fileURLToPath } from 'node:url'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')
const progress = JSON.parse(readFileSync(resolve(root, 'src/manifest.d/progress.json'), 'utf8'))
const page = progress.pages.find((entry) => entry.id === 'SkillsGapDashboard')

test('the page is a dashboard on its route, not a custom page', () => {
	assert.equal(page.route, '/competencies/skills-gap')
	assert.equal(page.type, 'dashboard')
	assert.equal(page.component, undefined)
})

test('every widget that reads data reads the skills gap endpoint', () => {
	const sources = page.config.widgets
		.map((widget) => widget.content?.endpointSource)
		.filter(Boolean)
	assert.ok(sources.length >= 7)
	for (const source of sources) {
		assert.equal(source.url, '/apps/learniq/api/skills-gap')
	}
})

test('the programme, role, attained and cohort views are all drawn', () => {
	const paths = page.config.widgets.map((widget) => widget.content?.endpointSource?.responsePath).filter(Boolean)
	assert.deepEqual(paths.sort(), ['attained', 'programmeGaps', 'roleGaps', 'rows'])
})

test('the learner and cohort deep links are kept in the address', () => {
	const filter = page.config.widgets.find((widget) => widget.type === 'workspace-filter')
	assert.deepEqual(filter.content.controls.map((control) => control.urlKey), ['learnerId', 'cohortId'])
	const cohort = page.config.widgets.find((widget) => widget.id === 'skills-gap-cohort')
	assert.equal(cohort.content.endpointSource.params.cohortId, '@workspace.cohortId')
})

test('no hand-written view is left behind', () => {
	assert.equal(existsSync(resolve(root, 'src/views/SkillsGapDashboard.vue')), false)
	assert.equal(/SkillsGapDashboard/.test(readFileSync(resolve(root, 'src/registry.js'), 'utf8')), false)
})
