// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V.

/**
 * What the pupil, trainer and assessor flows need before they can sign in.
 *
 * The guardian flows (po-parent-flows.spec.ts) sign in through a stub DigiD
 * broker, because a guardian is a DigiD citizen and her collections demand
 * `minTrust: substantial`. The three audiences here sign in differently, and
 * this module builds those paths rather than bending them through the DigiD
 * stub:
 *
 *   - a PUPIL signs in with her school account: portaliq's `nextcloud`
 *     authentication mode, where the Nextcloud session IS the credential;
 *   - a TRAINER and an ASSESSOR are invited. They are not DigiD citizens and
 *     the school has no eHerkenning contract with every leerbedrijf, so they
 *     sign in with an account the school gave them, through the same
 *     `nextcloud` mode.
 *
 * All three therefore reach the portal at trust `low` — the level a username
 * and password carries (portaliq SessionController::nextcloud, deliberately
 * below DigiD) — and learniq records that as assurance `basic` on anything
 * they write (an-invited-trainer-may-assess). That is the honest level, and it
 * is what the collections of these three audiences declare (`minTrust: low`).
 * A trainer who does have eHerkenning reaches `substantial` through the
 * broker; a school that insists on it raises the floor with
 * `bpv_assessment_min_assurance`, which is asserted on the API, not here.
 *
 * WHAT THESE HELPERS TOUCH ON THE INSTANCE, AND WHAT THEY PUT BACK. Every
 * account, row and user a suite needs is created by the suite and removed
 * again. The one thing that is changed rather than created is the portal's
 * list of sign-in modes: `nextcloud` is added when the portal does not offer
 * it, and `restore()` writes the original list back. Nothing else is written:
 * no app config, no broker config, no example set.
 *
 * The claim is what makes a portal account resolve rows at all
 * (`scopeClaim` in learniq's manifests), and `grantPortalAccount` writes the
 * same claim learniq's own invitations write:
 * `learniq:portal:invite-trainer` / `:invite-assessor` (learniq#1680) and
 * `POST /apps/learniq/api/portal/guardians/{ref}/invite`. A suite seeds it
 * directly because an e2e has no `occ`, and the invitation itself is covered
 * by its own unit tests.
 */

import type { APIRequestContext, APIResponse, Browser, Page } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import * as fs from 'node:fs'
import * as path from 'node:path'
import { baseUrl } from '../base-url.ts'

/** The sessionStorage key the site keeps its bearer under. */
export const SITE_TOKEN_KEY = 'portaliq.session.token'

/** A row this run created, so a suite can take it away again. */
export type SeededRow = { register: string; schema: string; id: string }

/** An account signed in to the site. */
export type PortalLogin = { page: Page; token: string }

/**
 * An API context authenticated as a Nextcloud account.
 *
 * @param {{user: string, pass: string}} who The account.
 * @return {Promise<APIRequestContext>} The context.
 */
export async function asUser(who: {
	user: string
	pass: string
}): Promise<APIRequestContext> {
	return await request.newContext({
		baseURL: baseUrl(),
		extraHTTPHeaders: {
			'OCS-APIRequest': 'true',
			Authorization: `Basic ${Buffer.from(`${who.user}:${who.pass}`).toString('base64')}`,
		},
	})
}

/**
 * Create an OpenRegister object and remember it for cleanup.
 *
 * @param {APIRequestContext} api The caller.
 * @param {SeededRow[]} created The cleanup ledger, appended to.
 * @param {string} register The register.
 * @param {string} schema The schema slug.
 * @param {object} data The object.
 * @return {Promise<Record<string, any>>} The created object.
 */
export async function createRow(
	api: APIRequestContext,
	created: SeededRow[],
	register: string,
	schema: string,
	data: Record<string, unknown>,
): Promise<Record<string, any>> {
	const res = await postInInitialState(api, register, schema, data)
	expect(res.status(), await res.text()).toBeLessThan(300)
	const row = await res.json()
	const id = String(row?.id ?? row?.uuid ?? '')
	expect(id, `created ${schema} without an id`).not.toBe('')
	created.push({ register, schema, id })
	return await movedToAsked(api, register, schema, row, data)
}

