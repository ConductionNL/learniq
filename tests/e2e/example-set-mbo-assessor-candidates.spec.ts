/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The vocational set seeds an assessor with work to read (example-sets): with
 * the mbo set loaded, the set's own external assessor, Ruud Jansen, signs in
 * on Esdoornveen and his shared portfolios list two candidates, each with the
 * portfolio's title and the date his access runs to.
 *
 * What is real: the loaded set's assessor and shares (read from
 * lib/Settings/profiles/mbo.json and from the instance), the portal, the
 * portal's own reads and the page. The test only adds a portal account that
 * carries the set's assessor id as its claim, the way
 * `occ learniq:portal:invite-assessor` does, signs it in through portaliq's
 * dev sign-in (`portaliq/dev_login_enabled`, as tests/e2e of portaliq do) and
 * removes the account afterwards.
 *
 * Needs `occ learniq:example-set:load mbo` and portaliq; skips otherwise.
 *
 *     AUDIENCE_FLOW_E2E=1 npx playwright test --config tests/e2e/audience-flow.config.ts example-set-mbo-assessor-candidates
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-the-vocational-set-seeds-an-assessor-with-work-to-read
 */

import type { APIRequestContext } from '@playwright/test'
import type { PortalLogin, SeededRow } from './helpers/portal-fixture.ts'

import { expect, test } from '@playwright/test'
import { readFileSync } from 'node:fs'
import * as path from 'node:path'
import {
	asUser,
	grantPortalAccount,
	openRoute,
	portalRows,
	removeRows,
	requireSignInMode,
	SITE_TOKEN_KEY,
} from './helpers/portal-fixture.ts'

const ENABLED = process.env.AUDIENCE_FLOW_E2E === '1'
const PORTAL = 'esdoornveen'
const ADMIN = {
	user: process.env.NC_ADMIN_USER ?? 'admin',
	pass: process.env.NC_ADMIN_PASS ?? 'admin',
}

/** The set's assessor and the shares granted to him, as the descriptor ships them. */
const SET = JSON.parse(
	readFileSync(
		path.resolve(
			__dirname,
			'..',
			'..',
			'lib',
			'Settings',
			'profiles',
			'mbo.json',
		),
		'utf8',
	),
)
const OBJECTS = SET['x-openregister'].seedData.objects
const ASSESSOR_ROW = OBJECTS['external-assessor'][0]
const SHARES: Array<Record<string, string>> = OBJECTS['portfolio-share'].filter(
	(row: Record<string, string>) =>
		row.sharedWithExternalAssessorId === ASSESSOR_ROW.uuid
		&& row.lifecycle === 'active',
)

const RUN = Date.now().toString(36)
const SUBJECT = `lq-e2e-mbo-beoordelaar-${RUN}`

test.describe.configure({ mode: 'serial' })

test.describe("the mbo set's assessor", () => {
	test.skip(
		!ENABLED,
		'set AUDIENCE_FLOW_E2E=1 on an instance with portaliq and the mbo set loaded',
	)

	const created: SeededRow[] = []
	let admin: APIRequestContext
	let assessor: PortalLogin

	test.beforeAll(async ({ browser }) => {
		test.setTimeout(300_000)
		admin = await asUser(ADMIN)
		const loaded = await admin.get(
			`/index.php/apps/openregister/api/objects/learniq/external-assessor/${ASSESSOR_ROW.uuid}`,
		)
		test.skip(!loaded.ok(), 'the mbo example set is not loaded')

		const mode = await requireSignInMode(admin, PORTAL, 'public')
		await grantPortalAccount(admin, created, {
			subjectRef: SUBJECT,
			audience: 'external-assessor',
			organisation: mode.organisation,
			email: `${SUBJECT}@example.org`,
			displayName: `${ASSESSOR_ROW.givenName} ${ASSESSOR_ROW.familyName}`,
			claims: { learniq: { externalAssessorId: ASSESSOR_ROW.uuid } },
		})
		const page = await (
			await browser.newContext({ storageState: undefined, locale: 'nl-NL' })
		).newPage()
		const login = await page.request.post(
			'/apps/portaliq/portal/api/session/dev-login',
			{
				data: {
					subjectRef: SUBJECT,
					audience: 'external-assessor',
					organisation: mode.organisation,
				},
			},
		)
		test.skip(
			login.status() === 404,
			'portaliq dev sign-in is off (portaliq/dev_login_enabled)',
		)
		expect(login.status(), await login.text()).toBe(200)
		const token = String((await login.json()).token ?? '')
		await page.addInitScript(
			([key, value]) => sessionStorage.setItem(key, value),
			[SITE_TOKEN_KEY, token],
		)
		assessor = { page, token }
	})

	test.afterAll(async () => {
		await removeRows(admin, created, 'mbo-assessor')
		await assessor?.page.close()
	})

	test('he sees two candidates, each with the portfolio title and the date his access runs to', async () => {
		// @e2e example-sets::the-assessor-has-candidates
		expect(SHARES).toHaveLength(2)

		const rows = await portalRows(
			assessor,
			'portfolio-share',
			'eaSharedPortfolios',
		)
		const ids = rows.map((row) => String(row.id))
		for (const share of SHARES) {
			expect(ids).toContain(share.uuid)
		}

		await openRoute(assessor.page, PORTAL, 'learniq/eaSharedPortfolios')
		const page = assessor.page
		for (const share of SHARES) {
			const row = rows.find(
				(candidate) => String(candidate.id) === share.uuid,
			) as Record<string, unknown>
			const line = page
				.locator('tr, li, article')
				.filter({ hasText: share.learnerName })
				.filter({ hasText: share.portfolioTitle })
			await expect(line.first()).toBeVisible({ timeout: 20_000 })
			// The date his access runs to, as the load moved it, in the page's words.
			const until = new Date(String(row.expiresAt))
			const day = new Intl.DateTimeFormat('nl-NL', {
				day: 'numeric',
				timeZone: 'Europe/Amsterdam',
			}).format(until)
			const month = new Intl.DateTimeFormat('nl-NL', {
				month: 'short',
				timeZone: 'Europe/Amsterdam',
			})
				.format(until)
				.replace('.', '')
			const iso = String(row.expiresAt).slice(0, 10)
			await expect(line.first()).toContainText(
				new RegExp(`${iso}|${day} ${month}|${day}-${until.getMonth() + 1}-`),
			)
		}
	})
})
