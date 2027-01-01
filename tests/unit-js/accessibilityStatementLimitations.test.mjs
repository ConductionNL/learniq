// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2027 Conduction B.V.
//
// The AccessibilityStatement page has no :id in its route: its one record comes
// from a singleton endpoint, so the detail page's objectId is null there. The
// known limitations must filter on the record's own id (`@object.id`), which
// resolves from the loaded statement, not on `@objectId`, which stays unresolved.

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { test } from 'node:test'

const manifest = JSON.parse(readFileSync(new URL('../../src/manifest.d/dashboard.json', import.meta.url), 'utf8'))
const pages = manifest.pages ?? manifest
const page = (Array.isArray(pages) ? pages : Object.values(pages).flat()).find((p) => p && p.id === 'AccessibilityStatement')

test('the statement page is a singleton detail page without an id in its route', () => {
	assert.equal(page.type, 'detail')
	assert.equal(page.route.includes(':id'), false)
	assert.equal(page.config.sourceConfig.singleton, true)
})

test('the known limitations filter on the loaded statement id', () => {
	const limitations = page.config.relatedCollections.find((c) => c.schema === 'accessibility-limitation')
	assert.deepEqual(limitations.filter, { accessibilityStatementId: '@object.id' })
})
