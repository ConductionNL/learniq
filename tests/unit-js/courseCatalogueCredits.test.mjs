// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// A catalogue card with one study credit reads '1 credit', not '1 credits':
// the label goes through n() and en and nl carry both forms.
//
// @spec openspec/specs/enrolment/spec.md#scenario-a-learner-signs-up-for-an-open-course

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { test } from 'node:test'

const root = new URL('../../', import.meta.url)
const read = (path) => readFileSync(new URL(path, root), 'utf8')
const KEY = '_{credits} credit_::_{credits} credits_'

test('the credits label on a catalogue card goes through n()', () => {
	const sfc = read('src/views/CourseCatalogue.vue')
	assert.match(
		sfc,
		/n\(\s*'learniq',\s*'\{credits\} credit',\s*'\{credits\} credits',\s*Number\(entry\.ectsCredits\)/,
	)
	assert.doesNotMatch(sfc, /t\('learniq', '\{credits\} credits'/)
})

test('en and nl give one credit in the singular and more in the plural', () => {
	const en = JSON.parse(read('l10n/source/en.json')).translations
	const nl = JSON.parse(read('l10n/source/nl.json')).translations
	assert.deepEqual(en[KEY], ['{credits} credit', '{credits} credits'])
	assert.deepEqual(nl[KEY], ['{credits} studiepunt', '{credits} studiepunten'])
	assert.equal(en['{credits} credits'], undefined)
	assert.match(
		read('l10n/nl.js'),
		/"_\{credits\} credit_::_\{credits\} credits_": \["\{credits\} studiepunt","\{credits\} studiepunten"\]/,
	)
})
