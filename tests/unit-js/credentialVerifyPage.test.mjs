// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The public certificate page, as a browser sees it: what the page says for a
// valid, an expired, a revoked and an unknown certificate, through the
// component's own computed properties with a stubbed axios.
//
// @spec openspec/specs/certification/spec.md#scenario-someone-opens-a-link-they-were-given
// @spec openspec/specs/certification/spec.md#scenario-a-revoked-certificate-in-the-browser
// @spec openspec/specs/certification/spec.md#scenario-an-expired-certificate-in-the-browser
// @spec openspec/specs/certification/spec.md#scenario-an-unknown-id-in-the-browser

import assert from 'node:assert/strict'
import { test } from 'node:test'
import { instanceOf, loadSfc } from './support/loadSfc.mjs'

const http = { answer: null }
const component = await loadSfc('src/views/CredentialVerifyPage.vue', {
	'@nextcloud/axios': {
		default: {
			get: async () => {
				if (http.answer instanceof Error) throw http.answer
				return http.answer
			},
		},
	},
	'@nextcloud/router': { generateUrl: (path, vars) => path.replace('{id}', vars.id) },
	'@nextcloud/l10n': { translate: (app, text, vars) => text.replace(/\{(\w+)\}/g, (w, k) => (vars && k in vars ? vars[k] : w)) },
})

/**
 * The page after it opened a link and the route answered.
 *
 * @param {number} status The HTTP status.
 * @param {object|null} data The JSON body.
 * @return {Promise<object>} The page instance.
 */
async function opened(status, data) {
	http.answer = status >= 400 ? Object.assign(new Error('failed'), { response: { status, data } }) : { status, data }
	const vm = instanceOf(component, { credentialId: 'c1' })
	await component.created.call(vm)
	return vm
}

const holder = { title: 'Certificaat rekenen 2F', holderName: 'Fenna de Jong', issuerName: 'De Regenboog', issuedAt: '2026-06-01' }
const labels = (vm) => Object.fromEntries(vm.details.map((row) => [row.label, row.value]))

test('a valid certificate says it is real and valid with the title, the name and the four checks', async () => {
	const vm = await opened(200, { valid: true, expiresAt: null, ...holder })
	assert.equal(vm.headline, 'Real and valid')
	assert.equal(vm.tone, 'success')
	assert.equal(labels(vm).Certificate, 'Certificaat rekenen 2F')
	assert.equal(labels(vm)['Issued to'], 'Fenna de Jong')
	assert.equal(labels(vm)['Issued by'], 'De Regenboog')
	assert.equal(labels(vm)['Valid until'], 'No end date')
	assert.deepEqual(vm.checkRows.map((row) => [row.id, row.outcome]), [
		['signature', 'passed'], ['notRevoked', 'passed'], ['notExpired', 'passed'], ['unchanged', 'passed'],
	])
	assert.ok(vm.checkRows.every((row) => row.sentence.length > 0))
})

test('an expired certificate says it is no longer valid and keeps the expiry date, title and name', async () => {
	const vm = await opened(200, { valid: false, expiresAt: '2026-09-01', ...holder })
	assert.equal(vm.headline, 'No longer valid')
	assert.match(vm.explanation, /^This certificate is real, but it expired on .*2026/)
	assert.equal(labels(vm).Certificate, 'Certificaat rekenen 2F')
	assert.equal(labels(vm)['Issued to'], 'Fenna de Jong')
	assert.notEqual(labels(vm)['Valid until'], 'No end date')
	assert.equal(vm.checkRows.find((row) => row.id === 'notExpired').outcome, 'failed')
})

test('a revoked certificate says it is no longer valid with the date and shows no title or name', async () => {
	const vm = await opened(200, { valid: false, revokedAt: '2026-10-02', revocationReason: 'issued in error', ...holder })
	assert.equal(vm.headline, 'No longer valid')
	assert.match(vm.explanation, /revoked this certificate on .*2026\. Reason: issued in error$/)
	assert.deepEqual(vm.details, [])
	assert.ok(!JSON.stringify(vm.details).includes('Fenna'))
})

test('an unknown id says no certificate was found and shows no title and no name', async () => {
	const vm = await opened(404, null)
	assert.equal(vm.headline, 'No certificate found')
	assert.deepEqual(vm.details, [])
	assert.equal(vm.verdict.checks, null)
})
