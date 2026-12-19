// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The manifest fragment pipeline (navigation spec, REQ-AMP-001/002 and the
// fragment-boundary requirement), proven on the app's own files.
//
// The effective manifest is BUILT here with the library's own buildManifest()
// from src/manifest.json, every src/manifest.d/*.json fragment in
// require.context key order and src/menu-layout.json, as src/main.js does.
// Run via `node --test tests/unit-js/` (package.json's `test:js-unit`).

import assert from 'node:assert/strict'
import { readdirSync, readFileSync } from 'node:fs'
import { test } from 'node:test'
import { buildManifest } from '../../node_modules/@conduction/nextcloud-vue/src/utils/buildManifest.js'
import { buildProfiledManifest } from '../../src/utils/structureProfile.js'

const dir = new URL('../../src/manifest.d/', import.meta.url)
const readJson = (url) => JSON.parse(readFileSync(url, 'utf8'))
const base = () => readJson(new URL('../../src/manifest.json', import.meta.url))
const layout = () => readJson(new URL('../../src/menu-layout.json', import.meta.url))

/**
 * The fragment files, sorted as require.context's keys are.
 *
 * @param {Array<string>} skip File names to leave out.
 * @return {Array<{name: string, json: object}>} The fragments.
 */
function fragmentFiles(skip = []) {
	return readdirSync(dir)
		.filter((name) => name.endsWith('.json') && !skip.includes(name))
		.sort()
		.map((name) => ({ name, json: readJson(new URL(name, dir)) }))
}

/**
 * Every menu id in a tree, depth first.
 *
 * @param {Array<object>} items One menu level.
 * @param {Array<string>} out Receives the ids.
 * @return {Array<string>} out
 */
function menuIds(items, out = []) {
	for (const item of items || []) {
		out.push(item.id)
		menuIds(item.children, out)
	}
	return out
}

/**
 * The menu entry with this id anywhere in the tree.
 *
 * @param {Array<object>} items One menu level.
 * @param {string} id The id to find.
 * @return {object|null} The entry.
 */
function findItem(items, id) {
	for (const item of items || []) {
		if (item.id === id) {
			return item
		}
		const hit = findItem(item.children, id)
		if (hit) {
			return hit
		}
	}
	return null
}

function built (skip = []) {
  return buildManifest(
		base(),
		fragmentFiles(skip).map((f) => f.json),
		layout(),
	)
}

/**
 * @spec openspec/specs/navigation/spec.md#scenario-fragment-pipeline-collects-manifestd-files
 */
test('every fragment in manifest.d reaches the effective manifest', () => {
	const files = fragmentFiles()
	assert.ok(files.length > 1, 'manifest.d holds fragment files')
	const manifest = built()
	const pageIds = new Set(manifest.pages.map((p) => p.id))
	for (const { name, json } of files) {
		for (const page of json.pages || []) {
			assert.ok(
				pageIds.has(page.id),
				`${name}: page ${page.id} is in the effective manifest`,
			)
		}
	}
	// A leaf the base manifest does not declare is in the built menu: the menu
	// is the merge of base and fragments.
	const baseIds = new Set(menuIds(base().menu))
	const builtIds = new Set(menuIds(manifest.menu))
	const fromFragments = files
		.flatMap((f) => menuIds(f.json.menu))
		.filter((id) => !baseIds.has(id) && builtIds.has(id))
	assert.ok(fromFragments.length > 10, 'menu entries come from the fragments')
	assert.ok(
		builtIds.has('Dashboard'),
		'the Dashboard entry from dashboard.json is in the menu',
	)
})

/**
 * @spec openspec/specs/navigation/spec.md#scenario-empty-fragment-directory-is-safe
 */
test('an empty fragment list gives the base manifest menu unchanged', () => {
	const manifest = buildManifest(base(), [])
	assert.deepEqual(manifest.menu, base().menu)
	assert.deepEqual(
		manifest.pages.map((p) => p.id),
		(base().pages || []).map((p) => p.id),
	)
})

/**
 * @spec openspec/specs/navigation/spec.md#scenario-buildmanifest-is-called-at-bootstrap
 */
test('boot builds the manifest through one buildManifest call', () => {
	const source = readFileSync(
		new URL('../../src/main.js', import.meta.url),
		'utf8',
	)
	assert.match(
		source,
		/import\s*\{[^}]*\bbuildManifest\b[^}]*\}\s*from\s*'@conduction\/nextcloud-vue'/,
	)
	// main.js hands buildManifest to buildProfiledManifest and assembles the
	// manifest nowhere else.
	assert.equal((source.match(/buildProfiledManifest\(/g) || []).length, 1)
	assert.equal((source.match(/\bbuildManifest\(/g) || []).length, 0)

	const calls = []
	const result = buildProfiledManifest({
		buildManifest: (...args) => {
			calls.push(args)
			return buildManifest(...args)
		},
		base: base(),
		fragments: fragmentFiles().map((f) => f.json),
		profileFile: layout(),
		passes: () => true,
	})
	assert.equal(calls.length, 1, 'buildManifest runs exactly once')
	assert.equal(calls[0][1].length, fragmentFiles().length, 'with every fragment')
	assert.ok(Array.isArray(result.menu) && result.menu.length > 0)
})

