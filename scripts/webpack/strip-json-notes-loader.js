// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * Webpack loader: drop the developer notes from the app's own JSON before it
 * is bundled.
 *
 * The manifests, the manifest.d fragments and the menu layouts carry `_note`
 * keys (`_note`, `_note_x`, ...) that explain a decision to the next
 * developer. Nothing reads them at runtime, yet every page load downloaded and
 * parsed them as part of learniq-main.js (about 130 KB). The files in src/
 * keep their notes; only the bundled copy is without them.
 *
 * @param {string} source The JSON file's text.
 * @return {string} The same JSON without `_note*` keys.
 */
module.exports = function stripJsonNotes(source) {
	return JSON.stringify(stripNotes(JSON.parse(source)))
}

/**
 * A copy of a JSON value without `_note*` keys at any depth.
 *
 * @param {unknown} value A parsed JSON value.
 * @return {unknown} The value without notes.
 */
function stripNotes(value) {
	if (Array.isArray(value)) {
		return value.map(stripNotes)
	}
	if (value !== null && typeof value === 'object') {
		const out = {}
		for (const [key, child] of Object.entries(value)) {
			if (!key.startsWith('_note')) {
				out[key] = stripNotes(child)
			}
		}
		return out
	}
	return value
}

module.exports.stripNotes = stripNotes
