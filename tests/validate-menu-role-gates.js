#!/usr/bin/env node
// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// validate-menu-role-gates.js — keeps the navigation's role gates honest.
//
// Two failure modes, both silent without this gate:
//
//   1. A menu node ships with no `visibleIf` at all, so every signed-in user
//      sees it. The manifest was split into src/manifest.d/*.json fragments,
//      and seven fragments arrived carrying zero gates. Nothing noticed,
//      because a missing gate renders MORE nav rather than erroring.
//
//   2. A `visibleIf` names a role literal that
//      DashboardRoleService::resolvePrimaryRole() can never emit. A visibleIf
//      predicate is fail-safe by construction: a mismatch hides the entry
//      instead of erroring, so a typo silently removes a menu item forever.
//      This is the defect the `fix-dead-role-gates` change fixed by hand and
//      promised to gate. The gate never shipped, and the fragment split then
//      reintroduced failure mode 1 unnoticed.
//
// The role vocabulary is PARSED from DashboardRoleService.php rather than
// duplicated here, so the gate cannot drift from the resolver it checks.
//
// A third failure mode arrived with segment-menu-gating: a `workspace.segment`
// predicate. Two rules, both checked here:
//   3. Every segment literal is one of LearniqSettings.segment's enum values
//      (parsed from learniq_register.json), for the same reason as role
//      literals: a typo hides the entry for everyone, silently.
//   4. Every segment gate keeps `corporate` visible. `corporate` is the
//      default every existing install has (segment-feature-flags Decision 2),
//      so a gate that hides an entry from `corporate` takes a menu away from
//      customers who never chose a segment.
//
// company-segment-menu-gating (decision D26) added two more:
//   5. A `workspace.chosenSegment` predicate is `{ notIn: [...] }` with known
//      codes and nothing else. The value is null on every install that never
//      chose, and only `notIn` passes for null, so this is what keeps the
//      promise that those installs lose nothing.
//   6. No segment gate sits on a menu group that menu-layout.json relocates.
//      The shared applyMenuRelocations() dissolves such a group and keeps only
//      its children, so the group's visibleIf never runs. Five of the first
//      segment gates sat there and hid nothing; gate the children and cards.
// Rules 3 to 5 also apply to nav-card-grid entries and Reports cards, which
// are where most relocated groups' pages are reached.
//
// Usage:
//   node tests/validate-menu-role-gates.js
//
// Exit codes:
//   0 — every menu node is gated (or intentionally universal) and every role
//       literal is one the resolver can emit
//   1 — at least one violation, listed on stderr

'use strict'

const fs = require('fs')
const path = require('path')

const REPO_ROOT = path.resolve(__dirname, '..')
const MANIFEST = path.join(REPO_ROOT, 'src', 'manifest.json')
const FRAGMENT_DIR = path.join(REPO_ROOT, 'src', 'manifest.d')
const RESOLVER = path.join(REPO_ROOT, 'lib', 'Service', 'DashboardRoleService.php')
// The role => group map lives on the resolver's contract since the kernel
// split; the resolver reads it as self::GROUP_BACKED_ROLES.
const RESOLVER_CONTRACT = path.join(
	REPO_ROOT,
	'lib',
	'Kernel',
	'Contracts',
	'DashboardRoleServiceInterface.php',
)
const REGISTER = path.join(REPO_ROOT, 'lib', 'Settings', 'learniq_register.json')
const MENU_LAYOUT = path.join(REPO_ROOT, 'src', 'menu-layout.json')
const DEFAULT_SEGMENT = 'corporate'
const SEGMENT_KEYS = ['workspace.segment', 'workspace.chosenSegment']

// Menu nodes that are deliberately visible to every signed-in user. A learner,
// a guardian and an instructor each have their own dashboard, their own
// timetable and their own learning record. Gating these empties the app for
// everyone who is not staff.
//
// Adding an id here is a deliberate product decision, not a way to silence the
// gate. Anything not listed must carry a visibleIf.
const UNIVERSAL = new Set([
	'Documentation',
	'Dashboard',
	'GroupMyLearning',
	'MyTimetableMenu',
	'MyLearningRecordMenu',
	// support-confidential-concern-report design D5: anyone can be bullied or
	// harassed, staff included, so everyone can reach the counsellors.
	'ReportConcernMenu',
	// ai-disclosure-for-every-user (decision 399): a student or teacher whose
	// work an AI feature reads can find out that it does, and where it runs.
	'AiProcessingDisclosureMenu',
])

