// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The privacy governance dashboard shows a figure the overview endpoint reports as
// null as "unknown", never as 0: every stat tile reads the overview endpoint and
// declares emptyText "unknown". The null itself is PrivacyGovernanceControllerTest.
//
// @spec openspec/specs/avg-verwerkingsregister/spec.md#scenario-two-factor-adoption-is-unknown

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { test } from 'node:test'

const OVERVIEW_URL = '/apps/learniq/api/privacy-governance/overview'

const fragment = JSON.parse(
	readFileSync(
		new URL('../../src/manifest.d/dashboard.json', import.meta.url),
		'utf8',
	),
)
const page = (fragment.pages || []).find((p) => p.route === '/privacy-governance')
const stats = (page?.config?.widgets || []).filter((w) => w.type === 'stat')

test('the privacy governance page is a typed dashboard with stat tiles', () => {
	assert.equal(page?.type, 'dashboard')
	assert.ok(
		stats.length >= 4,
		'two-factor tile and the three partner approval tiles',
	)
})

test('every stat tile reads the overview endpoint and renders null as unknown', () => {
	for (const tile of stats) {
		assert.equal(tile.content.endpointSource.url, OVERVIEW_URL, tile.id)
		assert.equal(tile.content.emptyText, 'unknown', tile.id)
	}
})

test('the two-factor tile reads the enabled count and names the eligible count in its caption', () => {
	const tile = stats.find((w) => w.id === 'pg-two-factor')
	assert.equal(tile.content.valueField, 'twoFactor.enabledCount')
	assert.match(tile.content.caption, /\{twoFactor\.eligibleCount\}/)
})
