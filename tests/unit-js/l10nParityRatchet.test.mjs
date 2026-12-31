// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The l10n parity gate holds the line on every PR: a new English string without
// its Dutch value fails, and a locale that drops a translation fails, each
// naming what is wrong. These tests run the real gate
// (tests/l10n/check-l10n-parity.js --ratchet) in a throwaway app directory.
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).
//
// @spec openspec/specs/i18n-locale-parity/spec.md#requirement-every-shipped-locale-must-be-checked-for-key-parity-against-the-english-source-on-every-pr

import assert from 'node:assert/strict'
import { spawnSync } from 'node:child_process'
import { mkdirSync, mkdtempSync, rmSync, writeFileSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import { after, before, test } from 'node:test'

const GATE = new URL('../l10n/check-l10n-parity.js', import.meta.url).pathname

let app

/**
 * Write a locale's server catalogue and browser catalogue.
 *
 * @param {string} locale The locale code.
 * @param {object} translations The translated keys.
 * @return {void}
 */
function writeLocale(locale, translations) {
	writeFileSync(join(app, 'l10n/source', `${locale}.json`), JSON.stringify({ translations }))
	writeFileSync(
		join(app, 'l10n', `${locale}.js`),
		`OC.L10N.register('demo', ${JSON.stringify(translations)}, 'nplurals=2; plural=(n != 1);');\n`,
	)
}

/**
 * Run the gate in the throwaway app.
 *
 * @param {string[]} args The gate's arguments.
 * @return {{status: number, out: string}} The exit code and everything printed.
 */
function gate(...args) {
	const run = spawnSync(process.execPath, [GATE, ...args], {
		cwd: app,
		encoding: 'utf8',
		env: { ...process.env, L10N_REQUIRED_LOCALES: 'nl,de', L10N_STRICT_LOCALES: 'nl' },
	})
	return { status: run.status, out: run.stdout + run.stderr }
}

before(() => {
	app = mkdtempSync(join(tmpdir(), 'l10n-parity-'))
	mkdirSync(join(app, 'l10n/source'), { recursive: true })
	writeFileSync(join(app, 'package.json'), JSON.stringify({ name: 'demo' }))
})

after(() => {
	rmSync(app, { recursive: true, force: true })
})

/**
 * Put the app at full parity and record it as the baseline.
 *
 * @return {void}
 */
function atBaseline() {
	const english = { Save: 'Save', Cancel: 'Cancel' }
	writeLocale('en', english)
	writeLocale('nl', { Save: 'Opslaan', Cancel: 'Annuleren' })
	writeLocale('de', { Save: 'Speichern', Cancel: 'Abbrechen' })
	assert.equal(gate('--update').status, 0)
	assert.equal(gate('--ratchet').status, 0, 'the unchanged tree sits at its baseline')
}

test('Scenario "A new English string ships without a Dutch translation": the gate fails and names the key and the locale', () => {
	atBaseline()
	writeLocale('en', { Save: 'Save', Cancel: 'Cancel', 'Delete case': 'Delete case' })
	writeLocale('de', { Save: 'Speichern', Cancel: 'Abbrechen', 'Delete case': 'Fall löschen' })

	const { status, out } = gate('--ratchet')

	assert.equal(status, 1)
	assert.match(out, /backend \(\.json\) nl: 1 English key\(s\) with no nl translation/)
	assert.match(out, /"Delete case"/)
})

test('Scenario "A new English string ships without a Dutch translation": a tree whose baseline was rewritten passes', () => {
	atBaseline()
	writeLocale('en', { Save: 'Save', Cancel: 'Cancel', 'Delete case': 'Delete case' })
	writeLocale('nl', { Save: 'Opslaan', Cancel: 'Annuleren', 'Delete case': 'Zaak verwijderen' })
	writeLocale('de', { Save: 'Speichern', Cancel: 'Abbrechen' })
	assert.equal(gate('--update').status, 0)

	assert.equal(gate('--ratchet').status, 0, 'a recorded tree passes')
})

test('Scenario "The full locale set is validated, not just the primary NL locale": a non-strict locale that loses a translation fails and is named', () => {
	atBaseline()
	writeLocale('de', { Save: 'Speichern' })

	const { status, out } = gate('--ratchet')

	assert.equal(status, 1)
	assert.match(out, /backend \(\.json\) de: translates 1 English key\(s\), baseline 2 \(1 lost\)/)
	assert.match(out, /frontend \(\.js\) de: translates 1 English key\(s\), baseline 2 \(1 lost\)/)
	assert.doesNotMatch(out, / nl: /, 'the untouched Dutch locale is not blamed')
})

test('Scenario "The full locale set is validated, not just the primary NL locale": a locale that gains a translation fails until the tighter baseline is committed', () => {
	atBaseline()
	writeLocale('en', { Save: 'Save', Cancel: 'Cancel', Close: 'Close' })
	writeLocale('nl', { Save: 'Opslaan', Cancel: 'Annuleren', Close: 'Sluiten' })
	writeLocale('de', { Save: 'Speichern', Cancel: 'Abbrechen' })
	// Dutch is strict and already complete for the new key only after --update; de is unchanged.
	const before = gate('--ratchet')
	assert.equal(before.status, 0, 'a strict locale with no gap and an unchanged de stay at the baseline')

	writeLocale('de', { Save: 'Speichern', Cancel: 'Abbrechen', Close: 'Schließen' })
	const { status, out } = gate('--ratchet')

	assert.equal(status, 1)
	assert.match(out, /better than the baseline/)
	assert.match(out, /de: translates 3, baseline 2/)
})
