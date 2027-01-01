// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2027 Conduction B.V.
//
// The course quality report is manifest config, not a routed custom page: the
// score trend is an index over course-quality-score, a row opens the free-text
// answers of its course and teacher over the app's endpoint, and Draft
// improvement action stays on both pages.
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).

import assert from 'node:assert/strict'
import { existsSync, readFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { test } from 'node:test'
import { fileURLToPath } from 'node:url'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')
const fragment = JSON.parse(
	readFileSync(resolve(root, 'src/manifest.d/progress.json'), 'utf8'),
)
const report = fragment.pages.find((p) => p.id === 'CourseQualityReport')
const freeText = fragment.pages.find((p) => p.id === 'CourseQualityFreeText')
const routes = readFileSync(resolve(root, 'appinfo/routes.php'), 'utf8')
const registry = readFileSync(resolve(root, 'src/registry.js'), 'utf8')

/**
 * Whether a page offers Draft improvement action.
 *
 * @param {object} page The manifest page.
 * @return {boolean}
 */
function drafts(page) {
	return page.config.headerActions.some(
		(a) =>
			a.label === 'Draft improvement action'
			&& a.handler === 'navigate'
			&& a.route === 'ImprovementActionCreate',
	)
}

// @spec openspec/changes/declarative-pages-g3-2-course-quality-report/specs/course-evaluation/spec.md#scenario-the-quality-report-is-a-declared-page
test('the score trend is an index over course-quality-score on the same route', () => {
	assert.equal(report.type, 'index')
	assert.equal(report.route, '/course-evaluation/quality-report')
	assert.equal(report.component, undefined)
	assert.equal(report.config.register, 'learniq')
	assert.equal(report.config.schema, 'course-quality-score')
	assert.equal(report.config.readOnly, true)
	const keys = report.config.columns.map((c) => c.key)
	for (const key of ['courseId', 'teacherId', 'academicYear', 'period', 'averageOverallScore', 'responseCount', 'invitationCount', 'responseRate']) {
		assert.ok(keys.includes(key), `column ${key}`)
	}
})

// @spec openspec/changes/declarative-pages-g3-2-course-quality-report/specs/course-evaluation/spec.md#scenario-the-quality-report-is-a-declared-page
test('a row opens the free-text answers of its course and teacher, from the endpoint', () => {
	assert.equal(report.config.rowRoute, 'CourseQualityFreeText')
	assert.equal(freeText.type, 'index')
	assert.equal(freeText.route, '/course-evaluation/quality-report/:id/free-text')
	assert.equal(freeText.config.entitySource, 'endpoint')
	assert.equal(freeText.config.sourceConfig.url, '/apps/learniq/api/course-evaluation/free-text')
	assert.equal(freeText.config.sourceConfig.rowsPath, 'results')
	assert.equal(freeText.config.sourceConfig.scoreId, '@route.id')
	assert.ok(freeText.config.columns.some((c) => c.key === 'text'))
	assert.match(routes, /courseEvaluationFreeText#index.*\/api\/course-evaluation\/free-text.*GET/)
})

// @spec openspec/changes/declarative-pages-g3-2-course-quality-report/specs/course-evaluation/spec.md#scenario-every-function-stays-reachable
test('Draft improvement action is on both pages and its create route exists', () => {
	assert.ok(drafts(report))
	assert.ok(drafts(freeText))
	assert.ok(fragment.pages.some((p) => p.id === 'ImprovementActionCreate'))
})

// @spec openspec/changes/declarative-pages-g3-2-course-quality-report/specs/course-evaluation/spec.md#scenario-every-function-stays-reachable
test('the menu entry still reaches the page, and the view and its registry entry are gone', () => {
	assert.ok(JSON.stringify(fragment).includes('"route":"CourseQualityReport"'))
	assert.equal(existsSync(resolve(root, 'src/views/CourseQualityReport.vue')), false)
	assert.equal(registry.includes('CourseQualityReport'), false)
})
