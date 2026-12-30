// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// @spec openspec/specs/app-metadata/spec.md
//
// Static consistency checks from the app-metadata spec: the licence reads
// EUPL-1.2 at every boundary, and the app's identity reads `learniq` at every
// boundary (manifest, namespace, autoload, register slug, deep links).
// Run via `node --test tests/unit-js/` (package.json's `test:js-unit`).

import assert from 'node:assert/strict'
import { readFileSync, readdirSync, statSync } from 'node:fs'
import { join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { test } from 'node:test'

const root = fileURLToPath(new URL('../../', import.meta.url))

/**
 * @param {string} path Path relative to the repository root.
 * @return {string} The file's text.
 */
function read(path) {
	return readFileSync(join(root, path), 'utf8')
}

/**
 * @param {string} dir Directory relative to the repository root.
 * @return {Array<string>} Every .php file below it, relative to the root.
 */
function phpFiles(dir) {
	return readdirSync(join(root, dir)).flatMap((name) => {
		const path = join(dir, name)
		if (statSync(join(root, path)).isDirectory()) {
			return phpFiles(path)
		}
		return path.endsWith('.php') ? [path] : []
	})
}

test('The manifest licence is consistent with the source of truth', () => {
	const info = read('appinfo/info.xml')
	assert.equal(info.match(/<licence>([^<]*)<\/licence>/)?.[1], 'EUPL-1.2')
	assert.equal(JSON.parse(read('composer.json')).license, 'EUPL-1.2')
	assert.match(read('publiccode.yml'), /^\s*license:\s*EUPL-1\.2\s*$/m)
	assert.match(read('LICENSE'), /EUROPEAN UNION PUBLIC LICENCE v\. 1\.2/)

	const others = phpFiles('lib').flatMap((file) => {
		const spdx = read(file).match(/SPDX-License-Identifier:\s*(\S+)/)
		return spdx && spdx[1] !== 'EUPL-1.2' ? [`${file}: ${spdx[1]}`] : []
	})
	assert.deepEqual(others, [], 'every lib/ SPDX header reads EUPL-1.2')
})

test('Every identity boundary agrees after the rename', () => {
	const info = read('appinfo/info.xml')
	assert.equal(info.match(/<id>([^<]*)<\/id>/)?.[1], 'learniq')
	assert.equal(info.match(/<namespace>([^<]*)<\/namespace>/)?.[1], 'Learniq')

	const autoload = JSON.parse(read('composer.json')).autoload['psr-4']
	assert.equal(autoload['OCA\\Learniq\\'], 'lib/')

	const register = JSON.parse(read('lib/Settings/learniq_register.json'))
	assert.equal(register['x-openregister'].app, 'learniq')
	const slugs = Object.values(register.components.registers).map((r) => r.slug)
	assert.deepEqual(slugs, ['learniq'])

	const manifest = JSON.parse(read('src/manifest.json'))
	const deepLinks = manifest.deepLinks ?? []
	assert.ok(deepLinks.length > 0, 'the manifest declares deep links')
	for (const link of deepLinks) {
		assert.equal(link.registerSlug, 'learniq')
	}

	assert.match(read('appinfo/routes.php'), /'name' => 'page#index'/)
})
