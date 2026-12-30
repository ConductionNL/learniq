// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// Where an administrator reaches the data exchange: a tab in Admin Settings
// that links to the jobs and the parent reviews, and "Exchanges" in the
// settings foldout of the app menu, which opens the jobs page.
//
// @spec openspec/specs/data-exchange/spec.md#requirement-data-exchange-management-is-reached-from-geavanceerd-for-administrators

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { test } from 'node:test'

const read = (path) => readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8')
const json = (path) => JSON.parse(read(path))

test('admin settings has a Data exchange tab whose section links to the jobs and the parent reviews', () => {
	const root = read('src/views/settings/AdminRoot.vue')
	assert.match(root, /\{ id: 'data-exchange', label: this\.t\('learniq', 'Data exchange'\) \}/)
	assert.match(root, /<template #tab-data-exchange>\s*<DataExchangeSettingsSection \/>/)

	const section = read('src/views/settings/DataExchangeSettingsSection.vue')
	assert.match(section, /open\('\/data-exchange\/jobs'\)/)
	assert.match(section, /open\('\/data-exchange\/parent-reviews'\)/)
	assert.equal(json('l10n/source/nl.json').translations['Data exchange'], 'Gegevensuitwisseling')
})

test('the settings foldout lists Exchanges for administrators only, and it opens the jobs page', () => {
	assert.ok(json('src/menu-layout.json').settingsSection.includes('DataExchange'))

	const manifest = json('src/manifest.d/data-exchange.json')
	const entry = manifest.menu.find((item) => item.id === 'DataExchange')
	assert.equal(entry.label, 'Exchanges')
	assert.equal(entry.route, 'ExchangeJobs')
	assert.deepEqual(entry.visibleIf, { 'user.primaryRole': { in: ['admin'] } })

	const page = manifest.pages.find((item) => item.id === 'ExchangeJobs')
	assert.equal(page.route, '/data-exchange/jobs')
	assert.equal(json('l10n/source/nl.json').translations.Exchanges, 'Uitwisselingen')
})
