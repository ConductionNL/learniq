/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Temporary people and objects for the multi-actor specs.
 *
 * Several flows need a second person to sign in: a learner checks in, a
 * second marker marks, a learner joins a group. This helper creates those
 * people through the provisioning API, puts them ONLY in learniq's own groups,
 * and records every user and object it creates in a ledger. `teardown()`
 * deletes exactly what the ledger holds, newest first, so a run never removes
 * a row it did not create (see shared-instance.ts for why that matters).
 *
 * Call `teardown()` from `test.afterAll`, which Playwright runs when a test
 * fails as well.
 *
 * Users are named `lq-r5-e2e-<role>-<run>`, so a leftover is recognisable and
 * a sweep can find it. Admin calls use basic auth on their own request
 * context: no session cookie, so no CSRF token and no dependency on the
 * browser's login state.
 */

import type { APIRequestContext, Browser, Page } from '@playwright/test'

import { request as playwrightRequest } from '@playwright/test'
import { execFileSync } from 'child_process'
import { randomBytes } from 'crypto'
import { baseUrl } from './base-url.ts'
import { occPrefix } from './shared-instance.ts'

/** The groups learniq declares; the only ones a temporary user may join. */
const LEARNIQ_GROUPS = new Set([
	'learners',
	'instructors',
	'guardians',
	'coordinators',
	'team-leads',
	'hr',
	'compliance-officers',
	'administration-managers',
])

export interface TempUser {
	id: string
	password: string
}

/**
 * Pull an object's uuid out of an OpenRegister create response.
 *
 * @param body The parsed response.
 * @return The uuid, or null.
 */
function objectIdOf(body: Record<string, any> | null): string | null {
	const id = body?.['@self']?.uuid ?? body?.uuid ?? body?.id
	return typeof id === 'string' ? id : null
}

/**
 * An API context signed in as one persona, and ONLY as that persona.
 *
 * 🔴 `request.newContext()` inside the test runner inherits the config's `use`
 * block, including the admin `storageState`. Nextcloud tries Basic auth only
 * when no session is logged in, so a persona context that carried admin's
 * session cookie ran every request AS ADMIN, while Apache's access log printed
 * the Basic user and made it look right (found 2026-09-29 by the hermiq-ai-tooling
 * live run: every "teacher" and "coordinator" write was admin's). This starts
 * from an empty cookie jar and checks who Nextcloud thinks the caller is.
 *
 * @param uid      The persona's user id.
 * @param password The persona's password.
 * @return The context, verified to act as `uid`.
 */
export async function apiAs(
	uid: string,
	password: string,
): Promise<APIRequestContext> {
	const context = await playwrightRequest.newContext({
		baseURL: baseUrl(),
		storageState: { cookies: [], origins: [] },
		httpCredentials: { username: uid, password, send: 'always' },
		extraHTTPHeaders: { 'OCS-APIRequest': 'true', Accept: 'application/json' },
	})
	const whoami = await context.get('/ocs/v2.php/cloud/user?format=json')
	const actual = (await whoami.json().catch(() => null))?.ocs?.data?.id
	if (actual !== uid) {
		throw new Error(
			`apiAs(${uid}): Nextcloud answers as '${String(actual)}' (HTTP ${whoami.status()}), not as the persona.`,
		)
	}

	return context
}

export class LiveFixtures {
	readonly run = Date.now().toString(36)

	private admin: APIRequestContext | null = null

	private users: string[] = []

	private objects: Array<{ slug: string; id: string }> = []

	/**
	 * The admin request context, created on first use.
	 *
	 * @return The context.
	 */
	async api(): Promise<APIRequestContext> {
		if (this.admin === null) {
			this.admin = await playwrightRequest.newContext({
				baseURL: baseUrl(),
				httpCredentials: {
					username: process.env.NC_ADMIN_USER ?? 'admin',
					password: process.env.NC_ADMIN_PASS ?? 'admin',
					send: 'always',
				},
				extraHTTPHeaders: {
					'OCS-APIRequest': 'true',
					Accept: 'application/json',
				},
			})
		}
		return this.admin
	}

