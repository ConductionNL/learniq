// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// Every menu entry of the manifest and its fragments names a monochrome icon: an
// MDI icon name, or an `icon-*` class that is not a coloured `icon-category-*`.
//
// @spec openspec/specs/nextcloud-app/spec.md#requirement-consistent-monochrome-navigation-icons

import assert from 'node:assert/strict'
import { readdirSync, readFileSync } from 'node:fs'
import { test } from 'node:test'

const root = new URL('../../src/', import.meta.url)
const files = [
	'manifest.json',
	...readdirSync(new URL('manifest.d/', root))
		.filter((name) => name.endsWith('.json'))
		.map((name) => `manifest.d/${name}`),
]

/** Every menu entry, children included, as `{file, id, icon}`. */
const entries = files.flatMap((file) => {
	const menu = JSON.parse(readFileSync(new URL(file, root), 'utf8')).menu || []
	return menu.flatMap((entry) =>
		[entry, ...(entry.children || [])].map((e) => ({
			file,
			id: e.id,
			icon: e.icon,
		})),
	)
})

test('the manifest and its fragments declare menu entries', () => {
	assert.ok(entries.length > 20, `found ${entries.length}`)
})

// @spec openspec/specs/nextcloud-app/spec.md#scenario-all-menu-icons-are-monochrome
test('every menu entry has an icon that is an MDI name or a monochrome icon class', () => {
	for (const { file, id, icon } of entries) {
		assert.match(
			icon ?? '',
			/^([A-Z][A-Za-z0-9]+|icon-[a-z0-9-]+)$/,
			`${file}: ${id}`,
		)
	}
})

test('no menu entry uses a coloured icon-category class', () => {
	for (const { file, id, icon } of entries) {
		assert.doesNotMatch(icon ?? '', /^icon-category-/, `${file}: ${id}`)
	}
})
