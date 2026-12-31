// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V.

/**
 * The four teacher-parent flows of a primary school, end to end.
 *
 * Runs against an instance that has the primary school example set loaded
 * (setup wizard, `po`), portaliq enabled with a portal for the school, and a
 * DigiD broker configured for the portal's organisation that points at this
 * spec's stub broker (helpers/stub-digid.ts). It is skipped unless
 * `PO_FLOW_E2E=1`, so the regular suites never touch a portal they did not
 * set up. Run it with its own config, which has no global setup and loads no
 * other example data:
 *
 *   PO_FLOW_E2E=1 PLAYWRIGHT_BASE_URL=http://localhost:8090 \
 *   PO_FLOW_OIDC_ISSUER=http://host.docker.internal:4180 \
 *   npx playwright test --config tests/e2e/po-flow.config.ts
 *
 * The organisation's broker config (on the Nextcloud host, once):
 *
 *   occ config:app:set portaliq org_presentation_<orgUuid> --value='{"oidc":{"digid":{
 *     "issuer":"<PO_FLOW_OIDC_ISSUER>","clientId":"wilgenboom-portal",
 *     "claimMap":{"audience":"parent"},
 *     "loaMap":{"urn:etoegang:core:assurance-class:loa3":"substantial"}}}}'
 *   occ config:app:set portaliq oidc_secret_<orgUuid>_digid --value=<any> --sensitive
 *
 * A fresh instance needs five more steps. Found on a clean instance, 2026-10-04:
 *
 *   - the wizard's segment is `po` (`POST /apps/learniq/api/setup/config`
 *     `{"segment":"po"}`), or a new conference round books by preference and d2 fails;
 *   - the `wilgenboom` portal names the organisation by slug (`organisation:
 *     "default-organisation"`), because the example portal is created without one;
 *   - `occ config:system:set allow_local_remote_servers --value=true --type=boolean`,
 *     or Nextcloud refuses to reach the stub broker;
 *   - the teacher account exists: `OC_PASS=<PO_FLOW_TEACHER_PASS> occ user:add
 *     --password-from-env -g instructors po-leerkracht-09`;
 *   - the teacher's group may author portal news: portaliq's `actions` app
 *     config lists `instructors` under `portal.author-news` (the seed grants
 *     only `admin`), or step c answers 403. Found on a clean instance, 2026-12-08.
 *
 * Flows:
 *   a. a guardian sees her own child, attendance and report cards, and nothing of another child;
 *   b. she reports her child absent, the group teacher approves it in learniq, she sees the outcome;
 *   c. the school posts news and she reads it (hermiq absent: no translation, no error);
 *   d. the teacher opens a conference round, she books, the schedule is generated,
 *      she sees her time, the teacher records the conversation report (a round
 *      the school plans: bookingMode preference);
 *   d2. direct booking: the teacher creates free times, she picks one on the site,
 *      a second booking of that time is refused, the teacher acknowledges it and
 *      she sees "acknowledged";
 *   e. she reads the grades on her child's published report cards, and a draft
 *      report card the teacher starts never reaches her;
 *   f. she opens her child and reads the attendance figures, report cards,
 *      homework, attendance, calendar and news on one page, and the calendar
 *      page holds her child's school events and holidays;
 *   g. her child's teacher reads as a name, never as a Nextcloud user id.
 *   i. the teacher asks permission for a trip, she answers for her own child and is
 *      refused for another, the teacher reads who said yes and who has not answered.
 *
 * Every page the guardian sees is the Vue site (`/apps/portaliq/site`), on its
 * signed-in routes (`&route=/mijn/learniq/<collection>` and the shell's own
 * sections such as `/mijn/news`). The portal API under
 * `/apps/portaliq/portal/api/*` stays the data source the assertions read.
 * The guardian fills the absence and booking forms on the site (b0, d0) and
 * reads the news on the site's news page (c1). Flows b and d also write
 * through the portal API, so the teacher's half of each flow runs on its own
 * row.
 *
 * Screenshots of every step land in `test-results/po-flow/`.
 *
 * @spec openspec/changes/portal-guardian-invitation/specs/portal-identity/spec.md
 * @spec openspec/changes/portal-parent-conference-booking/specs/parent-conferences/spec.md
 * @spec openspec/changes/direct-conference-booking/specs/parent-conferences/spec.md
 * @spec openspec/changes/direct-conference-booking/specs/portal-contribution/spec.md
 * @spec openspec/changes/excuse-decision-records-who-and-when/specs/attendance/spec.md
 * @spec openspec/changes/portal-parent-report-card-grades/specs/portal-contribution/spec.md
 * @spec openspec/changes/portal-parent-child-record/specs/portal-contribution/spec.md
 */

import type { APIRequestContext, Browser, Locator, Page } from '@playwright/test'
import type { StubDigid } from './helpers/stub-digid.ts'

import { expect, request, test } from '@playwright/test'
import * as path from 'node:path'
import { baseUrl } from './base-url.ts'
import { ACR_SUBSTANTIAL, startStubDigid } from './helpers/stub-digid.ts'

const ENABLED = process.env.PO_FLOW_E2E === '1'
const SHOTS = path.resolve(__dirname, '..', '..', 'test-results', 'po-flow')

const PORTAL = process.env.PO_FLOW_PORTAL ?? 'wilgenboom'
const SITE_TOKEN_KEY = 'portaliq.session.token'
const SITE = `/apps/portaliq/site?portal=${encodeURIComponent(PORTAL)}`
const ORGANISATION = process.env.PO_FLOW_ORGANISATION ?? 'default-organisation'
const ISSUER = process.env.PO_FLOW_OIDC_ISSUER ?? ''
const CLIENT_ID = process.env.PO_FLOW_OIDC_CLIENT ?? 'wilgenboom-portal'
const ADMIN = {
	user: process.env.NC_ADMIN_USER ?? 'admin',
	pass: process.env.NC_ADMIN_PASS ?? 'admin',
}
const TEACHER = {
	user: process.env.PO_FLOW_TEACHER ?? 'po-leerkracht-09',
	pass: process.env.PO_FLOW_TEACHER_PASS ?? 'Wilgenboom-2026!',
}

// The po example set's fixed uuids (lib/Settings/profiles/po.json).
const GUARDIAN = {
	ref: 'ee010008-0000-4000-8000-000000000009',
	sub: 'digid-fatima-hulstkamp',
	email: 'fatima.hulstkamp@example.org',
}
const CHILD = {
	ref: 'ee010008-0000-4000-8000-000000000415',
	name: 'Vera',
	userId: 'po-leerling-147',
}
// Vera's younger brother in groep 4 (po example set, learniq#1647, example-sets-are-the-four-schools).
const SIBLING = { ref: 'ee010008-0000-4000-8000-000000000467', name: 'Sami' }
const OTHER_CHILD = 'ee010008-0000-4000-8000-000000000411'
const GROUP_7 = 'ee010006-0000-4000-8000-000000000006'
// Sami's group, groep 4.
const GROUP_4 = 'ee010006-0000-4000-8000-000000000004'
const REPORT_PERIOD_1 = 'ee01000b-0000-4000-8000-000000000001'
const SCHOOL = 'ee010001-0000-4000-8000-000000000001'
const TENANT = '00000000-0000-4000-8000-000000000000'

