// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// A dashboard card on the learniq boards has no overflow Actions menu in its
// title row (LqTeacherToday, LqCareToday, LqMyLearning, LqLearnerToday,
// LqCfPrivacyGovernance, LqHrToday, LqHrPeople, LqLessons). nextcloud-vue
// draws one per card unless the page says `showWidgetActions: false`, and the
// 40px menu pushed the card title 9.5px down (titleInsetTop 30.5 for 21).
// Their page headers carry no Actions menu either: only the buildiq button
// and the board's own buttons.
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { test } from 'node:test'
import { fileURLToPath } from 'node:url'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')

test('the start page and the three role dashboards are declared pages without an Actions menu', () => {
	const pages = JSON.parse(readFileSync(resolve(root, 'src/manifest.d/dashboard.json'), 'utf8')).pages
	for (const id of ['Dashboard', 'DashboardAdmin', 'DashboardTeacher', 'DashboardStudent']) {
		const page = pages.find((p) => p.id === id)
		assert.equal(page.type, 'dashboard', id)
		assert.equal(page.config.showActionsMenu, false, id)
		assert.equal(page.config.showWidgetActions, false, id)
	}
})

test('the learner home is a declared dashboard page without an Actions menu', () => {
	const page = JSON.parse(readFileSync(resolve(root, 'src/manifest.d/my-learning.json'), 'utf8')).pages.find((p) => p.id === 'LearnerHome')
	assert.equal(page.type, 'dashboard')
	assert.equal(page.config.showActionsMenu, false)
	assert.equal(page.config.showWidgetActions, false)
})

test('the compliance overview is a declared dashboard page without an Actions menu', () => {
	const page = JSON.parse(readFileSync(resolve(root, 'src/manifest.d/dashboard.json'), 'utf8')).pages.find((p) => p.id === 'Compliance')
	assert.equal(page.type, 'dashboard')
	assert.equal(page.config.showActionsMenu, false)
	assert.equal(page.config.showWidgetActions, false)
})

test('the progress and Today dashboards draw their page header without an Actions menu', () => {
	const progress = JSON.parse(readFileSync(resolve(root, 'src/manifest.d/progress.json'), 'utf8')).pages.find((p) => p.id === 'ProgressLanding')
	assert.equal(progress.config.showActionsMenu, false)
	const today = JSON.parse(readFileSync(resolve(root, 'src/menu-layout.simple.json'), 'utf8')).pages.find((p) => p.id === 'Dashboard')
	assert.equal(today.config.showActionsMenu, false)
})

test('the privacy governance dashboard draws its cards without an Actions menu', () => {
	const fragment = JSON.parse(readFileSync(resolve(root, 'src/manifest.d/dashboard.json'), 'utf8'))
	const page = fragment.pages.find((p) => p.id === 'PrivacyGovernanceDashboard')
	assert.ok(page, 'the page exists')
	assert.equal(page.config.showWidgetActions, false)
	assert.equal(page.config.showActionsMenu, false)
})
