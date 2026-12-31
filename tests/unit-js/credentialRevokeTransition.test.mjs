// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The Credential lifecycle as the register declares it: only an issued
// certificate can be revoked, only HR and compliance officers can change one,
// and a revoke names a reason, which the certificate then carries. OpenRegister
// enforces the declaration, so the declaration is what is pinned here.
//
// @spec openspec/specs/certification/spec.md#scenario-an-hr-officer-revokes-with-a-reason
// @spec openspec/specs/certification/spec.md#scenario-a-revoke-without-a-reason-is-refused

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { test } from 'node:test'

const register = JSON.parse(readFileSync(new URL('../../lib/Settings/learniq_register.json', import.meta.url), 'utf8'))
const credential = register.components.schemas.Credential
const lifecycle = credential['x-openregister-lifecycle']
const revoke = lifecycle.transitions.revoke

test('an issued certificate moves to revoked and a new one starts issued', () => {
	assert.equal(lifecycle.initial, 'issued')
	assert.equal(lifecycle.property, 'lifecycle')
	assert.equal(revoke.from, 'issued')
	assert.equal(revoke.to, 'revoked')
	assert.ok(credential.properties.lifecycle.enum.includes('revoked'))
})

test('the revoke names a reason and the certificate has a field that carries it', () => {
	const input = revoke.inputs.find((candidate) => candidate.field === 'revocationReason')
	assert.ok(input, 'the revoke declares a revocationReason input')
	assert.equal(input.required, true)
	assert.equal(credential.properties.revocationReason.type, 'string')
})

test('a revoked or expired certificate has no way back to issued by a revoke', () => {
	for (const [name, transition] of Object.entries(lifecycle.transitions)) {
		const from = [].concat(transition.from)
		if (name === 'revoke') assert.deepEqual(from, ['issued'])
		assert.ok(!(from.includes('revoked') && transition.to === 'issued'), `${name} must not reopen a revoked certificate`)
	}
})

test('only HR and the compliance officers can change a certificate', () => {
	assert.deepEqual(credential.authorization.update, ['hr', 'compliance-officers'])
	assert.equal(revoke.authorization, undefined, 'the revoke adds no wider grant than update')
})
