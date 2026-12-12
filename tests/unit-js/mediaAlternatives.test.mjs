// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// Unit tests for the transcript and audio-described version of a material
// (WCAG 2.1 SC 1.2.1, 1.2.3 and 1.2.5). Run via `node --test tests/unit-js/`.

import assert from 'node:assert/strict'
import { test } from 'node:test'
import { mediaAlternatives } from '../../src/utils/mediaAlternatives.js'

const labels = { transcript: 'Transcript', described: 'Version with audio description' }

test('mediaAlternatives: a video with both gets the transcript first, then the described version', () => {
	const links = mediaAlternatives({
		kind: 'video',
		transcriptUrl: ' https://media.example/les1.html ',
		describedVersionUrl: 'https://media.example/les1.ad.mp4',
	}, labels)
	assert.deepEqual(links, [
		{ kind: 'transcript', href: 'https://media.example/les1.html', label: 'Transcript' },
		{ kind: 'described', href: 'https://media.example/les1.ad.mp4', label: 'Version with audio description' },
	])
})

test('mediaAlternatives: a transcript alone is linked for any kind', () => {
	assert.deepEqual(mediaAlternatives({ kind: 'link', transcriptUrl: '/f/podcast.txt' }, labels), [
		{ kind: 'transcript', href: '/f/podcast.txt', label: 'Transcript' },
	])
})

test('mediaAlternatives: a described version only belongs to a video', () => {
	assert.deepEqual(mediaAlternatives({ kind: 'reading', describedVersionUrl: 'https://media.example/x.mp4' }, labels), [])
})

test('mediaAlternatives: no alternatives, no links', () => {
	assert.deepEqual(mediaAlternatives({ kind: 'video', url: 'https://media.example/les1.mp4' }, labels), [])
	assert.deepEqual(mediaAlternatives({ kind: 'video', transcriptUrl: '  ', describedVersionUrl: null }, labels), [])
	assert.deepEqual(mediaAlternatives(null, labels), [])
})
