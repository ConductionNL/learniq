// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * Pure helpers for the bulk external-training screen (learniq#952).
 *
 * ExternalTrainingBulkRecordView records one external training for many
 * learners through ExternalTrainingController. The URL builders and the
 * payload builder live here so they run under `node --test` without an SFC
 * compile step; the view passes the URLs through `generateUrl`.
 *
 * @spec openspec/specs/external-training-recording/spec.md
 */

/** The bulk route, ExternalTrainingController::bulkRecord. */
export const BULK_URL = '/apps/learniq/api/external-training/bulk'

/** The shared training fields the controller refuses to do without. */
const REQUIRED_TRAINING_FIELDS = ['title', 'provider', 'completedAt']

/** Optional shared fields, sent only when filled in. */
const OPTIONAL_TRAINING_FIELDS = ['regulationSlug', 'evidenceNote']

/**
 * The record's declared `sign` action, run through OpenRegister's object
 * actions (publish-and-sign-as-object-actions). It replaces the deprecated
 * `POST /api/external-training/{recordId}/credential`: the same issuer runs,
 * the run is audited as `action.run`, and the `when` of the declaration
 * (verified, no credential yet) is checked before it.
 *
 * @param {string} recordId UUID of the external-training record.
 * @return {string} The app-relative URL (POST, body `{inputs: {}}`).
 * @spec openspec/changes/publish-and-sign-as-object-actions/tasks.md#5-tests-and-retirement
 */
export function signActionUrl(recordId) {
	return `/apps/openregister/api/objects/learniq/external-training-record/${encodeURIComponent(recordId)}/actions/sign`
}

/**
 * The credential id a `sign` run left on the record: from the run's object
 * when the answer carries it, else '' (the caller reads the record again).
 *
 * @param {object} body The action run's answer.
 * @return {string} The credential UUID, or ''.
 * @spec openspec/changes/publish-and-sign-as-object-actions/tasks.md#5-tests-and-retirement
 */
export function signedCredentialId(body) {
	const object = body?.object ?? {}
	return String(object.credentialId ?? object['@self']?.credentialId ?? '')
}

/**
 * What a refused `sign` run says: OpenRegister's `message` (a `when` that
 * does not hold) or `error` (no right, a failed step), else ''.
 *
 * @param {object} body The refusal body.
 * @return {string} The reason, or '' when it gives none.
 * @spec openspec/changes/publish-and-sign-as-object-actions/tasks.md#5-tests-and-retirement
 */
export function signRefusal(body) {
	for (const key of ['message', 'error']) {
		const value = body?.[key]
		if (
			typeof value === 'string'
			&& value !== ''
			&& value !== 'action-precondition-unmet'
		) {
			return value
		}
	}
	return ''
}

/**
 * The coverage route for one learner and regulation, ExternalTrainingController::learnerCoverage.
 *
 * @param {string} learnerId LearnerProfile UUID.
 * @param {string} regulationSlug Regulation slug.
 * @return {string} The app-relative URL.
 * @spec openspec/specs/external-training-recording/spec.md
 */
export function coverageUrl(learnerId, regulationSlug) {
	return (
		'/apps/learniq/api/external-training/coverage'
		+ `?learnerId=${encodeURIComponent(learnerId)}`
		+ `&regulationSlug=${encodeURIComponent(regulationSlug)}`
	)
}

/**
 * Read a learner's object id, whichever key OpenRegister returned it under.
 *
 * @param {object} learner A LearnerProfile object.
 * @return {string} The UUID, or ''.
 * @spec openspec/specs/external-training-recording/spec.md
 */
export function learnerId(learner) {
	return String(learner?.id ?? learner?.uuid ?? '')
}

/**
 * Turn a date input value (YYYY-MM-DD) into the schema's date-time format.
 *
 * @param {string} value The date input value.
 * @return {string} An ISO date-time, or '' when empty or unparseable.
 * @spec openspec/specs/external-training-recording/spec.md
 */
function toDateTime(value) {
	const trimmed = String(value ?? '').trim()
	if (trimmed === '') {
		return ''
	}
	const parsed = new Date(trimmed)
	return Number.isNaN(parsed.getTime()) ? '' : parsed.toISOString()
}

/**
 * Name what is still missing before the batch can be posted.
 *
 * @param {{learners: object[], training: object}} input The picked learners and the form.
 * @return {string[]} The missing field names, 'learners' first; empty when complete.
 * @spec openspec/specs/external-training-recording/spec.md
 */
export function bulkMissingFields({ learners, training }) {
	const missing = []
	if (!Array.isArray(learners) || learners.length === 0) {
		missing.push('learners')
	}
	for (const field of REQUIRED_TRAINING_FIELDS) {
		if (isBlank(training?.[field])) {
			missing.push(field)
		}
	}
	return missing
}

/**
 * Whether a form value is empty once trimmed.
 *
 * @param {string|number|null|undefined} value A form value.
 * @return {boolean}
 */
function isBlank(value) {
	return String(value ?? '').trim() === ''
}

/**
 * Every learner id once, without the learners that have none.
 *
 * @param {object[]|null} learners The picked learners.
 * @return {string[]}
 */
function uniqueLearnerIds(learners) {
	return [...new Set((learners || []).map(learnerId).filter((id) => id !== ''))]
}

/**
 * The training fields every record carries.
 *
 * @param {object} training The form.
 * @return {{title: string, provider: string, kind: string, completedAt: string}}
 */
function requiredTrainingFields(training) {
	return {
		title: String(training.title ?? '').trim(),
		provider: String(training.provider ?? '').trim(),
		kind: training.kind || 'classroom',
		completedAt: toDateTime(training.completedAt),
	}
}

/**
 * Copy the optional fields the form filled in onto the shared training.
 *
 * @param {object} shared The training being built.
 * @param {object} training The form.
 */
function addFilledOptionalFields(shared, training) {
	for (const field of OPTIONAL_TRAINING_FIELDS) {
		const value = String(training[field] ?? '').trim()
		if (value !== '') {
			shared[field] = value
		}
	}
}

/**
 * The tenant of the first picked learner that has one.
 *
 * @param {object[]|null} learners The picked learners.
 * @return {string|undefined}
 */
function learnersTenant(learners) {
	return (learners || []).find((l) => l?.tenant_id)?.tenant_id
}

/**
 * Build the body for POST /api/external-training/bulk.
 *
 * Every learner is sent once. The tenant comes from the picked learners, the
 * submitter is set by the server from the session and is never sent.
 *
 * @param {{learners: object[], training: object}} input The picked learners and the form.
 * @return {{learnerIds: string[], training: object}} The request body.
 * @spec openspec/specs/external-training-recording/spec.md
 */
export function buildBulkPayload({ learners, training }) {
	const learnerIds = uniqueLearnerIds(learners)
	const shared = requiredTrainingFields(training)
	const validUntil = toDateTime(training.validUntil)
	if (validUntil !== '') {
		shared.validUntil = validUntil
	}
	addFilledOptionalFields(shared, training)
	const tenant = learnersTenant(learners)
	if (tenant) {
		shared.tenant_id = tenant
	}
	return { learnerIds, training: shared }
}
