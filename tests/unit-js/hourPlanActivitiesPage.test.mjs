// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The Teaching activities page is declared in JSON over the activities
// endpoint (timetabling-multi-year-hour-plan). The page names its two export
// handlers and the endpoint answer's keys as strings, and a misspelling shows
// as an empty list or a button that does nothing, so this test reads the real
// fragment and checks every name against what has to answer it.
//
// @spec openspec/specs/school-structure/spec.md#requirement-learniq-lists-the-teaching-activities-a-school-year-needs

import assert from 'node:assert/strict'
import fs from 'node:fs'
import path from 'node:path'
import { describe, test } from 'node:test'
import { fileURLToPath } from 'node:url'
import {
	ACTIVITIES_CSV_PATH,
	createHourPlanActivitiesHandlers,
} from '../../src/utils/hourPlanActivitiesExport.js'

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..')
const read = (relative) => fs.readFileSync(path.join(ROOT, relative), 'utf8')
const fragment = JSON.parse(read('src/manifest.d/learning.json'))
const page = fragment.pages.find((p) => p.id === 'HourPlanActivities')
const config = page.config

describe('the Teaching activities page', () => {
	test('is an index page over the activities endpoint, not a custom page', () => {
		assert.equal(page.type, 'index')
		assert.equal(page.route, '/teaching-activities')
		assert.equal(config.entitySource, 'endpoint')
		assert.equal(
			config.sourceConfig.url,
			'/apps/learniq/api/hour-plans/activities',
		)
		assert.equal(config.sourceConfig.rowsPath, 'activities')
		assert.equal(config.readOnly, true)
	})

	test('reads the groups without a plan from the answer key the controller returns', () => {
		assert.equal(config.sourceConfig.notePath, 'cohortsWithoutPlanNames')
		assert.match(config.sourceConfig.noteText, /\{groups\}/)
		assert.match(
			read('lib/Service/HourPlanActivityService.php'),
			/'cohortsWithoutPlanNames'/,
		)
	})

	test('shows one column per key of the activities answer', () => {
		const keys = config.columns.map((column) => column.key)
		assert.deepEqual(keys, [
			'cohortName',
			'programmeYear',
			'courseName',
			'periodLabel',
			'contactHours',
			'otherHours',
			'activityKind',
			'teacherIds',
		])
		const controller = read('lib/Controller/HourPlanController.php')
		for (const key of keys) {
			assert.ok(
				controller.includes(`'${key}'`),
				`the CSV has no column ${key}`,
			)
		}
	})

	test('labels every activity kind the hour plan knows', () => {
		const kind = config.columns.find((column) => column.key === 'activityKind')
		assert.deepEqual(Object.keys(kind.enumLabels).sort(), [...kind.enum].sort())
	})

	test('defaults to the next school year and offers this one', () => {
		const [next, current] = config.quickFilters
		assert.equal(next.default, true)
		assert.deepEqual(next.filter, {})
		assert.deepEqual(current.filter, { academicYear: 'current' })
	})

	test('offers the five school years the old picker did, each word one the controller resolves', () => {
		const words = config.quickFilters.map((tab) => tab.filter.academicYear ?? '')
		assert.deepEqual(words, [
			'',
			'current',
			'previous',
			'two-years-ago',
			'after-next',
		])
		const controller = read('lib/Controller/HourPlanController.php')
		for (const word of words.filter((w) => w !== '')) {
			assert.ok(
				controller.includes(`'${word}'`),
				`the controller does not resolve ${word}`,
			)
		}
	})

	test('no custom component is left behind', () => {
		assert.equal(page.component, undefined)
		assert.ok(
			!fs.existsSync(path.join(ROOT, 'src/views/HourPlanActivities.vue')),
		)
		assert.ok(!read('src/registry.js').includes('HourPlanActivities'))
	})
})

describe('the export handlers', () => {
	const calls = []
	const handlers = createHourPlanActivitiesHandlers({
		generateUrl: (p) => `/index.php${p}`,
		assign: (url) => calls.push(url),
	})

	test('every header action names a handler the module provides and App.vue wires', () => {
		const app = read('src/App.vue')
		for (const action of config.headerActions) {
			assert.equal(typeof handlers[action.handler], 'function', action.handler)
		}
		assert.ok(app.includes('createHourPlanActivitiesHandlers'))
	})

	test('the next school year download sends no year', () => {
		handlers.exportNextYearActivities()
		assert.equal(calls.at(-1), `/index.php${ACTIVITIES_CSV_PATH}`)
	})

	test('the current school year download asks for the current year', () => {
		handlers.exportCurrentYearActivities()
		assert.equal(
			calls.at(-1),
			`/index.php${ACTIVITIES_CSV_PATH}?academicYear=current`,
		)
	})

	test('the download path is the route the app registers', () => {
		assert.ok(
			read('appinfo/routes.php').includes("'/api/hour-plans/activities.csv'"),
		)
	})
})