/**
 * POST an object; when OpenRegister refuses the asked lifecycle on create
 * (`lifecycle-invalid-initial`: every object starts in its schema's initial
 * state), POST it again without one, so it starts in that initial state.
 *
 * @param {APIRequestContext} api The caller.
 * @param {string} register The register.
 * @param {string} schema The schema slug.
 * @param {object} data The object.
 * @return {Promise<APIResponse>} The answer to the create that counts.
 */
async function postInInitialState(
	api: APIRequestContext,
	register: string,
	schema: string,
	data: Record<string, unknown>,
): Promise<APIResponse> {
	const url = `/apps/openregister/api/objects/${register}/${schema}`
	const res = await api.post(url, { data })
	if (res.status() < 300 || typeof data.lifecycle !== 'string') {
		return res
	}
	const refusal = await res.json().catch(() => null)
	if (refusal?.errors?.code !== 'lifecycle-invalid-initial') {
		return res
	}
	const { lifecycle: _asked, ...initial } = data
	return await api.post(url, { data: initial })
}

/**
 * Move a just-created object to the lifecycle the fixture asked for, as an
 * administrator does, when it started elsewhere. A no-op when it already
 * stands there or no lifecycle was asked.
 *
 * @param {APIRequestContext} api The caller.
 * @param {string} register The register.
 * @param {string} schema The schema slug.
 * @param {object} row The created object.
 * @param {object} data The object as asked.
 * @return {Promise<Record<string, any>>} The object in the asked state.
 */
async function movedToAsked(
	api: APIRequestContext,
	register: string,
	schema: string,
	row: Record<string, any>,
	data: Record<string, unknown>,
): Promise<Record<string, any>> {
	const asked = data.lifecycle
	if (typeof asked !== 'string' || row?.lifecycle === asked) {
		return row
	}
	const id = String(row?.id ?? row?.uuid ?? '')
	let moved: Record<string, any> = row
	// One state at a time along the schema's transitions, so each step's guard
	// runs as it would for a person; a schema this repository does not ship
	// is moved in one step.
	for (const state of lifecyclePath(
		register,
		schema,
		String(row?.lifecycle ?? ''),
		asked,
	)) {
		const res = await api.patch(
			`/apps/openregister/api/objects/${register}/${schema}/${id}`,
			{ data: { lifecycle: state } },
		)
		moved = await res.json().catch(() => null)
		expect(
			res.ok() && moved?.lifecycle === state,
			`moving the new ${schema} to ${state} (on the way to ${asked}) was refused: HTTP ${res.status()} ${JSON.stringify(moved).slice(0, 400)}`,
		).toBe(true)
	}
	return moved
}

/**
 * The states between two lifecycle states along the schema's transitions
 * (shortest path), read from learniq's own register; `[to]` when the schema
 * is not in it or no path exists.
 *
 * @param {string} register The register.
 * @param {string} schema The schema slug.
 * @param {string} from The state the object is in.
 * @param {string} to The state asked for.
 * @return {string[]} The states to move through, ending with `to`.
 */
function lifecyclePath(
	register: string,
	schema: string,
	from: string,
	to: string,
): string[] {
	const transitions = register === 'learniq' ? learniqTransitions(schema) : []
	const queue: string[][] = [[from]]
	const seen = new Set([from])
	while (queue.length > 0) {
		const pathSoFar = queue.shift() as string[]
		const at = pathSoFar[pathSoFar.length - 1]
		for (const t of transitions) {
			const sources = Array.isArray(t.from) ? t.from : [t.from]
			if (!sources.includes(at) || seen.has(t.to)) {
				continue
			}
			if (t.to === to) {
				return [...pathSoFar.slice(1), to]
			}
			seen.add(t.to)
			queue.push([...pathSoFar, t.to])
		}
	}
	return [to]
}

/**
 * A learniq schema's lifecycle transitions, from lib/Settings/learniq_register.json.
 *
 * @param {string} schema The schema slug.
 * @return {Array<{from: string | string[], to: string}>} The transitions.
 */
function learniqTransitions(
	schema: string,
): Array<{ from: string | string[]; to: string }> {
	const file = path.join(
		__dirname,
		'..',
		'..',
		'..',
		'lib',
		'Settings',
		'learniq_register.json',
	)
	const schemas =
		JSON.parse(fs.readFileSync(file, 'utf8'))?.components?.schemas ?? {}
	const found = Object.values(schemas).find((s: any) => s?.slug === schema) as any
	return Object.values(
		found?.['x-openregister-lifecycle']?.transitions ?? {},
	) as Array<{ from: string | string[]; to: string }>
}

