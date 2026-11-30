#!/usr/bin/env node
// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// seed-example-data.mjs — best-effort import of the learniq OpenRegister register
// (lib/Settings/learniq_register.json) into a running Nextcloud + OpenRegister,
// then create a small coherent example dataset so the index pages + dashboard KPI
// widgets have content. Idempotent: re-running skips objects that already exist.
//
// Run:  OR_BASE_URL=http://localhost:8088 node tests/e2e/seed-example-data.mjs
// Env:  OR_BASE_URL (REQUIRED — no default; PLAYWRIGHT_BASE_URL / BASE_URL also accepted)
//       OR_USER / OR_PASS (default admin / admin)
//
// ⚠️ There is deliberately NO `localhost:8080` default. This script CREATES a
// register and a full example dataset; the old default pointed it at the shared
// developer container, which bind-mounts real host checkouts.
//
// Exit code: 0 if the register imported essentially completely (≥30 of 35 schemas)
//              and example objects were seeded — the e2e specs then run their
//              deeper assertions (no JS error / ≥1 row per index page);
//            2 if the import was partial (the OpenRegister register-import gap,
//              openregister#1487 — the e2e specs then run only the smoke checks);
//            1 only if Nextcloud is unreachable.
//
// Known limitation: OR's register-import endpoint is partial in some builds
// (openregister#1487 / scholiq#35) — this script imports what it can and logs
// what failed; the e2e index-page specs tolerate empty index pages where a
// schema couldn't be imported.

import { mkdirSync, readFileSync, writeFileSync } from 'node:fs'
import { request as httpRequest } from 'node:http'
import { request as httpsRequest } from 'node:https'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { lifecycleOf, lifecyclePath } from './seed-lifecycle.mjs'
import { SEED_TENANT } from './seed-tenant.mjs'

const __dirname = dirname(fileURLToPath(import.meta.url))
const REPO_ROOT = join(__dirname, '..', '..')

// Every name the shared CI quality workflow exports is accepted (BASE_URL,
// NEXTCLOUD_URL, NC_BASE_URL — it does NOT export PLAYWRIGHT_BASE_URL), plus
// this script's own OR_BASE_URL and the repo's historical PW_BASE_URL.
const RAW_BASE =
	process.env.OR_BASE_URL
	?? process.env.PLAYWRIGHT_BASE_URL
	?? process.env.BASE_URL
	?? process.env.NEXTCLOUD_URL
	?? process.env.NC_BASE_URL
	?? process.env.PW_BASE_URL
if (!RAW_BASE) {
	console.error(
		'[seed] OR_BASE_URL (or PLAYWRIGHT_BASE_URL / BASE_URL / NEXTCLOUD_URL / NC_BASE_URL) must be set — '
			+ 'refusing to fall back to the shared developer instance on :8080.',
	)
	process.exit(1)
}
const BASE = RAW_BASE.replace(/\/$/, '')
const USER = process.env.OR_USER ?? 'admin'
const PASS = process.env.OR_PASS ?? 'admin'
const AUTH = 'Basic ' + Buffer.from(`${USER}:${PASS}`).toString('base64')

const REGISTER_SLUG = 'learniq'

function log(...a) {
	console.log('[seed]', ...a)
}
function warn(...a) {
	console.warn('[seed]', ...a)
}

/**
 * One HTTP exchange over node:http, with the whole body buffered.
 *
 * Not `fetch`. Node's fetch is undici, and on CI it crashed this seeder twice
 * in a row at the same point, right after "register declares 118 schemas"
 * (runs 35064736268 and 35068598601), with
 * `AssertionError: assert(!this.paused) at Parser.finish (undici)` raised from
 * the socket's `end` handler. That assertion is thrown outside any promise
 * this script awaits, so no try/catch here can turn it into a status: the
 * process dies and the whole E2E job is refused at "Seed test data". node:http
 * uses Node's own parser and reports a dropped connection as an `error` event,
 * which lands in the catch below as status 0 like any other network failure.
 *
 * @param {string} method HTTP method.
 * @param {string} url Absolute URL.
 * @param {Record<string, string>} headers Request headers.
 * @param {string | undefined} payload Request body.
 * @return {Promise<{ status: number, text: string }>} The status and body.
 */
function httpExchange(method, url, headers, payload) {
	return new Promise((resolve, reject) => {
		const target = new URL(url)
		const send = target.protocol === 'https:' ? httpsRequest : httpRequest
		const allHeaders = { ...headers }
		if (payload !== undefined) {
			allHeaders['Content-Length'] = String(Buffer.byteLength(payload))
		}
		const req = send(target, { method, headers: allHeaders }, (res) => {
			const chunks = []
			res.on('data', (chunk) => chunks.push(chunk))
			res.on('end', () =>
				resolve({
					status: res.statusCode ?? 0,
					text: Buffer.concat(chunks).toString('utf8'),
				}),
			)
			res.on('error', reject)
		})
		req.on('error', reject)
		if (payload !== undefined) {
			req.write(payload)
		}
		req.end()
	})
}

async function api(method, path, body, { raw = false } = {}) {
	const headers = {
		Authorization: AUTH,
		'OCS-APIRequest': 'true',
		Accept: 'application/json',
	}
	let payload
	if (body !== undefined) {
		headers['Content-Type'] = 'application/json'
		payload = JSON.stringify(body)
	}
	let res
	try {
		res = await httpExchange(method, `${BASE}${path}`, headers, payload)
	} catch (e) {
		return { ok: false, status: 0, err: String(e), json: null }
	}
	res.ok = res.status >= 200 && res.status < 300
	const text = res.text
	let json = null
	try {
		json = text ? JSON.parse(text) : null
	} catch {
		/* HTML / non-JSON */
	}
	if (raw) return { ok: res.ok, status: res.status, text, json }
	return { ok: res.ok, status: res.status, json, text }
}

// ── 1. Ping NC ───────────────────────────────────────────────────────────────
async function pingNc() {
	const r = await api('GET', '/status.php')
	if (!r.ok || !r.json || r.json.installed !== true) {
		warn(
			`Nextcloud not reachable/installed at ${BASE} (status ${r.status}). Aborting.`,
		)
		return false
	}
	log(`Nextcloud ${r.json.versionstring ?? '?'} at ${BASE} — OK`)
	return true
}

// ── 2. Import the register ───────────────────────────────────────────────────
function loadRegister() {
	return JSON.parse(
		readFileSync(
			join(REPO_ROOT, 'lib', 'Settings', 'learniq_register.json'),
			'utf8',
		),
	)
}

// ⚠️ `_limit`, NOT `limit`. OpenRegister's list endpoints treat a bare `limit`
// as a PROPERTY FILTER and ignore it as a page size — measured on this endpoint,
// `?limit=3` returns all 142 rows while `?_limit=3` returns 3. The old
// `?limit=500` therefore only ever worked because the endpoint happens to
// default to "everything"; the day it grows a default page size, this read would
// silently truncate and the seeder would re-POST schemas that already exist.
// ci-seed.sh already uses `_limit` for the same reads.
async function fetchSchemaRows() {
	const r = await api(
		'GET',
		'/index.php/apps/openregister/api/schemas?_limit=1000',
	)
	return r.json?.results ?? r.json?.data ?? (Array.isArray(r.json) ? r.json : [])
}

async function existingSchemaSlugs() {
	return new Set((await fetchSchemaRows()).map((s) => s.slug).filter(Boolean))
}

async function ensureRegisterRow() {
	const r = await api(
		'GET',
		'/index.php/apps/openregister/api/registers?_limit=500',
	)
	const items =
		r.json?.results ?? r.json?.data ?? (Array.isArray(r.json) ? r.json : [])
	const found = items.find((x) => x.slug === REGISTER_SLUG)
	if (found) {
		log(`register "${REGISTER_SLUG}" exists (id ${found.id})`)
		return found
	}
	const c = await api('POST', '/index.php/apps/openregister/api/registers', {
		slug: REGISTER_SLUG,
		title: 'Learniq',
		description: 'Learniq LVS/LMS register',
		version: '0.1.0',
	})
	if (c.ok) {
		log(`created register "${REGISTER_SLUG}" (id ${c.json?.id})`)
		return c.json
	}
	warn(`could not create register row (status ${c.status})`)
	return null
}