/**
 * @spec openspec/specs/navigation/spec.md#scenario-menu-layoutjson-controls-relocations
 */
test('a relocation in menu-layout.json moves the entry, the base menu stays as declared', () => {
	assert.equal(layout().relocations.GroupTimetabling, 'GroupLearning')
	const learning = fragmentFiles().find((f) => f.name === 'learning.json').json
	const timetabling = learning.menu.find((m) => m.id === 'GroupTimetabling')
	assert.ok(
		timetabling,
		'GroupTimetabling is declared at the top level of learning.json',
	)

	const manifest = built()
	assert.equal(
		manifest.menu.find((m) => m.id === 'GroupTimetabling'),
		undefined,
		'GroupTimetabling is no longer a top-level entry',
	)
	const target = findItem(manifest.menu, 'GroupLearning')
	const childIds = menuIds(target.children)
	for (const child of timetabling.children) {
		assert.ok(
			childIds.includes(child.id),
			`${child.id} sits under GroupLearning`,
		)
	}
	// Without the layout the entry stays where the files put it.
	const unlaid = buildManifest(
		base(),
		fragmentFiles().map((f) => f.json),
	)
	assert.ok(unlaid.menu.find((m) => m.id === 'GroupTimetabling'))
	assert.equal(
		menuIds(base().menu).includes('GroupLearning'),
		false,
		'manifest.json does not express it',
	)
})

/**
 * @spec openspec/specs/navigation/spec.md#scenario-groupinsight-no-longer-exists
 */
test('GroupInsight is absent from the effective menu of the default profile', () => {
	// The default structure profile is `simple` (PageController's
	// `menu_structure`); the `full` profile keeps the navigation as it was,
	// GroupInsight included, on purpose.
	const simple = buildProfiledManifest({
		buildManifest,
		base: base(),
		fragments: fragmentFiles().map((f) => f.json),
		profileFile: readJson(
			new URL('../../src/menu-layout.simple.json', import.meta.url),
		),
		passes: () => true,
	})
	const ids = menuIds(simple.menu)
	assert.ok(ids.length > 0)
	assert.equal(ids.includes('GroupInsight'), false)
})

/**
 * @spec openspec/specs/navigation/spec.md#scenario-a-target-group-fragment-owns-a-full-top-level-subtree
 */
test('learning.json alone declares the children of GroupLearning', () => {
	const declaring = []
	const visit = (items, where) => {
		for (const item of items || []) {
			if (item.id === 'GroupLearning' && Array.isArray(item.children)) {
				declaring.push(where)
			}
			visit(item.children, where)
		}
	}
	visit(base().menu, 'manifest.json')
	for (const { name, json } of fragmentFiles()) {
		visit(json.menu, name)
	}
	assert.deepEqual(declaring, ['learning.json'])
	const own = fragmentFiles()
		.find((f) => f.name === 'learning.json')
		.json.menu.find((m) => m.id === 'GroupLearning')
	assert.ok(own.children.length > 0)
})

/**
 * @spec openspec/specs/navigation/spec.md#scenario-a-leaving-app-module-is-isolated-to-one-file
 */
test('leaving out data-exchange.json removes its group and pages and nothing else', () => {
	const file = fragmentFiles().find((f) => f.name === 'data-exchange.json').json
	const pageIds = file.pages.map((p) => p.id)
	const groupIds = menuIds(file.menu)
	assert.ok(groupIds.includes('GroupDataExchange'))

	// No other file names the group.
	const others = [
		readFileSync(new URL('../../src/manifest.json', import.meta.url), 'utf8'),
		readFileSync(new URL('../../src/menu-layout.json', import.meta.url), 'utf8'),
		...fragmentFiles(['data-exchange.json']).map((f) => JSON.stringify(f.json)),
	]
	for (const text of others) {
		assert.equal(text.includes('GroupDataExchange'), false)
	}

	const full = built()
	const without = built(['data-exchange.json'])
	const withoutMenu = menuIds(without.menu)
	for (const id of groupIds) {
		assert.equal(withoutMenu.includes(id), false, `menu ${id} is gone`)
	}
	const withoutPages = without.pages.map((p) => p.id)
	for (const id of pageIds) {
		assert.equal(withoutPages.includes(id), false, `page ${id} is gone`)
	}
	// Everything else is untouched.
	assert.deepEqual(
		withoutPages,
		full.pages.map((p) => p.id).filter((id) => !pageIds.includes(id)),
	)
	assert.deepEqual(
		withoutMenu,
		menuIds(full.menu).filter((id) => !groupIds.includes(id)),
	)
})
