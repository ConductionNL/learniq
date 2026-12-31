// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// What the public surface (appinfo/info.xml) claims matches what appinfo/routes.php
// ships: cmi5/xAPI, QTI import and Open Badges verification are listed as working
// and routed; the Dutch data-exchange protocols are listed under later phases with
// the admission that no adapter is wired.
//
// @spec openspec/specs/beta-alignment/spec.md

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { test } from 'node:test'

const read = (path) => readFileSync(new URL(path, import.meta.url), 'utf8')
const routes = read('../../appinfo/routes.php')
const info = read('../../appinfo/info.xml')
const english = info.slice(
	info.indexOf('<description lang="en">'),
	info.indexOf('<description lang="nl">'),
)
const [shipped, afterLater] = english.split('**Later phases**')
const later = afterLater.split('\n\n')[1]

// @spec openspec/specs/beta-alignment/spec.md#scenario-cmi5xapi-lrs-ingest-and-cmi5-launch-are-claimed-as-shipped
test('cmi5 and xAPI ingest are routed and claimed as working', () => {
	for (const url of [
		'/api/lrs/statements',
		'/api/cmi5/admin/generate-key',
		'/api/cmi5/fetch/{code}',
	]) {
		assert.ok(routes.includes(`'url' => '${url}'`), url)
	}
	assert.match(shipped, /Launch cmi5 lessons and keep every xAPI result/)
	assert.doesNotMatch(later, /cmi5|xAPI/)
})

// @spec openspec/specs/beta-alignment/spec.md#scenario-qti-import-and-open-badges-30-verification-are-claimed-as-shipped
test('QTI import and Open Badges verification are routed and listed as shipped, not as a later phase', () => {
	assert.ok(routes.includes("'url' => '/api/assessment/qti-import'"))
	assert.ok(routes.includes("'url' => '/api/credentials/{id}/verify'"))
	assert.match(shipped, /QTI 2\.x \/ 3\.0 and Common Cartridge item-bank import/)
	assert.match(
		shipped,
		/Open Badges 3\.0 credential issuance and public verification/,
	)
	assert.doesNotMatch(later, /QTI|Open Badges/)
})

// @spec openspec/specs/beta-alignment/spec.md#scenario-dutch-data-exchange-protocols-are-described-as-roadmap-not-native-integration
test('BRON/ROD, OSO and SURFconext are later-phase items with no native-connection claim', () => {
	assert.doesNotMatch(shipped, /BRON|\bROD\b|\bOSO\b|SURFconext/)
	assert.match(later, /BRON\/ROD, UWLR, OSO/)
	assert.match(later, /SURFconext federation/)
	assert.match(
		later,
		/no BRON\/ROD, OSO, or SURFconext OpenConnector adapter is wired yet/,
	)
	assert.doesNotMatch(english, /connects? natively/i)
})