	/**
	 * Create a temporary user in learniq's own groups.
	 *
	 * @param role A short role word for the name, e.g. `learner`.
	 * @param groups Learniq group ids; any other group is refused here.
	 * @return The user id and password.
	 */
	async user(role: string, groups: string[]): Promise<TempUser> {
		for (const group of groups) {
			if (!LEARNIQ_GROUPS.has(group)) {
				throw new Error(
					`refusing to add a temporary user to non-learniq group ${group}`,
				)
			}
		}
		const id = `lq-r5-e2e-${role}-${this.run}`
		const password = `Lq-${randomBytes(12).toString('hex')}-9!`
		const api = await this.api()
		const res = await api.post('/ocs/v2.php/cloud/users?format=json', {
			form: { userid: id, password },
		})
		const body = await res.json().catch(() => null)
		if (!res.ok() || body?.ocs?.meta?.statuscode !== 200) {
			throw new Error(
				`creating ${id} was refused: HTTP ${res.status()} ${JSON.stringify(body?.ocs?.meta ?? body)}`,
			)
		}
		this.users.push(id)
		for (const group of groups) {
			const add = await api.post(
				`/ocs/v2.php/cloud/users/${id}/groups?format=json`,
				{ form: { groupid: group } },
			)
			const addBody = await add.json().catch(() => null)
			if (!add.ok() || addBody?.ocs?.meta?.statuscode !== 200) {
				throw new Error(
					`adding ${id} to ${group} was refused: HTTP ${add.status()} ${JSON.stringify(addBody?.ocs?.meta ?? addBody)}`,
				)
			}
		}
		return { id, password }
	}

	/**
	 * Create a learniq object as admin; throws with the server's answer when
	 * the create is refused, instead of handing back null.
	 *
	 * @param slug The schema slug.
	 * @param body The object.
	 * @return The object's uuid.
	 */
	async object(slug: string, body: Record<string, unknown>): Promise<string> {
		const api = await this.api()
		const url = `/index.php/apps/openregister/api/objects/learniq/${slug}`
		let res = await api.post(url, {
			data: { tenant_id: await this.tenant(), ...body },
		})
		let created = await res.json().catch(() => null)
		// OpenRegister starts every object in its schema's initial state and refuses
		// another one on create (`lifecycle-invalid-initial`). Create it in that
		// state, then move it to the one asked for, as a user would.
		const wanted = body.lifecycle
		const startsElsewhere = created?.errors?.code === 'lifecycle-invalid-initial'
		if (startsElsewhere && typeof wanted === 'string') {
			const { lifecycle: _ignored, ...initial } = body
			res = await api.post(url, {
				data: { tenant_id: await this.tenant(), ...initial },
			})
			created = await res.json().catch(() => null)
		}
		const id = objectIdOf(created)
		if (!res.ok() || id === null) {
			throw new Error(
				`creating a ${slug} was refused: HTTP ${res.status()} ${JSON.stringify(created).slice(0, 600)}`,
			)
		}
		this.objects.push({ slug, id })
		if (startsElsewhere && typeof wanted === 'string') {
			await this.moveTo(slug, id, wanted)
		}
		return id
	}

	/**
	 * Move a fixture object to a lifecycle state. What a publish guard asks
	 * for is added first: a course is published with a published lesson, a
	 * programme with a published curriculum plan that requires a course.
	 *
	 * @param slug The schema slug.
	 * @param id The uuid.
	 * @param lifecycle The state.
	 */
	private async moveTo(
		slug: string,
		id: string,
		lifecycle: string,
	): Promise<void> {
		const api = await this.api()
		if (slug === 'course' && lifecycle === 'published') {
			const lesson = await this.object('lesson', {
				courseId: id,
				name: `Les ${this.run}`,
				order: 1,
				contentType: 'text',
			})
			await this.moveTo('lesson', lesson, 'published')
		}
		if (slug === 'programme' && lifecycle === 'published') {
			const programme = await this.read('programme', id)
			const courseIds = Array.isArray(programme.courseIds)
				? programme.courseIds.map(String)
				: []
			const required =
				courseIds[0]
				?? (await this.object('course', {
					code: `PLAN-${this.run}`,
					name: `Plan course ${this.run}`,
					level: String(programme.level ?? 'corporate'),
					language: 'nl',
				}))
			const plan = await this.object('curriculum-plan', {
				name: `Plan ${this.run}`,
				kind: 'pta',
				formula: 'weighted-average',
				requiredCourseIds: [required],
			})
			await this.moveTo('curriculum-plan', plan, 'published')
			const linked = await api.patch(
				`/index.php/apps/openregister/api/objects/learniq/programme/${id}`,
				{ data: { curriculumPlanId: plan } },
			)
			if (!linked.ok()) {
				throw new Error(
					`linking a curriculum plan to a programme was refused: HTTP ${linked.status()} ${(await linked.text()).slice(0, 600)}`,
				)
			}
		}
		const res = await api.patch(
			`/index.php/apps/openregister/api/objects/learniq/${slug}/${id}`,
			{ data: { lifecycle } },
		)
		const moved = await res.json().catch(() => null)
		if (!res.ok() || moved?.lifecycle !== lifecycle) {
			throw new Error(
				`moving a ${slug} to ${lifecycle} was refused: HTTP ${res.status()} ${JSON.stringify(moved).slice(0, 600)}`,
			)
		}
	}