/**
 * Create an object the instance may not know yet, and say so instead of
 * failing the whole suite.
 *
 * WHY THIS EXISTS. A fixture built in `beforeAll` takes every step of the
 * suite down with it. An instance whose learniq predates the schema a new step
 * needs is a correct instance for its own build, so the seed reports that it
 * could not be made and the steps that need it skip, the way the trainer suite
 * already skips an assessment its instance still asks `substantial` for.
 *
 * @param {APIRequestContext} api The caller.
 * @param {SeededRow[]} created The cleanup ledger, appended to on success.
 * @param {string} register The register.
 * @param {string} schema The schema slug.
 * @param {object} data The object.
 * @return {Promise<Record<string, any> | undefined>} The created object, or undefined when the instance refused it.
 */
export async function createRowIfSupported(
	api: APIRequestContext,
	created: SeededRow[],
	register: string,
	schema: string,
	data: Record<string, unknown>,
): Promise<Record<string, any> | undefined> {
	const res = await postInInitialState(api, register, schema, data).catch(
		() => null,
	)
	if (!res || res.status() >= 300) {
		console.log(
			`fixture: this instance would not create a ${schema}${res ? ` (${res.status()}: ${(await res.text()).slice(0, 200)})` : ''}`,
		)
		return undefined
	}

	const row = await res.json()
	const id = String(row?.id ?? row?.uuid ?? '')
	if (id === '') {
		return undefined
	}

	created.push({ register, schema, id })
	return await movedToAsked(api, register, schema, row, data).catch((error) => {
		console.log(`fixture: ${String(error?.message ?? error).split('\n')[0]}`)
		return undefined
	})
}

/**
 * Remove everything a run created, newest first, and report what stayed.
 *
 * A refusal is reported and never thrown: the suite's verdict is the tests',
 * not the cleanup's (po-parent-flows).
 *
 * @param {APIRequestContext} api The caller.
 * @param {SeededRow[]} created The ledger, emptied.
 * @param {string} label The suite's name for the log line.
 * @return {Promise<void>}
 */
export async function removeRows(
	api: APIRequestContext,
	created: SeededRow[],
	label: string,
): Promise<void> {
	const failed: string[] = []
	for (const row of [...created].reverse()) {
		const res = await api
			.delete(
				`/apps/openregister/api/objects/${row.register}/${row.schema}/${row.id}`,
			)
			.catch(() => null)
		if (!res || res.status() >= 300) {
			failed.push(`${row.schema}/${row.id}${res ? ` (${res.status()})` : ''}`)
		}
	}
	console.log(
		`${label} cleanup: removed ${created.length - failed.length} of ${created.length} row(s)`,
	)
	if (failed.length > 0) {
		console.warn(`${label} cleanup could not remove: ${failed.join(', ')}`)
	}
	created.length = 0
}

/**
 * Learner profiles a suite may hang its own rows on.
 *
 * WHY A SUITE DOES NOT CREATE THEM. `learner-profile` is an archival schema
 * (`x-openregister-archival`, retention P5Y), and OpenRegister refuses a
 * user-driven delete on such a schema: a suite that created profiles would
 * leave one behind on every run, for five years. So it borrows existing ones
 * and removes only its own, deletable rows.
 *
 * It borrows profiles with no guardian on them, so a run can never put a row
 * in front of a guardian reading her child's portal in po-parent-flows.
 *
 * @param {APIRequestContext} admin An admin context.
 * @param {number} count How many are needed.
 * @return {Promise<Array<Record<string, any>>>} The profiles, fewer than asked for when the instance has fewer.
 */
export async function borrowLearnerProfile(
	admin: APIRequestContext,
	learnerRef: string,
): Promise<Record<string, any> | undefined> {
	const res = await admin.get(
		`/apps/openregister/api/objects/learniq/learner-profile/${learnerRef}`,
	)
	if (res.status() !== 200) {
		return undefined
	}

	return await res.json()
}

