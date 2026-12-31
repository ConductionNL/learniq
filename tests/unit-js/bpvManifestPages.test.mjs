// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The BPV (work placement) screens come from the manifest, not from code.
// Five record types get index and detail pages from src/manifest.d/
// work-placement.json, the one custom page is the signing page that mounts
// the signature capture, and the app routes no CRUD controller for them.
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { test } from 'node:test'
import { fileURLToPath } from 'node:url'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')
const fragment = JSON.parse(
	readFileSync(resolve(root, 'src/manifest.d/work-placement.json'), 'utf8'),
)
const routes = readFileSync(resolve(root, 'appinfo/routes.php'), 'utf8')
const signatureView = readFileSync(
	resolve(root, 'src/views/SignatureView.vue'),
	'utf8',
)

const SCHEMAS = [
	'bpv-placement',
	'praktijkopleider',
	'praktijkovereenkomst',
	'werkproces-assessment',
	'bpv-visit-report',
]

// @spec openspec/specs/bpv/spec.md#scenario-pages-are-manifest-declared-with-one-signing-exception
test('the BPV record types render from manifest index and detail pages', () => {
	for (const schema of SCHEMAS) {
		const pages = fragment.pages.filter((p) => p.config?.schema === schema)
		const types = pages.map((p) => p.type).sort()
		assert.deepEqual(
			types,
			['detail', 'index'],
			`${schema} has an index and a detail page`,
		)
	}
})

// @spec openspec/specs/bpv/spec.md#scenario-pages-are-manifest-declared-with-one-signing-exception
test('the only custom BPV page is the signing page that mounts the signature capture', () => {
	const custom = fragment.pages.filter((p) => p.type === 'custom')
	assert.deepEqual(
		custom.map((p) => p.id),
		['SignPokModal'],
	)
	assert.equal(custom[0].component, 'SignatureView')
	assert.equal(custom[0].config.subject, 'praktijkovereenkomst')
	assert.match(signatureView, /<CnSignatureCapture/)
})

// @spec openspec/specs/bpv/spec.md#scenario-pages-are-manifest-declared-with-one-signing-exception
test('the app routes no CRUD controller for the BPV record types', () => {
	const names = [
		'bpvPlacement#',
		'praktijkopleider#',
		'praktijkovereenkomst#',
		'werkprocesAssessment#',
		'bpvVisitReport#',
	]
	for (const name of names) {
		assert.ok(!routes.includes(`'name' => '${name}`), `no ${name} route`)
	}
})
