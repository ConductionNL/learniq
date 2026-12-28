// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// Portfolio evidence, tested on its own: reading one object or a list, the
// error words a screen shows, the body of a new entry per evidence kind, the
// sources the evidence picker offers and the title of a referenced record.
// The module never touches the Nextcloud libraries, so only `fetch` is a
// stand-in.
//
// @spec openspec/specs/assignments/spec.md#scenario-a-reviewer-completes-an-assigned-peerreview
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).

import assert from 'node:assert/strict'
import { afterEach, test } from 'node:test'
import {
	PICKER_SOURCES,
	emptyEntry,
	entryBody,
	evidenceKindLabel,
	lookupList,
	lookupObject,
	portfolioLoadError,
	referencedTitle,
} from '../../src/utils/portfolioEvidence.js'

const realFetch = globalThis.fetch
const answering = (status, body) => {
	const seen = []
	globalThis.fetch = async (url, options) => {
		seen.push({ url, options })
		return { ok: status >= 200 && status < 300, status, json: async () => body }
	}
	return seen
}
const t = (app, text) => `[${app}] ${text}`

afterEach(() => {
	globalThis.fetch = realFetch
})

test('lookupObject asks for JSON as an OCS request and unwraps the object', async () => {
	const seen = answering(200, { object: { id: 'p1' } })

	assert.deepEqual(await lookupObject('/o/p1', 'Portfolio'), { id: 'p1' })
	assert.deepEqual(seen[0].options.headers, { 'OCS-APIREQUEST': 'true', Accept: 'application/json' })
})

test('lookupObject returns a bare body as it is', async () => {
	answering(200, { id: 'p2' })

	assert.deepEqual(await lookupObject('/o/p2', 'Portfolio'), { id: 'p2' })
})

test('lookupObject flags only a 404 as not found, and carries the status of every refusal', async () => {
	answering(404, {})
	await assert.rejects(lookupObject('/o/x', 'Portfolio'), (err) => {
		assert.equal(err.notFound, true)
		assert.equal(err.status, 404)
		assert.equal(err.message, 'Portfolio fetch failed: 404')
		return true
	})

	answering(403, {})
	await assert.rejects(lookupObject('/o/x', 'Portfolio'), (err) => {
		assert.equal(err.notFound, false)
		assert.equal(err.status, 403)
		return true
	})
})

test('lookupList reads results, else objects, else a bare array, else nothing', async () => {
	answering(200, { results: [{ id: 'a' }], objects: [{ id: 'b' }] })
	assert.deepEqual(await lookupList('/l'), [{ id: 'a' }])
	answering(200, { objects: [{ id: 'b' }] })
	assert.deepEqual(await lookupList('/l'), [{ id: 'b' }])
	answering(200, [{ id: 'c' }])
	assert.deepEqual(await lookupList('/l'), [{ id: 'c' }])
	answering(200, { unrelated: true })
	assert.deepEqual(await lookupList('/l'), [])
})

test('lookupList answers an empty list instead of throwing when the read is refused', async () => {
	answering(404, {})

	assert.deepEqual(await lookupList('/l'), [])
})

test('portfolioLoadError tells a missing portfolio from any other failure', () => {
	assert.equal(
		portfolioLoadError({ notFound: true }, t),
		'[learniq] This portfolio no longer exists, or you do not have access to it.',
	)
	assert.equal(
		portfolioLoadError({ notFound: false, status: 500 }, t),
		'[learniq] Failed to load portfolio. Please try again.',
	)
	assert.equal(portfolioLoadError(undefined, t), '[learniq] Failed to load portfolio. Please try again.')
})

test('evidenceKindLabel translates the six kinds and shows an unknown kind as it is', () => {
	assert.equal(evidenceKindLabel('file', t), '[learniq] File')
	assert.equal(evidenceKindLabel('submission', t), '[learniq] Submission')
	assert.equal(evidenceKindLabel('werkproces-assessment', t), '[learniq] Werkproces assessment')
	assert.equal(evidenceKindLabel('external-training-record', t), '[learniq] External training record')
	assert.equal(evidenceKindLabel('credential', t), '[learniq] Credential')
	assert.equal(evidenceKindLabel('reflection', t), '[learniq] Reflection')
	assert.equal(evidenceKindLabel('hologram', t), 'hologram')
})