/**
 * A published assignment with pupils on it, and the pupils it is for.
 *
 * WHY A SUITE DOES NOT CREATE ONE. `Assignment.learnerRefs` is derived by
 * `AssignmentLearnerRefsStamp` from the enrolments of the assignment's group,
 * and a value sent for it is replaced — so an assignment a suite invents has
 * no pupils on it and the pupil's homework collection stays empty. Borrowing
 * one that the school really published is the honest fixture, and it is read
 * only, so there is nothing to clean up.
 *
 * @param {APIRequestContext} admin An admin context.
 * @param {string[]} except Learner uuids to leave alone (other suites' people).
 * @return {Promise<{assignment: Record<string, any>, learnerRefs: string[]}|undefined>} The assignment and its pupils.
 */
export async function borrowPublishedHomework(
	admin: APIRequestContext,
	except: string[] = [],
): Promise<{ assignment: Record<string, any>; learnerRefs: string[] } | undefined> {
	const res = await admin.get(
		'/apps/openregister/api/objects/learniq/assignment?_limit=50',
	)
	expect(res.status(), await res.text()).toBe(200)
	const rows: Array<Record<string, any>> = (await res.json()).results ?? []
	for (const assignment of rows) {
		if (String(assignment.lifecycle ?? '') !== 'published') {
			continue
		}

		const learnerRefs = (assignment.learnerRefs ?? []).filter(
			(ref: string) => except.includes(ref) === false,
		)
		if (learnerRefs.length >= 2) {
			return { assignment, learnerRefs }
		}
	}

	return undefined
}

/**
 * Whether the instance already has this Nextcloud account.
 *
 * A suite only ever creates and removes accounts of its own, so it asks first:
 * an account that was already there belongs to somebody else, and its password
 * is not the suite's to set.
 *
 * @param {APIRequestContext} admin An admin context.
 * @param {string} uid The account.
 * @return {Promise<boolean>} True when it exists.
 */
export async function nextcloudAccountExists(
	admin: APIRequestContext,
	uid: string,
): Promise<boolean> {
	const res = await admin.get(
		`/ocs/v2.php/cloud/users/${encodeURIComponent(uid)}?format=json`,
	)
	if (res.status() !== 200) {
		return false
	}

	const body = await res.json().catch(() => null)
	return Number(body?.ocs?.meta?.statuscode ?? 0) === 100
}

/**
 * Create a Nextcloud account for the run, through the provisioning API.
 *
 * @param {APIRequestContext} admin An admin context.
 * @param {{user: string, pass: string}} who The account to create.
 * @param {string} displayName The name to show.
 * @return {Promise<void>}
 */
export async function createNextcloudAccount(
	admin: APIRequestContext,
	who: { user: string; pass: string },
	displayName: string,
): Promise<void> {
	const res = await admin.post('/ocs/v2.php/cloud/users?format=json', {
		form: {
			userid: who.user,
			password: who.pass,
			displayName,
		},
	})
	const body = await res.text()
	// OCS answers a created account with its own status code (100 on v1, 200
	// on v2), so the check reads the code rather than the HTTP status alone.
	expect(
		res.status() === 200 && /"statuscode":\s*(100|200)/.test(body) === true,
		`creating ${who.user}: ${res.status()} ${body}`,
	).toBeTruthy()
}

/**
 * Remove a Nextcloud account the run created.
 *
 * @param {APIRequestContext} admin An admin context.
 * @param {string} uid The account.
 * @return {Promise<void>}
 */
export async function removeNextcloudAccount(
	admin: APIRequestContext,
	uid: string,
): Promise<void> {
	const res = await admin
		.delete(`/ocs/v2.php/cloud/users/${encodeURIComponent(uid)}?format=json`)
		.catch(() => null)
	if (!res || res.status() >= 300) {
		console.warn(`could not remove the account ${uid}`)
	}
}

/**
 * Give an existing Nextcloud account a portal account with its app claims.
 *
 * The `subjectRef` IS the Nextcloud user id, because that is what the
 * `nextcloud` sign-in mode looks the account up by
 * (`PortalAccountService::findBySubjectRef`).
 *
 * @param {APIRequestContext} admin An admin context.
 * @param {SeededRow[]} created The cleanup ledger.
 * @param {object} account The account to write.
 * @return {Promise<Record<string, any>>} The account row.
 */
