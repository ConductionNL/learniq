// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * The loaded object a detail page hands its body sections.
 *
 * nextcloud-vue's CnBodySections provides `cnSectionContext` as a ref. Vue 3
 * unwraps an injected ref on `this` in the Options API, so a section gets the
 * context itself; reading `.value` on it gave undefined and the section drew
 * nothing (the holder's wallet block stayed hidden, found live 29 Nov 2026).
 * Both shapes are read, so the section works either way.
 *
 * @param {object|null|undefined} context The injected `cnSectionContext`: the context, or a ref holding it.
 * @return {object|null} The page's object, or null while none is loaded.
 * @spec openspec/changes/credential-wallet-offer-for-the-learner/specs/certification/spec.md#requirement-the-holder-sees-the-offer-on-their-own-certificate
 */
export function sectionObject(context) {
	if (!context) {
		return null
	}
	const resolved = (context.value !== undefined && context.value !== null && typeof context.value === 'object') ? context.value : context
	return resolved.object ?? null
}