test('entryBody writes the owner, the title and the reference field of the kind picked', () => {
	const owner = { portfolioId: 'p1', learnerId: 'l1', tenantId: 'school-a' }
	const base = { title: 'My work', sectionId: 's1', referenceId: 'ref-9', reflectionText: 'I learned' }

	assert.deepEqual(entryBody({ ...base, evidenceKind: 'submission' }, owner), {
		portfolioId: 'p1',
		learnerId: 'l1',
		title: 'My work',
		evidenceKind: 'submission',
		sectionId: 's1',
		tenant_id: 'school-a',
		submissionId: 'ref-9',
	})
	assert.equal(entryBody({ ...base, evidenceKind: 'werkproces-assessment' }, owner).werkprocesAssessmentId, 'ref-9')
	assert.equal(entryBody({ ...base, evidenceKind: 'external-training-record' }, owner).externalTrainingRecordId, 'ref-9')
	assert.equal(entryBody({ ...base, evidenceKind: 'credential' }, owner).credentialId, 'ref-9')
})

test('a reflection entry carries its text and no reference, a file entry carries neither', () => {
	const owner = { portfolioId: 'p1', learnerId: 'l1', tenantId: 'school-a' }
	const base = { title: 'T', sectionId: '', referenceId: 'ref-9', reflectionText: 'I learned' }

	const reflection = entryBody({ ...base, evidenceKind: 'reflection' }, owner)
	assert.equal(reflection.reflectionText, 'I learned')
	assert.equal('submissionId' in reflection, false)
	assert.equal(reflection.sectionId, null)

	const file = entryBody({ ...base, evidenceKind: 'file' }, owner)
	assert.equal('reflectionText' in file, false)
	assert.equal('submissionId' in file, false)
})

test('emptyEntry starts a submission with blank fields', () => {
	assert.deepEqual(emptyEntry(), {
		evidenceKind: 'submission',
		referenceId: '',
		title: '',
		sectionId: '',
		reflectionText: '',
	})
	assert.notEqual(emptyEntry(), emptyEntry())
})

test('the picker offers four sources, each filtered by the learner field its schema uses', () => {
	assert.deepEqual([...PICKER_SOURCES.keys()], ['submission', 'werkproces-assessment', 'external-training-record', 'credential'])
	assert.equal(PICKER_SOURCES.get('submission').learnerField, 'learnerIds')
	assert.equal(PICKER_SOURCES.get('werkproces-assessment').learnerField, 'learnerId')
	assert.equal(PICKER_SOURCES.get('external-training-record').learnerField, 'learnerUserId')
	assert.equal(PICKER_SOURCES.get('credential').learnerField, 'learnerUserId')
})

test('each picker source labels a record, falling back as the screen expects', () => {
	const label = (kind, record) => PICKER_SOURCES.get(kind).label(record)

	assert.equal(label('submission', { assignmentId: 'a1', feedbackText: 'Good' }), 'a1 — Good')
	assert.equal(label('submission', { assignmentId: 'a1', id: 'r1' }), 'a1')
	assert.equal(label('submission', { id: 'r1' }), 'r1')
	assert.equal(label('werkproces-assessment', { werkprocesLabel: 'Lab', werkprocesCode: 'W1', id: 'r1' }), 'Lab')
	assert.equal(label('werkproces-assessment', { werkprocesCode: 'W1', id: 'r1' }), 'W1')
	assert.equal(label('werkproces-assessment', { id: 'r1' }), 'r1')
	assert.equal(label('external-training-record', { title: 'Course', providerName: 'Acme', id: 'r1' }), 'Course')
	assert.equal(label('external-training-record', { providerName: 'Acme', id: 'r1' }), 'Acme')
	assert.equal(label('credential', { title: 'Diploma', id: 'r1' }), 'Diploma')
	assert.equal(label('credential', { id: 'r1' }), 'r1')
})

test('referencedTitle prefers a title, then a name, then feedback, then the id', () => {
	assert.equal(referencedTitle({ title: 'T', name: 'N', feedbackText: 'F' }, 'r1'), 'T')
	assert.equal(referencedTitle({ name: 'N', feedbackText: 'F' }, 'r1'), 'N')
	assert.equal(referencedTitle({ feedbackText: 'F' }, 'r1'), 'F')
	assert.equal(referencedTitle({}, 'r1'), 'r1')
})
