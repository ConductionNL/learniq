/*!
 * Removing a loaded example set from the admin page (wizard-drops-the-removal-step).
 *
 * The setup wizard no longer removes example data (live audit A1). The admin
 * page's Example data section lists the loaded sets and offers a Remove
 * button per set. The button asks first, then posts the existing admin-only
 * setup action `remove-example-set-<id>`, which moves the set's objects to
 * OpenRegister's trash (not the `occ` command's hard delete).
 *
 * Plain ES module so a Node test can import it without a build step.
 *
 * @spec openspec/changes/wizard-drops-the-removal-step/specs/example-sets/spec.md
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

/** The admin-only endpoint that lists the loaded sets. */
export const EXAMPLE_SETS_URL = '/apps/learniq/api/setup/example-sets'

/**
 * The setup action that removes one set.
 *
 * @param {string} setId The set id (`[a-z0-9-]+`).
 * @return {string} The action URL, before generateUrl.
 * @spec openspec/changes/wizard-drops-the-removal-step/specs/example-sets/spec.md
 */
export function removeActionUrl(setId) {
	return `/apps/learniq/api/setup/action/remove-example-set-${encodeURIComponent(setId)}`
}

/**
 * The loaded sets from the endpoint's answer, keeping only usable entries.
 *
 * @param {object|null|undefined} data The answer, `{ sets: [{ id, label }] }`.
 * @return {Array<{id: string, label: string}>} The sets.
 * @spec openspec/changes/wizard-drops-the-removal-step/specs/example-sets/spec.md
 */
export function loadedSetsOf(data) {
	const sets = Array.isArray(data?.sets) ? data.sets : []
	return sets.filter(
		(set) =>
			!!set
			&& typeof set.id === 'string'
			&& /^[a-z0-9-]+$/.test(set.id)
			&& typeof set.label === 'string',
	)
}

/**
 * Ask, then remove one set.
 *
 * @param {{id: string, label: string}} set The set.
 * @param {object} deps Seams.
 * @param {(set: {id: string, label: string}) => Promise<boolean>} deps.confirm Asks the admin; true to go on.
 * @param {(url: string) => Promise<{data: object}>} deps.post Posts the action.
 * @param {(text: string, vars?: object) => string} deps.t Translates.
 * @return {Promise<{status: 'cancelled'|'removed'|'failed', message: string}>} What happened.
 * @spec openspec/changes/wizard-drops-the-removal-step/specs/example-sets/spec.md
 */
export async function removeExampleSet(set, { confirm, post, t }) {
	// Closing the question rejects in some @nextcloud/dialogs versions; that
	// is a no, not an error.
	const confirmed = await Promise.resolve()
		.then(() => confirm(set))
		.catch(() => false)
	if (confirmed !== true) {
		return { status: 'cancelled', message: '' }
	}

	const removal = { set, t }
	try {
		const { data } = await post(removeActionUrl(set.id))
		return answeredOutcome(data, removal)
	} catch (e) {
		return failedOutcome(e, removal)
	}
}

/**
 * Whether a server message is non-blank text.
 *
 * @param {string|null|undefined} message The message from the answer.
 * @return {boolean}
 */
function hasText(message) {
	return typeof message === 'string' && message !== ''
}

/**
 * What the server's answer to the removal says, with its message or ours.
 *
 * @param {object|null} data The answer body.
 * @param {{set: {id: string, label: string}, t: (text: string, vars?: object) => string}} removal The set and translator.
 * @return {{status: 'removed'|'failed', message: string}}
 */
function answeredOutcome(data, removal) {
	const { set, t } = removal
	const message = hasText(data?.message)
		? data.message
		: t('The example set "{set}" was removed.', { set: set.label })
	return { status: data?.success === true ? 'removed' : 'failed', message }
}

/**
 * A failed removal, with the server's message from the error or ours.
 *
 * @param {Error} e The error the post threw.
 * @param {{set: {id: string, label: string}, t: (text: string, vars?: object) => string}} removal The set and translator.
 * @return {{status: 'failed', message: string}}
 */
function failedOutcome(e, removal) {
	const { set, t } = removal
	const message = e?.response?.data?.message
	return {
		status: 'failed',
		message: hasText(message)
			? message
			: t('The example set "{set}" could not be removed.', {
					set: set.label,
				}),
	}
}

/**
 * The question before removing a set, naming how many objects go to the trash
 * when the list told how many the set holds.
 *
 * @param {{label: string, objects?: number}} set The set.
 * @param {(text: string, vars?: object) => string} t Translates.
 * @return {string} The question.
 * @spec openspec/specs/example-sets/spec.md#requirement-an-administrator-removes-a-loaded-example-set-on-the-admin-page
 */
export function removalQuestion(set, t) {
	const vars = { set: t(set.label), count: set.objects }
	return Number.isInteger(set.objects) && set.objects > 0
		? t(
				'Remove the example set "{set}"? Its {count} objects move to the trash of OpenRegister. Anything you made yourself stays.',
				vars,
			)
		: t(
				'Remove the example set "{set}"? Its objects move to the trash of OpenRegister. Anything you made yourself stays.',
				vars,
			)
}