/**
 * Read the role literals resolvePrimaryRole() can actually return.
 *
 * Three sources: the GROUP_BACKED_ROLES map keys (declared on
 * DashboardRoleServiceInterface, or on the resolver itself), the hardcoded
 * 'admin' short-circuit, and the 'learner' fallback.
 *
 * @return {Set<string>} Every role literal the resolver can emit.
 */
function emittableRoles() {
	const src = [RESOLVER, RESOLVER_CONTRACT]
		.filter((file) => fs.existsSync(file))
		.map((file) => fs.readFileSync(file, 'utf8'))
		.join('\n')

	const block = src.match(/GROUP_BACKED_ROLES\s*=\s*\[([\s\S]*?)\];/)
	if (block === null) {
		console.error(
			'FAIL: could not find GROUP_BACKED_ROLES in '
				+ path.relative(REPO_ROOT, RESOLVER)
				+ ' or '
				+ path.relative(REPO_ROOT, RESOLVER_CONTRACT)
				+ '\n      The resolver changed shape. Update this gate rather than deleting it.',
		)
		process.exit(1)
	}

	const roles = new Set(['admin', 'learner'])
	for (const m of block[1].matchAll(/'([a-z-]+)'\s*=>/g)) {
		roles.add(m[1])
	}
	return roles
}

/**
 * Every segment code LearniqSettings accepts, from the schema enum.
 *
 * @return {Set<string>} The segment codes.
 */
function segmentCodes() {
	const register = JSON.parse(fs.readFileSync(REGISTER, 'utf8'))
	const segment = register.components.schemas.LearniqSettings.properties.segment
	return new Set(segment.enum)
}

/**
 * Why a `workspace.segment` predicate breaks rule 3 or 4, or null.
 *
 * @param {object} predicate The predicate expression.
 * @param {Set<string>} codes The known segment codes.
 * @return {string|null} The reason, or null when the predicate is fine.
 */
function segmentProblem(predicate, codes) {
	if (typeof predicate !== 'object' || predicate === null) {
		return codes.has(predicate) && predicate === DEFAULT_SEGMENT
			? null
			: `shorthand "${predicate}" hides the entry from "${DEFAULT_SEGMENT}"; use { in: [...] }`
	}
	const listed = [...(predicate.in || []), ...(predicate.notIn || [])]
	if (predicate.eq !== undefined) listed.push(predicate.eq)
	const unknown = listed.filter((code) => !codes.has(code))
	if (unknown.length > 0) {
		return `unknown segment literal(s): ${unknown.join(', ')}`
	}
	if (Array.isArray(predicate.in) && !predicate.in.includes(DEFAULT_SEGMENT)) {
		return `"in" omits "${DEFAULT_SEGMENT}", the default of every existing install`
	}
	if (
		Array.isArray(predicate.notIn)
		&& predicate.notIn.includes(DEFAULT_SEGMENT)
	) {
		return `"notIn" names "${DEFAULT_SEGMENT}", the default of every existing install`
	}
	if (predicate.eq !== undefined && predicate.eq !== DEFAULT_SEGMENT) {
		return `"eq" hides the entry from "${DEFAULT_SEGMENT}"`
	}
	return null
}

/**
 * Why a `workspace.chosenSegment` predicate breaks rule 5, or null.
 *
 * @param {object} predicate The predicate expression.
 * @param {Set<string>} codes The known segment codes.
 * @return {string|null} The reason, or null when the predicate is fine.
 */
function chosenSegmentProblem(predicate, codes) {
	if (
		typeof predicate !== 'object'
		|| predicate === null
		|| Object.keys(predicate).length !== 1
		|| !Array.isArray(predicate.notIn)
	) {
		return 'workspace.chosenSegment must be { notIn: [...] }: it is null on installs that never chose, and only notIn passes for null'
	}
	const unknown = predicate.notIn.filter((code) => !codes.has(code))
	if (unknown.length > 0) {
		return `unknown segment literal(s): ${unknown.join(', ')}`
	}
	return null
}

/**
 * The menu files: the base manifest and every fragment, in load order.
 *
 * @return {Array<string>} Absolute paths.
 */
function manifestFiles() {
	const files = [MANIFEST]
	if (fs.existsSync(FRAGMENT_DIR)) {
		for (const name of fs.readdirSync(FRAGMENT_DIR).sort()) {
			if (name.endsWith('.json')) {
				files.push(path.join(FRAGMENT_DIR, name))
			}
		}
	}
	return files
}

