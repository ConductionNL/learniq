// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The concern report page as the counsellor sees it (board LqCareReport): the
// pills, the tabs, the facts, the side column, and nothing to follow or edit.
// The labels are the English keys of the page; the Dutch catalogue gives what
// the counsellor reads.
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).
// @spec openspec/specs/nextcloud-app/spec.md#scenario-a-concern-report-as-the-counsellor-sees-it

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { test } from 'node:test'
import { fileURLToPath } from 'node:url'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')
const read = (file) => JSON.parse(readFileSync(resolve(root, file), 'utf8'))
const page = read('src/manifest.d/confidential-counsel.json').pages.find(
	(candidate) => candidate.id === 'ConcernReportDetail',
)
const dutch = read('l10n/source/nl.json').translations
const nl = (label) => dutch[label]

// @spec openspec/specs/nextcloud-app/spec.md#scenario-a-concern-report-as-the-counsellor-sees-it
test('a received report that wants to talk shows the pills Ontvangen and Wil praten', () => {
	const { statusPill, typePill } = page.config
	assert.equal(nl(statusPill.labels.received), 'Ontvangen')
	assert.equal(typePill.field, 'wantsConversation')
	assert.deepEqual(typePill.values, ['true'])
	assert.equal(nl(typePill.labels.true), 'Wil praten')
})

// @spec openspec/specs/nextcloud-app/spec.md#scenario-a-concern-report-as-the-counsellor-sees-it
test('the tabs read Overzicht and Historie, the overview holds the three questions', () => {
	const widgets = Object.fromEntries(page.config.widgets.map((widget) => [widget.id, widget]))
	const tabs = widgets['board-tabs'].content.tabs
	assert.deepEqual(tabs.map((tab) => nl(tab.label)), ['Overzicht', 'Historie'])
	assert.deepEqual(tabs[0].widgetIds, ['cr-facts', 'cr-what'])
	const facts = widgets['cr-facts'].content.fields
	assert.deepEqual(
		[nl(facts[0].label), nl(facts[1].label), nl(widgets['cr-what'].title)],
		['Waar gaat het over', 'Wanneer gebeurde het', 'Wat is er gebeurd'],
	)
})

// @spec openspec/specs/nextcloud-app/spec.md#scenario-a-concern-report-as-the-counsellor-sees-it
test('the side column shows the contact with the reporter and the history, with no follow pill and no edit', () => {
	const side = page.config.sideColumn
	assert.deepEqual(side.map((card) => nl(card.title)), ['Contact met de melder', 'Historie'])
	assert.equal(page.config.follow, false)
	assert.equal(page.config.showWidgetActions, false)
})
