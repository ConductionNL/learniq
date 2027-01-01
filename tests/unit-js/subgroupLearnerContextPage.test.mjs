// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2027 Conduction B.V.
//
// The subgroup learner context is manifest config: a detail page that reads one
// record from learniq's staff-only learner-context endpoint and lists the
// learners as a record list. Run via `node --test tests/unit-js/`.

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { test } from 'node:test'
import { fileURLToPath } from 'node:url'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')
const learning = JSON.parse(readFileSync(resolve(root, 'src/manifest.d/learning.json'), 'utf8'))
const pages = learning.pages
const page = pages.find((p) => p.id === 'GroupPlanSubgroupLearnerContext')

test('the learner context is a detail page over the endpoint, not a custom page', () => {
	assert.ok(page, 'GroupPlanSubgroupLearnerContext is declared')
	assert.equal(page.type, 'detail')
	assert.equal(page.component, undefined)
	assert.equal(page.route, '/group-plans/subgroups/:id/learner-context')
	assert.equal(page.config.entitySource, 'endpoint')
	assert.equal(page.config.sourceConfig.url, '/apps/learniq/api/group-plan-subgroups/{id}/learner-context')
})

test('it lists the members with a pill for the active learning plan', () => {
	const list = page.config.widgets.find((w) => w.type === 'record-list')
	assert.equal(list.content.objectRows.path, 'members')
	assert.equal(list.content.title, '{learnerId}')
	assert.equal(list.content.pill.field, 'hasActivePlan')
	assert.deepEqual(Object.keys(list.content.pill.labels), ['true', 'false'])
	const layoutIds = page.config.layout.map((l) => l.widgetId)
	assert.deepEqual(layoutIds, [list.id])
})

test('the subgroup page still opens it from a header action', () => {
	const detail = pages.find((p) => p.id === 'GroupPlanSubgroupDetail')
	const action = detail.config.headerActions.find((a) => a.id === 'subgroup-learner-context')
	assert.equal(action.type, 'navigate')
	assert.equal(action.target, '/group-plans/subgroups/@objectId/learner-context')
	assert.ok(!detail.config.widgets.some((w) => w.id === 'gps-kpis'), 'the old tile is gone')
})

test('the custom view is gone', () => {
	const registry = readFileSync(resolve(root, 'src/registry.js'), 'utf8')
	assert.ok(!registry.includes('GroupPlanSubgroupLearnerContext'))
})
