// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The AI-translated sidecar (l10n/ai-translated.json) is not a locale: the l10n
// build must check only locale-code files, pass with the sidecar present and
// never write l10n/ai-translated.js.
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).

import assert from 'node:assert/strict'
import { spawnSync } from 'node:child_process'
import { existsSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { test } from 'node:test'
import { fileURLToPath } from 'node:url'

const root = join(dirname(fileURLToPath(import.meta.url)), '..', '..')

// @spec openspec/specs/ai-translated-catalogue/spec.md#scenario-checkl10n-js-passes-with-the-sidecar
test('check:l10n-js passes with the sidecar and writes no ai-translated.js', () => {
	assert.ok(existsSync(join(root, 'l10n', 'ai-translated.json')), 'the sidecar exists')
	const run = spawnSync(process.execPath, ['scripts/build-l10n-js.js', '--check'], { cwd: root, encoding: 'utf8' })
	assert.equal(run.status, 0, run.stdout + run.stderr)
	assert.ok(!/ai-translated/.test(run.stdout), 'the sidecar is not treated as a locale')
	assert.ok(!existsSync(join(root, 'l10n', 'ai-translated.js')), 'no ai-translated.js is written')
})