	/**
	 * Read one learniq object as admin.
	 *
	 * @param slug The schema slug.
	 * @param id The uuid.
	 * @return The object.
	 */
	async read(slug: string, id: string): Promise<Record<string, any>> {
		const api = await this.api()
		const res = await api.get(
			`/index.php/apps/openregister/api/objects/learniq/${slug}/${id}`,
		)
		if (!res.ok()) {
			throw new Error(`reading ${slug}/${id}: HTTP ${res.status()}`)
		}
		return res.json()
	}

	/**
	 * Find learniq objects as admin.
	 *
	 * @param slug The schema slug.
	 * @param query Bare filter keys.
	 * @return The rows.
	 */
	async find(
		slug: string,
		query: Record<string, string>,
	): Promise<Array<Record<string, any>>> {
		const api = await this.api()
		const qs = new URLSearchParams({ _limit: '100', ...query }).toString()
		const res = await api.get(
			`/index.php/apps/openregister/api/objects/learniq/${slug}?${qs}`,
		)
		if (!res.ok()) {
			throw new Error(`listing ${slug}: HTTP ${res.status()}`)
		}
		return (await res.json()).results ?? []
	}

	/**
	 * Record an object someone else created (the app, a user in the browser),
	 * so teardown removes it too.
	 *
	 * @param slug The schema slug.
	 * @param id The uuid.
	 */
	adopt(slug: string, id: string): void {
		if (!this.objects.some((o) => o.id === id)) {
			this.objects.push({ slug, id })
		}
	}

	/**
	 * The tenant the instance's learniq objects carry.
	 *
	 * @return The tenant uuid.
	 */
	async tenant(): Promise<string> {
		const api = await this.api()
		const res = await api.get(
			'/index.php/apps/openregister/api/objects/learniq/session?_limit=1',
		)
		const row = res.ok() ? ((await res.json()).results ?? [])[0] : null
		return String(row?.tenant_id ?? '00000000-0000-4000-8000-000000000000')
	}

	/**
	 * Make sure the tenant has a credential signing key, so issuing and
	 * reissuing can sign. Generates one only when none is configured; an
	 * existing key is never rotated. The key stays after the run: it is
	 * instance configuration, not a test row.
	 *
	 * @return Whether this call generated the key.
	 */
	async ensureSigningKey(): Promise<boolean> {
		const api = await this.api()
		const tenantId = await this.tenant()
		const status = await api.get(
			`/index.php/apps/learniq/api/credentials/admin/key-status?tenantId=${tenantId}`,
		)
		if (!status.ok()) {
			throw new Error(
				`reading the signing key status: HTTP ${status.status()}`,
			)
		}
		if ((await status.json()).configured === true) {
			return false
		}
		const made = await api.post(
			'/index.php/apps/learniq/api/credentials/admin/generate-key',
			{ form: { tenantId } },
		)
		if (!made.ok()) {
			throw new Error(
				`generating the signing key was refused: HTTP ${made.status()} ${await made.text()}`,
			)
		}
		return true
	}

