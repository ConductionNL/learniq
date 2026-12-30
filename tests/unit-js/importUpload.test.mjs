// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The import upload helpers the course import screens share, tested on their
// own: the state a picked file leaves, the empty state, the entries of a
// report by outcome, and the file post with its request token and the
// server's own error words. Only `fetch` and the request token are stand-ins.
//
// @spec openspec/specs/course-management/spec.md
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).

import assert from 'node:assert/strict'
import { afterEach, test } from 'node:test'
import {
	emptyImportState,
	entriesWithOutcome,
	pickedFileState,
	postImportFile,
} from '../../src/utils/importUpload.js'

const realFetch = globalThis.fetch
const realWindow = globalThis.window

afterEach(() => {
	globalThis.fetch = realFetch
	globalThis.window = realWindow
})

test('a picked file becomes the selected file and its name, and clears an earlier upload error', () => {
	const file = { name: 'course.zip' }

	assert.deepEqual(pickedFileState({ target: { files: [file] } }), {
		selectedFile: file,
		selectedFileName: 'course.zip',
		uploadError: null,
	})
})

test('picking nothing leaves no file and no name', () => {
	const none = { selectedFile: null, selectedFileName: '', uploadError: null }

	assert.deepEqual(pickedFileState({ target: { files: [] } }), none)
	assert.deepEqual(pickedFileState({ target: {} }), none)
})

test('the empty import state has no report, no file, every outcome shown and no error', () => {
	assert.deepEqual(emptyImportState(), {
		report: null,
		selectedFile: null,
		selectedFileName: '',
		outcomeFilter: 'all',
		uploadError: null,
	})
	assert.notEqual(emptyImportState(), emptyImportState())
})

test('entriesWithOutcome lists every entry for all, only the matching ones otherwise, none without a report', () => {
	const report = {
		entries: [
			{ id: 1, outcome: 'created' },
			{ id: 2, outcome: 'skipped' },
			{ id: 3, outcome: 'created' },
		],
	}

	assert.equal(entriesWithOutcome(report, 'all').length, 3)
	assert.deepEqual(entriesWithOutcome(report, 'created').map((e) => e.id), [1, 3])
	assert.deepEqual(entriesWithOutcome(report, 'failed'), [])
	assert.deepEqual(entriesWithOutcome(null, 'all'), [])
	assert.deepEqual(entriesWithOutcome({}, 'created'), [])
})

test('postImportFile posts the form with the request token and answers the report', async () => {
	globalThis.window = { OC: { requestToken: 'tok-1' } }
	const seen = []
	globalThis.fetch = async (url, options) => {
		seen.push({ url, options })
		return { ok: true, status: 200, json: async () => ({ entries: [] }) }
	}
	const form = { marker: 'form' }

	assert.deepEqual(await postImportFile('/import', form), { entries: [] })
	assert.equal(seen[0].options.method, 'POST')
	assert.deepEqual(seen[0].options.headers, { 'OCS-APIREQUEST': 'true', requesttoken: 'tok-1' })
	assert.equal(seen[0].options.body, form)
})

test('postImportFile sends an empty token when Nextcloud has none', async () => {
	globalThis.window = {}
	let headers
	globalThis.fetch = async (url, options) => {
		headers = options.headers
		return { ok: true, status: 200, json: async () => ({}) }
	}

	await postImportFile('/import', {})

	assert.equal(headers.requesttoken, '')
})

test('postImportFile throws the server\'s own error, else the status', async () => {
	globalThis.window = {}
	globalThis.fetch = async () => ({ ok: false, status: 422, json: async () => ({ error: 'Not a course package' }) })
	await assert.rejects(postImportFile('/import', {}), { message: 'Not a course package' })

	globalThis.fetch = async () => ({ ok: false, status: 500, json: async () => ({}) })
	await assert.rejects(postImportFile('/import', {}), { message: 'Import failed: 500' })
})
