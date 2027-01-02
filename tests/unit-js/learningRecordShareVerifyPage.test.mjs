// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The learning record share verify page on /learning-record-shares/:id/verify
// is a declared public detail page over the verify endpoint (learniq#4633),
// not a routed custom component.
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).
//
// @spec openspec/changes/declarative-pages-mixed-learning-record-share-verify-view/specs/navigation/spec.md#requirement-the-learning-record-share-verify-page-is-a-declared-public-detail-page

import assert from 'node:assert/strict'
import { existsSync, readFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { test } from 'node:test'
import { fileURLToPath } from 'node:url'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')
const fragment = JSON.parse(
	readFileSync(resolve(root, 'src/manifest.d/my-learning.json'), 'utf8'),
)
const page = fragment.pages.find((p) => p.id === 'LearningRecordShareVerifyView')
const registry = readFileSync(resolve(root, 'src/registry.js'), 'utf8')

test('the verify page is a public detail page over the endpoint, not a custom page', () => {
	assert.equal(page.route, '/learning-record-shares/:id/verify')
	assert.equal(page.type, 'detail')
	assert.equal(page.component, undefined)
	assert.equal(page.config.mode, 'public')
	assert.equal(page.config.entitySource, 'endpoint')
	assert.equal(
		page.config.sourceConfig.url,
		'/apps/learniq/api/learning-record-shares/{id}/verify',
	)
})

test('the issuer, the generation time and the full record are on the grid', () => {
	const { widgets, layout } = page.config
	const fields = widgets
		.filter((w) => w.type === 'stat')
		.map((w) => w.content.objectField)
	assert.deepEqual(fields, ['bundle.issuerDid', 'bundle.generatedAt'])
	assert.ok(widgets.some((w) => w.type === 'data'))
	for (const widget of widgets) {
		assert.ok(
			layout.some((cell) => cell.widgetId === widget.id),
			`${widget.id} has a place on the grid`,
		)
	}
})

test('every denial reason the endpoint answers has its message, and there is a default', () => {
	const { reasonPath, messages, default: fallback } = page.config.notFoundReasons
	assert.equal(reasonPath, 'reason')
	assert.deepEqual(Object.keys(messages).sort(), [
		'expired',
		'revoked',
		'unknown',
		'unreadable',
	])
	assert.ok(fallback)
	const controller = readFileSync(
		resolve(root, 'lib/Controller/LearningRecordShareVerifyController.php'),
		'utf8',
	)
	assert.match(controller, /new JSONResponse\(\['reason' => /)
})

test('the old view and its registry entry are gone', () => {
	assert.equal(
		existsSync(resolve(root, 'src/views/LearningRecordShareVerifyView.vue')),
		false,
	)
	assert.doesNotMatch(registry, /LearningRecordShareVerifyView/)
})