// Read the register's own schema list and link anything missing, with ONE PATCH.
//
// The repair is additive and it refuses to act on a read it could not parse:
// PATCH replaces the list wholesale, so basing the new list on an unreadable
// read would DELETE every existing linkage. An unreadable result is not "nothing
// is linked" — it is "I could not tell", and it must not take the write branch.
async function ensureRegisterLinkage(registerRow, wanted) {
	const registerId = registerRow?.id ?? null
	if (registerId === null) {
		warn(
			'linkage: no register id — cannot verify which schemas the register carries',
		)
		return
	}
	const reg = await api(
		'GET',
		`/index.php/apps/openregister/api/registers/${registerId}`,
	)
	const linked = reg.ok === true ? (reg.json?.schemas ?? null) : null
	if (Array.isArray(linked) === false) {
		warn(
			`linkage: could not read register ${registerId} (status ${reg.status}) — NOT patching. `
				+ 'An unreadable list must never become the base of a replace.',
		)
		return
	}

	const rows = await fetchSchemaRows()
	const idBySlug = new Map(rows.filter((s) => s.slug).map((s) => [s.slug, s.id]))
	const linkedIds = new Set(linked.map(String))
	const missing = []
	for (const slug of wanted.keys()) {
		const id = idBySlug.get(slug)
		if (id !== undefined && linkedIds.has(String(id)) === false) missing.push(id)
	}
	log(
		`linkage: register "${REGISTER_SLUG}" carries ${linked.length} schema(s); `
			+ `${wanted.size - missing.length}/${wanted.size} learniq schemas linked`,
	)
	if (missing.length === 0) return

	const merged = [...linked, ...missing]
	const p = await api(
		'PATCH',
		`/index.php/apps/openregister/api/registers/${registerId}`,
		{ schemas: merged },
	)
	if (p.ok) {
		log(
			`linkage: linked ${missing.length} previously unlinked schema(s) — register now carries ${merged.length}`,
		)
		return
	}
	warn(
		`linkage: could not link ${missing.length} schema(s) (status ${p.status}): ${(p.text || '').slice(0, 200)}`,
	)
}

async function importRegister() {
	const register = loadRegister()
	const registerJson = JSON.stringify(register)
	const schemaNames = Object.keys(register.components?.schemas ?? {})
	log(`register declares ${schemaNames.length} schemas`)

	// Try the configurations import endpoints (these vary by OR build).
	const beforeImport = await existingSchemaSlugs()
	// (a) create a Configuration entity, then import into it
	const cfg = await api(
		'POST',
		'/index.php/apps/openregister/api/configurations',
		{
			title: 'learniq-seed',
			type: REGISTER_SLUG,
		},
	)
	if (cfg.ok && cfg.json?.id) {
		const imp = await api(
			'POST',
			`/index.php/apps/openregister/api/configurations/${cfg.json.id}/import`,
			{ json: registerJson },
		)
		log(
			`configurations/${cfg.json.id}/import → status ${imp.status}${imp.json?.message ? ` (${imp.json.message})` : ''}`,
		)
	}
	// (b) bare configurations/import
	const imp2 = await api(
		'POST',
		'/index.php/apps/openregister/api/configurations/import',
		{ json: registerJson },
	)
	log(
		`configurations/import → status ${imp2.status}${imp2.json?.message ? ` (${imp2.json.message})` : ''}`,
	)
	if (imp2.json?.imported?.schemas) {
		log(
			`  imported schemas: ${imp2.json.imported.schemas.map((s) => s.slug).join(', ') || '(none)'}`,
		)
	}

	// (c) for any learniq schema still missing, POST it individually.
	const registerRow = await ensureRegisterRow()

	// ── `?register=` is what makes an individually-created schema REACHABLE ───
	// OpenRegister keeps the register↔schema linkage in
	// `openregister_registers.schemas`. Since openregister#2526 that list is the
	// BOUNDARY every register-scoped slug read is checked against: a
	// `POST /api/objects/learniq/<slug>` answers `Schema not found: '<slug>'`
	// when the register does not carry the slug — even though the schema row
	// exists and `GET /api/schemas` lists it happily. openregister#2535 then made
	// `POST /api/schemas?register=<id|uuid|slug>` maintain that list, and this is
	// the call site that has to pass it.
	//
	// Measured WITHOUT the parameter (CI run 31957570239, reproduced locally
	// against openregister development incl. #2535): 118/118 schemas present,
	// register carries 0, and all 33 object creates below fail with 404 while
	// this function still logs a cheerful "118/118 learniq schemas now present".
	//
	// A register value that does not resolve is a 400 from OpenRegister BEFORE
	// the schema is written, so a wrong value fails loudly instead of silently
	// producing unreachable schemas.
	const registerRef =
		registerRow?.id ?? registerRow?.uuid ?? registerRow?.slug ?? null
	if (registerRef === null) {
		warn(
			'!! no register row could be resolved — schemas created below would be UNREACHABLE by slug '
				+ "(the register's schema list is the boundary for every /api/objects/<register>/<slug> read).",
		)
	}
	const registerQuery =
		registerRef === null ? '' : `?register=${encodeURIComponent(registerRef)}`

	const after = await existingSchemaSlugs()
	// This count used to be computed and then thrown away. It is the one number
	// that says how far the BULK import got before it stopped, and its absence is
	// why an import that aborted on the 5th schema — leaving 4 orphan, unlinked
	// rows behind — looked exactly like an import that did nothing at all.
	const imported = [...after].filter((s) => !beforeImport.has(s)).length
	log(
		`bulk import produced ${imported} new schema row(s) before the per-schema fallback`,
	)
	const wanted = new Map(
		Object.entries(register.components.schemas).map(([name, s]) => [
			s.slug,
			{ name, s },
		]),
	)
	let createdIndividually = 0
	for (const [slug, { s }] of wanted) {
		if (after.has(slug)) continue
		// Build a minimal schema body OR doesn't choke on (slug/title/required/properties + x-openregister-*).
		const body = { ...s }
		const r = await api(
			'POST',
			`/index.php/apps/openregister/api/schemas${registerQuery}`,
			body,
		)
		if (r.ok) {
			createdIndividually++
			log(`  + created schema "${slug}" individually`)
			continue
		}

		// ── Diagnose a top-level `allOf` carrying OBJECTS ────────────────────
		// OpenRegister's `allOf` is a NARROWER dialect than JSON Schema's: an
		// array of PARENT SCHEMA REFERENCES (id, uuid or slug). See its
		// docs/Features/schemas.md (`"allOf": ["42"]`, `"allOf": ["person"]`) and
		// Schema::setAllOf() — "Array of schema IDs, UUIDs, or slugs".
		// SchemaMapper::extractAllOfDelta() passes each entry straight to
		// loadSchema(string|int $identifier), so an OBJECT entry raises a
		// TypeError. It is a TypeError, not an Exception, so that method's own
		// `catch (Exception)` does not catch it: a single POST 500s, and the
		// whole configuration import returns {"success":false} and stops, which
		// is what left `course` and `credential` present-but-unlinked below.
		//
		// This register carried three such blocks (lesson, grade-entry,
		// portfolio-entry) until they were removed. They were never enforced
		// anyway: Schema::getSchemaObject(), the only thing handed to the Opis
		// validator, emits title/description/version/type/required/$schema/$id/
		// properties and nothing else — no allOf, no if/then/else ever reaches a
		// validator in any OpenRegister build.
		//
		// Removing the three blocks from the register is the real fix, and it was
		// measured to work (settings/load goes {"success":false} → true and the
		// bulk import links all 118 by itself). It is NOT done here because it
		// also lands on two unit tests that assert the construct and on three
		// integration tests that only pass today by SKIPPING on the missing
		// register — its own slot. Until then the retry stands, and it now says
		// exactly what it is working around.
		if (
			Array.isArray(s.allOf)
			&& s.allOf.some((e) => e !== null && typeof e === 'object')
		) {
			warn(
				`  !! schema "${slug}" has a top-level allOf containing OBJECTS. OpenRegister's allOf takes parent-schema `
					+ `REFERENCES (id/uuid/slug) only; an object entry raises a TypeError in SchemaMapper::extractAllOfDelta() `
					+ `and aborts the WHOLE register import. OpenRegister evaluates no if/then/else at all, so the rule this `
					+ `expresses is not enforced by the register in any build.`,
			)
			const { allOf, ...withoutAllOf } = s
			const r2 = await api(
				'POST',
				`/index.php/apps/openregister/api/schemas${registerQuery}`,
				withoutAllOf,
			)
			if (r2.ok) {
				createdIndividually++
				warn(
					`  ~ created schema "${slug}" WITHOUT its top-level allOf. Nothing is lost at runtime — see above — but `
						+ `the register's own bulk import still cannot complete while the block is there.`,
				)
				continue
			}
			warn(
				`  ! could not create schema "${slug}" (status ${r.status}; retry without allOf also failed with ${r2.status}: ${(r2.text || '').slice(0, 200)})`,
			)
			continue
		}
		warn(
			`  ! could not create schema "${slug}" (status ${r.status}): ${(r.text || '').slice(0, 200)}`,
		)
	}

	// ── Verify the register actually CARRIES the schemas ─────────────────────
	// "the schema row exists" and "the register lists it" are different
	// questions, and only the second governs /api/objects/<register>/<slug>.
	// The `if (after.has(slug)) continue` skip above asks the first one, so any
	// schema left behind UNLINKED by an aborted bulk import is skipped here and
	// never gets a `?register=` create. Measured: an import that aborted on the
	// 5th schema left `course` and `credential` — 2 of the 6 slugs ci-seed.sh
	// gates on — present-but-unlinked, three times over.
	await ensureRegisterLinkage(registerRow, wanted)
	const finalSet = await existingSchemaSlugs()
	const present = [...wanted.keys()].filter((slug) => finalSet.has(slug))
	const missing = [...wanted.keys()].filter((slug) => !finalSet.has(slug))
	log(
		`register import: ${present.length}/${wanted.size} learniq schemas now present`
			+ (createdIndividually
				? ` (${createdIndividually} created individually)`
				: ''),
	)
	if (missing.length) warn(`still missing: ${missing.join(', ')}`)
	return { presentSlugs: new Set(present), missingSlugs: new Set(missing) }
}

