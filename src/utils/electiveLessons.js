// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * The server's reason for a refused elective choice, as the learner pages show it.
 * (The optional-lesson pages are grouped-cards widgets in the manifest; their
 * api-call actions show the server's reason themselves.)
 *
 * Pure: the translator is passed in, so the module runs under `node --test`
 * with nothing mocked.
 *
 * @spec openspec/specs/enrolment/spec.md#requirement-a-learner-signs-up-for-an-optional-lesson-inside-the-window
 */

/**
 * The server's reason for a refusal, or a general one.
 *
 * @param {Error} e The failure.
 * @param {function(string, string): string} t Translates.
 * @return {string}
 */
export function refusalReason(e, t) {
	return (
		e?.response?.data?.error || t('learniq', 'Something went wrong. Try again.')
	)
}
