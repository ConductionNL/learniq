// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// scripts/webpack/strip-json-notes-loader.js drops the `_note*` keys from the
// manifests and menu layouts before they are bundled. The menu and routes the
// library builds from the stripped files must be the ones it builds from the
// files as written, less the notes: nothing at runtime reads a note.
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).

import assert from 'node:assert/strict'
import { readdirSync, readFileSync } from 'node:fs'
import { createRequire } from 'node:module'
import { test } from 'node:test'
import { buildManifest } from '../../node_modules/@conduction/nextcloud-vue/src/utils/buildManifest.js'

const require = createRequire(import.meta.url)
const loader = require('../../scripts/webpack/strip-json-notes-loader.js')
const { stripNotes } = loader

const dir = new URL('../../src/manifest.d/', import.meta.url)
const read = (url) => readFileSync(url, 'utf8')
const files = {
	base: read(new URL('../../src/manifest.json', import.meta.url)),
	full: read(new URL('../../src/menu-layout.json', import.meta.url)),
	simple: read(new URL('../../src/menu-layout.simple.json', import.meta.url)),
	fragments: readdirSync(dir)
		.filter((n) => n.endsWith('.json'))
		.sort()
		.map((name) => read(new URL(name, dir))),
}

/**
 * The manifest the library builds from the given file texts.
 *
 * @param {Function} parse Turns a file's text into its value.
 * @param {string} layout Which layout file: 'full' or 'simple'.
 * @return {object} The built manifest.
 */
function built(parse, layout) {
	return buildManifest(
		parse(files.base),
		files.fragments.map(parse),
		parse(files[layout]),
	)
}

test('drops _note keys at every depth and keeps everything else', () => {
	const out = JSON.parse(
		loader(
			JSON.stringify({
				_note: 'top',
				id: 'a',
				pages: [
					{
						_note_route: 'why',
						route: '/x',
						note: 'kept',
						config: { _note: 'deep', n: 0, v: null },
					},
				],
			}),
		),
	)
	assert.deepEqual(out, {
		id: 'a',
		pages: [{ route: '/x', note: 'kept', config: { n: 0, v: null } }],
	})
})

test('the shipped files carry notes, so stripping them changes the bundle', () => {
	const all = [files.base, files.simple, ...files.fragments].join('')
	assert.match(all, /"_note/)
})

for (const layout of ['full', 'simple']) {
	test(`the ${layout} menu builds the same manifest without the notes`, () => {
		const fromStripped = built((text) => JSON.parse(loader(text)), layout)
		const fromWritten = stripNotes(built(JSON.parse, layout))
		assert.deepEqual(fromStripped, fromWritten)
		assert.ok(fromStripped.pages.length > 100)
		assert.doesNotMatch(JSON.stringify(fromStripped), /"_note/)
	})
}