// ── 3. Seed example objects ──────────────────────────────────────────────────
// Each entry: schemaSlug, a stable "marker" field+value to dedupe on, and the object body.

async function objectExists(slug, markerField, markerValue) {
	const r = await api(
		'GET',
		`/index.php/apps/openregister/api/objects/${REGISTER_SLUG}/${slug}?${encodeURIComponent(markerField)}=${encodeURIComponent(markerValue)}&_limit=1`,
	)
	const items =
		r.json?.results ?? r.json?.data ?? (Array.isArray(r.json) ? r.json : [])
	return items.length > 0 ? items[0] : null
}

const id = (o) => o && (o.uuid ?? o.id ?? o['@self']?.uuid)

async function createObject(slug, body) {
	const r = await api(
		'POST',
		`/index.php/apps/openregister/api/objects/${REGISTER_SLUG}/${slug}`,
		body,
	)
	const refusal = r.json?.errors
	if (r.status === 422 && refusal?.code === 'lifecycle-invalid-initial') {
		return createThenTransition(slug, body, refusal)
	}
	if (!r.ok) {
		const why = r.json?.errors ? JSON.stringify(r.json.errors) : r.text || ''
		warn(`  ! create ${slug} failed (status ${r.status}): ${why.slice(0, 400)}`)
		return null
	}
	return r.json
}

/**
 * Create a fixture in its lifecycle's initial state, then walk the declared
 * transitions to the state the fixture asked for.
 *
 * @param {string} slug The schema slug.
 * @param {object} body The fixture, carrying the wanted state.
 * @param {object} refusal OpenRegister's `lifecycle-invalid-initial` answer.
 * @return {Promise<object|null>} The object in the wanted state, or null.
 */
async function createThenTransition(slug, body, refusal) {
	const { field, initial, attempted } = refusal
	const path = lifecyclePath(lifecycleOf(loadRegister(), slug), initial, attempted)
	if (path === null) {
		warn(`  ! create ${slug} failed: no transition path from "${initial}" to "${attempted}"`)
		return null
	}
	let obj = await createObject(slug, { ...body, [field]: initial })
	for (const action of path) {
		if (!obj) {
			return null
		}
		const t = await api(
			'POST',
			`/index.php/apps/openregister/api/objects/${id(obj)}/transition`,
			{ action },
		)
		if (!t.ok) {
			warn(
				`  ! ${slug} ${id(obj)}: transition ${action} refused (status ${t.status}): ${(t.text || '').slice(0, 300)}`,
			)
			return null
		}
		obj = t.json?.object ?? t.json
	}
	return obj
}


/**
 * Bring an object that already exists to a fixture's fields and state.
 *
 * A row can exist before its seeding step runs: composing a report period
 * creates a draft ReportCard per learner, so the step's marker finds that
 * draft and the card the scenario needs never reaches its state. Write the
 * fixture's other fields, then walk the declared transitions to its state.
 *
 * @param {string} slug The schema slug.
 * @param {object|null} obj The existing object.
 * @param {object} body The fixture, carrying the wanted state.
 * @return {Promise<object|null>} The object in the wanted state, or null.
 */
async function bringToState(slug, obj, body) {
	const lifecycle = lifecycleOf(loadRegister(), slug)
	const field = lifecycle?.property ?? 'lifecycle'
	const wanted = body[field]
	if (!obj || typeof wanted !== 'string' || obj[field] === wanted) {
		return obj
	}
	const path = lifecyclePath(lifecycle, String(obj[field] ?? lifecycle?.initial ?? ''), wanted)
	if (path === null) {
		warn(`  ! ${slug} ${id(obj)}: no transition path from "${obj[field]}" to "${wanted}"`)
		return obj
	}
	const { [field]: _state, ...fields } = body
	const patched = await api(
		'PATCH',
		`/index.php/apps/openregister/api/objects/${REGISTER_SLUG}/${slug}/${id(obj)}`,
		fields,
	)
	if (!patched.ok) {
		warn(`  ! ${slug} ${id(obj)}: update refused (status ${patched.status}): ${(patched.text || '').slice(0, 300)}`)
		return obj
	}
	let current = patched.json ?? obj
	for (const action of path) {
		const t = await api(
			'POST',
			`/index.php/apps/openregister/api/objects/${id(obj)}/transition`,
			{ action },
		)
		if (!t.ok) {
			warn(`  ! ${slug} ${id(obj)}: transition ${action} refused (status ${t.status}): ${(t.text || '').slice(0, 300)}`)
			return current
		}
		current = t.json?.object ?? t.json
	}
	return current
}

/**
 * The tenant_id every seeded object carries.
 *
 * @return {Promise<string>} learniq's default tenant (seed-tenant.mjs)
 */
async function resolveTenant() {
	return SEED_TENANT
}

/**
 * The demo programme and its curriculum plan.
 *
 * @param {object} ctx The seeding context: seed(), TENANT and the objects earlier steps made.
 */
async function seedProgrammeAndPlan(ctx) {
	const { seed, TENANT } = ctx
	// Programme + CurriculumPlan
	const prog = await seed(
		'programme',
		{ field: 'code', value: 'DEMO-HBOV' },
		{
			name: 'HBO-V bachelor (demo)',
			code: 'DEMO-HBOV',
			level: 'hbo',
			description: 'Demo nursing bachelor',
			tenant_id: TENANT,
		},
	)
	const plan = await seed(
		'curriculum-plan',
		{ field: 'name', value: 'HBO-V curriculum (demo)' },
		{
			name: 'HBO-V curriculum (demo)',
			kind: 'oer',
			formula: 'weighted-average',
			components: [
				{
					componentId: 'c1',
					label: 'Exam',
					weight: 3,
					period: 'P1',
					kind: 'assessment',
				},
				{
					componentId: 'c2',
					label: 'Essay',
					weight: 1,
					period: 'P1',
					kind: 'assignment',
				},
			],
			periods: [
				{
					periodId: 'P1',
					label: 'Period 1',
					startDate: '2026-09-01',
					endDate: '2026-12-31',
				},
			],
			tenant_id: TENANT,
		},
	)
	Object.assign(ctx, { plan, prog })
}

/**
 * The courses: a root course, a sub-course and a compliance course.
 *
 * @param {object} ctx The seeding context: seed(), TENANT and the objects earlier steps made.
 */