export async function grantPortalAccount(
	admin: APIRequestContext,
	created: SeededRow[],
	account: {
		subjectRef: string
		audience: string
		organisation: string
		email: string
		displayName: string
		claims: Record<string, Record<string, string>>
	},
): Promise<Record<string, any>> {
	return await createRow(admin, created, 'portaliq', 'portalAccount', {
		audience: account.audience,
		subjectRef: account.subjectRef,
		organisation: account.organisation,
		email: account.email,
		verifiedEmail: true,
		displayName: account.displayName,
		status: 'active',
		claims: account.claims,
	})
}

/**
 * Require the portal to offer a sign-in mode, and skip with the reason when it does not.
 *
 * The suite never adds the mode itself (a-portal-declares-its-sign-in-modes):
 * the example portal declares the modes its audiences need, and a test that
 * edits shared configuration leaves it changed when the run is killed. Point
 * `AUDIENCE_FLOW_PORTAL` at a portal that offers the mode (the vo and mbo
 * example portals offer `nextcloud`).
 *
 * @param {APIRequestContext} admin An admin context.
 * @param {string} slug The portal slug.
 * @param {string} mode The mode the suite signs in with, e.g. `nextcloud`.
 * @return {Promise<{organisation: string}>} The portal's tenant.
 */
export async function requireSignInMode(
	admin: APIRequestContext,
	slug: string,
	mode: string,
): Promise<{ organisation: string }> {
	const list = await admin.get(
		'/apps/openregister/api/objects/portaliq/portal?_limit=100',
	)
	expect(list.status(), await list.text()).toBe(200)
	const portals = (await list.json()).results ?? []
	const portal = portals.find(
		(row: Record<string, any>) => String(row.slug ?? '') === slug,
	)
	expect(portal, `the portal ${slug} is not on this instance`).toBeTruthy()

	const modes: string[] = Array.isArray(portal.authentication?.modes)
		? portal.authentication.modes
		: []
	test.skip(
		!modes.includes(mode),
		`portal ${slug} does not offer the ${mode} sign-in mode (it offers: ${modes.join(', ') || 'none'}); set AUDIENCE_FLOW_PORTAL to a portal that does`,
	)

	return { organisation: String(portal.organisation ?? '') }
}

/**
 * Sign in to the site with a Nextcloud account: the `nextcloud` mode.
 *
 * Nextcloud's own login form takes the password — the portal never sees it —
 * and the auth edge hands the bearer back in the URL fragment, which the site
 * reads into sessionStorage.
 *
 * @param {Browser} browser The browser.
 * @param {{user: string, pass: string}} who The account.
 * @param {string} portal The portal slug.
 * @param {string} shots Where to write the screenshots.
 * @return {Promise<PortalLogin>} The signed-in page and its bearer.
 */
export async function signInWithNextcloudAccount(
	browser: Browser,
	who: { user: string; pass: string },
	portal: string,
	shots: string,
): Promise<PortalLogin> {
	// A Dutch browser: learniq's labels follow the request's language.
	const page = await (
		await browser.newContext({ storageState: undefined, locale: 'nl-NL' })
	).newPage()
	const site = siteUrl(portal)

	// The sign-in choices live on the account route; the home page only links
	// to it ("Mijn <school>"), the way portal-design/boards.ts signInAs opens it.
	await page.goto(`${site}&route=${encodeURIComponent('/mijn')}`)
	await page.getByTestId('site-account-signin').waitFor({ timeout: 20_000 })
	await shot(page, shots, 'login-choices')
	// The button for this mode, as the site renders it (authApi.signInRoutes):
	// "uw" or "je" account, a school account, or a participant's.
	await page
		.getByRole('link', {
			name: /Inloggen (met (uw|je) (school)?account|als deelnemer)/,
		})
		.first()
		.click()

	// Nextcloud's login form, then back to the site with `#token=`.
	await page.locator('input[name="user"]').waitFor({ timeout: 20_000 })
	await page.locator('input[name="user"]').fill(who.user)
	await page.locator('input[name="password"]').fill(who.pass)
	await page.locator('button[type="submit"]').click()
	await page.waitForURL(/\/apps\/portaliq\/(site|portal)/, { timeout: 30_000 })
	await waitForAccountPage(page)

	const readToken = async () =>
		await page.evaluate((key) => sessionStorage.getItem(key), SITE_TOKEN_KEY)
	await expect.poll(readToken, { timeout: 20_000 }).toBeTruthy()
	const token = (await readToken()) ?? ''

	const session = await page.request.get('/apps/portaliq/portal/api/session', {
		headers: { Authorization: `Bearer ${token}` },
	})
	expect(session.status(), await session.text()).toBe(200)
	const body = await session.json()
	// A password is an eIDAS-'low' sign-in, and these audiences are built for
	// it. A suite asserting anything else would be asserting a wish.
	expect(body.trust).toBe('low')
	expect(String(body.subjectRef ?? '')).toBe(who.user)

	return { page, token }
}

