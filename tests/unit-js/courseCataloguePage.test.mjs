// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The course catalogue is a manifest index page over the catalogue endpoint,
// not a custom view. Pinned here: the endpoint and its one entries list, how
// search and filters reach it, and when Sign up, Request a place and Withdraw
// are offered and which route each posts to.
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).
//
// @spec openspec/specs/enrolment/spec.md#requirement-a-learner-signs-up-from-the-catalogue

import assert from 'node:assert/strict'
import { existsSync, readFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { test } from 'node:test'
import { fileURLToPath } from 'node:url'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')
const fragment = JSON.parse(
	readFileSync(resolve(root, 'src/manifest.d/my-learning.json'), 'utf8'),
)
const page = fragment.pages.find((p) => p.id === 'CourseCatalogue')

/**
 * The value at a dotted path of a card.
 *
 * @param {object} row The card.
 * @param {string} field The dotted field.
 * @return {unknown}
 */
function read(row, field) {
	return field.split('.').reduce((o, k) => (o === null || o === undefined ? o : o[k]), row)
}

/**
 * Whether a card passes a visibleWhen `{ all: [...] }` of eq, neq, in and lte parts.
 *
 * @param {object} cond The condition.
 * @param {object} row The card.
 * @return {boolean}
 */
function holds(cond, row) {
	return cond.all.every((part) => {
		const value = read(row, part.field)
		if (part.op === 'neq') {
			return value !== part.value
		}
		if (part.op === 'in') {
			return part.value.includes(value)
		}
		if (part.op === 'lte') {
			return Number(value) <= part.value
		}
		return value === part.value
	})
}

/**
 * The ids of the actions offered on a card.
 *
 * @param {object} card The catalogue card.
 * @return {string[]}
 */
function offered(card) {
	return page.config.actions.filter((a) => holds(a.visibleWhen, card)).map((a) => a.id)
}

const self = { source: 'self', progressPercent: 0 }

test('the catalogue is an index page over the endpoint, not a custom view', () => {
	assert.equal(page.type, 'index')
	assert.equal(page.route, '/catalogue')
	assert.equal(page.component, undefined)
	assert.equal(page.config.entitySource, 'endpoint')
	assert.equal(page.config.sourceConfig.url, '/apps/learniq/api/catalogue')
	assert.equal(page.config.sourceConfig.rowsPath, 'entries')
	assert.equal(existsSync(resolve(root, 'src/views/CourseCatalogue.vue')), false)
	assert.doesNotMatch(readFileSync(resolve(root, 'src/registry.js'), 'utf8'), /CourseCatalogue/)
})

test('search, provider and language go to the endpoint as query parameters', () => {
	const source = page.config.sourceConfig
	assert.equal(source.searchParam, 'search')
	assert.equal(source.searchFields.provider.param, 'provider')
	assert.equal(source.searchFields.language.param, 'language')
})

test('an open course offers Sign up, an on-request course Request a place', () => {
	assert.deepEqual(offered({ kind: 'course', selfEnrolment: 'open', enrolment: null }), ['signup-course'])
	assert.deepEqual(offered({ kind: 'course', selfEnrolment: 'on-request', enrolment: null }), ['request-course'])
	assert.deepEqual(
		offered({ kind: 'course', selfEnrolment: 'open', enrolment: { lifecycle: 'withdrawn', ...self } }),
		['signup-course'],
		'a withdrawn sign-up can be made again',
	)
})

test('a programme posts to the programme routes', () => {
	assert.deepEqual(offered({ kind: 'programme', selfEnrolment: 'open', enrolment: null }), ['signup-programme'])
	assert.deepEqual(offered({ kind: 'programme', selfEnrolment: 'on-request', enrolment: null }), ['request-programme'])
	const byId = Object.fromEntries(page.config.actions.map((a) => [a.id, a]))
	assert.equal(byId['signup-programme'].url, '/apps/learniq/api/catalogue/programmes/@objectId/sign-up')
	assert.equal(byId['withdraw-programme'].url, '/apps/learniq/api/catalogue/programmes/@objectId/withdraw')
	assert.equal(byId['withdraw-course'].url, '/apps/learniq/api/enrolments/@object.enrolmentId/withdraw')
})

test('Withdraw shows only on an own sign-up without progress, and never with Sign up', () => {
	const course = { kind: 'course', selfEnrolment: 'open' }
	assert.deepEqual(offered({ ...course, enrolment: { lifecycle: 'active', ...self } }), ['withdraw-course'])
	assert.deepEqual(offered({ ...course, enrolment: { lifecycle: 'pending', ...self } }), ['withdraw-course'])
	assert.deepEqual(offered({ ...course, enrolment: { lifecycle: 'active', source: 'hr', progressPercent: 0 } }), [])
	assert.deepEqual(offered({ ...course, enrolment: { lifecycle: 'active', source: 'self', progressPercent: 40 } }), [])
	assert.deepEqual(
		offered({ kind: 'programme', selfEnrolment: 'open', enrolment: { lifecycle: 'active', ...self } }),
		['withdraw-programme'],
	)
})