/**
 * Collect every nav-card-grid entry and Reports card, the surfaces through
 * which relocated groups' pages are reached.
 *
 * @return {Array<object>} One entry per card: { file, id, visibleIf }.
 */
function collectCards() {
	const cards = []
	for (const file of manifestFiles()) {
		const doc = JSON.parse(fs.readFileSync(file, 'utf8'))
		for (const page of doc.pages || []) {
			const found = []
			if (page.type === 'reports') {
				found.push(...((page.config && page.config.cards) || []))
			}
			for (const widget of (page.config && page.config.widgets) || []) {
				if (widget.type === 'nav-card-grid') {
					found.push(...((widget.content && widget.content.entries) || []))
				}
			}
			for (const card of found) {
				cards.push({
					file: path.relative(REPO_ROOT, file),
					id: `${page.id} card ${card.id}`,
					cardId: card.id,
					visibleIf: card.visibleIf,
				})
			}
		}
	}
	return cards
}

/**
 * The ids menu-layout.json relocates.
 *
 * @return {Set<string>} Relocated source ids.
 */
function relocatedIds() {
	if (!fs.existsSync(MENU_LAYOUT)) {
		return new Set()
	}
	const layout = JSON.parse(fs.readFileSync(MENU_LAYOUT, 'utf8'))
	return new Set(Object.keys(layout.relocations || {}))
}

/**
 * Every segment-rule problem of one node or card (rules 3, 4 and 5).
 *
 * @param {object} node The node or card: { visibleIf }.
 * @param {Set<string>} codes The known segment codes.
 * @return {Array<string>} The reasons; empty when fine.
 */
function segmentProblems(node, codes) {
	const problems = []
	const visibleIf = node.visibleIf || {}
	if (Object.hasOwn(visibleIf, 'workspace.segment')) {
		const problem = segmentProblem(visibleIf['workspace.segment'], codes)
		if (problem !== null) problems.push(problem)
	}
	if (Object.hasOwn(visibleIf, 'workspace.chosenSegment')) {
		const problem = chosenSegmentProblem(
			visibleIf['workspace.chosenSegment'],
			codes,
		)
		if (problem !== null) problems.push(problem)
	}
	return problems
}

/**
 * Collect every menu node across the manifest and its fragments.
 *
 * @return {Array<object>} One entry per node: { file, id, visibleIf, isGroup }.
 */
function collectMenuNodes() {
	const nodes = []
	for (const file of manifestFiles()) {
		const doc = JSON.parse(fs.readFileSync(file, 'utf8'))
		const menu = doc.menu
		const roots = Array.isArray(menu)
			? menu
			: (menu && (menu.items || menu.main)) || []
		const walk = (items) => {
			for (const item of items || []) {
				const children = item.children || item.items
				nodes.push({
					file: path.relative(REPO_ROOT, file),
					id: item.id,
					visibleIf: item.visibleIf,
					isGroup: Array.isArray(children) && children.length > 0,
				})
				walk(item.children || item.items)
			}
		}
		walk(roots)
	}
	return nodes
}

const roles = emittableRoles()
const codes = segmentCodes()
const nodes = collectMenuNodes()
const cards = collectCards()
const relocated = relocatedIds()
const ungated = []
const badLiterals = []
const badSegmentGates = []
const missingAdmin = []
let segmentGated = 0
let chosenGated = 0

for (const node of nodes) {
	if (!node.visibleIf) {
		if (!UNIVERSAL.has(node.id)) {
			ungated.push(node)
		}
		continue
	}

	const predicate = node.visibleIf['user.primaryRole']
	const named = (predicate && predicate.in) || []
	for (const role of named) {
		if (!roles.has(role)) {
			badLiterals.push({ ...node, role })
		}
	}
	// Rule 8 (dashboard spec, "Administrators MUST retain access to every
	// role-gated menu item"): an `in` list that leaves out `admin` hides the
	// entry from the one role every installation has. No exception.
	if (named.length > 0 && !named.includes('admin')) {
		missingAdmin.push(node)
	}

	if (Object.hasOwn(node.visibleIf, 'workspace.segment')) segmentGated++
	if (Object.hasOwn(node.visibleIf, 'workspace.chosenSegment')) chosenGated++
	for (const problem of segmentProblems(node, codes)) {
		badSegmentGates.push({ ...node, problem })
	}
	if (
		node.isGroup
		&& relocated.has(node.id)
		&& SEGMENT_KEYS.some((key) => Object.hasOwn(node.visibleIf, key))
	) {
		badSegmentGates.push({
			...node,
			problem:
				'segment gate on a group menu-layout.json relocates: the group dissolves and the gate never runs; gate its children and cards',
		})
	}
}