	/**
	 * Delete everything in the ledger, newest first. Never throws: a
	 * teardown that throws hides the test's own failure.
	 *
	 * @return What could not be deleted, for the report.
	 */
	async teardown(): Promise<string[]> {
		const left: string[] = []
		const api = await this.api()
		for (const { slug, id } of [...this.objects].reverse()) {
			const res = await api
				.delete(
					`/index.php/apps/openregister/api/objects/learniq/${slug}/${id}`,
				)
				.catch(() => null)
			if (res === null) {
				left.push(`${slug}/${id}`)
				continue
			}
			// Archival schemas (attendance records, for one) refuse user deletes
			// by design; OpenRegister's ArchivalRetentionTask removes them.
			// Append-only schemas (credentials) refuse every delete with 405.
			const answer = res.ok() ? '' : await res.text()
			const archival =
				res.status() === 403 && answer.includes('ArchivalRetentionTask')
			const appendOnly =
				res.status() === 405 && answer.includes('SCHEMA_APPEND_ONLY')
			if (archival || appendOnly) {
				console.warn(
					`[live-fixtures] kept by ${archival ? 'archival retention' : 'an append-only schema'}: ${slug}/${id}`,
				)
			} else if (!res.ok() && res.status() !== 404) {
				left.push(`${slug}/${id}`)
			}
		}
		for (const id of [...this.users].reverse()) {
			const res = await api
				.delete(`/ocs/v2.php/cloud/users/${id}?format=json`)
				.catch(() => null)
			if (res === null || !res.ok()) {
				left.push(`user ${id}`)
			}
		}
		this.objects = []
		this.users = []
		await this.admin?.dispose()
		this.admin = null
		if (left.length > 0) {
			console.warn('[live-fixtures] left behind:', left.join(', '))
		}
		return left
	}
}

/**
 * Open a fresh browser context signed in as a temporary user, with the
 * walkthrough and setup wizard suppressed the way global-setup does for admin.
 *
 * @param browser The browser.
 * @param user The user.
 * @return The page; close its context when done.
 */
export async function signInAs(browser: Browser, user: TempUser): Promise<Page> {
	const context = await browser.newContext({
		baseURL: baseUrl(),
		storageState: { cookies: [], origins: [] },
	})
	const page = await context.newPage()
	// A brand-new account gets Nextcloud's first-run welcome modal, and it
	// opens late, on whatever page is under test by then. Dismissing it through
	// firstrunwizard's DELETE /wizard answered 200 and did not stop it opening
	// (measured 2026-09-29), so close it whenever it stands in the way.
	await page.addLocatorHandler(
		page.locator('div[role="dialog"]#firstrunwizard'),
		async (dialog) => {
			await dialog.getByRole('button', { name: /close/i }).first().click()
		},
	)
	// nextcloud-vue's "Support <app>" dialog also greets a new account.
	await page.addLocatorHandler(
		page.locator('[data-testid-modal="cn-support-dialog"]'),
		async (dialog) => {
			await dialog.getByRole('button', { name: /close/i }).first().click()
		},
	)
	await page.goto('/index.php/login', { waitUntil: 'domcontentloaded' })
	await page.locator('input[name="user"]').fill(user.id)
	await page.locator('input[name="password"]').fill(user.password)
	await page
		.locator('#submit, button[type="submit"], input[type="submit"]')
		.first()
		.click()
	// The post-login landing page is Nextcloud's dashboard, which loads every
	// app's widgets; on the shared instance that took over 60 s under load.
	await page.waitForURL((url) => !url.pathname.includes('/login'), {
		timeout: 120_000,
		waitUntil: 'commit',
	})
	await page.evaluate(() => {
		try {
			window.localStorage.setItem('cn-walkthrough-seen:learniq', '999.0.0')
			// nextcloud-vue's first-open "Support <app>" note (useSupportDialog):
			// a local flag is authoritative and skips the server check.
			window.localStorage.setItem('cn-support-dialog-shown:learniq', '1')
			for (let v = 0; v <= 20; v++) {
				window.localStorage.setItem(
					`cn-setup-wizard-dismissed:learniq:${v}`,
					'1',
				)
			}
		} catch {
			// no storage; the spec dismisses by hand
		}
	})
	return page
}

/**
 * The occ command, split into the executable and its leading arguments.
 *
 * Resolved by the suite's own binding to the instance under test, never the
 * shared developer container.
 *
 * @return [command, ...prefix]
 */