const RUN = Date.now().toString(36)
const NEWS_TITLE = `Studiedag vrijdag 9 oktober (${RUN})`

test.describe.configure({ mode: 'serial' })

test.describe('po: teacher and parent flows', () => {
	test.skip(
		!ENABLED,
		'set PO_FLOW_E2E=1 on an instance prepared as the file header describes',
	)
	test.skip(
		ENABLED && ISSUER === '',
		'set PO_FLOW_OIDC_ISSUER to the issuer the organisation is configured with',
	)

	let stub: StubDigid
	let parent: Page
	let token = ''
	let admin: APIRequestContext
	let teacher: APIRequestContext
	// What this run wrote, newest last, so afterAll can take it away again.
	const created: Array<{ schema: string; id: string }> = []

	test.beforeAll(async ({ browser }) => {
		// Room for the sign-in's retries (see signInAsGuardian).
		test.setTimeout(300_000)
		stub = await startStubDigid(
			ISSUER,
			CLIENT_ID,
			path.join(SHOTS, 'stub-key.pem'),
		)
		admin = await ocs(ADMIN)
		teacher = await ocs(TEACHER)

		// The school links the guardian to the portal (portal-guardian-invitation).
		const invite = await admin.post(
			`/apps/learniq/api/portal/guardians/${GUARDIAN.ref}/invite`,
			{
				data: { email: GUARDIAN.email, organisation: ORGANISATION },
			},
		)
		expect(invite.status(), await invite.text()).toBe(200)

		parent = await signInAsGuardian(browser)
	})

	test.afterAll(async () => {
		// Take this run's rows away again. A conference round left behind stays
		// `booking-open` and keeps showing as a task on the guardian's overview,
		// so every run added one more. Newest first, because a slot points at
		// its round. A refusal is reported, never thrown: the suite's verdict is
		// the tests', not the cleanup's.
		const failed: string[] = []
		for (const row of [...created].reverse()) {
			const res = await teacher
				.delete(
					`/apps/openregister/api/objects/learniq/${row.schema}/${row.id}`,
				)
				.catch(() => null)
			if (!res || res.status() >= 300) {
				failed.push(
					`${row.schema}/${row.id}${res ? ` (${res.status()})` : ''}`,
				)
			}
		}
		console.log(
			`po-flow cleanup: removed ${created.length - failed.length} of ${created.length} row(s)`,
		)
		if (failed.length > 0) {
			console.warn(`po-flow cleanup could not remove: ${failed.join(', ')}`)
		}
		created.length = 0
		await stub?.close()
	})

	test('a. the guardian sees her own child and nothing of another child', async () => {
		await shot(parent, 'a1-portal-home')
		// Two children, so the route names Vera; her name heads her record page.
		await openPage(parent, `learniq/parentChildren/${CHILD.ref}`)
		await expect(parent.getByTestId('record-head')).toContainText(CHILD.name)
		await shot(parent, 'a2-my-children')
		await openPage(parent, 'learniq/parentAttendance')
		await shot(parent, 'a3-attendance')
		await openPage(parent, 'learniq/parentReportCards')
		await shot(parent, 'a4-report-cards')

		// She reads her own children and nobody else's. Sami is in the po set
		// since learniq#1647, but an instance seeded before it has only Vera,
		// so the test pins the rule, not how often the set was loaded.
		const children = await portalRows('learner-profile', 'parentChildren')
		const ids = children.map((row) => row.id)
		expect(ids).toContain(CHILD.ref)
		expect(ids).not.toContain(OTHER_CHILD)
		expect(ids.filter((id) => id !== CHILD.ref && id !== SIBLING.ref)).toEqual(
			[],
		)

		// Her attendance and report cards follow the same rule: Vera's rows are
		// there, Sami's may be, and no other child's ever is.
		const attendance = await portalRows('attendance-record', 'parentAttendance')
		expect(attendance.length).toBeGreaterThan(0)
		expectOwnChildrenOnly(attendance.map((row) => row.learnerRef))

		const reportCards = await portalRows('report-card', 'parentReportCards')
		expect(reportCards.length).toBeGreaterThan(0)
		expectOwnChildrenOnly(reportCards.map((row) => row.learnerRef))

		const foreign = await parent.request.get(
			`/apps/portaliq/portal/api/collections/learniq/learner-profile/${OTHER_CHILD}?collection=parentChildren`,
			{ headers: bearer() },
		)
		expect(foreign.status()).toBe(404)
	})

	test('b0. the guardian reports the absence through the form on the site', async () => {
		const reason = `Koorts, formulier (${RUN})`
		await openPage(parent, 'learniq/parentExcuseRequests')
		await expect(
			parent.getByRole('heading', {
				level: 1,
				name: 'Afwezigheidsmeldingen van mijn kind',
			}),
		).toBeVisible()
		const form = parent.getByRole('form', {
			name: 'Afwezigheid van uw kind melden',
		})
		await pickChild(form, CHILD.name)
		await fillAbsenceDay(form, '2026-10-01')
		await form.getByRole('textbox', { name: 'Reden', exact: true }).fill(reason)
		// Two cards and "Een andere reden" (choice cards, portaliq#1137).
		await form
			.getByRole('group', { name: 'Soort afwezigheid', exact: true })
			.getByRole('radio', { name: 'Ziekte', exact: true })
			.check()
		await shot(parent, 'b0-absence-form')
		await form.getByRole('button', { name: 'Afwezigheid melden' }).click()
		await expect
			.poll(async () => (await excuseFor(reason))?.lifecycle, {
				timeout: 15_000,
			})
			.toBe('submitted')
		const sent = await excuseFor(reason)
		expect(sent?.learnerRef).toBe(CHILD.ref)
		expect(sent?.reasonKind).toBe('illness')
		await expect(
			parent.getByRole('cell', { name: reason, exact: true }),
		).toBeVisible({ timeout: 15_000 })
		await shot(parent, 'b0-absence-form-sent')
	})

	test('b. an absence report goes from the guardian to the teacher and back', async ({
		browser,
	}) => {
		const reason = `Koorts (${RUN})`
		// The form on the site is b0's step; the same report goes through the
		// portal API here, with the guardian's own token.
		const sent = await parent.request.post(
			'/apps/portaliq/portal/api/collections/learniq/excuse-request',
			{
				headers: bearer(),
				data: {
					learnerRef: CHILD.ref,
					dateFrom: '2026-10-01',
					dateTo: '2026-10-01',
					reason,
					reasonKind: 'illness',
				},
			},
		)
		expect(sent.status(), await sent.text()).toBeLessThan(300)
		await expect
			.poll(async () => (await excuseFor(reason))?.lifecycle, {
				timeout: 15_000,
			})
			.toBe('submitted')
		await openPage(parent, 'learniq/parentExcuseRequests')
		await expect(parent.getByText(reason).first()).toBeVisible()
		await shot(parent, 'b2-absence-sent')

		// A child that is not hers is refused by portaliq before it is stored.
		// @e2e portal-contribution::a-guardian-cannot-report-an-absence-for-a-child-that-is-not-theirs
		const refused = await parent.request.post(
			'/apps/portaliq/portal/api/collections/learniq/excuse-request',
			{
				headers: bearer(),
				data: {
					learnerRef: OTHER_CHILD,
					dateFrom: '2026-10-01',
					dateTo: '2026-10-01',
					reason,
					reasonKind: 'illness',
				},
			},
		)
		expect(refused.status()).toBe(403)

		const excuse = await excuseFor(reason)
		const staff = await signInToNextcloud(browser, TEACHER)
		await staff.goto(`/index.php/apps/learniq/attendance/excuses/${excuse!.id}`)
		await dismissTour(staff)
		await shot(staff, 'b3-teacher-sees-report')
		// The lifecycle actions sit in the header's More menu; the "Actions"
		// button further down belongs to the Related card.
		await staff
			.getByRole('button', { name: 'More', exact: true })
			.first()
			.click()
		await staff.getByRole('menuitem', { name: 'Approve' }).click()
		// The detail page no longer prints the lifecycle; the record says it.
		await expect
			.poll(async () => (await excuseFor(reason))?.lifecycle, {
				timeout: 15_000,
			})
			.toBe('approved')
		await shot(staff, 'b4-teacher-approved')
		await staff.close()

		const decided = await excuseFor(reason)
		expect(decided?.lifecycle).toBe('approved')
		expect(decided?.decidedAt).toBeTruthy()
		await openPage(parent, 'learniq/parentExcuseRequests')
		await expect(parent.getByText(reason).first()).toBeVisible()
		await shot(parent, 'b5-guardian-sees-outcome')
	})

	test('c. school news reaches the guardian, untranslated without hermiq', async () => {
		const title = NEWS_TITLE
		const created = await teacher.post('/apps/portaliq/api/news', {
			data: {
				title,
				body: 'Op vrijdag 9 oktober zijn alle groepen vrij vanwege een studiedag.',
				target: { schoolRef: SCHOOL },
				authorRef: TEACHER.user,
			},
		})
		expect(created.status(), await created.text()).toBe(200)
		const published = await teacher.put(
			`/apps/portaliq/api/news/${(await created.json()).id}/publish`,
		)
		expect(published.status()).toBe(200)

		const feed = await parent.request.get(
			'/apps/portaliq/api/news/feed?language=en',
			{ headers: bearer() },
		)
		expect(feed.status()).toBe(200)
		const item = (await feed.json()).find(
			(row: { title: string }) => row.title === title,
		)
		expect(item).toBeTruthy()
		expect(item.translation).toBeUndefined()
	})

	test('c1. the guardian reads the news on the site', async () => {
		// @e2e portal-contribution::a-school-wide-news-item-reaches-the-guardian
		await openPage(parent, 'news')
		await expect(
			parent.getByRole('heading', { level: 1, name: 'Nieuws' }),
		).toBeVisible()
		await expect(
			parent.getByRole('heading', { name: NEWS_TITLE, exact: true }),
		).toBeVisible({ timeout: 15_000 })
		await shot(parent, 'c1-news')
	})

	test('d0. the guardian books a conference through the form on the site', async () => {
		// @e2e parent-conferences::send-a-preference
		const name = `Oudergesprekken, formulier (${RUN})`
		const note = `Graag over lezen praten (${RUN})`
		const round = await openBookingRound(name)
		await openPage(parent, 'learniq/parentConferenceSignups')
		const form = parent.getByRole('form', { name: 'Stuur uw voorkeur' })
		await form
			.getByRole('combobox', { name: 'Oudergespreksronde' })
			.selectOption({ label: name })
		await pickChild(form, CHILD.name)
		await form.getByLabel('Wat de leerkracht vooraf moet weten').fill(note)
		await shot(parent, 'd0-booking-form')
		// The form asks for no time: checked before sending, while the form is surely on the page.
		await expect(form.getByLabel(/tijd/i)).toHaveCount(0)
		await form
			.getByRole('button', { name: 'Voorkeur versturen', exact: true })
			.click()
		await expect
			.poll(
				async () =>
					(
						await portalRows(
							'conference-signup',
							'parentConferenceSignups',
						)
					)
						.filter((row) => row.conferenceRoundId === round.id)
						.map((row) => row.lifecycle),
				{ timeout: 15_000 },
			)
			.toEqual(['submitted'])
		// The school plans the time: the stored request names no time.
		const sent = (
			await portalRows('conference-signup', 'parentConferenceSignups')
		).filter((row) => row.conferenceRoundId === round.id)
		expect(sent.map((row) => row.slotId ?? null)).toEqual([null])
		await expect(
			parent.getByRole('cell', { name: note, exact: true }),
		).toBeVisible({ timeout: 15_000 })
		await shot(parent, 'd0-booking-form-sent')
		// Close this round, so it does not stay open for the next run.
		expect(await transition(round.id, 'close-booking')).toBe('booking-closed')
	})

	test('d. a parent-teacher conference is booked, planned and recorded', async ({
		browser,
	}) => {
		// @e2e parent-conferences::a-guardian-books-a-conversation-and-sees-the-time
		// @e2e parent-conferences::the-teacher-records-the-gespreksverslag
		// @e2e parent-conferences::a-teacher-records-a-conversation-report-after-a-completed-slot
		// Two teacher sessions and five staff pages: on a loaded instance this
		// flow alone measured 3.1 minutes (2026-10-02).
		test.setTimeout(300_000)
		const round = await openBookingRound(`Oudergesprekken groep 7 (${RUN})`)
		const availability = await teacherCreate('teacher-availability', {
			conferenceRoundId: round.id,
			teacherId: TEACHER.user,
			blocks: [
				{
					startsAt: '2026-10-08T18:00:00+02:00',
					endsAt: '2026-10-08T20:00:00+02:00',
				},
			],
			tenant_id: TENANT,
		})
		expect(await transition(availability.id, 'submit')).toBe('submitted')

		const staff = await signInToNextcloud(browser, TEACHER)
		await staff.goto('/index.php/apps/learniq/conferences/rounds')
		await dismissTour(staff)
		await shot(staff, 'd1-teacher-rounds')

		// The booking form on the site is d0's step; the same booking goes
		// through the portal API here, with the guardian's own token.
		// Two forms create a signup now (direct-conference-booking), so the
		// request names its action, as the site does.
		const booked = await parent.request.post(
			'/apps/portaliq/portal/api/collections/learniq/conference-signup?actionId=createConferenceSignup',
			{
				headers: bearer(),
				data: {
					conferenceRoundId: round.id,
					learnerRef: CHILD.ref,
					notes: 'Graag over rekenen praten',
				},
			},
		)
		expect(booked.status(), await booked.text()).toBeLessThan(300)
		await expect
			.poll(
				async () =>
					(
						await portalRows(
							'conference-signup',
							'parentConferenceSignups',
						)
					)
						.filter((row) => row.conferenceRoundId === round.id)
						.map((row) => row.lifecycle),
				{ timeout: 15_000 },
			)
			.toEqual(['submitted'])
		await openPage(parent, 'learniq/parentConferenceSignups')
		await expect(
			parent.getByText('Graag over rekenen praten').first(),
		).toBeVisible()
		await shot(parent, 'd3-booked')

		expect(await transition(round.id, 'close-booking')).toBe('booking-closed')
		expect(await transition(round.id, 'generate')).toBe('scheduled')

		// This round's slot, read as the teacher and filtered by the round: the
		// parent's rows carry no round id, so taking her first proposed slot
		// picked up a slot an earlier run had left behind and still passed.
		let slot: Record<string, string> | undefined
		await expect
			.poll(
				async () => {
					const res = await teacher.get(
						`/apps/openregister/api/objects/learniq/conference-slot?conferenceRoundId=${round.id}`,
					)
					slot = ((await res.json()).results ?? []).find(
						(row: Record<string, string>) =>
							row.teacherId === TEACHER.user
							&& row.lifecycle === 'proposed',
					)
					if (!slot) {
						return undefined
					}
					// The parent sees that same slot through her own scoped read.
					const hers = (
						await portalRows('conference-slot', 'parentConferenceSlots')
					).some(
						(row) =>
							(row.id ?? row['@self']?.id) === slot!.id
							|| (row.startsAt === slot!.startsAt
								&& row.lifecycle === 'proposed'),
					)
					return hers ? slot.startsAt?.slice(0, 10) : 'not in her rows'
				},
				{ timeout: 15_000 },
			)
			.toBe('2026-10-08')
		await openPage(parent, 'learniq/parentConferenceSlots')
		await shot(parent, 'd4-guardian-sees-time')

		await staff.goto('/index.php/apps/learniq/conferences/slots')
		await dismissTour(staff)
		await shot(staff, 'd5-teacher-sees-slots')
		expect(await transition(slot!.id, 'confirm')).toBe('confirmed')
		expect(await transition(slot!.id, 'complete')).toBe('completed')

		const report = await teacherCreate('conference-report', {
			conferenceSlotId: slot!.id,
			learnerId: CHILD.userId,
			learnerRef: CHILD.ref,
			teacherId: TEACHER.user,
			recordedBy: TEACHER.user,
			recordedAt: '2026-10-08T18:12:00+02:00',
			narrative:
				'Vera gaat goed vooruit met rekenen. Afgesproken: thuis de tafels oefenen.',
			attendeeIds: [TEACHER.user],
			tenant_id: TENANT,
		})
		expect(await transition(report.id, 'record')).toBe('recorded')
		await staff.goto(`/index.php/apps/learniq/conferences/reports/${report.id}`)
		await dismissTour(staff)
		await shot(staff, 'd6-teacher-report')
		await staff.close()
	})

	test('d2. the guardian picks a free time, and the teacher acknowledges it', async ({
		browser,
	}) => {
		// @e2e portal-contribution::the-guardian-books-a-time-and-sees-the-teachers-answer
		// @e2e parent-conferences::a-guardian-books-a-free-time
		// @e2e parent-conferences::the-teacher-acknowledges-and-the-parent-sees-it
		// @e2e parent-conferences::book-a-free-time
		test.setTimeout(300_000)
		// A run of its own evening, so the time picker's labels never match a
		// time an earlier run left open.
		const evening = new Date(Date.now() + (20 + (Date.now() % 150)) * 86_400_000)
			.toISOString()
			.slice(0, 10)
		const note = `Graag over lezen praten (${RUN})`
		// Created without a mode: on a primary school this round books directly.
		// It allows two times per child, so the second booking below can only
		// be refused because the time is taken.
		const round = await openBookingRound(
			`Oudergesprekken groep 7, direct (${RUN})`,
			{ maxBookingsPerChild: 2 },
			async (opened) => {
				const availability = await teacherCreate('teacher-availability', {
					conferenceRoundId: opened.id,
					teacherId: TEACHER.user,
					blocks: [
						{
							startsAt: `${evening}T18:00:00+02:00`,
							endsAt: `${evening}T18:36:00+02:00`,
						},
					],
					tenant_id: TENANT,
				})
				expect(await transition(availability.id, 'submit')).toBe('submitted')
			},
		)
		const stored = await teacher.get(
			`/apps/openregister/api/objects/learniq/conference-round/${round.id}`,
		)
		expect((await stored.json()).bookingMode).toBe('direct')

		// The teacher's free times: three of 10 minutes, 2 minutes apart.
		const freeTimes = async (): Promise<Array<Record<string, any>>> => {
			const res = await teacher.get(
				`/apps/openregister/api/objects/learniq/conference-slot?conferenceRoundId=${round.id}`,
			)
			return ((await res.json()).results ?? []).filter(
				(row: Record<string, any>) => row.lifecycle === 'free',
			)
		}
		await expect
			.poll(async () => (await freeTimes()).length, { timeout: 15_000 })
			.toBe(3)
		const first = (await freeTimes()).sort((a, b) =>
			String(a.startsAt).localeCompare(String(b.startsAt)),
		)[0]

		// The guardian sees the free times, and picks the first on the site.
		await expect
			.poll(
				async () =>
					(
						await portalRows(
							'conference-slot',
							'parentConferenceFreeSlots',
						)
					).some((row) => (row.id ?? row['@self']?.id) === first.id),
				{ timeout: 15_000 },
			)
			.toBe(true)
		// The free times page carries the booking form.
		await openPage(parent, 'learniq/parentConferenceFreeSlots')
		await shot(parent, 'd2-free-times')
		const form = parent.getByRole('form', { name: 'Kies een tijd' })
		await pickChild(form, CHILD.name)
		// The booking form names the time as its own required field
		// (requiredFields, portaliq#1139), so it reads "Tijd" without a suffix.
		await form
			.getByRole('combobox', { name: 'Tijd', exact: true })
			.selectOption({ label: first.slotLabel })
		await form.getByLabel('Wat de leerkracht vooraf moet weten').fill(note)
		await shot(parent, 'd2-booking-form')
		await form
			.getByRole('button', { name: 'Deze tijd boeken', exact: true })
			.click()

		const mine = async (): Promise<string | undefined> =>
			(await portalRows('conference-slot', 'parentConferenceSlots')).find(
				(row) => (row.id ?? row['@self']?.id) === first.id,
			)?.lifecycle
		await expect.poll(mine, { timeout: 15_000 }).toBe('booked')
		await openPage(parent, 'learniq/parentConferenceSlots')
		await shot(parent, 'd2-booked')

		// A second booking of the same time is refused, and the time stays hers.
		const again = await parent.request.post(
			'/apps/portaliq/portal/api/collections/learniq/conference-signup?actionId=bookConferenceSlot',
			{
				headers: bearer(),
				data: {
					learnerRef: CHILD.ref,
					slotId: first.id,
					notes: 'Nog een keer',
				},
			},
		)
		expect(again.status(), await again.text()).toBeGreaterThanOrEqual(400)
		expect(await mine()).toBe('booked')

		// The teacher sees the booking on the round page and acknowledges it.
		const staff = await signInToNextcloud(browser, TEACHER)
		await staff.goto(`/index.php/apps/learniq/conferences/rounds/${round.id}`)
		await dismissTour(staff)
		await shot(staff, 'd2-teacher-bookings')
		expect(await transition(first.id, 'acknowledge')).toBe('acknowledged')
		await staff.close()

		await expect.poll(mine, { timeout: 15_000 }).toBe('acknowledged')
		await openPage(parent, 'learniq/parentConferenceSlots')
		await shot(parent, 'd2-acknowledged')

		// Close this round, so its free times do not stay open for the next run.
		expect(await transition(round.id, 'close-booking')).toBe('booking-closed')
	})

	test("e. the guardian reads the grades on her child's published report cards, never a draft", async () => {
		// @e2e portal-contribution::a-primary-school-guardian-sees-her-childs-report-card-grades
		// @e2e portal-contribution::a-draft-report-card-never-reaches-the-guardian
		// A primary school records no grade entries: the grades are on the
		// report cards (portal-parent-report-card-grades). The teacher starts
		// a new report card for Vera; it stays a draft.
		const draft = await teacherCreate('report-card', {
			learnerId: CHILD.userId,
			reportPeriodId: REPORT_PERIOD_1,
			cohortId: GROUP_7,
			subjectGrades: [],
			mentorComment: `Concept (${RUN})`,
			tenant_id: TENANT,
		})
		expect(draft.lifecycle ?? 'draft').toBe('draft')

		const rows = await portalRows('report-card', 'parentReportCardGrades')
		// Her children's published report cards, and nothing of another child.
		expectOwnChildrenOnly(rows.map((row) => row.learnerRef))
		const vera = rows.filter((row) => row.learnerRef === CHILD.ref)
		expect(vera.map((row) => row.periodName)).toEqual(
			expect.arrayContaining(['Rapport 1', 'Rapport 2']),
		)
		const rapport1 = vera.find((row) => row.periodName === 'Rapport 1')
		expect(rapport1?.gradeLines).toContain('Rekenen: 7,9')
		expect(rapport1?.gradeLines).toHaveLength(6)
		// Only the readable copies leave the server: no nested grades with
		// their uuids, and the draft is not there.
		expect(rows.every((row) => row.subjectGrades === undefined)).toBe(true)
		expect(rows.map((row) => row.id)).not.toContain(draft.id)
	})

	test('f. the guardian opens her child: figures, report cards, homework, attendance, calendar and news', async () => {
		// @e2e portal-contribution::fatima-opens-vera
		// @e2e portal-contribution::the-sports-day-and-the-autumn-holiday
		// @e2e portal-contribution::homework-of-groep-7
		await openPage(parent, `learniq/parentChildren/${CHILD.ref}`)
		const head = parent.getByTestId('record-head')
		await expect(head).toContainText(`${CHILD.name} Hulstkamp`)

		// Three figure cards from the attendance summary, in Dutch, with the
		// school year they read.
		const cards = parent.getByTestId('kpi-card')
		await expect(cards).toHaveCount(3)
		await expect(cards.first()).toContainText('Afwezig')
		await expect(cards.first()).toContainText('met toestemming')
		await expect(parent.getByTestId('kpi-caption')).toContainText('Schooljaar')

		// Report cards and homework of this child, with handed in or open.
		await expect(
			parent.locator('[data-collection="parentReportCards"]'),
		).toContainText('Rapport 1')
		const homework = parent.locator('[data-collection="parentHomework"]')
		await expect(homework).toContainText('Rekenen: oefenblad breuken')
		await expect(homework).toContainText('Ingeleverd')
		await expect(homework).toContainText('Open')
		await expect(
			parent.locator('[data-collection="parentAttendance"]'),
		).toBeVisible()

		// The calendar and the news of her child.
		await expect(parent.getByTestId('calendar-block')).toBeVisible()
		await parent.getByTestId('calendar-view-month').click()
		await expect(parent.getByTestId('calendar-month')).toBeVisible()
		await expect(parent.getByTestId('news-block')).toBeVisible()
		await shot(parent, 'f1-child-record')

		// The school calendar reads her child's school only, and its holidays.
		const events = await portalRows('school-event', 'parentSchoolEvents')
		expect(events.map((row) => row.title)).toEqual(
			expect.arrayContaining(['Sportdag', 'Schoolfotograaf']),
		)
		expect(new Set(events.map((row) => row.schoolId))).toEqual(new Set([SCHOOL]))
		const periods = await portalRows('report-period', 'parentSchoolCalendar')
		// The join is on the child's school, so a ReportPeriod seeded before
		// `schoolId` existed (portal-parent-child-record) reaches nobody. The
		// precondition is named here, or the next reader reads an empty
		// holidays list as a broken calendar.
		expect(
			periods.map((row) => row.id),
			'no report period reached the guardian: reload the po example set, whose periods name their school',
		).not.toEqual([])
		expect(
			periods.flatMap((row) =>
				row.holidays.map((h: { name: string }) => h.name),
			),
		).toContain('Herfstvakantie')

		// Homework is her children's groups', and no other pupil's uuid leaves.
		// Vera's groep 7 is there; Sami's groep 4 may be (see expectOwnChildrenOnly).
		const assignments = await portalRows('assignment', 'parentHomework')
		expect(assignments.length).toBeGreaterThan(0)
		const groups = new Set(assignments.map((row) => row.cohortId))
		expect(groups.has(GROUP_7)).toBe(true)
		expect([...groups].filter((id) => id !== GROUP_7 && id !== GROUP_4)).toEqual(
			[],
		)
		expect(assignments.every((row) => row.learnerRefs === undefined)).toBe(true)

		await openPage(parent, 'learniq/parentCalendar')
		await expect(parent.getByTestId('calendar-block')).toBeVisible()
		await shot(parent, 'f2-calendar')
	})

	test('h. the guardian switches child, reads the task and reports Vera sick from the overview', async () => {
		// site-guardian-portal-design T10, on the overview of the board
		// (school-design wilgenboom MyOverview): greeting, the task, the switcher.
		await parent.goto(`${SITE}&route=${encodeURIComponent('/mijn')}`)
		await waitForAccountPage(parent)
		await expect(parent.getByTestId('mijn-greeting')).toContainText('Fatima')

		// The switcher lists both children with their group line; Sami first, then back to Vera.
		const switcher = parent.getByTestId('mijn-record-switcher')
		await expect(switcher).toContainText('Groep 7')
		await switcher.getByText(SIBLING.name, { exact: true }).click()
		await expect(parent).toHaveURL(new RegExp(SIBLING.ref))
		await switcher.getByText(CHILD.name, { exact: true }).click()
		await expect(parent).toHaveURL(new RegExp(CHILD.ref))

		// "Wat u nog moet doen": a conference round that is still open for booking.
		await expect(
			parent.getByTestId('mijn-task-highlight').first(),
		).toContainText('Oudergesprekken')
		await shot(parent, 'h1-overview')

		// The greeting's one button opens the absence form; the sentence sums it up.
		await parent.getByTestId('mijn-greeting-action').click()
		const form = parent.getByTestId('schema-form').first()
		const reason = `Koorts, vanaf het overzicht (${RUN})`
		await pickChild(form, CHILD.name)
		await fillAbsenceDay(form, '2026-10-09')
		await form.getByRole('textbox', { name: 'Reden', exact: true }).fill(reason)
		await form
			.getByRole('group', { name: 'Soort afwezigheid', exact: true })
			.getByRole('radio', { name: 'Ziekte', exact: true })
			.check()
		await expect(form).toContainText('U meldt')
		await expect(form).toContainText(`${CHILD.name} is`)
		await form.getByRole('button', { name: 'Afwezigheid melden' }).click()

		// The confirmation, and the report really stored for Vera.
		await expect(
			parent.getByTestId('schema-form-confirmation-heading'),
		).toContainText('Uw melding is verstuurd', { timeout: 15_000 })
		await expect
			.poll(async () => (await excuseFor(reason))?.learnerRef, {
				timeout: 15_000,
			})
			.toBe(CHILD.ref)
		const sent = await excuseFor(reason)
		if (sent?.id) {
			created.push({ schema: 'excuse-request', id: sent.id })
		}
		await shot(parent, 'h2-confirmation')
	})

	test("g. the guardian reads her child's teacher by name", async () => {
		// A teacher reads as a name, never as a Nextcloud user id
		// (parent-portal-teacher-names, portaliq render: user).
		const slots = [
			...(await portalRows('conference-slot', 'parentConferenceSlots')),
			...(await portalRows('conference-slot', 'parentConferenceFreeSlots')),
		]
		expect(slots.length).toBeGreaterThan(0)
		for (const slot of slots) {
			expect(String(slot.teacherId ?? '')).not.toBe('')
			expect(String(slot.teacherId)).not.toMatch(/^po-leerkracht-/)
		}
		await openPage(parent, 'learniq/parentConferenceSlots')
		await expect(parent.getByTestId('site-account')).not.toContainText(
			'po-leerkracht-',
		)
		await shot(parent, 'g1-teacher-by-name')
	})

	test('i. the teacher asks permission, the guardian answers for her own child only, the teacher sees the outcome', async ({
		browser,
	}) => {
		const title = `Excursie Openluchtmuseum (${RUN})`
		// The teacher asks: groep 7's trip, naming Vera and a classmate.
		const asked = await teacherCreate('permission-request', {
			title,
			explanation: 'We gaan met de bus. Graag uw toestemming.',
			happensOn: new Date(Date.now() + 14 * 86_400_000)
				.toISOString()
				.slice(0, 10),
			respondBy: new Date(Date.now() + 7 * 86_400_000)
				.toISOString()
				.slice(0, 10),
			cohortId: GROUP_7,
			learnerRefs: [CHILD.ref, OTHER_CHILD],
			treatSilenceAsRefusal: true,
			tenant_id: TENANT,
		})
		const requestId = String(asked.id ?? asked.uuid)
		expect(asked.lifecycle ?? 'open').toBe('open')

		// The guardian sees the open request among her children's.
		await expect
			.poll(
				async () =>
					(
						await portalRows(
							'permission-request',
							'parentPermissionRequests',
						)
					).some((row) => (row.id ?? row['@self']?.id) === requestId),
				{ timeout: 15_000 },
			)
			.toBe(true)
		await openPage(parent, 'learniq/parentPermissionRequests')
		await expect(parent.getByText(title).first()).toBeVisible({
			timeout: 15_000,
		})
		await shot(parent, 'i1-permission-request')

		const answerUrl =
			'/apps/portaliq/portal/api/collections/learniq/permission-request?actionId=answerPermissionRequest'
		// For a child that is not hers the answer is refused, and nothing is stored.
		const refused = await parent.request.post(answerUrl, {
			headers: bearer(),
			data: {
				permissionRequestId: requestId,
				learnerRef: OTHER_CHILD,
				answer: 'yes',
			},
		})
		expect(refused.status(), await refused.text()).toBeGreaterThanOrEqual(400)

		// For Vera it is taken, stamped with the guardian and her assurance.
		const answered = await parent.request.post(answerUrl, {
			headers: bearer(),
			data: {
				permissionRequestId: requestId,
				learnerRef: CHILD.ref,
				answer: 'yes',
			},
		})
		expect(answered.status(), await answered.text()).toBeLessThan(300)

		const responses = async (): Promise<Array<Record<string, any>>> => {
			const res = await teacher.get(
				`/apps/openregister/api/objects/learniq/permission-response?permissionRequestId=${requestId}&_limit=50`,
			)
			expect(res.status()).toBe(200)
			return ((await res.json()).results ?? []).filter(
				(row: Record<string, any>) => row.permissionRequestId === requestId,
			)
		}
		await expect
			.poll(async () => (await responses()).length, { timeout: 15_000 })
			.toBe(1)
		const [response] = await responses()
		created.push({
			schema: 'permission-response',
			id: String(response.id ?? response['@self']?.id),
		})
		expect(response.learnerRef).toBe(CHILD.ref)
		expect(response.answer).toBe('yes')
		expect(response.answeredByRef).toBe(GUARDIAN.ref)
		expect(response.answeredAt).toBeTruthy()
		expect(String(response.assuranceLevel ?? '')).not.toBe('')

		// The teacher reads who said yes, and who has not answered.
		const staff = await signInToNextcloud(browser, TEACHER)
		await staff.goto(`/index.php/apps/learniq/permission-slips/${requestId}`)
		await dismissTour(staff)
		await expect(staff.getByText('1 of 2 answered')).toBeVisible({
			timeout: 30_000,
		})
		await expect(staff.getByText('Not answered counts as no.')).toBeVisible()
		const yes = staff
			.locator('section, div')
			.filter({ has: staff.getByText('Answered yes', { exact: true }) })
			.last()
		await expect(yes).toContainText(CHILD.name)
		await shot(staff, 'i2-teacher-outcome')
		await staff.close()

		// Close the request, so it does not stay a task on the guardian's overview.
		expect(await transition(requestId, 'close')).toBe('closed')
	})

	/**
	 * Sign the guardian in to the portal with the stub DigiD broker.
	 *
	 * @param {Browser} browser The browser.
	 * @return {Promise<Page>} The guardian's signed-in portal page.
	 */
	async function signInAsGuardian(browser: Browser): Promise<Page> {
		const page =
			await // A Dutch browser: learniq's labels follow the request's language.
			(
				await browser.newContext({
					storageState: undefined,
					locale: 'nl-NL',
				})
			).newPage()
		// Docker Desktop forwards a port that listens on the WSL side with
		// gaps: the instance cannot always reach the stub, and its discovery
		// or token request then fails with `oidc_failed`. Measured on :8090
		// on 2026-10-01/02: refused for the first 8 to 12 seconds after
		// listen(), and later reachable, unreachable for about 30 seconds,
		// and reachable again. A few more round trips cover such a gap.
		for (let attempt = 1; ; attempt++) {
			stub.nextLogin({
				sub: GUARDIAN.sub,
				email: GUARDIAN.email,
				acr: ACR_SUBSTANTIAL,
			})
			// The home page carries no sign-in any more; "Mijn Wilgenboom"
			// (route /mijn) answers a signed-out guardian with the sign-in page.
			await page.goto(`${SITE}&route=${encodeURIComponent('/mijn')}`)
			await page
				.getByTestId('site-account-signin')
				.waitFor({ timeout: 15_000 })
			await shot(page, 'a0-portal-login')
			await page.getByTestId('site-account-signin-route').first().click()
			// The sign-in returns to the site by itself (portaliq#1028).
			const landed = await page
				.waitForURL(/\/apps\/portaliq\/site[^#]*route=%2Fmijn/, {
					timeout: 15_000,
				})
				.then(() => true)
				.catch(() => false)
			if (landed) {
				break
			}
			expect(
				attempt,
				`sign-in did not return to the site: ${page.url()}`,
			).toBeLessThan(8)
			await page.waitForTimeout(5_000)
		}
		await waitForAccountPage(page)
		// The site keeps the bearer per tab, in sessionStorage.
		const readToken = async () =>
			await page.evaluate((key) => sessionStorage.getItem(key), SITE_TOKEN_KEY)
		await expect.poll(readToken, { timeout: 20_000 }).toBeTruthy()
		token = (await readToken()) ?? ''
		const session = await page.request.get('/apps/portaliq/portal/api/session', {
			headers: bearer(),
		})
		expect((await session.json()).trust).toBe('substantial')
		return page
	}

	/**
	 * The guardian's rows of one portal collection.
	 *
	 * @param {string} schema The learniq schema.
	 * @param {string} collection The collection id.
	 * @return {Promise<Array<Record<string, any>>>} The rows.
	 */
	async function portalRows(
		schema: string,
		collection: string,
	): Promise<Array<Record<string, any>>> {
		const res = await parent.request.get(
			`/apps/portaliq/portal/api/collections/learniq/${schema}?collection=${collection}`,
			{ headers: bearer() },
		)
		expect(res.status()).toBe(200)
		return (await res.json()).objects ?? []
	}

	/**
	 * The guardian's absence report with this reason, if any.
	 *
	 * @param {string} reason The unique reason text.
	 * @return {Promise<Record<string, any>|undefined>} The report.
	 */
	async function excuseFor(
		reason: string,
	): Promise<Record<string, any> | undefined> {
		return (await portalRows('excuse-request', 'parentExcuseRequests')).find(
			(row) => row.reason === reason,
		)
	}

	/**
	 * The guardian's bearer header.
	 *
	 * @return {Record<string, string>} The header.
	 */
	function bearer(): Record<string, string> {
		return { Authorization: `Bearer ${token}` }
	}

	/**
	 * Create a learniq object as the teacher.
	 *
	 * @param {string} schema The schema.
	 * @param {object} data The object.
	 * @return {Promise<Record<string, any>>} The created object.
	 */
	async function teacherCreate(
		schema: string,
		data: Record<string, unknown>,
	): Promise<Record<string, any>> {
		const res = await teacher.post(
			`/apps/openregister/api/objects/learniq/${schema}`,
			{ data },
		)
		expect(res.status(), await res.text()).toBeLessThan(300)
		const row = await res.json()
		const id = String(row?.id ?? row?.uuid ?? '')
		if (id !== '') {
			created.push({ schema, id })
		}
		return row
	}

	/**
	 * A conference round for group 7 that the teacher opened for booking.
	 *
	 * Flows d0 and d plan the times after booking closes (`preference`);
	 * flow d2 lets the guardian pick a free time (created without a mode,
	 * so the primary school default is what it tests).
	 *
	 * @param {string} name The round's name.
	 * @param {object} extra More round fields (`bookingMode`, `maxBookingsPerChild`).
	 * @param {Function} beforeOpening Runs once invitations are out, before booking opens.
	 * @return {Promise<Record<string, any>>} The round.
	 */
	async function openBookingRound(
		name: string,
		extra: Record<string, unknown> = { bookingMode: 'preference' },
		beforeOpening: (round: Record<string, any>) => Promise<void> = async () =>
			undefined,
	): Promise<Record<string, any>> {
		const round = await teacherCreate('conference-round', {
			name,
			cohortIds: [GROUP_7],
			teacherIds: [TEACHER.user],
			slotDurationMinutes: 10,
			bufferMinutes: 2,
			bookingOpensAt: new Date(Date.now() - 86_400_000).toISOString(),
			bookingClosesAt: new Date(Date.now() + 7 * 86_400_000).toISOString(),
			tenant_id: TENANT,
			...extra,
		})
		expect(await transition(round.id, 'send-invitations')).toBe(
			'invitations-sent',
		)
		await beforeOpening(round)
		expect(await transition(round.id, 'open-booking')).toBe('booking-open')
		return round
	}

	/**
	 * Run a lifecycle transition as the teacher; answers the new state.
	 *
	 * @param {string} id The object id.
	 * @param {string} action The transition.
	 * @return {Promise<string>} The lifecycle after the move.
	 */
	async function transition(id: string, action: string): Promise<string> {
		const res = await teacher.post(
			`/apps/openregister/api/objects/${id}/transition`,
			{ data: { action } },
		)
		const body = await res.json()
		return (
			body.lifecycle
			?? body.object?.lifecycle
			?? JSON.stringify(body).slice(0, 200)
		)
	}
})