async function seedCourses(ctx) {
	const { seed, TENANT, plan, prog } = ctx
	// Courses (one recursive)
	const courseRoot = await seed(
		'course',
		{ field: 'code', value: 'DEMO-ANAT' },
		{
			code: 'DEMO-ANAT',
			name: 'Anatomy (demo)',
			level: 'hbo',
			language: 'nl',
			mandatoryTraining: false,
			tenant_id: TENANT,
			...(id(plan) ? { curriculumPlanId: id(plan) } : {}),
			...(id(prog) ? { programmeIds: [id(prog)] } : {}),
		},
	)
	const courseSub = await seed(
		'course',
		{ field: 'code', value: 'DEMO-ANAT-1' },
		{
			code: 'DEMO-ANAT-1',
			name: 'Anatomy — module 1 (demo)',
			level: 'hbo',
			language: 'nl',
			mandatoryTraining: false,
			tenant_id: TENANT,
			...(id(courseRoot) ? { parentCourseId: id(courseRoot) } : {}),
		},
	)
	const courseCompliance = await seed(
		'course',
		{ field: 'code', value: 'DEMO-AVG' },
		{
			code: 'DEMO-AVG',
			name: 'AVG refresher (demo)',
			level: 'corporate',
			language: 'nl',
			mandatoryTraining: true,
			regulationSlug: 'AVG',
			tenant_id: TENANT,
		},
	)
	Object.assign(ctx, { courseCompliance, courseRoot, courseSub })
}

/**
 * The lessons of the root course and the compliance lesson.
 *
 * @param {object} ctx The seeding context: seed(), TENANT and the objects earlier steps made.
 */
async function seedLessons(ctx) {
	const { seed, TENANT, courseCompliance, courseRoot, courseSub } = ctx
	// Lessons
	let complianceLesson = null
	for (const [n, cid] of [
		[1, id(courseSub)],
		[2, id(courseSub)],
		[3, id(courseRoot)],
		[4, id(courseRoot)],
		[5, id(courseCompliance)],
	]) {
		if (!cid) continue
		const l = await seed(
			'lesson',
			{ field: 'name', value: `Demo lesson ${n}` },
			{
				courseId: cid,
				name: `Demo lesson ${n}`,
				order: n,
				contentType: 'text',
				mandatoryTraining: n === 5,
				tenant_id: TENANT,
			},
		)
		if (n === 5) complianceLesson = l
	}
	Object.assign(ctx, { complianceLesson })
}

/**
 * The cohort and its learner profiles.
 *
 * @param {object} ctx The seeding context: seed(), TENANT and the objects earlier steps made.
 */
async function seedCohortAndLearners(ctx) {
	const { seed, TENANT, courseRoot, prog } = ctx
	// Cohort + LearnerProfiles
	const cohort = await seed(
		'cohort',
		{ field: 'name', value: 'Demo cohort 2026' },
		{
			name: 'Demo cohort 2026',
			period: 'P1',
			academicYear: '2026',
			learnerIds: ['demo-learner-1', 'demo-learner-2', 'demo-learner-3'],
			tenant_id: TENANT,
			...(id(courseRoot) ? { courseId: id(courseRoot) } : {}),
			...(id(prog) ? { programmeId: id(prog) } : {}),
		},
	)
	for (let n = 1; n <= 3; n++) {
		await seed(
			'learner-profile',
			{ field: 'ncUserId', value: `demo-learner-${n}` },
			{
				ncUserId: `demo-learner-${n}`,
				givenName: `Demo${n}`,
				familyName: 'Learner',
				roles: n === 1 ? ['learner', 'manager'] : ['learner'],
				tenant_id: TENANT,
			},
		)
	}
	Object.assign(ctx, { cohort })
}

/**
 * The cohort's sessions.
 *
 * @param {object} ctx The seeding context: seed(), TENANT and the objects earlier steps made.
 */
async function seedSessions(ctx) {
	const { seed, TENANT, cohort, courseRoot } = ctx
	// Sessions
	let firstSession = null
	for (const [n, when] of [
		[1, '2026-09-07T10:00:00Z'],
		[2, '2026-09-14T10:00:00Z'],
	]) {
		if (!id(cohort)) break
		const sess = await seed(
			'session',
			{ field: 'title', value: `Demo session ${n}` },
			{
				cohortId: id(cohort),
				title: `Demo session ${n}`,
				startsAt: when,
				endsAt: when.replace('10:00', '12:00'),
				location: 'Room A',
				tenant_id: TENANT,
				...(id(courseRoot) ? { courseId: id(courseRoot) } : {}),
			},
		)
		if (n === 1) firstSession = sess
	}
	Object.assign(ctx, { firstSession })
}

/**
 * The course materials.
 *
 * @param {object} ctx The seeding context: seed(), TENANT and the objects earlier steps made.
 */
async function seedMaterials(ctx) {
	const { seed, TENANT, courseRoot } = ctx
	// Materials
	for (const n of [1, 2])
		await seed(
			'material',
			{ field: 'title', value: `Demo material ${n}` },
			{
				title: `Demo material ${n}`,
				kind: 'reading',
				fileRef: `demo://material/${n}`,
				order: n,
				tenant_id: TENANT,
				...(id(courseRoot) ? { courseId: id(courseRoot) } : {}),
			},
		)
}

/**
 * The rubric, the assignments and their submissions.
 *
 * @param {object} ctx The seeding context: seed(), TENANT and the objects earlier steps made.
 */
async function seedAssignments(ctx) {
	const { seed, TENANT, courseCompliance, courseRoot } = ctx
	// Rubric + Assignments + Submissions
	const rubric = await seed(
		'rubric',
		{ field: 'name', value: 'Demo rubric' },
		{
			name: 'Demo rubric',
			criteria: [
				{
					criterionId: 'r1',
					label: 'Content',
					weight: 1,
					levels: [
						{ levelId: 'l1', label: 'Poor', points: 1 },
						{ levelId: 'l2', label: 'Good', points: 5 },
					],
				},
			],
			maxPoints: 5,
			tenant_id: TENANT,
		},
	)
	// `dueAt` is `format: date-time`, not `date`. A bare '2026-10-01' is rejected
	// with "should match format 'date-time'", which the seeder used to log and
	// swallow — so Assignment silently had zero rows while the index spec's
	// seeded-schema list still claimed it had some.
	const a1 = await seed(
		'assignment',
		{ field: 'title', value: 'Demo assignment 1' },
		{
			title: 'Demo assignment 1',
			instructions: 'Write an essay.',
			dueAt: '2026-10-01T23:59:00Z',
			maxPoints: 10,
			allowLateSubmission: true,
			latePenaltyPercent: 10,
			tenant_id: TENANT,
			...(id(courseRoot) ? { courseId: id(courseRoot) } : {}),
			...(id(rubric) ? { rubricId: id(rubric) } : {}),
		},
	)
	await seed(
		'assignment',
		{ field: 'title', value: 'Demo assignment 2' },
		{
			title: 'Demo assignment 2',
			instructions: 'Group work.',
			dueAt: '2026-11-01T23:59:00Z',
			maxPoints: 10,
			groupSubmission: true,
			tenant_id: TENANT,
			...(id(courseCompliance) ? { courseId: id(courseCompliance) } : {}),
		},
	)
	if (id(a1)) {
		for (const ln of ['demo-learner-1', 'demo-learner-2'])
			await seed(
				'submission',
				{ field: 'assignmentId', value: id(a1) },
				{
					assignmentId: id(a1),
					learnerIds: [ln],
					attachmentRefs: [`demo://sub/${ln}`],
					submittedAt: '2026-09-30T12:00:00Z',
					tenant_id: TENANT,
				},
			)
	}
}

/**
 * The assessment, its item and a result.
 *
 * @param {object} ctx The seeding context: seed(), TENANT and the objects earlier steps made.
 */
