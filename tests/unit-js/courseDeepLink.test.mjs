// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// openspec/specs/navigation/spec.md, scenario "Deep link to a page survives
// the pipeline refactor": opening #/courses/some-uuid directly resolves to the
// Course detail page for that id, not to the catch-all redirect to the
// dashboard. The router is built the way src/main.js builds it: one route per
// manifest page (name = page.id, path = page.route), then the vue-router 4
// catch-all redirect. The manifest is merged with the library's own
// buildManifest() from src/manifest.json, src/manifest.d/ and the menu layout.
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).

import assert from 'node:assert/strict'
import { readdirSync, readFileSync } from 'node:fs'
import { test } from 'node:test'
import { createMemoryHistory, createRouter } from 'vue-router'
import { buildManifest } from '../../node_modules/@conduction/nextcloud-vue/src/utils/buildManifest.js'

const dir = new URL('../../src/manifest.d/', import.meta.url)
const readJson = (url) => JSON.parse(readFileSync(url, 'utf8'))
const BASE = readJson(new URL('../../src/manifest.json', import.meta.url))
const LAYOUT = readJson(new URL('../../src/menu-layout.json', import.meta.url))
const FRAGMENTS = readdirSync(dir)
	.filter((n) => n.endsWith('.json'))
	.sort()
	.map((name) => readJson(new URL(name, dir)))

const Page = { render: () => null }

/**
 * The router src/main.js builds from the merged manifest.
 *
 * @return {import('vue-router').Router} The router, on a memory history.
 */
function appRouter() {
	const manifest = buildManifest(structuredClone(BASE), structuredClone(FRAGMENTS), structuredClone(LAYOUT))
	const routes = manifest.pages.map((page) => ({
		name: page.id,
		path: page.route,
		component: Page,
		props: page.route.includes(':'),
	}))
	routes.push({ path: '/:pathMatch(.*)*', redirect: '/' })
	return createRouter({ history: createMemoryHistory(), routes })
}

// @spec openspec/specs/navigation/spec.md#scenario-deep-link-to-a-page-survives-the-pipeline-refactor
test('a course deep link resolves to the Course detail page for its id', () => {
	const resolved = appRouter().resolve('/courses/some-uuid')

	assert.equal(resolved.name, 'CourseDetail')
	assert.equal(resolved.params.id, 'some-uuid')
	assert.equal(resolved.path, '/courses/some-uuid')
})

test('a course deep link is not caught by the redirect to the dashboard', async () => {
	const router = appRouter()
	await router.push('/courses/some-uuid')

	assert.equal(router.currentRoute.value.name, 'CourseDetail')
	assert.equal(router.currentRoute.value.fullPath, '/courses/some-uuid')
	assert.equal(router.currentRoute.value.redirectedFrom, undefined)
})

test('the Course detail page is a detail page of the Course schema', () => {
	const manifest = buildManifest(structuredClone(BASE), structuredClone(FRAGMENTS), structuredClone(LAYOUT))
	const page = manifest.pages.find((p) => p.id === 'CourseDetail')

	assert.ok(page, 'the manifest has a CourseDetail page')
	assert.equal(page.type, 'detail')
	assert.equal(page.config.schema, 'Course')
})
