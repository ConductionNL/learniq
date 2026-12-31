// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The docs site follows the product-pages layout: the four canonical folders,
// the user-guide folder, the installation page, the API route with its navbar
// link and the scaffolded Dutch directory. Pinned against the files in docs/.
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).
//
// @spec openspec/specs/docs-product-pages/spec.md

import assert from 'node:assert/strict'
import { existsSync, readdirSync, readFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { test } from 'node:test'
import { fileURLToPath } from 'node:url'

const DOCS = resolve(dirname(fileURLToPath(import.meta.url)), '../../docs')
const read = (relative) => readFileSync(resolve(DOCS, relative), 'utf8')
const markdownIn = (relative) => readdirSync(resolve(DOCS, relative)).filter((name) => name.endsWith('.md'))

// @spec openspec/specs/docs-product-pages/spec.md#scenario-features-folder-present
test('the Features folder holds at least one Markdown file', () => {
	assert.ok(markdownIn('Features').length >= 1)
})

// @spec openspec/specs/docs-product-pages/spec.md#scenario-technical-folder-present
test('the Technical folder holds the architecture, admin, api, decisions and specs pages', () => {
	const files = markdownIn('Technical')
	for (const name of ['architecture.md', 'admin-guide.md', 'api.md', 'design-decisions.md', 'specs.md']) {
		assert.ok(files.includes(name), `${name} is missing from docs/Technical`)
	}
})

// @spec openspec/specs/docs-product-pages/spec.md#scenario-usecases-stub-present
// @spec openspec/specs/docs-product-pages/spec.md#scenario-integrations-stub-present
test('the UseCases and Integrations folders open with a draft index page', () => {
	for (const folder of ['UseCases', 'Integrations']) {
		const index = read(`${folder}/index.md`)
		const frontmatter = index.match(/^---\n([\s\S]*?)\n---/)
		assert.ok(frontmatter, `${folder}/index.md has no frontmatter`)
		assert.match(frontmatter[1], /^draft: true$/m)
	}
})

// @spec openspec/specs/docs-product-pages/spec.md#scenario-user-guide-folder-present
test('the tutorial content lives in user-guide, and tutorials does not exist', () => {
	assert.ok(existsSync(resolve(DOCS, 'user-guide')))
	assert.equal(existsSync(resolve(DOCS, 'tutorials')), false)
})

// @spec openspec/specs/docs-product-pages/spec.md#scenario-installation-page-renders
test('the installation page has prerequisites, the app store steps and the initial configuration', () => {
	const headings = read('installation.md').split('\n').filter((line) => line.startsWith('## '))
	for (const heading of ['## Prerequisites', '## Install from the App Store', '## Initial configuration']) {
		assert.ok(headings.includes(heading), `${heading} is missing from installation.md`)
	}
})

// @spec openspec/specs/docs-product-pages/spec.md#scenario-api-route-accessible
// @spec openspec/specs/docs-product-pages/spec.md#scenario-navbar-api-link-present
test('the API documentation is mounted at /api from the OpenAPI file, and the navbar links to it', () => {
	const config = read('docusaurus.config.js')
	assert.match(config, /redocusaurus/)
	assert.match(config, /spec: 'static\/oas\/scholiq\.json'/)
	assert.match(config, /route: '\/api'/)
	assert.match(config, /href: '\/api',\s*label: 'API Documentation'/)
	assert.ok(existsSync(resolve(DOCS, 'static/oas/scholiq.json')))
})

// @spec openspec/specs/docs-product-pages/spec.md#scenario-i18nnl-directory-exists
test('the Dutch docs directory is scaffolded', () => {
	assert.ok(existsSync(resolve(DOCS, 'i18n/nl/docusaurus-plugin-content-docs/current')))
})