async function seedAssessments(ctx) {
	const { seed, TENANT, courseRoot } = ctx
	// Assessment + Item + Result
	const item = await seed(
		'item',
		{ field: 'title', value: 'Demo MC item' },
		{
			name: 'Demo MC item',
			title: 'Demo MC item',
			interactionType: 'choice',
			qtiBody: '<qti-assessment-item/>',
			correctResponse: { value: 'A' },
			maxScore: 1,
			tenant_id: TENANT,
		},
	)
	const assess = await seed(
		'exam',
		{ field: 'title', value: 'Demo quiz' },
		{
			title: 'Demo quiz',
			scoringScheme: 'points',
			maxAttempts: 1,
			keepScore: 'last',
			tenant_id: TENANT,
			...(id(item) ? { itemRefs: [{ itemId: id(item), points: 1 }] } : {}),
			...(id(courseRoot) ? { courseId: id(courseRoot) } : {}),
		},
	)
	if (id(assess))
		await seed(
			'assessment-result',
			{ field: 'assessmentId', value: id(assess) },
			{
				assessmentId: id(assess),
				learnerId: 'demo-learner-1',
				attemptNumber: 1,
				responses: [],
				startedAt: '2026-09-15T10:00:00Z',
				submittedAt: '2026-09-15T10:30:00Z',
				tenant_id: TENANT,
			},
		)
}

/**
 * The grade scale, the grade entries and the final grade.
 *
 * @param {object} ctx The seeding context: seed(), TENANT and the objects earlier steps made.
 */
async function seedGrades(ctx) {
	const { seed, TENANT, courseRoot, plan } = ctx
	// GradeScale + GradeEntries + FinalGrade.
	// GradeScale.kind, GradeEntry.curriculumPlanId/gradeScaleId and
	// FinalGrade.curriculumPlanId/gradeScaleId are all in the register's
	// `required` list; omitting them made every create 400 and left the whole
	// grading surface with zero rows.
	const scale = await seed(
		'grade-scale',
		{ field: 'name', value: 'NL 1-10 (demo)' },
		{ name: 'NL 1-10 (demo)', kind: 'numeric', tenant_id: TENANT },
	)
	if (id(plan) && id(scale)) {
		for (let n = 1; n <= 3; n++) {
			await seed(
				'grade-entry',
				{ field: 'value', value: 6 + n },
				{
					learnerId: 'demo-learner-1',
					curriculumPlanId: id(plan),
					gradeScaleId: id(scale),
					value: 6 + n,
					period: 'P1',
					componentId: 'c1',
					weight: 1,
					lifecycle: 'published',
					tenant_id: TENANT,
				},
			)
		}
		await seed(
			'final-grade',
			{ field: 'learnerId', value: 'demo-learner-1' },
			{
				learnerId: 'demo-learner-1',
				curriculumPlanId: id(plan),
				gradeScaleId: id(scale),
				value: 7.5,
				passed: true,
				tenant_id: TENANT,
				...(id(courseRoot) ? { courseId: id(courseRoot) } : {}),
			},
		)
	}
	Object.assign(ctx, { scale })
}

/**
 * The learning plan template, a learning plan and its evaluation and signature.
 *
 * @param {object} ctx The seeding context: seed(), TENANT and the objects earlier steps made.
 */
async function seedLearningPlans(ctx) {
	const { seed, TENANT, cohort } = ctx
	// LearningPlan stack
	const lpt = await seed(
		'learning-plan-template',
		{ field: 'kind', value: 'opp' },
		{
			name: 'OPP-VO template (demo)',
			kind: 'opp',
			goalDomains: ['leren-en-ontwikkeling'],
			requiredSignerRoles: ['learner', 'parent', 'coordinator'],
			tenant_id: TENANT,
		},
	)
	// `coordinatorId` is required on LearningPlan; `evaluatedAt`/`evaluatedBy` on
	// LearningPlanEvaluation; `subjectKind` on Signature. All three were omitted.
	const lp = await seed(
		'learning-plan',
		{ field: 'learnerId', value: 'demo-learner-2' },
		{
			learnerId: 'demo-learner-2',
			kind: 'opp',
			coordinatorId: 'coordinator-1',
			period: '2026-2027',
			version: 1,
			goals: [
				{
					goalId: 'g1',
					description: 'Improve reading',
					domain: 'leren-en-ontwikkeling',
					status: 'open',
				},
			],
			tenant_id: TENANT,
			...(id(lpt) ? { templateId: id(lpt) } : {}),
			...(id(cohort) ? { cohortId: id(cohort) } : {}),
		},
	)
	if (id(lp)) {
		await seed(
			'learning-plan-evaluation',
			{ field: 'learningPlanId', value: id(lp) },
			{
				learningPlanId: id(lp),
				narrative: 'First review',
				evaluatedAt: '2026-12-15',
				evaluatedBy: 'coordinator-1',
				nextReviewAt: '2027-01-15',
				tenant_id: TENANT,
			},
		)
		await seed(
			'signature',
			{ field: 'subjectId', value: id(lp) },
			{
				subjectKind: 'learning-plan',
				subjectId: id(lp),
				subjectVersion: 1,
				signerId: 'coordinator-1',
				signerRole: 'coordinator',
				signedAt: '2026-09-10T10:00:00Z',
				assuranceLevel: 'basic',
				method: 'click-to-confirm',
				tenant_id: TENANT,
			},
		)
	}
}

/**
 * The attendance threshold, records and flag.
 *
 * @param {object} ctx The seeding context: seed(), TENANT and the objects earlier steps made.
 */
async function seedAttendance(ctx) {
	const { seed, TENANT, cohort, firstSession } = ctx
	// Attendance stack
	const thr = await seed(
		'attendance-threshold',
		{ field: 'name', value: 'Leerplicht 16uur (demo)' },
		{
			name: 'Leerplicht 16uur (demo)',
			kind: 'leerplicht-16uur',
			scope: 'per-learner',
			window: { type: 'rolling-weeks', weeks: 4 },
			metric: 'unexcused-lesuren',
			limit: 16,
			lesuurMinutes: 60,
			onCross: {
				notify: true,
				notifyRoles: ['mentor', 'coordinator'],
				createFlag: true,
				dataExchangeTarget: 'leerplicht',
			},
			active: true,
			tenant_id: TENANT,
		},
	)
	// `sessionId` is required on AttendanceRecord — without it all five creates
	// 400'd and the attendance surface had zero rows.
	for (let n = 1; n <= 5; n++) {
		if (!id(cohort) || !id(firstSession)) break
		await seed(
			'attendance-record',
			{ field: 'learnerId', value: `demo-learner-${(n % 3) + 1}` },
			{
				sessionId: id(firstSession),
				learnerId: `demo-learner-${(n % 3) + 1}`,
				status: n === 4 ? 'absent-unexcused' : 'present',
				minutesAttended: n === 4 ? 0 : 120,
				markedBy: 'teacher-1',
				markedAt: `2026-09-0${n}T12:00:00Z`,
				tenant_id: TENANT,
				...(id(cohort) ? { cohortId: id(cohort) } : {}),
			},
		)
	}
	const learner3 = await objectExists('learner-profile', 'ncUserId', 'demo-learner-3')
	await seed(
		'excuse-request',
		{ field: 'learnerId', value: 'demo-learner-3' },
		{
			learnerId: 'demo-learner-3',
			...(id(learner3) ? { learnerRef: id(learner3) } : {}),
			submittedBy: 'parent-3',
			dateFrom: '2026-09-08',
			dateTo: '2026-09-09',
			reason: 'illness',
			reasonKind: 'illness',
			submittedAuthLevel: 'substantial',
			tenant_id: TENANT,
		},
	)
	if (id(thr))
		await seed(
			'attendance-flag',
			{ field: 'attendanceThresholdId', value: id(thr) },
			{
				learnerId: 'demo-learner-2',
				attendanceThresholdId: id(thr),
				windowStart: '2026-09-01',
				windowEnd: '2026-09-28',
				metricValue: 16,
				breachingRecordIds: [],
				tenant_id: TENANT,
			},
		)
}

/**
 * Regulations, attestations, credentials and enrolments.
 *
 * @param {object} ctx The seeding context: seed(), TENANT and the objects earlier steps made.
 */
