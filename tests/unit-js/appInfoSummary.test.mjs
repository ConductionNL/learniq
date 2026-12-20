// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The App Store summary names the three audiences learniq serves (app-metadata
// spec, "The English summary names all three audiences"), in English and in
// Dutch, within the store's 128-character cap.
// Run via `node --test tests/unit-js/` (package.json's `test:js-unit`).

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { test } from 'node:test'

const infoXml = readFileSync(
	new URL('../../appinfo/info.xml', import.meta.url),
	'utf8',
)

/**
 * The text of the `<summary>` of one language.
 *
 * @param {string} lang The language code.
 * @return {string} The summary.
 */
function summary(lang) {
	const match = infoXml.match(
		new RegExp(`<summary lang="${lang}">([^<]*)</summary>`),
	)
	assert.ok(match, `info.xml has a <summary lang="${lang}">`)
	return match[1]
}

/**
 * @spec openspec/specs/app-metadata/spec.md#scenario-the-english-summary-names-all-three-audiences
 */
test('the English summary names schools, training providers and companies, not education alone', () => {
	const en = summary('en')
	assert.doesNotMatch(en, /for education/i)
	for (const audience of [/schools/i, /training providers/i, /companies/i]) {
		assert.match(en, audience)
	}
	assert.match(en, /compliance/i)
	assert.ok(en.length <= 128, `${en.length} characters`)
})

/**
 * @spec openspec/specs/app-metadata/spec.md#scenario-the-dutch-summary-matches-the-english-one-in-scope-not-only-in-wording
 */
test('the Dutch summary names the same three audiences', () => {
	const nl = summary('nl')
	for (const audience of [/scholen/i, /opleiders/i, /bedrijven/i]) {
		assert.match(nl, audience)
	}
	assert.doesNotMatch(nl, /voor (het )?onderwijs/i)
	assert.ok(nl.length <= 128, `${nl.length} characters`)
})
