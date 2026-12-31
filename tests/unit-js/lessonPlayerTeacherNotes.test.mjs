// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The lesson player never renders a teacher note: given a lesson with a
// richText block and a teacherNote block, only the richText block reaches
// the player's block list. Run via `npm run test:js-unit`.
//
// @spec openspec/specs/course-management/spec.md#scenario-notes-stay-out-of-the-player

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { test } from 'node:test'
import { fileURLToPath } from 'node:url'
import { playerVisibleBlocks, TEACHER_NOTE } from '../../src/utils/lessonBlocks.js'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')
const player = readFileSync(resolve(root, 'src/views/LessonPlayer.vue'), 'utf8')

test('a lesson with a richText and a teacherNote block shows only the richText block', () => {
	const lesson = {
		blocks: [
			{ blockId: 'text', type: 'richText', order: 1, text: 'Photosynthesis turns light into sugar.' },
			{ blockId: 'note', type: TEACHER_NOTE, order: 2, text: 'Ask who has a plant at home.' },
		],
	}

	const shown = playerVisibleBlocks(lesson.blocks)

	assert.deepEqual(shown.map((block) => block.blockId), ['text'])
	assert.equal(shown[0].type, 'richText')
	assert.ok(shown.every((block) => block.type !== 'teacherNote'))
})

test('a teacher note placed before the richText block is left out too', () => {
	const shown = playerVisibleBlocks([
		{ blockId: 'note', type: TEACHER_NOTE, order: 1, text: 'Start with the plant.' },
		{ blockId: 'text', type: 'richText', order: 2, text: 'Leaves are green.' },
	])

	assert.deepEqual(shown.map((block) => block.blockId), ['text'])
})

test('the lesson player renders its blocks from the list that leaves teacher notes out', () => {
	assert.match(player, /import \{ playerVisibleBlocks \} from '\.\.\/utils\/lessonBlocks\.js'/)
	assert.match(player, /sortedBlocks\(\) \{[\s\S]*?return playerVisibleBlocks\(this\.lesson\?\.blocks\)/)
	assert.match(player, /v-for="block in sortedBlocks"/)
	assert.doesNotMatch(player, /v-for="block in lesson\.blocks"/)
})