async function seedCompliance(ctx) {
	const { seed, TENANT, created, cohort, complianceLesson, courseCompliance, courseRoot } = ctx
	// Compliance: Regulations, Attestations, Credentials, Enrolments.
	// `audienceScope` (Regulation) and `issuerDid`/`signature`/`openbadges3Payload`
	// (Credential) are required; Credential.learnerId is `format: uuid`, so the
	// LearnerProfile UUID is used rather than the NC user id.
	// ⚠️ `@self.slug` IS NOT DECORATION HERE, AND IT MUST EQUAL THE BUSINESS SLUG.
	// Regulation declares a data property literally called `slug` (the business
	// key, "AVG"), and OpenRegister's SaveObject reads
	// `@self.slug ?? data.slug` into the object's METADATA `_slug` — one of the
	// four columns `/api/objects/<register>/<schema>/<identifier>` matches an
	// identifier against (_id, _uuid, _slug, _uri). So a regulation posted
	// WITHOUT `@self` still lands with `_slug: "AVG"`, and any second writer
	// that disagrees about the identity adds a SECOND row answering to `AVG` —
	// which turns the detail lookup into an HTTP 500
	// (MultipleObjectsReturnedException), not a 404. Measured: run
	// 34468461118, `Error fetching learniq-Regulation/AVG: 500`.
	//
	// lib/Settings/learniq_register.json ships the same two identities on its
	// own AVG regulation, so both writers now name the record the same way and
	// whichever runs first is the one the other finds.
	for (const slug of ['AVG', 'NIS2'])
		await seed(
			'regulation',
			{ field: 'slug', value: slug },
			{
				'@self': { slug },
				slug,
				name: `${slug} (demo)`,
				audienceScope: 'all-employees',
				tenant_id: TENANT,
			},
		)
	for (let n = 1; n <= 2; n++)
		await seed(
			'attestation',
			{ field: 'learnerId', value: `demo-learner-${n}` },
			{
				learnerId: `demo-learner-${n}`,
				lessonId:
					id(complianceLesson) ?? id(courseCompliance) ?? 'demo-lesson',
				courseId: id(courseCompliance) ?? 'demo-course',
				regulationSlug: 'AVG',
				score: 90,
				lifecycle: 'drafted',
				tenant_id: TENANT,
			},
		)
	for (let n = 1; n <= 2; n++) {
		const learner = created['learner-profile']
		await seed(
			'credential',
			{ field: 'issuedBy', value: `Conduction ${n}` },
			{
				learnerId: id(learner) ?? TENANT,
				kind: 'certificate',
				issuedAt: '2026-09-01T09:00:00Z',
				issuerDid: 'did:web:demo.conduction.nl',
				signature: `demo-signature-${n}`,
				openbadges3Payload: {
					'@context': ['https://www.w3.org/ns/credentials/v2'],
					type: ['VerifiableCredential', 'OpenBadgeCredential'],
				},
				issuedBy: `Conduction ${n}`,
				source: 'auto',
				regulationSlug: 'AVG',
				lifecycle: 'issued',
				tenant_id: TENANT,
				...(id(courseCompliance) ? { courseId: id(courseCompliance) } : {}),
			},
		)
	}
	// `lifecycle: 'active'` on the first enrolment is load-bearing, not colour.
	// Enrolment.lifecycle DEFAULTS TO 'pending' and this seeder never set it, so
	// the instance held no active enrolment at all — which silently disabled
	// talk-classroom-spaces.spec.ts's "an enrolled learner sees the join-call
	// action" scenario: its `lifecycle === 'active'` guard matched nothing and
	// the test SKIPPED on every green run rather than failing. The schema calls
	// the field engine-managed ("do not set directly"), but this is fixture data
	// for a scenario that is *about* an enrolled learner, and this file already
	// seeds lifecycle directly elsewhere (published / drafted / issued / queued).
	// The Sessions above are seeded against the same `cohort`, so the active
	// enrolment and a Session genuinely share a cohortId.
	for (let n = 1; n <= 2; n++)
		await seed(
			'enrolment',
			{ field: 'learnerId', value: `demo-learner-${n}` },
			{
				learnerId: `demo-learner-${n}`,
				courseId: id(courseCompliance) ?? id(courseRoot) ?? 'demo-course',
				mandatory: n === 1,
				dueDate: '2026-12-01',
				source: 'bulk',
				lifecycle: n === 1 ? 'active' : 'pending',
				tenant_id: TENANT,
				...(id(cohort) ? { cohortId: id(cohort) } : {}),
			},
		)
}

/**
 * The xAPI statement and the data exchange objects.
 *
 * @param {object} ctx The seeding context: seed(), TENANT and the objects earlier steps made.
 */
async function seedXapiAndDataExchange(ctx) {
	const { seed, TENANT, cohort } = ctx
	// xAPI, DataExchange. (AiFeature governance is delegated to Hermiq — learniq seeds no AiFeature objects.)
	// `stored` (XapiStatement), `direction`/`sourceSchema` (DataMappingProfile)
	// and `requestedAt` (DataExchangeJob) are required and were all missing.
	await seed(
		'xapi-statement',
		{ field: 'verb', value: 'completed' },
		{
			actor: { account: { name: 'demo-learner-1' } },
			verb: { id: 'http://adlnet.gov/expapi/verbs/completed' },
			object: { id: 'demo://lesson/5' },
			stored: '2026-09-30T10:00:01Z',
			version: '1.0.3',
			timestamp: '2026-09-30T10:00:00Z',
			tenant_id: TENANT,
		},
	)
	await seed(
		'data-mapping-profile',
		{ field: 'name', value: 'Demo BRON mapping' },
		{
			name: 'Demo BRON mapping',
			target: 'bron-rod',
			direction: 'export',
			sourceSchema: 'enrolment',
			tenant_id: TENANT,
		},
	)
	await seed(
		'data-exchange-job',
		{ field: 'target', value: 'bron-rod' },
		{
			direction: 'export',
			target: 'bron-rod',
			scope: { cohortId: id(cohort) ?? null },
			lifecycle: 'queued',
			requestedBy: 'admin',
			requestedAt: '2026-09-30T10:00:00Z',
			tenant_id: TENANT,
		},
	)
}

/**
 * The portfolio and its entries.
 *
 * @param {object} ctx The seeding context: seed(), TENANT and the objects earlier steps made.
 */
async function seedPortfolio(ctx) {
	const { seed, TENANT } = ctx
	// Portfolio + PortfolioEntry — the third schema OpenRegister 500s on. Seeded
	// so its index page has a row once the allOf-strip retry lands it.
	const portfolio = await seed(
		'portfolio',
		{ field: 'learnerId', value: 'demo-learner-1' },
		{
			learnerId: 'demo-learner-1',
			kind: 'personal',
			title: 'Demo portfolio',
			tenant_id: TENANT,
		},
	)
	if (id(portfolio)) {
		await seed(
			'portfolio-entry',
			{ field: 'title', value: 'Demo reflection' },
			{
				portfolioId: id(portfolio),
				learnerId: 'demo-learner-1',
				title: 'Demo reflection',
				evidenceKind: 'reflection',
				reflectionText: 'What I learned this period.',
				tenant_id: TENANT,
			},
		)
	}
}

/**
 * Lessons in the states adaptive-release and progress-tracking look for.
 *
 * @param {object} ctx The seeding context: seed(), TENANT and the objects earlier steps made.
 */
