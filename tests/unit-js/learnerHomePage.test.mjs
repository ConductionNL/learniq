// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The learner home on /learner is a declared dashboard page (learniq#4154),
// not a routed custom component. Its two cards are registered widgets, laid
// out side by side, and the old LearniqLearnerHome view is gone.
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).

import assert from 'node:assert/strict'
import { existsSync, readFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { test } from 'node:test'
import { fileURLToPath } from 'node:url'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')
const fragment = JSON.parse(readFileSync(resolve(root, 'src/manifest.d/my-learning.json'), 'utf8'))
const page = fragment.pages.find((p) => p.id === 'LearnerHome')
const registry = readFileSync(resolve(root, 'src/registry.js'), 'utf8')

test('LearnerHome is a dashboard page on /learner, not a custom page', () => {
	assert.equal(page.route, '/learner')
	assert.equal(page.type, 'dashboard')
	assert.equal(page.component, undefined)
	assert.equal(page.title, 'My learning')
})

test('the page mounts the mandatory training and programme progress cards side by side', () => {
	const { widgets, layout } = page.config
	assert.deepEqual(widgets.map((w) => [w.id, w.type]), [
		['my-mandatory-training', 'MyMandatoryTrainingWidget'],
		['my-programmes', 'MyProgrammeProgressWidget'],
	])
	const cell = (id) => layout.find((l) => l.widgetId === id)
	assert.deepEqual([cell('my-mandatory-training').gridX, cell('my-mandatory-training').gridWidth], [0, 6])
	assert.deepEqual([cell('my-programmes').gridX, cell('my-programmes').gridWidth], [6, 6])
})

test('each card type is a registered widget and the old view is gone', () => {
	for (const type of ['MyMandatoryTrainingWidget', 'MyProgrammeProgressWidget']) {
		assert.match(registry, new RegExp(`${type}: \\{\\s*kind: 'widget'`))
	}
	assert.ok(!existsSync(resolve(root, 'src/views/LearniqLearnerHome.vue')))
	assert.ok(!registry.includes('LearniqLearnerHome'))
})
