/**
 * The alternatives of a video or audio material (WCAG 2.1 SC 1.2.1, 1.2.3
 * and 1.2.5).
 *
 * A material may name a transcript (`transcriptUrl`): a text version of what
 * is said and shown, for a learner who can neither hear nor see it. A video
 * may also name a version with audio description (`describedVersionUrl`): a
 * voice tells what is shown, for a learner who cannot see it. The lesson
 * player links each one under the material; a material without them gets no
 * link.
 *
 * Plain ES module so it is importable from the Node test runner, same pattern
 * as `src/utils/captionTrack.js`.
 *
 * @spec openspec/changes/own-conformance-record-passes-wcag-aa/specs/accessibility-evidence/spec.md#requirement-a-video-material-carries-a-transcript-and-a-described-version
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

/**
 * The trimmed address in a field, or an empty string.
 *
 * @param {unknown} value The stored value.
 * @return {string} The address.
 */
function address(value) {
	return typeof value === 'string' ? value.trim() : ''
}

/**
 * The links to a material's alternatives, in the order the player shows them.
 *
 * @param {object|null|undefined} material The Material object.
 * @param {{transcript: string, described: string}} labels The link texts.
 * @return {Array<{kind: string, href: string, label: string}>} The links, empty when there are none.
 *
 * @spec openspec/changes/own-conformance-record-passes-wcag-aa/specs/accessibility-evidence/spec.md#requirement-a-video-material-carries-a-transcript-and-a-described-version
 */
export function mediaAlternatives(material, labels = { transcript: 'Transcript', described: 'Version with audio description' }) {
	const links = []
	const transcript = address(material?.transcriptUrl)
	if (transcript !== '') {
		links.push({ kind: 'transcript', href: transcript, label: labels.transcript })
	}
	const described = address(material?.describedVersionUrl)
	if (described !== '' && material?.kind === 'video') {
		links.push({ kind: 'described', href: described, label: labels.described })
	}
	return links
}
