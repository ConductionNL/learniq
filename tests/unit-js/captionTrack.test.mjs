// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// Unit tests for the captions track of a video material (WCAG 2.1 SC 1.2.2).
// Run via `node --test tests/unit-js/`.

import assert from 'node:assert/strict'
import { test } from 'node:test'
import { captionTrack, DEFAULT_CAPTIONS_LANGUAGE } from '../../src/utils/captionTrack.js'

test('captionTrack: a material with a captions file gets a captions track in its language', () => {
	const track = captionTrack(
		{ kind: 'video', captionsUrl: 'https://media.example/les1.nl.vtt', captionsLanguage: 'en' },
		(lang) => `Captions (${lang})`,
	)
	assert.deepEqual(track, { kind: 'captions', src: 'https://media.example/les1.nl.vtt', srclang: 'en', label: 'Captions (en)' })
})

test('captionTrack: a captions file without a language is Dutch', () => {
	const track = captionTrack({ captionsUrl: ' /f/les1.vtt ', captionsLanguage: '' })
	assert.equal(track.src, '/f/les1.vtt')
	assert.equal(track.srclang, DEFAULT_CAPTIONS_LANGUAGE)
	assert.equal(track.label, 'nl')
})

test('captionTrack: no captions file, no track', () => {
	assert.equal(captionTrack({ kind: 'video', url: 'https://media.example/les1.mp4' }), null)
	assert.equal(captionTrack({ captionsUrl: '   ' }), null)
	assert.equal(captionTrack({ captionsUrl: null }), null)
	assert.equal(captionTrack(null), null)
	assert.equal(captionTrack(undefined), null)
})
