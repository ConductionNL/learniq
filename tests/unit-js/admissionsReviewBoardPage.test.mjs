// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The admissions review board is a manifest index over the app's own endpoint,
// not a routed custom page: the page declares the endpoint, the row opens the
// application, and the route the endpoint reads is registered.
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).

import assert from 'node:assert/strict'
import { existsSync, readFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { test } from 'node:test'
import { fileURLToPath } from 'node:url'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')
const fragment = JSON.parse(
	readFileSync(resolve(root, 'src/manifest.d/admissions.json'), 'utf8'),
)
const page = fragment.pages.find((p) => p.id === 'AdmissionsReviewBoard')
const routes = readFileSync(resolve(root, 'appinfo/routes.php'), 'utf8')
const registry = readFileSync(resolve(root, 'src/registry.js'), 'utf8')

// @spec openspec/changes/declarative-pages-g1-1-admissions-review-board/specs/enrolment/spec.md#scenario-the-review-board-is-a-manifest-index-over-an-endpoint
test('the review board is an index page over the joined-rows endpoint', () => {
	assert.equal(page.type, 'index')
	assert.equal(page.route, '/admissions/review-board')
	assert.equal(page.component, undefined)
	assert.equal(page.config.entitySource, 'endpoint')
	assert.equal(
		page.config.sourceConfig.url,
		'/apps/learniq/api/admissions/review-board',
	)
	assert.equal(page.config.sourceConfig.rowsPath, 'results')
})

// @spec openspec/changes/declarative-pages-g1-1-admissions-review-board/specs/enrolment/spec.md#scenario-the-review-board-is-a-manifest-index-over-an-endpoint
test('a row opens the application, where the decision is recorded', () => {
	assert.equal(page.config.rowRoute, 'ApplicationDetail')
	assert.ok(
		fragment.pages.some(
			(p) =>
				p.id === 'ApplicationDetail'
				&& p.route === '/admissions/applications/:id',
		),
	)
	assert.ok(
		page.config.actions.some(
			(a) =>
				a.label === 'Record decision'
				&& a.handler === 'navigate'
				&& a.route === 'ApplicationDetail',
		),
	)
})

// @spec openspec/changes/declarative-pages-g1-1-admissions-review-board/specs/enrolment/spec.md#scenario-the-review-board-is-a-manifest-index-over-an-endpoint
test('the view and its registry entry are gone and the endpoint route exists', () => {
	assert.equal(
		existsSync(resolve(root, 'src/views/AdmissionsReviewBoard.vue')),
		false,
	)
	assert.equal(registry.includes('AdmissionsReviewBoard'), false)
	assert.match(
		routes,
		/admissionsReviewBoard#rows.*\/api\/admissions\/review-board.*GET/,
	)
})

// @spec openspec/changes/declarative-pages-g1-1-admissions-review-board/specs/enrolment/spec.md#scenario-the-review-board-is-a-manifest-index-over-an-endpoint
test('the menu entry that reaches the page keeps its role gate', () => {
	const menu = JSON.stringify(fragment)
	assert.ok(menu.includes('"route":"AdmissionsReviewBoard"'))
	assert.ok(menu.includes('"coordinator"'))
})

// @spec openspec/changes/declarative-pages-g1-1-admissions-review-board/specs/enrolment/spec.md#scenario-the-review-board-is-a-manifest-index-over-an-endpoint
test('the page is read-only and words the round kinds as the old view did', () => {
	assert.equal(page.config.readOnly, true)
	const column = page.config.columns.find((c) => c.key === 'roundKind')
	assert.equal(column.enumLabels['mbo-toelatingsrecht'], 'MBO toelatingsrecht')
	assert.equal(
		column.enumLabels['vo-schooladvies-doorstroomtoets'],
		'VO schooladvies/doorstroomtoets',
	)
	assert.equal(column.enumLabels.generic, 'Generic')
	assert.equal(column.enumLabels.unknown, 'Unknown round')
})
