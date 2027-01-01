// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2027 Conduction B.V.
//
// The portfolio review is manifest config: a detail page that reads one record
// from learniq's review endpoint and lists the entries as a record list.
// Grading stays on the portfolio page. Run via `node --test tests/unit-js/`.
//
// @spec openspec/specs/eportfolio/spec.md#scenario-a-teacher-reviews-and-grades-a-submitted-course-bound-portfolio

import assert from 'node:assert/strict'
import { existsSync, readFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { test } from 'node:test'
import { fileURLToPath } from 'node:url'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')
const progress = JSON.parse(readFileSync(resolve(root, 'src/manifest.d/progress.json'), 'utf8'))
const pages = progress.pages
const page = pages.find((p) => p.id === 'PortfolioReviewView')

test('the review is a detail page over the endpoint, not a custom page', () => {
	assert.ok(page, 'PortfolioReviewView is declared')
	assert.equal(page.type, 'detail')
	assert.equal(page.component, undefined)
	assert.equal(page.route, '/eportfolio/portfolios/:id/review')
	assert.equal(page.config.entitySource, 'endpoint')
	assert.equal(page.config.sourceConfig.url, '/apps/learniq/api/portfolios/{id}/review')
})

test('it lists the entries with their evidence under each title', () => {
	const list = page.config.widgets.find((w) => w.type === 'record-list')
	assert.equal(list.content.objectRows.path, 'entries')
	assert.equal(list.content.title, '{title}')
	assert.equal(list.content.meta, '{detail}')
	assert.equal(list.content.pill.field, 'evidenceKind')
	assert.deepEqual(
		Object.keys(list.content.pill.labels),
		['file', 'submission', 'werkproces-assessment', 'external-training-record', 'credential', 'reflection'],
	)
	assert.deepEqual(page.config.layout.map((l) => l.widgetId), [list.id])
})

test('grading links to the portfolio page only while the portfolio can be graded', () => {
	const action = page.config.headerActions.find((a) => a.id === 'portfolio-grade')
	assert.equal(action.type, 'navigate')
	assert.equal(action.target, '/eportfolio/portfolios/@objectId')
	assert.deepEqual(action.visibleWhen, { field: 'canGrade', op: 'eq', value: true })
	const detail = pages.find((p) => p.id === 'PortfolioDetail')
	assert.equal(detail.route, '/eportfolio/portfolios/:id')
})

test('the custom view is gone', () => {
	const registry = readFileSync(resolve(root, 'src/registry.js'), 'utf8')
	assert.ok(!registry.includes('PortfolioReviewView'))
	assert.ok(!existsSync(resolve(root, 'src/views/PortfolioReviewView.vue')))
})