async function seedReleaseLessons(ctx) {
	const { seed, TENANT, courseRoot, courseSub } = ctx
	// ── Fixtures for scenarios that were SKIPPING rather than running ──────
	//
	// Fourteen spec-coverage scenarios stood down on `test.skip(!row, 'No X
	// seeded…')`, which cannot tell "never seeded" from "the seeder owes this
	// and did not make it" and reports the second as a pass. Once those became
	// requireFixture() the fourteen failed, and every one named a fixture that
	// simply does not exist here: five Lesson states, and four schemas this
	// file never created a single row for.
	//
	// `lifecycle` is set directly, as it already is above for grade-entry /
	// enrolment / credential: these are fixtures FOR scenarios about a
	// particular state, and the state is the thing under test.

	// Lessons in the states adaptive-release and progress-tracking look for.
	// `Demo lesson 6` is deliberately plain — published, text, no
	// releaseConditions, no availableAfterDays — because two scenarios want
	// exactly "an ungated published lesson" and one of them asserts the ABSENCE
	// of a gate.
	await seed(
		'lesson',
		{ field: 'name', value: 'Demo lesson 6 (published, ungated)' },
		{
			courseId: id(courseSub) ?? id(courseRoot),
			name: 'Demo lesson 6 (published, ungated)',
			order: 6,
			contentType: 'text',
			lifecycle: 'published',
			tenant_id: TENANT,
		},
	)
	await seed(
		'lesson',
		{ field: 'name', value: 'Demo lesson 7 (cmi5)' },
		{
			courseId: id(courseSub) ?? id(courseRoot),
			name: 'Demo lesson 7 (cmi5)',
			order: 7,
			contentType: 'cmi5',
			lifecycle: 'published',
			tenant_id: TENANT,
		},
	)
	// ⚠️ NO `lessonId`, AND THIS GATE THEREFORE DOES NOT GATE.
	//
	// Sending one made OpenRegister refuse the whole create with
	// `403 Unresolved reference: schema:///Lesson#` — it does not resolve a
	// $ref inside an ARRAY ITEM, even a self-referential one, even when the
	// target exists (ConductionNL/openregister#2179).
	//
	// Dropping it makes the write succeed, because
	// `releaseConditions.items.required` is `["kind"]` alone. But
	// LessonReleaseEvaluator::evaluateLessonCompletedCondition() returns
	// `blocked => false` immediately when `lessonId` is empty, so this Lesson
	// is never actually locked. The row exists to keep the discovery predicate
	// honest — it is NOT a working release gate, and the scenario that needs a
	// real one is `test.fixme` in adaptive-release.spec.ts rather than passing
	// against this stand-in.
	await seed(
		'lesson',
		{ field: 'name', value: 'Demo lesson 8 (gated on a prerequisite)' },
		{
			courseId: id(courseSub) ?? id(courseRoot),
			name: 'Demo lesson 8 (gated on a prerequisite)',
			order: 8,
			contentType: 'text',
			lifecycle: 'published',
			tenant_id: TENANT,
			releaseConditions: [{ kind: 'lesson-completed' }],
		},
	)
	await seed(
		'lesson',
		{ field: 'name', value: 'Demo lesson 9 (drip-released)' },
		{
			courseId: id(courseSub) ?? id(courseRoot),
			name: 'Demo lesson 9 (drip-released)',
			order: 9,
			contentType: 'text',
			lifecycle: 'published',
			availableAfterDays: 7,
			tenant_id: TENANT,
		},
	)
}

/**
 * The report periods: one locked, one composed.
 *
 * @param {object} ctx The seeding context: seed(), TENANT and the objects earlier steps made.
 */
async function seedReportPeriods(ctx) {
	const { seed, TENANT, cohort, plan } = ctx
	// ReportPeriods. `isLocked` is a MATERIALISED calculation, not a stored
	// field — the register declares it as `lockDate` set AND `lockDate < now`,
	// which ReportPeriodComposeGuard reads directly. So a period is made
	// "locked" by giving it a lockDate in the PAST; setting isLocked would
	// write a field the schema does not have.
	//
	// ⚠️ P1 IS LOAD-BEARING EVEN THOUGH NOTHING REFERENCES THE BINDING. Two
	// scenarios DISCOVER it by shape — "an open + isLocked ReportPeriod" and
	// the ReportPeriodLockGuard one, which then looks for a concept GradeEntry
	// whose `period` matches its `periodCode` ('P1'). Deleting this because the
	// variable looks unused would take both of them out.
	// eslint-disable-next-line no-unused-vars
	const periodLocked =
		id(plan) && id(cohort)
			? await seed(
					'report-period',
					{ field: 'periodCode', value: 'P1' },
					{
						name: 'Rapportperiode 1 (demo)',
						academicYear: '2026',
						periodCode: 'P1',
						startDate: '2026-09-01',
						endDate: '2026-12-31',
						curriculumPlanIds: [id(plan)],
						cohortIds: [id(cohort)],
						lockDate: '2026-01-15T00:00:00Z',
						lifecycle: 'open',
						tenant_id: TENANT,
					},
				)
			: null
	const periodComposed =
		id(plan) && id(cohort)
			? await seed(
					'report-period',
					{ field: 'periodCode', value: 'P2' },
					{
						name: 'Rapportperiode 2 (demo, composed)',
						academicYear: '2026',
						periodCode: 'P2',
						startDate: '2027-01-01',
						endDate: '2027-03-31',
						curriculumPlanIds: [id(plan)],
						cohortIds: [id(cohort)],
						lockDate: '2026-02-15T00:00:00Z',
						lifecycle: 'composed',
						tenant_id: TENANT,
					},
				)
			: null
	Object.assign(ctx, { periodComposed })
}

/**
 * The grade entries the report period guards and the visibility window act on.
 *
 * @param {object} ctx The seeding context: seed(), TENANT and the objects earlier steps made.
 */
async function seedPeriodGradeEntries(ctx) {
	const { seed, TENANT, plan, scale } = ctx
	// A concept GradeEntry inside the locked period's scope — the row the
	// ReportPeriodLockGuard scenario needs something to refuse.
	if (id(plan) && id(scale)) {
		await seed(
			'grade-entry',
			{ field: 'componentId', value: 'c-concept' },
			{
				learnerId: 'demo-learner-2',
				curriculumPlanId: id(plan),
				gradeScaleId: id(scale),
				value: 6,
				period: 'P1',
				componentId: 'c-concept',
				weight: 1,
				lifecycle: 'concept',
				tenant_id: TENANT,
			},
		)
	}
	// A published GradeEntry whose visibility window has NOT opened yet. The
	// date is far enough out that this fixture does not quietly expire and take
	// the scenario with it — a fixture that stops matching on a given date is
	// the same silent hole this whole block exists to close.
	if (id(plan) && id(scale)) {
		ctx.futureGrade = await seed(
			'grade-entry',
			{ field: 'componentId', value: 'c-future' },
			{
				learnerId: 'demo-learner-1',
				curriculumPlanId: id(plan),
				gradeScaleId: id(scale),
				value: 8,
				// No report period governs P3: publishing into the locked P1 is refused.
				period: 'P3',
				componentId: 'c-future',
				weight: 1,
				lifecycle: 'published',
				visibleFrom: '2099-01-01T00:00:00Z',
				tenant_id: TENANT,
			},
		)
	}
}

/**
 * The report cards on the composed period.
 *
 * @param {object} ctx The seeding context: seed(), TENANT and the objects earlier steps made.
 */
async function seedReportCards(ctx) {
	const { seed, TENANT, cohort, periodComposed, plan, futureGrade } = ctx
	// One subject row: finalise is guarded on a mentor comment AND subject
	// grades (ReportCard finalise: "needs a mentor comment and subject grades"),
	// so a card that should reach finalised or published carries one.
	const subjectRow = (sources) => (id(plan)
		? { subjectGrades: [{ curriculumPlanId: id(plan), periodAverage: 7.5, passed: true, sourceGradeEntryIds: sources }] }
		: {})
	// A composed period already holds a draft card per learner, which the
	// learnerId marker finds: bring that card to the fixture's state.
	const seedCard = async (marker, body) =>
		bringToState('report-card', await seed('report-card', marker, body), body)
	// ReportCards, one per lifecycle state the review surface is asserted in.
	//
	// ⚠️ ALL OF THEM HANG OFF THE **COMPOSED** PERIOD, NOT THE LOCKED ONE.
	// RapportvergaderingReviewView renders the card grid inside a `v-else`:
	//
	//     v-if="period.lifecycle === 'open'"   -> "not composed yet" + Compose
	//     <template v-else>                    -> the grid, with Finalise/Reopen
	//
	// so a card attached to an OPEN period is invisible no matter how correct
	// the card itself is — the review page shows the compose prompt instead and
	// the scenarios fail on `element(s) not found`. The card LIST query is not
	// lifecycle-filtered, which is what made this look like a data problem at
	// first; the gate is in the template.
	//
	// It is also simply what the domain says: cards come INTO existence by
	// composition, so a card on a period that has not been composed is not a
	// state the app can reach.
	if (id(periodComposed)) {
		await seedCard(
			{ field: 'learnerId', value: 'demo-learner-1' },
			{
				learnerId: 'demo-learner-1',
				reportPeriodId: id(periodComposed),
				mentorComment: '',
				lifecycle: 'rapportvergadering-review',
				tenant_id: TENANT,
				...(id(cohort) ? { cohortId: id(cohort) } : {}),
			},
		)
		// The finalised card carries a subject row citing the not-yet-visible
		// GradeEntry. It used to be left out:
		// OpenRegister refused the array-item `$ref: "CurriculumPlan"` with
		// `403 Unresolved reference`, which also kept the finalise guard (mentor
		// comment AND subject grades) from ever passing, so no finalised or
		// published card was seeded and both review scenarios failed on a
		// missing fixture. OpenRegister main resolves it now (measured
		// 30 Nov 2026 on a sandbox: the create answers 201 with the row).
		await seedCard(
			{ field: 'learnerId', value: 'demo-learner-2' },
			{
				learnerId: 'demo-learner-2',
				reportPeriodId: id(periodComposed),
				mentorComment: 'Goede vooruitgang dit rapport.',
				lifecycle: 'finalised',
				composedAt: '2026-12-20T12:00:00Z',
				// Cites the GradeEntry whose window opens in 2099, for the
				// publish-blocked-while-visibility-window-not-open scenario.
				...subjectRow(id(futureGrade) ? [id(futureGrade)] : []),
				tenant_id: TENANT,
				...(id(cohort) ? { cohortId: id(cohort) } : {}),
			},
		)
	}
	if (id(periodComposed)) {
		await seedCard(
			{ field: 'learnerId', value: 'demo-learner-3' },
			{
				learnerId: 'demo-learner-3',
				reportPeriodId: id(periodComposed),
				mentorComment: 'Rapport gedeeld met ouders.',
				lifecycle: 'published-to-parents',
				composedAt: '2027-03-20T12:00:00Z',
				...subjectRow([]),
				tenant_id: TENANT,
				...(id(cohort) ? { cohortId: id(cohort) } : {}),
			},
		)
	}
}

