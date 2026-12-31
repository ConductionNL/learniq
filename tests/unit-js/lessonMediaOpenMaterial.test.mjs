// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// A media block in the lesson composer offers "Search open learning material"
// beside the upload, opens the search panel with the lesson as its target, and
// keeps the material it gets back by UUID only (course-management, "The media
// block opens the search panel" and "A media block references a linked open
// material").

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import test from 'node:test'
import { emptyBlock, serialiseLessonBlocks } from '../../src/utils/lessonBlocks.js'

const view = readFileSync(new URL('../../src/views/LessonComposer.vue', import.meta.url), 'utf8')

/**
 * The template of one block type, up to the next block's template.
 *
 * @param {string} type The block type.
 * @return {string} Its template source.
 */
function blockTemplate(type) {
	const start = view.indexOf(`#block-${type}=`)
	assert.ok(start > -1, type)
	const next = view.indexOf('#block-', start + 1)
	return view.slice(start, next === -1 ? undefined : next)
}

// @spec openspec/specs/course-management/spec.md#scenario-the-media-block-opens-the-search-panel
test('the media block offers the search beside the upload', () => {
	const media = blockTemplate('media')
	const upload = media.indexOf("t('learniq', 'Upload a new file…')")
	const search = media.indexOf("t('learniq', 'Search open learning material')")
	assert.ok(upload > -1, 'the upload button')
	assert.ok(search > upload, 'the search button follows the upload')
	assert.match(media, /@click="openMaterialSearch\(update\)"/)
})

test('the search panel opens with the lesson as its target and adds into the block that opened it', () => {
	assert.match(view, /<OpenMaterialSearchModal\s+v-if="openMaterialUpdate"\s+:target="\{ lessonId \}"/)
	assert.match(view, /@added="onOpenMaterialAdded"/)
	assert.match(view, /openMaterialSearch\(update\) \{\s+this\.openMaterialUpdate = update\s+\}/)
	assert.match(view, /onOpenMaterialAdded\(material\) \{[^}]*this\.openMaterialUpdate\(\{ materialId: material\.id \}\)/)
})

// @spec openspec/specs/course-management/spec.md#scenario-a-media-block-references-a-linked-open-material
test('a media block keeps a linked material by its UUID only', () => {
	const block = { ...emptyBlock('media'), type: 'media', materialId: 'a3d1c7e2-0b4f-4c1e-9f2a-6e5d4c3b2a10', title: 'Breuken', sourceUrl: 'https://example.org/breuken' }
	assert.deepEqual(serialiseLessonBlocks([block])[0], { blockId: block.blockId, type: 'media', order: 0, materialId: block.materialId })
})
