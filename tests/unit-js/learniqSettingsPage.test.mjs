/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * nextcloud-app, "LearniqSettings is reachable as an admin-only declarative
 * page": the segment setting is a manifest index and detail page pair over the
 * LearniqSettings schema, with no custom component, and its menu entry is
 * shown to admins only.
 *
 * @spec openspec/specs/nextcloud-app/spec.md#scenario-an-administrator-opens-the-segment-setting
 */

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { test } from 'node:test'

const fragment = JSON.parse(
	readFileSync(
		new URL('../../src/manifest.d/segment-settings.json', import.meta.url),
		'utf8',
	),
)

const page = (id) => (fragment.pages || []).find((p) => p.id === id)

test('the segment setting is a declarative index and detail page pair', () => {
	const index = page('LearniqSettings')
	const detail = page('LearniqSettingsDetail')
	assert.ok(index, 'the index page is declared')
	assert.ok(detail, 'the detail page is declared')
	assert.equal(index.type, 'index')
	assert.equal(detail.type, 'detail')
	assert.equal(
		detail.route,
		`${index.route}/:id`,
		'the detail page sits under the index route',
	)
	for (const p of [index, detail]) {
		assert.equal(p.component, undefined, `${p.id} names no custom component`)
		assert.equal(
			p.config?.schema,
			'LearniqSettings',
			`${p.id} reads the LearniqSettings schema`,
		)
	}
})

test('only admins see the menu entry for the segment setting', () => {
	const entries = (fragment.menu || []).filter(
		(m) => m.route === 'LearniqSettings',
	)
	assert.equal(entries.length, 1, 'one menu entry opens the segment setting')
	assert.deepEqual(entries[0].visibleIf, { 'user.primaryRole': { in: ['admin'] } })
})