/**
 * An OCS API context signed in with basic auth.
 *
 * @param {{user: string, pass: string}} who The account.
 * @return {Promise<APIRequestContext>} The context.
 */
async function ocs(who: { user: string; pass: string }): Promise<APIRequestContext> {
	return await request.newContext({
		baseURL: baseUrl(),
		extraHTTPHeaders: {
			'OCS-APIRequest': 'true',
			Authorization: `Basic ${Buffer.from(`${who.user}:${who.pass}`).toString('base64')}`,
		},
	})
}

/**
 * A page signed in to Nextcloud as the given account.
 *
 * @param {Browser} browser The browser.
 * @param {{user: string, pass: string}} who The account.
 * @return {Promise<Page>} The page.
 */
async function signInToNextcloud(
	browser: Browser,
	who: { user: string; pass: string },
): Promise<Page> {
	const page = await (
		await browser.newContext({
			storageState: undefined,
			viewport: { width: 1400, height: 1000 },
		})
	).newPage()
	await page.goto('/index.php/login')
	await page.locator('input[name="user"]').fill(who.user)
	await page.locator('input[name="password"]').fill(who.pass)
	await page.locator('button[type="submit"]').click()
	await page.waitForURL((url) => !url.pathname.includes('/login'))
	return page
}

/**
 * Assert that rows the guardian reads name only her own children.
 *
 * Vera's rows must be there. Sami's may be: he is in the po set since
 * learniq#1647, but an instance seeded before it has only Vera. Any other
 * learner fails the assertion.
 *
 * @param {unknown[]} learnerRefs The learnerRef of every row she read.
 * @return {void}
 */
