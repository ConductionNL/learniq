/**
 * Start the landing page's own component chunks while the app boots.
 *
 * Every registry component is lazy (src/registry.js), so its chunk would only
 * be requested when CnPageRenderer first renders it, which is after CnAppRoot's
 * boot reads have answered. That put the landing page's chunk behind the boot
 * burst (measured on the reference stack, 30 Nov 2026). Calling the async
 * component's loader at boot fetches the chunk alongside those reads; Vue's
 * loader keeps the one promise, so the later render reuses it and draws the
 * resolved component at once.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

/**
 * The registry names a manifest page renders: its own `component` and every
 * `component` string in its config (sections, tabs, widgets) that names a
 * registry entry.
 *
 * @spec openspec/specs/nextcloud-app/spec.md#requirement-every-custom-page-renders-a-registered-component
 *
 * @param {object|undefined} page     A manifest page.
 * @param {object}           registry The kind-tagged registry map.
 *
 * @return {string[]} The registry names, each once, the page's own first.
 */
export function registryNamesForPage(page, registry) {
	const names = []
	const add = (value) => {
		if (typeof value === 'string' && Object.prototype.hasOwnProperty.call(registry, value) && !names.includes(value)) {
			names.push(value)
		}
	}
	if (!page || typeof page !== 'object') {
		return names
	}
	add(page.component)
	const walk = (node, depth) => {
		if (depth > 8 || node === null || typeof node !== 'object') {
			return
		}
		if (Array.isArray(node)) {
			node.forEach((item) => walk(item, depth + 1))
			return
		}
		for (const [key, value] of Object.entries(node)) {
			if (key === 'component') {
				add(value)
			} else {
				walk(value, depth + 1)
			}
		}
	}
	walk(page.config, 0)
	return names
}

/**
 * Start loading the chunks of the page the browser landed on.
 *
 * Never throws: a failure here only means the page loads its chunk on first
 * render, as it would without this call.
 *
 * @spec openspec/specs/nextcloud-app/spec.md#requirement-every-custom-page-renders-a-registered-component
 *
 * @param {object} options          The options.
 * @param {object} options.router   The app's vue-router instance.
 * @param {object} options.manifest The merged manifest (pages with `id`).
 * @param {object} options.registry The kind-tagged registry map.
 * @param {string} options.path     The landing path relative to the router base, with its query.
 *
 * @return {string[]} The registry names whose loader was started.
 */
export function preloadRoutePage({ router, manifest, registry, path }) {
	try {
		const route = router.resolve(path || '/')
		const name = route?.matched?.[0]?.name ?? route?.name
		const page = (manifest?.pages || []).find((candidate) => candidate.id === name)
		const started = []
		for (const entryName of registryNamesForPage(page, registry)) {
			const loader = registry[entryName]?.component?.__asyncLoader
			if (typeof loader === 'function') {
				loader().catch(() => {})
				started.push(entryName)
			}
		}
		return started
	} catch {
		return []
	}
}
