#!/usr/bin/env node
// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// build-l10n-js.js — generate l10n/<locale>.js and l10n/<locale>.json from
// the source catalogue l10n/source/<locale>.json.
//
// WHY THIS EXISTS
//
//   Nextcloud loads a locale catalogue in TWO formats and neither substitutes
//   for the other:
//
//     l10n/<locale>.json — read server-side by PHP `$l->t()`.
//     l10n/<locale>.js   — an `OC.L10N.register(<appId>, {…}, <pluralForm>)`
//                          call, the ONLY thing the browser ever sees. Raw
//                          JSON is not served from an app directory at all:
//                          `/custom_apps/humaniq/l10n/nl.json` is a 404.
//
//   Both are generated from l10n/source/<locale>.json, the one file a human
//   edits. The server's l10n/<locale>.json holds only the BACKEND SLICE: the
//   keys scripts/backend-l10n-keys.js finds in the server tree, minus every
//   entry equal to its own key (PHP's t() and n() fall back to the key). PHP
//   decodes the whole file the first time a request translates one learniq
//   string, and every Today tile, portal page and mail learniq words on the
//   server does. Decision: FINISH-ORDER.md DECISIONS, 29 Nov 2026, "fleet
//   backend l10n catalogue size", option (a); dossiq #8138/#8140 and portaliq
//   #3537 did the same. Nextcloud lists an app's languages from the *.json
//   files directly in l10n/, so l10n/source/ is never read as a language.
//
//   The pair was hand-maintained, which is exactly the shape of drift the
//   parity guard exists to catch: a key added to the .json and forgotten in
//   the .js renders in English for every browser while every server-rendered
//   string is Dutch, and nothing throws. Deriving the .js removes the chance
//   to forget.
//
//   `npm run check:l10n` still asserts the two carry identical pairs — this
//   script makes that assertion cheap to satisfy rather than replacing it.
//
// EVERY locale in l10n/ is generated, not just en/nl. larpinq ships 37 locale
// catalogues and had .js for none of them, so 35 languages' translations were
// unreachable on top of the two this script was first written for.
//
// pluralForm: taken from the catalogue when it declares one. When it does not,
// the fallback is the two-form rule `nplurals=2; plural=(n != 1);` — which is
// what every generated catalogue in this fleet already carries, including for
// languages that genuinely have more forms (cs, pl, ru). That is a known
// simplification, not a verified per-language rule: a catalogue that starts
// using plural strings in such a language needs its real rule declared in the
// JSON, which this script will then honour.
//
// Usage:
//   node scripts/build-l10n-js.js            (npm run l10n:build)
//   node scripts/build-l10n-js.js --check    exit 1 if any generated file is stale
//
// Exit codes:
//   0 — every .js written (or already current, under --check)
//   1 — a catalogue is malformed, or --check found a stale .js

'use strict'

const {
	libraryEntries,
} = require('@conduction/nextcloud-vue/scripts/library-l10n-entries.js')
const fs = require('fs')
const path = require('path')

const REPO_ROOT = path.resolve(__dirname, '..')

/** Fallback when a catalogue declares no pluralForm — see the header note. */
const DEFAULT_PLURAL_FORM = 'nplurals=2; plural=(n != 1);'
const L10N_DIR = path.join(REPO_ROOT, 'l10n')
const SOURCE_DIR = path.join(L10N_DIR, 'source')

/**
 * The app id the browser catalogue must register under. Read from
 * appinfo/info.xml rather than hard-coded: this app has already been renamed
 * once (hrmq -> humaniq), and a catalogue registered under the old id is
 * silently ignored by `t()` — every string falls back to its English key with
 * no error anywhere.
 *
 * @return {string} the <id> declared in appinfo/info.xml
 */
function appId() {
	const xml = fs.readFileSync(path.join(REPO_ROOT, 'appinfo', 'info.xml'), 'utf8')
	const match = xml.match(/<id>([^<]+)<\/id>/)
	if (match === null) {
		console.error('appinfo/info.xml declares no <id>')
		process.exit(1)
	}
	return match[1].trim()
}

/**
 * Render one catalogue as the `OC.L10N.register` call the browser expects.
 *
 * @param {string} id - the app id to register under
 * @param {object} translations - key -> translation
 * @param {string} pluralForm - the catalogue's gettext plural rule
 * @return {string} the .js file body
 */
function renderJs(id, translations, pluralForm) {
	const body = Object.keys(translations)
		.map(
			(key) =>
				`        ${JSON.stringify(key)}: ${JSON.stringify(translations[key])}`,
		)
		.join(',\n')
	return [
		'OC.L10N.register(',
		`    ${JSON.stringify(id)},`,
		'    {',
		body,
		'    },',
		`    ${JSON.stringify(pluralForm)}`,
		')',
		'',
	].join('\n')
}

/**
 * The entries the browser needs from one catalogue. For English that is
 * every entry whose value differs from its key: `t()` already answers a key
 * that is not in the catalogue with the key itself, so an identity entry
 * costs bytes on every page and changes nothing (PERF-HANDOFF "all apps";
 * learniq's en.js was 560 KB). source/en.json stays complete: the parity
 * guard and the schema-string checks read the full key list there.
 *
 * @param {string} locale - the catalogue's locale
 * @param {object} translations - key -> translation
 * @return {object} the entries to ship in the .js
 */
function browserEntries(locale, translations) {
	if (locale !== 'en') {
		return translations
	}
	return Object.fromEntries(
		Object.entries(translations).filter(([key, value]) => value !== key),
	)
}

