// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The board detail pattern is opt-in per page through `config.board`. A detail
// page without that key keeps its own widgets, layout and sidebar: none of the
// keys that only the board pattern writes may appear on it, and a board page
// never keeps the generic `sidebar` the board replaces.
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).

import assert from 'node:assert/strict'
import { readdirSync, readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { test } from 'node:test'
import { fileURLToPath } from 'node:url'

const src = join(dirname(fileURLToPath(import.meta.url)), '..', '..', 'src')
const files = [join(src, 'manifest.json'), ...readdirSync(join(src, 'manifest.d')).filter((f) => f.endsWith('.json')).map((f) => join(src, 'manifest.d', f))]
const detailPages = files.flatMap((f) => (JSON.parse(readFileSync(f, 'utf8')).pages ?? []).filter((p) => p.type === 'detail').map((p) => ({ file: f, page: p })))

// Keys that only the board pattern draws into a page's config.
const BOARD_ONLY = ['board', 'sideColumn', 'showWidgetActions', 'follow', 'typePill']

// @spec openspec/specs/nextcloud-app/spec.md#scenario-a-page-without-the-board-key-keeps-its-own-layout
test('a detail page without config.board carries none of the board-only keys', () => {
	const plain = detailPages.filter(({ page }) => !('board' in (page.config ?? {})))
	assert.ok(plain.length > 0, 'there are detail pages without a board')
	for (const { file, page } of plain) {
		for (const key of BOARD_ONLY) {
			assert.ok(!(key in (page.config ?? {})), `${page.id} (${file}) has board-only key ${key} but no config.board`)
		}
	}
})

test('a detail page without config.board keeps its widgets declared', () => {
	const withWidgets = detailPages.filter(({ page }) => !('board' in (page.config ?? {})) && 'widgets' in (page.config ?? {}))
	assert.ok(withWidgets.length > 0, 'some plain detail pages declare widgets')
	for (const { page } of withWidgets) {
		assert.ok(Array.isArray(page.config.widgets) && page.config.widgets.length > 0, `${page.id} keeps a non-empty widgets list`)
	}
})

test('a board page does not keep the generic sidebar the board replaces', () => {
	const boards = detailPages.filter(({ page }) => 'board' in (page.config ?? {}))
	assert.ok(boards.length > 0, 'there are board pages')
	for (const { page } of boards) {
		assert.ok(!('sidebar' in page.config), `${page.id} has config.board and a generic sidebar`)
	}
})
