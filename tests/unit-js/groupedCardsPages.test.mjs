// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The learner's work groups and optional lessons, and the coordinator's
// optional-lesson roster, are nextcloud-vue grouped-cards widgets in the
// manifest (nextcloud-vue change grouped-cards-item-actions), not custom
// views. Pinned here: which endpoint each reads, when each card action shows,
// and what each action posts (a sign-up or placement names the lesson's
// session, else its timetable reference).
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).
//
// @spec openspec/specs/enrolment/spec.md#requirement-a-learner-joins-a-work-group-with-a-free-place
// @spec openspec/specs/enrolment/spec.md#requirement-a-learner-signs-up-for-an-optional-lesson-inside-the-window
// @spec openspec/specs/enrolment/spec.md#requirement-a-coordinator-places-learners-who-missed-the-window
// @spec openspec/specs/enrolment/spec.md#requirement-a-learner-withdraws-from-an-optional-lesson-and-sees-when-sign-up-opens

import assert from 'node:assert/strict'
import { existsSync, readFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { test } from 'node:test'
import { fileURLToPath } from 'node:url'

// The library's own local evaluator, so the conditions are read as the widget reads them. Its module
// pulls in @nextcloud/axios, which wants a browser storage at import time.
const memory = () => ({ getItem: () => null, setItem: () => {}, removeItem: () => {}, clear: () => {}, key: () => null, length: 0 })
globalThis.window = globalThis.window ?? { localStorage: memory(), sessionStorage: memory(), addEventListener: () => {} }
const { evaluateVisibleWhenLocal } = await import('@conduction/nextcloud-vue/src/utils/visibleWhen.js')

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')

/**
 * A page of a manifest fragment, and its one grouped-cards widget.
 *
 * @param {string} fragment File under src/manifest.d.
 * @param {string} id Page id.
 * @return {{page: object, content: object}}
 */
function page(fragment, id) {
	const pages = JSON.parse(readFileSync(resolve(root, 'src/manifest.d', fragment), 'utf8')).pages
	const found = pages.find((entry) => entry.id === id)
	assert.ok(found, `${id} is declared in ${fragment}`)
	assert.equal(found.component, undefined, `${id} mounts no custom view`)
	const widgets = found.config.widgets
	assert.equal(widgets.length, 1)
	assert.equal(widgets[0].type, 'grouped-cards')
	return { page: found, content: widgets[0].content }
}

/**
 * The labels of the actions that show for a card in its group.
 *
 * @param {Array<object>} actions The actions.
 * @param {object} item The card.
 * @param {object} group Its group.
 * @return {Array<string>}
 */
function shown(actions, item, group) {
	return actions
		.filter((action) => !action.visibleWhen || evaluateVisibleWhenLocal(action.visibleWhen, { item, group }))
		.map((action) => action.label)
}

test('the three custom views are gone from the registry and the tree', () => {
	const registry = readFileSync(resolve(root, 'src/registry.js'), 'utf8')
	for (const view of ['MyWorkGroups', 'MyElectives', 'ElectiveRosterView']) {
		assert.ok(!existsSync(resolve(root, `src/views/${view}.vue`)), `${view}.vue is removed`)
		assert.doesNotMatch(registry, new RegExp(`\\b${view}\\b`), `${view} is not registered`)
	}
})

test('MyWorkGroups offers Join, Move here or Leave as the set and the group allow', () => {
	const { content } = page('my-learning.json', 'MyWorkGroups')
	assert.equal(content.endpointSource.url, '/apps/learniq/api/my/work-groups')
	assert.equal(content.groupsPath, 'sets')
	assert.equal(content.itemsKey, 'groups')
	const actions = content.itemActions

	const fresh = { open: true, joined: false }
	assert.deepEqual(shown(actions, { mine: false, free: 2 }, fresh), ['Join'])
	assert.deepEqual(shown(actions, { mine: false, free: 0 }, fresh), [], 'a full group offers nothing')

	const inOne = { open: true, joined: true }
	assert.deepEqual(shown(actions, { mine: true, free: 1 }, inOne), ['Leave'])
	assert.deepEqual(shown(actions, { mine: false, free: 1 }, inOne), ['Move here'])

	assert.deepEqual(shown(actions, { mine: true, free: 1 }, { open: false, joined: true }), [], 'a closed set offers nothing')

	const join = actions.find((a) => a.label === 'Join')
	const move = actions.find((a) => a.label === 'Move here')
	const leave = actions.find((a) => a.label === 'Leave')
	assert.equal(join.url, '/apps/learniq/api/work-groups/@item.id/join')
	assert.equal(move.url, join.url, 'moving is joining another group of the set; learniq leaves the old one')
	assert.equal(leave.url, '/apps/learniq/api/work-groups/@item.id/leave')
	for (const action of [join, move, leave]) {
		assert.equal(action.type, 'api-call')
		assert.equal(action.method, 'POST')
	}
})

test('MyElectives signs up for the session, else the timetable reference, and withdraws the own sign-up', () => {
	const { content } = page('my-learning.json', 'MyElectives')
	assert.equal(content.endpointSource.url, '/apps/learniq/api/electives')
	assert.equal(content.groupsPath, 'offers')
	assert.equal(content.itemsKey, 'lessons')
	const actions = content.itemActions

	const open = { mySignUpId: null, windowOpen: true, freePlaces: 3 }
	assert.deepEqual(shown(actions, open, {}), ['Sign up'])
	assert.deepEqual(shown(actions, { ...open, freePlaces: 0 }, {}), [], 'a full lesson takes no sign-up')
	assert.deepEqual(shown(actions, { ...open, windowOpen: false }, {}), [], 'no sign-up outside the window')
	assert.deepEqual(shown(actions, { ...open, mySignUpId: 'su-1' }, {}), ['Withdraw'])
	assert.deepEqual(shown(actions, { ...open, mySignUpId: 'su-1', windowOpen: false }, {}), [], 'no withdrawal outside the window')

	const signUp = actions.find((a) => a.label === 'Sign up')
	assert.equal(signUp.url, '/apps/learniq/api/electives/@group.id/sign-up')
	assert.deepEqual(signUp.payload, { sessionId: '@item.sessionId', timetableSessionRef: '@item.timetableSessionRef' })
	assert.equal(actions.find((a) => a.label === 'Withdraw').url, '/apps/learniq/api/elective-sign-ups/@item.mySignUpId/withdraw')
})

test('MyElectives names the date sign-up opens, and says when it has closed', () => {
	const { content } = page('my-learning.json', 'MyElectives')
	const texts = (lesson) => content.itemMeta
		.filter((part) => typeof part === 'object' && part.text && evaluateVisibleWhenLocal(part.when, lesson))
		.map((part) => part.text)

	assert.deepEqual(texts({ windowOpen: false, opensLater: true }), ['Sign-up opens {opensAt|datetime}'])
	assert.deepEqual(texts({ windowOpen: false, opensLater: false }), ['Sign-up has closed'])
	assert.deepEqual(texts({ windowOpen: true, opensLater: false, mySignUpId: 'su-1' }), ['You are signed up'])
	assert.ok(content.actions.some((a) => a.type === 'open-page' && a.target === 'MyKeuzedelen'), 'the Keuzedelen link stays')
})

test('ElectiveRoster places a learner on the lesson\'s session, else its timetable reference', () => {
	const { page: roster, content } = page('learning.json', 'ElectiveRoster')
	assert.equal(roster.type, 'detail')
	assert.equal(roster.route, '/electives/offers/:id/roster')
	assert.equal(roster.config.schema, 'elective-offer')
	assert.equal(roster.config.id, '@route.id')
	assert.equal(content.endpointSource.url, '/apps/learniq/api/electives/@objectId/roster')
	assert.equal(content.groupsPath, 'lessons')
	assert.equal(content.itemsKey, 'signUps')
	assert.equal(content.itemTitle, '{learnerName}', 'learners show by name, not by account id')
	assert.equal(content.extraItemsKey, 'notSignedUpLearners')
	assert.equal(content.extraItemTitle, '{learnerName}')

	const [place] = content.extraItemActions
	assert.equal(place.url, '/apps/learniq/api/electives/@group.offerId/place')
	assert.deepEqual(place.payload, { learnerId: '@item.learnerId', sessionId: '@group.sessionId', timetableSessionRef: '@group.timetableSessionRef' })
	assert.deepEqual(shown([place], { learnerId: 't.smit' }, { freePlaces: 1 }), ['Place'])
	assert.deepEqual(shown([place], { learnerId: 't.smit' }, { freePlaces: 0 }), [], 'a full lesson takes no placement')
})