// Rule 7 (coordinator decision 2026-12-23): a card that stands for a menu item
// (same id) carries that item's role gate, so a landing never shows a role the
// page its menu hides from it. The menu gate is the authority.
const menuRoleGate = new Map()
for (const node of nodes) {
	const gate = node.visibleIf && node.visibleIf['user.primaryRole']
	if (gate) menuRoleGate.set(node.id, JSON.stringify(gate))
}
const cardGateDrift = []
for (const card of cards) {
	const menuGate = menuRoleGate.get(card.cardId)
	if (menuGate === undefined) continue
	const cardGate = card.visibleIf && card.visibleIf['user.primaryRole']
	if (JSON.stringify(cardGate) !== menuGate) {
		cardGateDrift.push({ ...card, menuGate })
	}
}

for (const card of cards) {
	if (!card.visibleIf) continue
	if (Object.hasOwn(card.visibleIf, 'workspace.segment')) segmentGated++
	if (Object.hasOwn(card.visibleIf, 'workspace.chosenSegment')) chosenGated++
	for (const problem of segmentProblems(card, codes)) {
		badSegmentGates.push({ ...card, problem })
	}
}

if (ungated.length > 0) {
	console.error(
		`FAIL: ${ungated.length} menu node(s) carry no visibleIf and are not on the UNIVERSAL list.`,
	)
	console.error('      Every signed-in user sees these, whatever their role.\n')
	for (const n of ungated) {
		console.error(`        ${n.file}  ${n.id}`)
	}
	console.error('')
}

if (badLiterals.length > 0) {
	console.error(
		`FAIL: ${badLiterals.length} role literal(s) the resolver can never emit.`,
	)
	console.error(
		`      resolvePrimaryRole() can only return: ${[...roles].sort().join(', ')}`,
	)
	console.error(
		'      A literal outside that set hides the entry forever, silently.\n',
	)
	for (const n of badLiterals) {
		console.error(`        ${n.file}  ${n.id}  ->  "${n.role}"`)
	}
	console.error('')
}

if (missingAdmin.length > 0) {
	console.error(
		`FAIL: ${missingAdmin.length} role-gated menu node(s) leave "admin" out of user.primaryRole.in.`,
	)
	console.error(
		'      The dashboard spec allows no exception: an administrator must reach every role-gated item.\n',
	)
	for (const n of missingAdmin) {
		console.error(`        ${n.file}  ${n.id}`)
	}
	console.error('')
}

if (badSegmentGates.length > 0) {
	console.error(
		`FAIL: ${badSegmentGates.length} workspace.segment gate(s) break the segment rules.`,
	)
	console.error(
		`      Known segments: ${[...codes].join(', ')}. Every workspace.segment gate must keep "${DEFAULT_SEGMENT}" visible;`
			+ ' every workspace.chosenSegment gate is { notIn: [...] }.\n',
	)
	for (const n of badSegmentGates) {
		console.error(`        ${n.file}  ${n.id}  ->  ${n.problem}`)
	}
	console.error('')
}

if (cardGateDrift.length > 0) {
	console.error(
		`FAIL: ${cardGateDrift.length} card(s) whose role gate differs from the menu item they stand for.`,
	)
	console.error(
		"      A card shows a page to the roles its menu item hides it from. Copy the menu item's user.primaryRole gate.\n",
	)
	for (const n of cardGateDrift) {
		console.error(`        ${n.file}  ${n.id}  ->  menu gate ${n.menuGate}`)
	}
	console.error('')
}

if (
	ungated.length > 0
	|| badLiterals.length > 0
	|| badSegmentGates.length > 0
	|| cardGateDrift.length > 0
	|| missingAdmin.length > 0
) {
	process.exit(1)
}

console.log(
	`validate-menu-role-gates: OK — ${nodes.length} menu nodes, `
		+ `${nodes.length - ungated.length - UNIVERSAL.size} gated, `
		+ `${UNIVERSAL.size} intentionally universal, `
		+ `${roles.size} emittable roles, `
		+ `${cards.length} cards, `
		+ `${segmentGated} segment-gated (each keeps "${DEFAULT_SEGMENT}"), `
		+ `${chosenGated} hidden only for a chosen "${DEFAULT_SEGMENT}".`,
)
