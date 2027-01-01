// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2027 Conduction B.V.
//
// The enrolment forecast is manifest config: an index over the scenarios, and
// a scenario page where every function of the old page has a home (edit the
// rates and the intake, compute, read the forecast, export CSV), each over an
// endpoint that exists in appinfo/routes.php.
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { test } from 'node:test'
import { fileURLToPath } from 'node:url'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')
const fragment = JSON.parse(readFileSync(resolve(root, 'src/manifest.d/progress.json'), 'utf8'))
const list = fragment.pages.find((p) => p.id === 'EnrolmentForecast')
const detail = fragment.pages.find((p) => p.id === 'EnrolmentForecastDetail')
const routes = readFileSync(resolve(root, 'appinfo/routes.php'), 'utf8')

test('the forecast is an index page over the scenarios, not a routed custom page', () => {
	assert.equal(list.type, 'index')
	assert.equal(list.route, '/reports/enrolment-forecast')
	assert.equal(list.component, undefined)
	assert.equal(list.config.schema, 'enrolment-forecast')
	assert.equal(list.config.rowRoute, 'EnrolmentForecastDetail')
})

test('a scenario page edits the rates and the intake through the matrix endpoint', () => {
	assert.equal(detail.type, 'detail')
	for (const part of ['rates', 'intake']) {
		const widget = detail.config.widgets.find((w) => w.id === `forecast-${part}`)
		assert.equal(widget.type, 'data-matrix')
		assert.equal(widget.content.source.url, `/apps/learniq/api/enrolment-forecasts/matrix/${part}`)
		assert.equal(widget.content.source.params.scenario, '@objectId')
		assert.equal(widget.content.save.method, 'PUT')
		assert.equal(widget.content.save.payload.row, '{object.row}')
		assert.equal(widget.content.cells.valueField, 'value')
	}
})

test('the scenario page computes, shows and exports the forecast', () => {
	const compute = detail.config.headerActions.find((a) => a.id === 'compute')
	assert.equal(compute.type, 'api-call')
	assert.equal(compute.url, '/apps/learniq/api/enrolment-forecasts/@objectId/compute')
	const exportCsv = detail.config.headerActions.find((a) => a.id === 'export-csv')
	assert.equal(exportCsv.href, '/apps/learniq/api/enrolment-forecasts/@objectId/export.csv')
	for (const part of ['years', 'subjects']) {
		const widget = detail.config.widgets.find((w) => w.id === `forecast-${part}`)
		assert.equal(widget.content.readOnly, true)
		assert.equal(widget.content.source.url, `/apps/learniq/api/enrolment-forecasts/matrix/${part}`)
	}
})

test('every endpoint the pages call is a route', () => {
	assert.match(routes, /'enrolmentForecast#compute', 'url' => '\/api\/enrolment-forecasts\/\{id\}\/compute', 'verb' => 'POST'/)
	assert.match(routes, /'enrolmentForecastMatrix#matrix', 'url' => '\/api\/enrolment-forecasts\/matrix\/\{part\}', 'verb' => 'GET', 'requirements' => \['part' => 'rates\|intake\|years\|subjects'\]/)
	assert.match(routes, /'enrolmentForecastMatrix#saveCell', 'url' => '\/api\/enrolment-forecasts\/matrix\/\{part\}', 'verb' => 'PUT', 'requirements' => \['part' => 'rates\|intake'\]/)
	assert.match(routes, /'enrolmentForecastExport#export', 'url' => '\/api\/enrolment-forecasts\/\{id\}\/export\.csv', 'verb' => 'GET'/)
})