export function occCommand(): string[] {
	return occPrefix()
}

/**
 * Read one learniq app-config value.
 *
 * @param key The key.
 * @return The value, or '' when it is not set.
 */
export function learniqConfig(key: string): string {
	const [command, ...prefix] = occCommand()
	try {
		return execFileSync(command, [...prefix, 'config:app:get', 'learniq', key], {
			encoding: 'utf8',
			timeout: 60_000,
			stdio: 'pipe',
		}).trim()
	} catch {
		return ''
	}
}

/**
 * Delete learniq app-config keys a run wrote. Never throws: it runs in
 * teardown, where a throw hides the test's own failure.
 *
 * @param keys The keys.
 */
export function deleteLearniqConfig(keys: string[]): void {
	const [command, ...prefix] = occCommand()
	for (const key of keys) {
		try {
			execFileSync(command, [...prefix, 'config:app:delete', 'learniq', key], {
				encoding: 'utf8',
				timeout: 60_000,
				stdio: 'pipe',
			})
		} catch {
			console.warn(`[live-fixtures] could not delete learniq config ${key}`)
		}
	}
}

/**
 * List queued background jobs of one class, read-only. Used to see that a
 * notification was queued on an instance without cron, where it is never
 * delivered during the run.
 *
 * @param jobClass The job class.
 * @return Each job's id and parsed argument.
 */
export function listJobs(
	jobClass: string,
): Array<{ id: string; argument: Record<string, any> }> {
	const [command, ...prefix] = occCommand()
	const listed = execFileSync(
		command,
		[
			...prefix,
			'background-job:list',
			`--class=${jobClass}`,
			'--output=json',
			'--limit=5000',
		],
		// 5000 jobs with their arguments run past the default 1 MB of output
		// (ENOBUFS) on an instance with an example set loaded.
		{
			encoding: 'utf8',
			timeout: 60_000,
			stdio: 'pipe',
			maxBuffer: 256 * 1024 * 1024,
		},
	)
	return (JSON.parse(listed) as Array<{ id: string; argument: string }>).map(
		(job) => {
			let argument: Record<string, any>
			try {
				argument = JSON.parse(job.argument)
			} catch {
				argument = {}
			}
			return { id: String(job.id), argument }
		},
	)
}

/**
 * Run learniq background jobs of one class now, instead of waiting for cron.
 *
 * The shared instance runs no cron daemon, so a queued job (a certificate
 * reissue run, for one) only runs when someone executes it. This runs each
 * matching job once through `occ background-job:execute`, on the command
 * occ prefix of the instance under test (occPrefix). It only ever
 * executes jobs of the learniq class it is given.
 *
 * @param jobClass The job class, e.g. `OCA\\Learniq\\BackgroundJob\\CredentialReissueJob`.
 * @param match Picks the jobs to run by their argument.
 * @return How many jobs ran.
 */
export function runLearniqJobs(
	jobClass: string,
	match: (argument: Record<string, unknown>) => boolean,
): number {
	if (!jobClass.startsWith('OCA\\Learniq\\')) {
		throw new Error(`refusing to run a job that is not learniq's: ${jobClass}`)
	}
	const [command, ...prefix] = occCommand()
	const listed = execFileSync(
		command,
		[...prefix, 'background-job:list', `--class=${jobClass}`, '--output=json'],
		{ encoding: 'utf8', timeout: 60_000, maxBuffer: 256 * 1024 * 1024 },
	)
	const jobs = JSON.parse(listed) as Array<{ id: string; argument: string }>
	let ran = 0
	for (const job of jobs) {
		let argument: Record<string, unknown>
		try {
			argument = JSON.parse(job.argument)
		} catch {
			continue
		}
		if (!match(argument)) {
			continue
		}
		try {
			execFileSync(
				command,
				[
					...prefix,
					'background-job:execute',
					'--force-execute',
					String(job.id),
				],
				{ encoding: 'utf8', timeout: 300_000, stdio: 'pipe' },
			)
		} catch (error: any) {
			throw new Error(
				`occ background-job:execute ${job.id} failed (exit ${error?.status}): ${String(error?.stdout ?? '')} ${String(error?.stderr ?? '')}`.trim(),
				{ cause: error },
			)
		}
		ran++
	}
	return ran
}
