// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// Learniq's AI features are governed in Hermiq, but the AVG Art. 30 block that
// declares the AI-assisted learning processing activity stays on the admin
// settings page. The page lists every activity from one computed list in an
// unconditional loop, and the register carries the same activity code.
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { test } from 'node:test'
import { fileURLToPath } from 'node:url'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')
const settings = readFileSync(
	resolve(root, 'src/views/LearniqSettings.vue'),
	'utf8',
)
const register = readFileSync(
	resolve(root, 'lib/Settings/learniq_register.json'),
	'utf8',
)

const CODE = 'scholiq-ai-features'

// @spec openspec/specs/ai-surface/spec.md#scenario-settings-still-shows-the-avg-art-30-ai-processing-block
test('the settings page still lists the AI-assisted learning processing block', () => {
	const list = settings.slice(settings.indexOf('processingActivities() {'))
	assert.ok(
		list.includes(`code: '${CODE}'`),
		'the AI processing activity is in the list the page renders',
	)
	const loop = settings.match(
		/<li\s+v-for="activity in processingActivities"\s+:key="activity.code">/,
	)
	assert.ok(loop, 'every activity in the list is rendered, with no filter')
	assert.match(
		list.slice(list.indexOf(`code: '${CODE}'`)),
		/name: t\('learniq', 'AI-assisted learning features'\)/,
	)
})

// @spec openspec/specs/ai-surface/spec.md#scenario-settings-still-shows-the-avg-art-30-ai-processing-block
test('the register still carries the AI processing activity the block shows', () => {
	assert.ok(register.includes(CODE))
})
