// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The admin page is one CnAdminSettingsShell with tabs (hydra ADR-004
// Settings): General first with the version card and the app settings, the
// tab in the address fragment, only the open tab mounted, the underline strip.
// Old `?tab=<id>` and `#section-<id>` links are turned into `#<id>` once.
//
// @spec openspec/specs/navigation/spec.md#requirement-the-admin-page-is-one-tabbed-page

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { test } from 'node:test'
import { legacyTab, moveLegacyTabToFragment } from '../../src/views/settings/adminTabAddress.js'
import { loadSfc } from './support/loadSfc.mjs'

const IDS = ['general', 'menu', 'data-exchange', 'lti', 'action-rights']

const source = readFileSync(new URL('../../src/views/settings/AdminRoot.vue', import.meta.url), 'utf8')
const AdminRoot = await loadSfc('src/views/settings/AdminRoot.vue', {
	'@nextcloud/router': { generateUrl: (path) => `/nc${path}` },
	'@nextcloud/initial-state': { loadState: (app, key, fallback) => fallback },
	'../../store/store.js': { initializeStores: async () => {} },
})

/**
 * A `this` for the component's computed properties.
 *
 * @param {object} [data] Data to put on it.
 * @return {object} The instance.
 */
function vm(data = {}) {
	const self = { t: (app, text) => text, activeTab: 'general', ...data }
	self.tabs = AdminRoot.computed.tabs.call(self)
	return self
}

/**
 * A window whose address is `path + search + hash`, recording replaceState.
 *
 * @param {string} search The query string.
 * @param {string} hash The fragment.
 * @return {object} The window.
 */
function windowAt(search, hash) {
	const calls = []
	return {
		calls,
		location: { pathname: '/index.php/settings/admin/learniq', search, hash },
		history: { state: { keep: 1 }, replaceState: (...args) => calls.push(args) },
	}
}

// @spec openspec/specs/navigation/spec.md#scenario-the-page-opens-on-general
test('the strip opens on General and ends on Action rights, as LqSettings and LqAdminPermissions draw', () => {
	const ids = vm().tabs.map((tab) => tab.id)
	assert.equal(ids[0], 'general')
	assert.equal(ids[1], 'menu')
	assert.equal(ids.at(-1), 'action-rights')
	assert.deepEqual(ids, [
		'general', 'menu', 'example-data', 'data-exchange', 'timetable-exchange', 'lti',
		'open-material', 'store', 'school-calendar', 'exam-board', 'ai-translations', 'action-rights',
	])
	assert.equal(new Set(ids).size, ids.length, 'tab ids are unique')
})

test('every tab after General has its panel slot, and General holds the app settings', () => {
	for (const tab of vm().tabs.slice(1)) {
		assert.match(source, new RegExp(`<template #tab-${tab.id}>`), tab.id)
	}
	const defaultSlot = source.slice(source.indexOf('@tabChange'), source.indexOf('<template #tab-'))
	assert.match(defaultSlot, /<LearniqSettings v-if="storesReady" \/>/)
	assert.match(defaultSlot, /<CertificateSettingsSection \/>/)
	assert.doesNotMatch(defaultSlot, /<MenuStructureSection|<ActionAuthMatrix/)
})

test('the shell keeps the tab in the fragment, mounts only the open tab and draws the underline strip', () => {
	assert.match(source, /tabsVariant="underline"/)
	assert.match(source, /\btabInFragment\b/)
	assert.match(source, /\blazyTabs\b/)
	assert.match(source, /look="board"/)
})

test('the admin template links the nextcloud-vue stylesheet, or the strip draws as unstyled buttons', () => {
	// The bundle no longer injects the library CSS (webpack LibraryStylesheetCopy
	// writes css/nextcloud-vue.css); every template that mounts Cn components
	// links it. Without it the underline strip rendered as Nextcloud's filled
	// pill buttons (reference-stack pixel pass, 29 Nov 2026).
	const template = readFileSync(new URL('../../templates/settings/admin.php', import.meta.url), 'utf8')
	assert.match(template, /Util::addStyle\(\$appId, 'nextcloud-vue'\)/)
})

test('the path under the title names the open tab, and General when none is open', () => {
	const open = vm({ activeTab: 'lti' })
	assert.deepEqual(AdminRoot.computed.breadcrumbs.call(open).map((crumb) => crumb.label), [
		'Administration settings', 'Learniq', 'LTI tools',
	])
	const unknown = vm({ activeTab: 'nope' })
	assert.equal(AdminRoot.computed.breadcrumbs.call(unknown).at(-1).label, 'General')
	assert.equal(AdminRoot.computed.breadcrumbs.call(open)[0].href, '/nc/settings/admin')
})

// @spec openspec/specs/navigation/spec.md#scenario-an-old-link-still-opens-its-tab
test('an old ?tab= or #section- link names its tab; a fragment tab or an unknown id leaves the address', () => {
	assert.equal(legacyTab('?tab=lti', '#section-lti', IDS), 'lti')
	assert.equal(legacyTab('tab=data-exchange', '', IDS), 'data-exchange')
	assert.equal(legacyTab('', '#section-menu', IDS), 'menu')
	assert.equal(legacyTab('?tab=lti', '#menu', IDS), '')
	assert.equal(legacyTab('?tab=nope', '#section-nope', IDS), '')
	assert.equal(legacyTab('', '', IDS), '')
	assert.equal(legacyTab(undefined, undefined, IDS), '')
})

test('the old address is rewritten to #<id> in place, keeping other parameters', () => {
	const win = windowAt('?tab=lti&x=1', '#section-lti')
	assert.equal(moveLegacyTabToFragment(win, IDS), 'lti')
	assert.deepEqual(win.calls, [[{ keep: 1 }, '', '/index.php/settings/admin/learniq?x=1#lti']])

	const plain = windowAt('?tab=menu', '')
	moveLegacyTabToFragment(plain, IDS)
	assert.equal(plain.calls[0][2], '/index.php/settings/admin/learniq#menu')

	const current = windowAt('', '#lti')
	assert.equal(moveLegacyTabToFragment(current, IDS), '')
	assert.deepEqual(current.calls, [])
	assert.equal(moveLegacyTabToFragment(null, IDS), '')
	assert.equal(moveLegacyTabToFragment({ location: {} }, IDS), '')
})

test('created() opens the tab an old link names before the stores load', async () => {
	const win = windowAt('?tab=action-rights', '')
	const previous = globalThis.window
	globalThis.window = win
	try {
		const self = vm()
		await AdminRoot.created.call(self)
		assert.equal(self.activeTab, 'action-rights')
		assert.equal(self.storesReady, true)
		assert.equal(win.calls[0][2], '/index.php/settings/admin/learniq#action-rights')
	} finally {
		globalThis.window = previous
	}
})
