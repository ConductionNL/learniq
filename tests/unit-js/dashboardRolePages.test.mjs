// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The per-role dashboard pages are configuration: each names the shared
// LearniqDashboards component and carries its role in `config.role`; the
// pass-through wrapper components are gone.
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).
//
// @spec openspec/changes/custom-page-cleanup/specs/dashboard/spec.md

import assert from 'node:assert/strict'
import { existsSync, readFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { test } from 'node:test'
import { fileURLToPath } from 'node:url'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')
const pages = JSON.parse(
	readFileSync(resolve(root, 'src/manifest.d/dashboard.json'), 'utf8'),
).pages
const registry = readFileSync(resolve(root, 'src/registry.js'), 'utf8')

const ROLES = { DashboardAdmin: 'admin', DashboardTeacher: 'teacher', DashboardStudent: 'student' }

test('each per-role dashboard page mounts LearniqDashboards with its role in config', () => {
	for (const [id, role] of Object.entries(ROLES)) {
		const page = pages.find((candidate) => candidate.id === id)
		assert.ok(page, `${id} is declared`)
		assert.equal(page.component, 'LearniqDashboards', id)
		assert.equal(page.config.role, role, id)
	}
})

test('the pass-through wrapper components and their registry entries are gone', () => {
	for (const id of Object.keys(ROLES)) {
		assert.equal(existsSync(resolve(root, `src/views/${id}.vue`)), false, id)
		assert.doesNotMatch(registry, new RegExp(`\\b${id}\\b`), `${id} in the registry`)
	}
})

test('LearniqDashboards still takes the role as a prop', () => {
	const view = readFileSync(resolve(root, 'src/views/LearniqDashboards.vue'), 'utf8')
	assert.match(view, /role: \{\s*type: String/)
})
