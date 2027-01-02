// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// competency, "The report is a menu entry, not a card": the Curriculum coverage
// matrix is reached from a menu entry that routes to the CurriculumCoverageMatrix
// page, and no card of the Reports page opens it (ADR-112: a report is a card or
// an entry, never both). Read from the manifest files themselves, so the test
// needs no installed dependencies.
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).

import assert from 'node:assert/strict'
import { readdirSync, readFileSync } from 'node:fs'
import { test } from 'node:test'

const ROUTE = 'CurriculumCoverageMatrix'
const dir = new URL('../../src/manifest.d/', import.meta.url)
const readJson = (url) => JSON.parse(readFileSync(url, 'utf8'))
const DOCUMENTS = [
	readJson(new URL('../../src/manifest.json', import.meta.url)),
	...readdirSync(dir)
		.filter((name) => name.endsWith('.json'))
		.sort()
		.map((name) => readJson(new URL(name, dir))),
]

/**
 * Every object in a document that routes to the page, with whether it sits inside a `cards` array.
 *
 * @param {*} node The JSON node.
 * @param {boolean} inCards Whether an ancestor is a `cards` array.
 * @param {Array<{node: object, inCards: boolean}>} found The collector.
 * @return {Array<{node: object, inCards: boolean}>} The collector.
 */
function routesTo(node, inCards = false, found = []) {
	if (Array.isArray(node)) {
		node.forEach((child) => routesTo(child, inCards, found))
	} else if (node && typeof node === 'object') {
		if (node.route === ROUTE) {
			found.push({ node, inCards })
		}
		for (const [key, child] of Object.entries(node)) {
			routesTo(child, inCards || key === 'cards', found)
		}
	}
	return found
}

const references = DOCUMENTS.flatMap((doc) => routesTo(doc))

test('the Curriculum coverage report has a menu entry that routes to its page', () => {
	const entries = references.filter(
		({ node, inCards }) => !inCards && node.label === 'Curriculum coverage',
	)
	assert.equal(entries.length, 1, 'one menu entry')
	assert.equal(entries[0].node.id, 'CurriculumCoverageMenu')

	const pages = DOCUMENTS.flatMap((doc) => doc.pages || [])
	const page = pages.find((candidate) => candidate.id === ROUTE)
	assert.ok(page, 'the entry routes to a declared page')
	assert.equal(page.type, 'dashboard')
})

test('no card of the Reports page opens the Curriculum coverage report', () => {
	const cards = references.filter(({ inCards }) => inCards)
	assert.deepEqual(
		cards.map(({ node }) => node.id),
		[],
	)
})