/**
 * The group plan and its intensief subgroup.
 *
 * @param {object} ctx The seeding context: seed(), TENANT and the objects earlier steps made.
 */
async function seedGroupPlan(ctx) {
	const { seed, TENANT, cohort } = ctx
	// GroupPlan + an intensief subgroup that actually has members. The
	// subgroup scenario reads learnerIds, so an empty subgroup would leave it
	// skipping exactly as before.
	const groupPlan = id(cohort)
		? await seed(
				'group-plan',
				{ field: 'subject', value: 'technisch lezen' },
				{
					cohortId: id(cohort),
					subject: 'technisch lezen',
					coordinatorId: 'demo-learner-1',
					period: '2026-2027 blok 1',
					periodEndDate: '2026-12-31',
					lifecycle: 'active',
					tenant_id: TENANT,
				},
			)
		: null
	if (id(groupPlan)) {
		await seed(
			'group-plan-subgroup',
			{ field: 'name', value: 'Intensief (demo)' },
			{
				groupPlanId: id(groupPlan),
				name: 'Intensief (demo)',
				instructieniveau: 'intensief',
				learnerIds: ['demo-learner-2', 'demo-learner-3'],
				differentiatedGoal:
					'Technisch lezen op AVI-E4 met verlengde instructie.',
				approach:
					'Dagelijks 20 minuten verlengde instructie in een kleine kring.',
				tenant_id: TENANT,
			},
		)
	}
}

// Seed in dependency order: each step reads the objects the earlier ones made.
const SEED_STEPS = [
	seedProgrammeAndPlan,
	seedCourses,
	seedLessons,
	seedCohortAndLearners,
	seedSessions,
	seedMaterials,
	seedAssignments,
	seedAssessments,
	seedGrades,
	seedLearningPlans,
	seedAttendance,
	seedCompliance,
	seedXapiAndDataExchange,
	seedPortfolio,
	seedReleaseLessons,
	seedReportPeriods,
	seedPeriodGradeEntries,
	seedReportCards,
	seedGroupPlan,
]

// Seed in dependency order. Returns a map slug -> first created object (for refs).
async function seedObjects(presentSlugs) {
	const created = {}
	const counts = {}
	async function seed(slug, marker, body) {
		if (!presentSlugs.has(slug)) {
			return null
		}
		const existing = await objectExists(slug, marker.field, marker.value)
		if (existing) {
			counts[slug] = (counts[slug] ?? 0) + 1
			if (!created[slug]) created[slug] = existing
			return existing
		}
		const obj = await createObject(slug, body)
		if (obj) {
			counts[slug] = (counts[slug] ?? 0) + 1
			if (!created[slug]) created[slug] = obj
		}
		return obj
	}
	const ctx = { seed, created, TENANT: await resolveTenant() }
	for (const step of SEED_STEPS) {
		await step(ctx)
	}
	return counts
}

// ── main ─────────────────────────────────────────────────────────────────────
// The register declares 118 schemas (this constant said 35 — it predates most of
// them and made every ratio in the log wrong).
const TOTAL_SCHEMAS = Object.keys(loadRegister().components?.schemas ?? {}).length
const FULL_IMPORT_THRESHOLD = Math.floor(TOTAL_SCHEMAS * 0.9) // ≥ 90% imported = "complete enough" → exit 0

/**
 * Record which schemas actually have rows after seeding, keyed by the register's
 * schema NAME (`Course`, `GradeEntry`, …) — the same value `manifest.pages[].
 * config.schema` carries.
 *
 * ⚠️ It lives in `.e2e-state/`, NOT `test-results/`. Playwright's
 * `createRemoveOutputDirsTask` deletes every project `outputDir` at the start of
 * the run — after the workflow's seed step, before globalSetup — so a marker
 * written into test-results/ by ci-seed.sh is gone before any spec can read it.
 *
 * WHY THIS FILE EXISTS
 * --------------------
 * index-pages.spec.ts used to carry a hand-written `SEEDED_SCHEMAS` set of 32
 * names and assert "≥1 row" for each. The seeder actually produced rows for 17.
 * The other 15 creates were failing validation, being logged as a warning, and
 * swallowed — so the spec asserted rows for schemas that provably had none, and
 * the list had no mechanism to notice it had drifted. Deriving the set from what
 * the seeder REALLY created makes the seeder the single source of truth: fix a
 * fixture and coverage grows automatically; break one and it shrinks visibly
 * (ci-seed.sh gates on the floor).
 *
 * @param {object} counts        Per-slug object counts from seedObjects().
 * @param {object} schemasByName The register's `components.schemas` map.
 */
function writeSeededManifest(counts, schemasByName) {
	const slugToName = new Map(
		Object.entries(schemasByName).map(([name, s]) => [s.slug, name]),
	)
	const byName = {}
	for (const [slug, count] of Object.entries(counts)) {
		if (count > 0) byName[slugToName.get(slug) ?? slug] = count
	}
	const outDir = join(REPO_ROOT, '.e2e-state')
	try {
		mkdirSync(outDir, { recursive: true })
		writeFileSync(
			join(outDir, 'seeded-schemas.json'),
			JSON.stringify(byName, null, '\t'),
		)
		log(
			`wrote .e2e-state/seeded-schemas.json (${Object.keys(byName).length} schemas with rows)`,
		)
	} catch (e) {
		warn(`could not write .e2e-state/seeded-schemas.json: ${e}`)
	}
}

async function main() {
	if (!(await pingNc())) process.exit(1)
	const { presentSlugs } = await importRegister()
	if (presentSlugs.size === 0) {
		warn(
			'no learniq schemas present in OR after import — index pages will be empty. (openregister#1487)',
		)
		process.exit(2) // partial — e2e specs run smoke checks only
	}
	const counts = await seedObjects(presentSlugs)
	const total = Object.values(counts).reduce((a, b) => a + b, 0)
	log(
		`seeded/verified ${total} objects across ${Object.keys(counts).length} schemas: ${JSON.stringify(counts)}`,
	)
	writeSeededManifest(counts, loadRegister().components?.schemas ?? {})
	if (presentSlugs.size < FULL_IMPORT_THRESHOLD) {
		warn(
			`only ${presentSlugs.size}/${TOTAL_SCHEMAS} schemas imported (OpenRegister register-import gap — openregister#1487). `
				+ `Seeded what was possible; e2e specs will run smoke checks only until the full register imports.`,
		)
		process.exit(2)
	}
	log(
		`register fully imported (${presentSlugs.size}/${TOTAL_SCHEMAS}) and example data seeded.`,
	)
	process.exit(0)
}

main().catch((e) => {
	console.error('[seed] fatal:', e)
	process.exit(1)
})
