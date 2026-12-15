// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * The admin page keeps its open tab in the address fragment (`#<id>`, hydra
 * ADR-004 Settings). Links made before that carry `?tab=<id>` and sometimes a
 * `#section-<id>` anchor; this module turns such an address into the fragment
 * form once, before the shell reads it, so old links still open their tab.
 */

/**
 * The tab an address names the old way, if the fragment names none of ours.
 *
 * @param {string} search The query string, with or without its `?`.
 * @param {string} hash The fragment, with or without its `#`.
 * @param {Array<string>} ids The page's tab ids.
 * @return {string} The tab id to move into the fragment, or '' to leave the address.
 * @spec openspec/changes/archive/2026-11-29-admin-settings-tabs/tasks.md
 */
export function legacyTab(search, hash, ids) {
	const fragment = String(hash || '').replace(/^#/, '')
	if (ids.includes(fragment)) {
		return ''
	}
	const fromQuery = new URLSearchParams(String(search || '')).get('tab') || ''
	if (ids.includes(fromQuery)) {
		return fromQuery
	}
	const fromAnchor = fragment.startsWith('section-')
		? fragment.slice('section-'.length)
		: ''
	return ids.includes(fromAnchor) ? fromAnchor : ''
}

/**
 * Rewrite an old `?tab=<id>` or `#section-<id>` address to `#<id>` without a
 * new history entry. Other query parameters stay.
 *
 * @param {Window} win The window whose address to rewrite.
 * @param {Array<string>} ids The page's tab ids.
 * @return {string} The tab id the address now names, or '' when it was left alone.
 * @spec openspec/changes/archive/2026-11-29-admin-settings-tabs/tasks.md
 */
export function moveLegacyTabToFragment(win, ids) {
	if (
		!win
		|| !win.location
		|| !win.history
		|| typeof win.history.replaceState !== 'function'
	) {
		return ''
	}
	const id = legacyTab(win.location.search, win.location.hash, ids)
	if (id === '') {
		return ''
	}
	const params = new URLSearchParams(win.location.search)
	params.delete('tab')
	const query = params.toString()
	win.history.replaceState(
		win.history.state,
		'',
		`${win.location.pathname}${query ? `?${query}` : ''}#${id}`,
	)
	return id
}
