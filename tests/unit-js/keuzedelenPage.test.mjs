// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The student's keuzedelen page is a manifest index page over the keuzedelen
// endpoint, not a custom view. Pinned here: the endpoint it reads, the line of
// choice it shows above the offers, and when Choose is offered and what it posts.
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).
//
// @spec openspec/specs/enrolment/spec.md#requirement-an-mbo-student-chooses-a-keuzedeel-inside-its-window

import assert from 'node:assert/strict'
import { existsSync, readFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { test } from 'node:test'
import { fileURLToPath } from 'node:url'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')
const fragment = JSON.parse(
	readFileSync(resolve(root, 'src/manifest.d/my-learning.json'), 'utf8'),
)
const page = fragment.pages.find((p) => p.id === 'MyKeuzedelen')

/**
 * Whether a row passes a visibleWhen of `{ all: [...] }` with eq/neq/empty parts, as the index page reads it.
 *
 * @param {object} cond The condition.
 * @param {object} row The row.
 * @return {boolean}
 */
function holds(cond, row) {
	return cond.all.every((part) => {
		const value = row[part.field]
		if (part.op === 'empty') {
			return value === undefined || value === null || value === ''
		}
		if (part.op === 'neq') {
			return value !== part.value
		}
		return value === part.value
	})
}

test('the keuzedelen page is an index page over the endpoint, not a custom view', () => {
	assert.equal(page.type, 'index')
	assert.equal(page.route, '/my-keuzedelen')
	assert.equal(page.component, undefined)
	assert.equal(page.config.entitySource, 'endpoint')
	assert.equal(page.config.sourceConfig.url, '/apps/learniq/api/keuzedelen')
	assert.equal(page.config.sourceConfig.rowsPath, 'offers')
	assert.equal(
		page.config.sourceConfig.notePath,
		'line',
		'the line of choice shows above the offers',
	)
	assert.equal(page.config.readOnly, true)
	assert.equal(existsSync(resolve(root, 'src/views/MyKeuzedelen.vue')), false)
	assert.doesNotMatch(
		readFileSync(resolve(root, 'src/registry.js'), 'utf8'),
		/MyKeuzedelen/,
	)
})

test('Choose posts to the choose endpoint and shows only on an open, unchosen offer', () => {
	const choose = page.config.actions.find((a) => a.id === 'choose-keuzedeel')
	assert.equal(choose.type, 'api-call')
	assert.equal(choose.method, 'POST')
	assert.equal(choose.url, '/apps/learniq/api/keuzedelen/@objectId/choose')
	assert.equal(
		holds(choose.visibleWhen, { id: 'a', chosen: false, refusal: null }),
		true,
	)
	assert.equal(
		holds(choose.visibleWhen, { id: 'b', chosen: true, refusal: null }),
		false,
	)
	assert.equal(
		holds(choose.visibleWhen, {
			id: 'c',
			chosen: false,
			refusal: 'The window closed.',
		}),
		false,
	)
})