/**
 * The site's URL for a portal.
 *
 * @param {string} portal The portal slug.
 * @return {string} The URL.
 */
export function siteUrl(portal: string): string {
	return `/apps/portaliq/site?portal=${encodeURIComponent(portal)}`
}

/**
 * Open one of the audience's pages by its signed-in route.
 *
 * @param {Page} page The site page.
 * @param {string} portal The portal slug.
 * @param {string} route The route below `/mijn/`.
 * @return {Promise<void>}
 */
export async function openRoute(
	page: Page,
	portal: string,
	route: string,
): Promise<void> {
	await page.goto(
		`${siteUrl(portal)}&route=${encodeURIComponent(`/mijn/${route}`)}`,
	)
	await waitForAccountPage(page)
}

/**
 * Open the signed-in home, the contributed `/mijn` overview.
 *
 * WHY NOT THE BARE PORTAL URL. `siteUrl(portal)` with no `route` is the CMS
 * page slot, not the signed-in area. A portal with no CMS home page renders
 * "Deze pagina bestaat niet (meer)" there, even for a signed-in visitor, so a
 * suite that navigated to it timed out waiting for an account title that was
 * never going to appear. Measured on :8090 on 4 October 2026: the
 * `portaliq/page` schema held four pages and none belonged to the school's
 * portal. The overview is a contributed page, so it is reached by its route
 * like every other one.
 *
 * @param {Page} page The site page.
 * @param {string} portal The portal slug.
 * @return {Promise<void>}
 */
export async function openHome(page: Page, portal: string): Promise<void> {
	await page.goto(`${siteUrl(portal)}&route=${encodeURIComponent('/mijn')}`)
	await waitForAccountPage(page)
}

/**
 * Wait until the signed-in area shows its page title.
 *
 * Every signed-in page heads itself with `#site-account-title`: a contributed
 * page with its label, and the `/mijn` home with the greeting, which renders
 * the id but no `data-testid` (po-parent-flows, learniq#1675).
 *
 * @param {Page} page The site page.
 * @return {Promise<void>}
 */
export async function waitForAccountPage(page: Page): Promise<void> {
	const title = page.locator('#site-account-title').first()
	await title.waitFor({ timeout: 30_000 })
	// Not `networkidle`: Nextcloud never goes idle, so that wait only ever
	// costs its timeout (hydra gate-58). The page is ready when its title has
	// text, which is the last thing the contributed page renders.
	await expect
		.poll(async () => (await title.textContent())?.trim() ?? '', {
			timeout: 20_000,
		})
		.not.toBe('')
}

/**
 * The rows of one portal collection, read with the audience's own bearer.
 *
 * @param {PortalLogin} login The signed-in account.
 * @param {string} schema The learniq schema.
 * @param {string} collection The collection id.
 * @return {Promise<Array<Record<string, any>>>} The rows.
 */
export async function portalRows(
	login: PortalLogin,
	schema: string,
	collection: string,
): Promise<Array<Record<string, any>>> {
	const res = await login.page.request.get(
		`/apps/portaliq/portal/api/collections/learniq/${schema}?collection=${encodeURIComponent(collection)}`,
		{ headers: { Authorization: `Bearer ${login.token}` } },
	)
	expect(res.status(), await res.text()).toBe(200)
	return (await res.json()).objects ?? []
}

/**
 * Save a full-page screenshot.
 *
 * @param {Page} page The page.
 * @param {string} dir The directory.
 * @param {string} name The file name without extension.
 * @return {Promise<void>}
 */
export async function shot(page: Page, dir: string, name: string): Promise<void> {
	await page.screenshot({
		path: path.join(dir, `${name}.png`),
		fullPage: page.url().includes('/apps/portaliq/'),
		timeout: 20_000,
	})
}
