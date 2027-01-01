// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2027 Conduction B.V.
//
// The campaign results page is manifest config: a detail page that reads one
// record from learniq's staff-only results endpoint and shows its three
// figures as stat tiles. Run via `node --test tests/unit-js/`.

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { test } from 'node:test'
import { fileURLToPath } from 'node:url'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')
const progress = JSON.parse(readFileSync(resolve(root, 'src/manifest.d/progress.json'), 'utf8'))
const pages = progress.pages
const page = pages.find((p) => p.id === 'EvaluationCampaignResults')

test('the results page is a detail page over the results endpoint, not a custom page', () => {
	assert.ok(page, 'EvaluationCampaignResults is declared')
	assert.equal(page.type, 'detail')
	assert.equal(page.component, undefined)
	assert.equal(page.route, '/course-evaluation/campaigns/:id/results')
	assert.equal(page.config.entitySource, 'endpoint')
	assert.equal(page.config.sourceConfig.url, '/apps/learniq/api/evaluations/campaigns/{id}/results')
})

test('it shows invitations, responses and the mean, with the mean withheld text', () => {
	const stats = page.config.widgets.filter((w) => w.type === 'stat')
	assert.deepEqual(stats.map((w) => w.content.objectField), ['invitationCount', 'responseCount', 'meanOverallScore'])
	const mean = stats.find((w) => w.content.objectField === 'meanOverallScore')
	assert.equal(mean.content.emptyText, 'Shown from 5 answers, so nobody can be recognised.')
})

test('the campaign page still opens it', () => {
	const campaign = pages.find((p) => (p.config?.headerActions || []).some((a) => a.id === 'campaign-results'))
	assert.ok(campaign, 'a page carries the Results header action')
	const action = campaign.config.headerActions.find((a) => a.id === 'campaign-results')
	assert.equal(action.target, '/course-evaluation/campaigns/@objectId/results')
})

test('the custom view is gone', () => {
	const registry = readFileSync(resolve(root, 'src/registry.js'), 'utf8')
	assert.ok(!registry.includes('EvaluationCampaignResultsView'))
})