function expectOwnChildrenOnly(learnerRefs: unknown[]): void {
	const refs = new Set(learnerRefs)
	expect(refs.has(CHILD.ref)).toBe(true)
	expect(refs.has(OTHER_CHILD)).toBe(false)
	expect(
		[...refs].filter((ref) => ref !== CHILD.ref && ref !== SIBLING.ref),
	).toEqual([])
}

/**
 * Close the first-visit support note and walkthrough if they are open.
 *
 * @param {Page} page The page.
 * @return {Promise<void>}
 */
async function dismissTour(page: Page): Promise<void> {
	await page
		.waitForLoadState('domcontentloaded', { timeout: 10_000 })
		.catch(() => undefined)
	await page.waitForTimeout(3_000)
	// A user's first visit opens the support note, and the walkthrough waits
	// until it is closed. Its modal catches every click on the page beneath.
	const support = page.locator('[data-testid-modal="cn-support-dialog"]')
	if (await support.isVisible({ timeout: 2_000 }).catch(() => false)) {
		await support.getByRole('button', { name: 'Close' }).first().click()
		await support.waitFor({ state: 'hidden', timeout: 10_000 })
		await page.waitForTimeout(1_000)
	}
	const close = page.locator('.cn-walkthrough button[aria-label]').first()
	if (await close.isVisible({ timeout: 5_000 }).catch(() => false)) {
		await close.click()
	}
}