/**
 * Whether an entry renders the same as having no entry: a string equal to its
 * key, or a plural `_<singular>_::_<plural>_` whose forms are exactly that
 * singular and plural (PHP's n() falls back to them).
 *
 * @param {string} key - the catalogue key
 * @param {string|string[]} value - its translation
 * @return {boolean} true when dropping the entry changes nothing PHP renders
 */
function isIdentity(key, value) {
	if (typeof value === 'string') {
		return value === key
	}
	const plural = /^_(.*)_::_(.*)_$/s.exec(key)
	return (
		plural !== null
		&& Array.isArray(value)
		&& value.length === 2
		&& value[0] === plural[1]
		&& value[1] === plural[2]
	)
}

/**
 * The entries the server needs from one catalogue: the backend keys only,
 * without the entries that equal their key.
 *
 * @param {object} translations - key -> translation (the source catalogue)
 * @param {Set<string>} backendKeys - the keys the server tree can translate
 * @return {object} key -> translation, as PHP reads it
 */
function backendEntries(translations, backendKeys) {
	const kept = {}
	for (const key of Object.keys(translations)) {
		if (backendKeys.has(key) && !isIdentity(key, translations[key])) {
			kept[key] = translations[key]
		}
	}
	return kept
}

/**
 * Render the server catalogue, in the layout the source uses.
 *
 * @param {object} doc - the source document (its fields other than `translations` are kept)
 * @param {object} translations - key -> translation
 * @return {string} the .json file body
 */
function renderBackendJson(doc, translations) {
	return JSON.stringify({ ...doc, translations }, null, 4) + '\n'
}

/**
 * Write (or, under --check, compare) every generated catalogue.
 */
function main() {
	const check = process.argv.includes('--check')
	const id = appId()
	const stale = []

	// Per locale, from that locale's own keys: a catalogue can carry a key
	// English lacks (628 in nl on 4 Dec 2026, 68 of them server literals), and
	// PHP translates it all the same, so the English key list is not enough.
	const backend = require('./backend-l10n-keys.js')
	const { literals } = backend.scan(REPO_ROOT)

	const locales = fs
		.readdirSync(SOURCE_DIR)
		// Only a file NAMED like a locale is a catalogue: `nl.json`, `prs.json`,
		// `en_US.json`. Two files in l10n/ are not, and each once broke this
		// script by being read as a locale with no `translations` key:
		// `.schema-l10n-baseline.json` (the schema-string ratchet) and
		// `ai-translated.json` (the keys whose Dutch value an AI wrote and no
		// human has reviewed yet, see docs/Technical/ai-translated-catalogue.md).
		.filter((f) => /^[a-z]{2,3}(_[A-Z]{2})?\.json$/.test(f))
		.map((f) => f.slice(0, -5))
		.sort()
	if (locales.length === 0) {
		console.error(
			'l10n/source/ holds no <locale>.json catalogue to generate from',
		)
		process.exit(1)
	}

	for (const locale of locales) {
		const jsonFile = path.join(SOURCE_DIR, `${locale}.json`)
		const jsFile = path.join(L10N_DIR, `${locale}.js`)
		const backendFile = path.join(L10N_DIR, `${locale}.json`)

		let doc
		try {
			doc = JSON.parse(fs.readFileSync(jsonFile, 'utf8'))
		} catch (error) {
			console.error(
				`l10n/source/${locale}.json does not parse: ${error.message}`,
			)
			process.exit(1)
		}
		if (doc.translations === undefined) {
			console.error(`l10n/source/${locale}.json is missing "translations"`)
			process.exit(1)
		}

		const backendKeys = new Set(
			backend.backendKeys(Object.keys(doc.translations), literals),
		)
		const kept = backendEntries(doc.translations, backendKeys)
		const renderedBackend = renderBackendJson(doc, kept)
		const currentBackend = fs.existsSync(backendFile)
			? fs.readFileSync(backendFile, 'utf8')
			: null
		if (currentBackend === renderedBackend) {
			console.log(
				`  ✓ l10n/${locale}.json up to date (${Object.keys(kept).length} keys)`,
			)
		} else if (check) {
			stale.push(`l10n/${locale}.json`)
		} else {
			fs.writeFileSync(backendFile, renderedBackend)
			console.log(
				`  ✎ l10n/${locale}.json written (${Object.keys(kept).length} keys)`,
			)
		}

		// The library's strings ride in the app's own catalogue, so Nextcloud
		// serves only the reader's language and nothing is bundled. The app wins
		// on a shared key, also where its entry is an identity one that
		// browserEntries drops: in English the app's key is its own text.
		const library = libraryEntries(locale)
		for (const key of Object.keys(doc.translations)) {
			delete library[key]
		}
		const rendered = renderJs(
			id,
			{ ...library, ...browserEntries(locale, doc.translations) },
			doc.pluralForm || DEFAULT_PLURAL_FORM,
		)
		const current = fs.existsSync(jsFile)
			? fs.readFileSync(jsFile, 'utf8')
			: null

		if (current === rendered) {
			console.log(
				`  ✓ l10n/${locale}.js up to date (${Object.keys(doc.translations).length} keys)`,
			)
			continue
		}
		if (check) {
			stale.push(`l10n/${locale}.js`)
			continue
		}
		fs.writeFileSync(jsFile, rendered)
		console.log(
			`  ✎ l10n/${locale}.js written (${Object.keys(doc.translations).length} keys)`,
		)
	}

	if (stale.length > 0) {
		console.error('')
		console.error(`Stale generated catalogue: ${stale.join(', ')}`)
		console.error(
			'Edit l10n/source/<locale>.json only, then run `npm run l10n:build` and commit the result.',
		)
		process.exit(1)
	}
}

if (require.main === module) {
	main()
}

module.exports = { backendEntries, browserEntries, isIdentity, renderJs }
