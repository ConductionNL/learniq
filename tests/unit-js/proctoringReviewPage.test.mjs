// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// proctoring-flag-review-page: staff reach the proctoring flag review page
// from the menu, and the page decides a flag by sending the decision alone.
// The menu is built with the library's own buildManifest() and the app's
// menu-layout.json, as src/main.js does, and every entry is checked with the
// library's own visibleIf evaluator (the pattern of absenceReportsMenu.test.mjs).
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).

import assert from 'node:assert/strict'
import { readdirSync, readFileSync } from 'node:fs'
import { test } from 'node:test'
import { buildManifest } from '../../node_modules/@conduction/nextcloud-vue/src/utils/buildManifest.js'
import { passesContextPredicates } from '../../node_modules/@conduction/nextcloud-vue/src/utils/visibleIfContext.js'
import { buildWorkspaceRuntime } from '../../src/utils/workspaceRuntime.js'

const dir = new URL('../../src/manifest.d/', import.meta.url)
const readJson = (url) => JSON.parse(readFileSync(url, 'utf8'))
const BASE = readJson(new URL('../../src/manifest.json', import.meta.url))
const LAYOUT = readJson(new URL('../../src/menu-layout.json', import.meta.url))
const REGISTER = readJson(new URL('../../lib/Settings/learniq_register.json', import.meta.url))
const FRAGMENTS = readdirSync(dir)
	.filter((n) => n.endsWith('.json'))
	.sort()
	.map((name) => readJson(new URL(name, dir)))

/**
 * The manifest as one role sees it.
 *
 * @param {string} primaryRole The resolved role.
 * @return {{manifest: object, runtime: object}}
 */
function manifestFor(primaryRole) {
	const base = structuredClone(BASE)
	const runtime = {
		user: { primaryRole },
		workspace: buildWorkspaceRuntime(undefined, 'vo', 'vo'),
	}
	base.runtime = runtime
	return {
		manifest: buildManifest(base, structuredClone(FRAGMENTS), structuredClone(LAYOUT)),
		runtime,
	}
}

/**
 * The visible menu entries that open the review page.
 *
 * @param {string} primaryRole The resolved role.
 * @return {Array<string>} Their ids.
 */
function reviewEntries(primaryRole) {
	const { manifest, runtime } = manifestFor(primaryRole)
	const found = []
	const walk = (nodes, parentVisible) => {
		for (const node of nodes || []) {
			const visible = parentVisible && (!node.visibleIf || passesContextPredicates(node.visibleIf, runtime))
			if (visible && node.route === 'ProctoringReviewQueue') {
				found.push(node.id)
			}
			walk(node.children, visible)
		}
	}
	walk(manifest.menu, true)
	return found
}

test('instructors and admins find the review page under Learning, compliance officers under Compliance', () => {
	assert.deepEqual(reviewEntries('instructor'), ['ProctoringReviewMenu'])
	// admin is in every role gate (dashboard spec), so it also gets the Compliance copy.
	assert.deepEqual(reviewEntries('admin'), ['ProctoringReviewComplianceMenu', 'ProctoringReviewMenu'])
	assert.deepEqual(reviewEntries('compliance-officer'), ['ProctoringReviewComplianceMenu'])
})

test('roles the register does not let read a proctoring session get no entry', () => {
	for (const role of ['learner', 'guardian', 'coordinator', 'administration-manager', 'hr', 'team-lead']) {
		assert.deepEqual(reviewEntries(role), [], role)
	}
})

test('the menu offers the page only to groups ProctoringSession grants read and update', () => {
	const rules = REGISTER.components.schemas.ProctoringSession.authorization
	const groups = (action) => new Set(rules[action].filter((rule) => typeof rule === 'string'))
	for (const group of ['instructors', 'compliance-officers']) {
		assert.ok(groups('read').has(group), `read: ${group}`)
		assert.ok(groups('update').has(group), `update: ${group}`)
	}
})

test('the page is routable and the sessions list links to it', () => {
	const { manifest } = manifestFor('instructor')
	const page = manifest.pages.find((p) => p.id === 'ProctoringReviewQueue')
	assert.equal(page.route, '/assessments/proctoring/review')
	assert.equal(page.type, 'index', 'the review queue is a declared index page, not a custom view')
	assert.equal(page.component, undefined)
	const sessions = manifest.pages.find((p) => p.id === 'ProctoringSessions')
	const link = (sessions.config.headerActions || []).find((a) => a.route === 'ProctoringReviewQueue')
	assert.ok(link, 'ProctoringSessions has no header link to the review page')
	assert.equal(link.handler, 'navigate')
})

test('the page lists the pending flags from the review endpoint', () => {
	const { manifest } = manifestFor('instructor')
	const { config } = manifest.pages.find((p) => p.id === 'ProctoringReviewQueue')
	assert.equal(config.entitySource, 'endpoint')
	assert.equal(config.sourceConfig.url, '/apps/learniq/api/proctoring/review-queue')
	assert.equal(config.sourceConfig.rowsPath, 'results')
	assert.deepEqual(
		config.columns.map((c) => c.key),
		['assessmentTitle', 'learnerName', 'kind', 'occurredAt', 'minutesIn', 'provider'],
	)
	const kind = config.columns.find((c) => c.key === 'kind')
	assert.equal(kind.enumLabels['tab-hidden'], 'Switched tab or minimised the window')
})

test('a decision sends the decision alone to the flag\'s own route; the server stamps who and when', () => {
	const { manifest } = manifestFor('instructor')
	const { config } = manifest.pages.find((p) => p.id === 'ProctoringReviewQueue')
	const byId = Object.fromEntries(config.actions.map((a) => [a.id, a]))
	for (const [id, decision] of [['allow-flag', 'allowed'], ['annul-flag', 'annulled']]) {
		const action = byId[id]
		assert.ok(action, id)
		assert.equal(action.type, 'api-call')
		assert.equal(action.method, 'POST')
		assert.equal(action.url, '/apps/learniq/api/proctoring/sessions/@object.sessionId/flags/@object.flagId/decision')
		assert.deepEqual(action.payload, { decision }, `${id} sends more than the decision`)
	}
	assert.equal(byId['annul-flag'].confirm, true, 'annulling asks first')
})

test('the decision route exists and is answered by the review controller', () => {
	const routes = readFileSync(new URL('../../appinfo/routes.php', import.meta.url), 'utf8')
	assert.match(routes, /'proctoringReview#index', 'url' => '\/api\/proctoring\/review-queue', 'verb' => 'GET'/)
	assert.match(routes, /'proctoringReview#decide', 'url' => '\/api\/proctoring\/sessions\/\{sessionId\}\/flags\/\{flagId\}\/decision', 'verb' => 'POST'/)
})