/**
 * Open one of the guardian's pages on the site by its signed-in route.
 *
 * `learniq/parentChildren` is learniq's page for that collection; `news`,
 * `inbox`, `account` and the other shell sections stand on their own.
 *
 * @param {Page} page The site page.
 * @param {string} route The route below `/mijn/`.
 * @return {Promise<void>}
 */
async function openPage(page: Page, route: string): Promise<void> {
	await page.goto(`${SITE}&route=${encodeURIComponent(`/mijn/${route}`)}`)
	await waitForAccountPage(page)
}

/**
 * Wait until the signed-in area of the site shows its page title.
 *
 * Every signed-in page heads itself with `#site-account-title`: a contributed
 * page with its label (portaliq `AccountArea.vue`), and the `/mijn` home with
 * the greeting (`MijnHome.vue`), which renders the id but no `data-testid`.
 * The id is what both share, so the wait reads it rather than the test id.
 *
 * @param {Page} page The site page.
 * @return {Promise<void>}
 */
async function waitForAccountPage(page: Page): Promise<void> {
	await page.locator('#site-account-title').first().waitFor({ timeout: 20_000 })
	await page
		.waitForLoadState('domcontentloaded', { timeout: 10_000 })
		.catch(() => undefined)
}

/**
 * Fill a site date field: three boxes (Dag, Maand, Jaar) in a group named by
 * the field's label (portaliq#1130, site-multi-step-forms).
 *
 * @param {Locator} form The form.
 * @param {string} label The field's label, the group's name.
 * @param {string} iso The date as YYYY-MM-DD.
 * @return {Promise<void>}
 */
