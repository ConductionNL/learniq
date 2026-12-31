// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// ai-surface, the three scenarios that say the assistant is gone: no
// "AssistantMenu" entry, no "Assistant" chat page at /assistant and no
// mention of it in the settings section, and so no page of type "chat" for the
// app shell to hang its "Open AI chat" button on. Read from the base manifest,
// every manifest fragment and the menu layout, so the test needs no installed
// dependencies. That the shell draws no button in a browser is not asserted.
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).

import assert from 'node:assert/strict'
import { readdirSync, readFileSync } from 'node:fs'
import { test } from 'node:test'

const dir = new URL('../../src/manifest.d/', import.meta.url)
const readJson = (url) => JSON.parse(readFileSync(url, 'utf8'))
const BASE = readJson(new URL('../../src/manifest.json', import.meta.url))
const LAYOUT = readJson(new URL('../../src/menu-layout.json', import.meta.url))
const FRAGMENTS = readdirSync(dir)
	.filter((name) => name.endsWith('.json'))
	.map((name) => readJson(new URL(name, dir)))
const ALL = [BASE, ...FRAGMENTS]
const pages = ALL.flatMap((manifest) => manifest.pages ?? [])
const menu = ALL.flatMap((manifest) => manifest.menu ?? [])

test('the manifest and its fragments have pages and menu entries to inspect', () => {
	assert.ok(pages.length > 50)
	assert.ok(menu.length > 20)
})

test('no menu entry is the assistant', () => {
	assert.deepEqual(menu.filter((entry) => entry.id === 'AssistantMenu'), [])
})

test('no page is the assistant, at /assistant or of any id, and the settings section does not list it', () => {
	assert.deepEqual(pages.filter((page) => page.id === 'Assistant' || page.route === '/assistant'), [])
	assert.ok(!LAYOUT.settingsSection.includes('AssistantMenu'))
})

test('no page is of type chat, so the shell has no chat to open', () => {
	assert.deepEqual(pages.filter((page) => page.type === 'chat').map((page) => page.id), [])
})
