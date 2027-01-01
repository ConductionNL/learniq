// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// learniq#4154: the teacher dashboard's engagement tiles as registered cards
// give the same stat content LearniqDashboards built, for a school-wide
// reader, a group teacher and a teacher whose scope is still being read.
// Run via `npm run test:js-unit`.

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { test } from 'node:test'
import { TEACHER_ENGAGEMENT_TILES, teacherEngagementContent } from '../../src/utils/teacherLists.js'
import { teacherTileSource } from '../../src/utils/teacherScope.js'

const golden = JSON.parse(readFileSync(new URL('./fixtures/dashboardConfigs.json', import.meta.url), 'utf8'))
const translate = (text) => text
const IDS = { score: 'kpi-engagement-score', flags: 'kpi-engagement-flags' }

function contentFor(fixture, tile) {
	return golden[fixture].widgets.find((widget) => widget.id === IDS[tile]).content
}

test('a school-wide reader gets the declared sources', () => {
	for (const tile of TEACHER_ENGAGEMENT_TILES) {
		const content = teacherEngagementContent(tile, { translate, sourceFor: (source) => teacherTileSource(source, null, false) })
		assert.deepEqual(content, contentFor('teacher', tile), tile)
	}
})

test('a group teacher counts only the pupils of their own groups', () => {
	const scope = { learnerIds: ['p1', 'p2'] }
	for (const tile of TEACHER_ENGAGEMENT_TILES) {
		const content = teacherEngagementContent(tile, { translate, sourceFor: (source) => teacherTileSource(source, scope, false) })
		assert.deepEqual(content, contentFor('teacherScoped', tile), tile)
	}
})

test('while the scope is read the tile asks nothing', () => {
	for (const tile of TEACHER_ENGAGEMENT_TILES) {
		const content = teacherEngagementContent(tile, { translate, sourceFor: (source) => teacherTileSource(source, null, true) })
		assert.deepEqual(content, contentFor('teacherPending', tile), tile)
		assert.equal(content.source, undefined, tile)
	}
})

test('an unknown tile is refused', () => {
	assert.throws(() => teacherEngagementContent('attendance', { translate, sourceFor: (source) => source }), /Unknown teacher engagement tile/)
})

test('the card draws the library stat widget and waits for a scoped teacher\'s scope', () => {
	const source = readFileSync(new URL('../../src/views/widgets/TeacherEngagementTileWidget.vue', import.meta.url), 'utf8')
	assert.match(source, /<CnStatWidget :content="content" \/>/)
	assert.match(source, /inheritAttrs: false/, 'the page cell attributes do not override the tile content')
	assert.match(source, /mixins: \[teacherScopeCard\]/, 'it waits for the scope through the shared mixin')
	assert.match(source, /teacherTileSource\(source, this\.scope, this\.pending\)/)
})