/**
 * Choose the child a guardian's form is about: a card per child ("Vera
 * Groep 7") where the form draws its choices as cards, else the select.
 *
 * @param {Locator} form The form.
 * @param {string} name The child's first name.
 * @return {Promise<void>}
 */
async function pickChild(form: Locator, name: string): Promise<void> {
	const cards = form.getByRole('group', { name: 'Kind', exact: true })
	const select = form.getByRole('combobox', { name: 'Kind', exact: true })
	// Wait for the form to draw one of the two before choosing how to answer.
	await expect(cards.or(select).first()).toBeVisible({ timeout: 20_000 })
	if ((await cards.count()) > 0) {
		await cards
			.getByRole('radio', { name: new RegExp(`^${name}\\b`) })
			.first()
			.check()
		return
	}
	await select.selectOption({ label: name })
}

/**
 * Report one day of absence: the "Wanneer?" choice with "Een andere dag"
 * where the form asks it that way, else the first and last day.
 *
 * @param {Locator} form The absence form.
 * @param {string} iso The day, yyyy-mm-dd.
 * @return {Promise<void>}
 */
async function fillAbsenceDay(form: Locator, iso: string): Promise<void> {
	if (
		(await form.getByRole('group', { name: 'Wanneer?', exact: true }).count())
		> 0
	) {
		await fillDate(form, 'Wanneer?', iso)
		return
	}
	await fillDate(form, 'Eerste dag afwezig', iso)
	await fillDate(form, 'Laatste dag afwezig', iso)
}

async function fillDate(form: Locator, label: string, iso: string): Promise<void> {
	const [year, month, day] = iso.split('-')
	const group = form.getByRole('group', { name: label, exact: true })
	// With named days (dateChoices) the boxes open behind "Een andere dag".
	const other = group.getByRole('radio', { name: 'Een andere dag', exact: true })
	if ((await other.count()) > 0) {
		await other.check()
	}
	await group.getByLabel('Dag', { exact: true }).fill(day)
	await group.getByLabel('Maand', { exact: true }).fill(month)
	await group.getByLabel('Jaar', { exact: true }).fill(year)
}

/**
 * Save a full-page screenshot under test-results/po-flow/.
 *
 * @param {Page} page The page.
 * @param {string} name The file name without extension.
 * @return {Promise<void>}
 */
async function shot(page: Page, name: string): Promise<void> {
	await page.screenshot({
		path: path.join(SHOTS, `${name}.png`),
		fullPage: page.url().includes('/apps/portaliq/'),
		timeout: 20_000,
	})
}
