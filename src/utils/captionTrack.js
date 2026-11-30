/**
 * The captions track of a video material (WCAG 2.1 SC 1.2.2, captions for
 * prerecorded video).
 *
 * A video material may name a WebVTT captions file (`captionsUrl`) and its
 * language (`captionsLanguage`, default Dutch). The lesson player renders it
 * as a `<track kind="captions">` that is on by default, so a learner who
 * cannot hear the video reads it. A material without a captions file gets no
 * track.
 *
 * Plain ES module so it is importable from the Node test runner, same pattern
 * as `src/utils/cmi5Launch.js`.
 *
 * @spec openspec/changes/own-conformance-record-passes-wcag-aa/specs/accessibility-evidence/spec.md#requirement-a-video-material-carries-its-captions
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

/** The language a captions file is in when the material names none. */
export const DEFAULT_CAPTIONS_LANGUAGE = 'nl'

/**
 * The `<track>` attributes for a material's captions, or null when it has none.
 *
 * @param {object|null|undefined} material The Material object.
 * @param {(lang: string) => string} [labelFor] Names a language for the track menu.
 * @return {{kind: string, src: string, srclang: string, label: string}|null}
 *
 * @spec openspec/changes/own-conformance-record-passes-wcag-aa/specs/accessibility-evidence/spec.md#requirement-a-video-material-carries-its-captions
 */
export function captionTrack(material, labelFor = (lang) => lang) {
	const src = typeof material?.captionsUrl === 'string' ? material.captionsUrl.trim() : ''
	if (src === '') {
		return null
	}
	const raw = typeof material.captionsLanguage === 'string' ? material.captionsLanguage.trim() : ''
	const srclang = raw === '' ? DEFAULT_CAPTIONS_LANGUAGE : raw
	return { kind: 'captions', src, srclang, label: labelFor(srclang) }
}
