// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// nextcloud-vue's CSS is no longer injected by the bundles (#2846: webpack
// LibraryStylesheetCopy writes css/nextcloud-vue.css). Every page whose entry
// mounts Cn components must link that file, or the components draw unstyled:
// the admin tab strip drew as pill buttons and the hall screen lost its
// full-screen overlay (reference-stack check, 29 Nov 2026).

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { test } from 'node:test'

const PAGES = {
	'templates/index.php': 'the app pages',
	'templates/settings/admin.php': 'the admin settings page',
	'templates/display.php': 'the public hall screen',
}

for (const [file, page] of Object.entries(PAGES)) {
	test(`${page} links the nextcloud-vue stylesheet`, () => {
		const template = readFileSync(new URL(`../../${file}`, import.meta.url), 'utf8')
		assert.match(template, /Util::addStyle\([^,]+,\s*'nextcloud-vue'\)/)
	})
}
