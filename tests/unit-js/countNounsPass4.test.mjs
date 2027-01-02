// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// Counted nouns read right at one: '1 of 1 hour', '1 of 1 lesson completed',
// '1 minute'. Each label goes through n() and en and nl carry both forms.
//
// @spec openspec/specs/personal-timetable/spec.md

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { test } from 'node:test'

const root = new URL('../../', import.meta.url)
const read = (path) => readFileSync(new URL(path, root), 'utf8')
const catalogue = (locale) => JSON.parse(read(`l10n/source/${locale}.json`)).translations

const KEYS = {
	'_{attended} of {given} hour_::_{attended} of {given} hours_': 'src/components/widgets/ContactHoursCohortsWidget.vue',
	'_{done} of {total} lesson completed_::_{done} of {total} lessons completed_': 'src/dialogs/EnrolmentWithdrawDialog.vue',
	'_{minutes} minute_::_{minutes} minutes_': 'src/dialogs/TeacherAvailabilityDialog.vue',
}

test('each counted label goes through n() in its component', () => {
	for (const [key, file] of Object.entries(KEYS)) {
		const [one, other] = key.slice(1, -1).split('_::_')
		assert.ok(read(file).replace(/\(\s+/g, '(').replace(/,\s+/g, ', ').includes(`n('learniq', '${one}', '${other}'`), `${file} uses n() for ${other}`)
	}
	assert.doesNotMatch(read('src/components/widgets/ContactHoursCohortsWidget.vue'), /t\('learniq', '\{attended\} of \{given\} hours'/)
	assert.doesNotMatch(read('src/dialogs/EnrolmentWithdrawDialog.vue'), /t\('learniq', '\{done\} of \{total\} lessons completed'/)
	assert.doesNotMatch(read('src/dialogs/TeacherAvailabilityDialog.vue'), /\{minutes\} minutes, with \{pause\} minutes/)
})

test('en and nl carry both forms of every counted label', () => {
	for (const locale of ['en', 'nl']) {
		const strings = catalogue(locale)
		for (const key of Object.keys(KEYS)) {
			assert.ok(Array.isArray(strings[key]) && strings[key].length === 2, `${locale} ${key}`)
		}
		assert.equal(typeof strings['{length}, with {pause} between two conversations'], 'string')
	}
	assert.deepEqual(catalogue('nl')['_{minutes} minute_::_{minutes} minutes_'], ['{minutes} minuut', '{minutes} minuten'])
})
