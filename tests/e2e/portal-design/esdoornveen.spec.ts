// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V.

/**
 * Esdoornveen (mbo), against school-design/esdoornveen/preview. The website
 * boards run signed out; Milan de Groot's boards sign him in with his school
 * account (`PORTAL_DESIGN_PASSWORD`). The company boards (Petra Bakker,
 * eHerkenning) are wave 2 (W2-7) and not checked here.
 *
 * @spec openspec/changes/archive/2026-11-28-example-portal-declares-its-site/specs/example-sets/spec.md
 * @spec openspec/specs/bpv/spec.md#requirement-the-hours-bar-shows-approved-waiting-and-returned-hours
 * @spec openspec/specs/portal-contribution/spec.md
 * @spec openspec/changes/portal-board-checks-run-on-a-real-instance/specs/example-sets/spec.md#requirement-the-board-checks-run-against-any-instance-that-loaded-the-sets
 * @spec openspec/specs/example-sets/spec.md#requirement-the-portal-declarations-follow-their-boards
 * @spec openspec/specs/portal-contribution/spec.md#requirement-each-school-audience-offers-its-own-documents-grouped-per-record
 * @spec openspec/specs/bpv/spec.md#requirement-a-week-of-bpv-hours-holds-its-days
 * @spec openspec/specs/bpv/spec.md#requirement-a-returned-week-names-the-day-and-the-question
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-student-writes-hours-per-day-and-keeps-a-draft
 */

import type { APIRequestContext } from '@playwright/test'
import type { PortalLogin, SeededRow } from '../helpers/portal-fixture.ts'

import { expect, request, test } from '@playwright/test'
import { baseUrl } from '../base-url.ts'
import {
	createNextcloudAccount,
	grantPortalAccount,
	portalRows,
	removeNextcloudAccount,
	removeRows,
	requireSignInMode,
	signInWithNextcloudAccount,
	SITE_TOKEN_KEY,
	siteUrl,
} from '../helpers/portal-fixture.ts'
import { learniqConfig } from '../live-fixtures.ts'
import {
	ADMIN_CREDENTIALS,
	boardShot,
	dated,
	ensurePortalAccount,
	expectNoHorizontalScroll,
	expectNoSeriousAxeFinding,
	expectTexts,
	expectTheme,
	expectWidgetOrder,
	openSitePage,
	SHOTS,
	signInAs,
} from './boards.ts'

const PORTAL = 'esdoornveen'
const DESIGN = {
	theme: 'esdoornveen',
	headingFont: 'IBM Plex Sans',
	bodyFont: 'IBM Plex Sans',
	primary: '#5B2E91',
	buttonRadius: 4,
}
const FOOTER = [
	'De Servicedesk helpt je verder.',
	'Esdoornveen is een voorbeeldschool in Zuiddrecht.',
]
const MILAN = {
	user: 'mbo-student-251',
	ref: 'ee03000c-0000-4000-8000-000000000251',
	name: 'Milan de Groot',
}

test.describe('esdoornveen: the website', () => {
	test('Home', async ({ page }, info) => {
		await openSitePage(page, PORTAL, '/')
		await expectTexts(page, [
			'Open dag',
			dated('Zaterdag 7 november 2026, van 10.00 tot 14.00 uur'),
			'Een vak leer je door het te doen',
			'Direct regelen',
			'Leerbedrijf worden',
			'Techniek en ICT',
			'Mechatronica',
			'Studenten mechatronica bouwen sorteermachine voor de kringloop',
			'Mijn Esdoornveen',
			'Voor leerbedrijven',
			...FOOTER,
		])
		// The place of the photo beside the hero text (portaliq hero-aside).
		await expect(page.getByTestId('hero-aside')).toBeVisible()
		await expectWidgetOrder(page, [
			'nlBanner',
			'hero',
			'nlQuickTasks',
			'nlLinkList',
			'nlNewsList',
			'nlSignIn',
		])
		await expectTheme(page, PORTAL, DESIGN, info)
		if (info.project.name === 'phone') {
			await expectNoHorizontalScroll(page)
		}
		await expectNoSeriousAxeFinding(page)
		await boardShot(
			page,
			PORTAL,
			info.project.name === 'phone' ? 'MobileHome-signed-out' : 'Home',
			info,
		)
	})

	test('Contentpagina', async ({ page }, info) => {
		await openSitePage(page, PORTAL, '/voor-studenten/ziek-melden')
		await expectTexts(page, [
			'Ziek melden en beter melden',
			'Meld het voor 08.30 uur',
			'Wat meld je waar?',
			'Ben je jonger dan 18?',
			'Lukt inloggen niet?',
			...FOOTER,
		])
		await expectNoSeriousAxeFinding(page)
		await boardShot(page, PORTAL, 'Contentpagina', info)
	})

	test('Artikel: the Mechatronica page', async ({ page }, info) => {
		await openSitePage(page, PORTAL, '/opleidingen/mechatronica')
		await expectTexts(page, [
			'Mechatronica',
			'Mbo niveau 4',
			'25743',
			'Zo ziet je week eruit',
			'Ruud Hermans',
		])
		await expectNoSeriousAxeFinding(page)
		await boardShot(page, PORTAL, 'Artikel', info)
	})

	test('Inloggen', async ({ page }, info) => {
		await page.goto(`${siteUrl(PORTAL)}&route=${encodeURIComponent('/mijn')}`)
		await page.getByTestId('site-account-signin').waitFor({ timeout: 20_000 })
		await boardShot(page, PORTAL, 'Inloggen', info)
	})
})

test.describe('esdoornveen: Mijn Esdoornveen (Milan de Groot)', () => {
	test('Berichten: the question about his Tuesday', async ({ browser }, info) => {
		await ensurePortalAccount(
			MILAN.user,
			'student',
			{ learnerRef: MILAN.ref },
			MILAN.name,
		)
		const page = await signInAs(
			browser,
			PORTAL,
			MILAN.user,
			info.project.use.viewport ?? { width: 1440, height: 1000 },
		)
		await page.goto(
			`${siteUrl(PORTAL)}&route=${encodeURIComponent('/mijn/learniq/studentReturnedHours')}`,
		)
		await expectTexts(page, [
			dated('Vraag over je uren van dinsdag 29 september'),
			'tandarts',
		])
		await expectNoSeriousAxeFinding(page)
	})

	test('Detail: where his placement stands', async ({ browser }, info) => {
		await ensurePortalAccount(
			MILAN.user,
			'student',
			{ learnerRef: MILAN.ref },
			MILAN.name,
		)
		const page = await signInAs(
			browser,
			PORTAL,
			MILAN.user,
			info.project.use.viewport ?? { width: 1440, height: 1000 },
		)
		await page.goto(
			`${siteUrl(PORTAL)}&route=${encodeURIComponent('/mijn/learniq/studentBpvPlacements')}`,
		)
		await expectTexts(page, [
			'Bakker Techniek BV',
			'Waar sta je?',
			'Overeenkomst getekend',
			'Werkplan gemaakt',
			'Tussenbeoordeling',
			dated('13 oktober 2026'),
			// The end of his placement, moved with the load week like every date.
			dated('januari 2027'),
		])
		await expectNoSeriousAxeFinding(page)
		await boardShot(page, PORTAL, 'Detail', info)
	})

	test('MyList: the hours bar', async ({ browser }, info) => {
		await ensurePortalAccount(
			MILAN.user,
			'student',
			{ learnerRef: MILAN.ref },
			MILAN.name,
		)
		const page = await signInAs(
			browser,
			PORTAL,
			MILAN.user,
			info.project.use.viewport ?? { width: 1440, height: 1000 },
		)
		await page.goto(
			`${siteUrl(PORTAL)}&route=${encodeURIComponent('/mijn/learniq/studentHourWeeks')}`,
		)
		await expectTexts(page, [
			'Mijn BPV-uren',
			'Goedgekeurd',
			'96',
			'Wacht op goedkeuring',
			'Teruggestuurd',
			// A week of the set, moved with the load week (2026-W40 on the board).
			/\b\d{4}-W\d{2}\b/,
		])
		if (info.project.name === 'phone') {
			await expectNoHorizontalScroll(page)
		}
		await expectNoSeriousAxeFinding(page)
		await boardShot(
			page,
			PORTAL,
			info.project.name === 'phone' ? 'MobileDetail' : 'MyList',
			info,
		)
	})

	// school-documents-on-the-portal T7, decision 29 Nov 2026 (option (a)): the mbo set
	// seeds Milan's POK signed by all three, so the page reads that; the board's
	// "Wacht op leerbedrijf" is the state of a POK still waiting on the company.
	test('Documenten: his agreement is signed by all three', async ({
		browser,
	}, info) => {
		await ensurePortalAccount(
			MILAN.user,
			'student',
			{ learnerRef: MILAN.ref },
			MILAN.name,
		)
		const page = await signInAs(
			browser,
			PORTAL,
			MILAN.user,
			info.project.use.viewport ?? { width: 1440, height: 1000 },
		)
		await page.goto(
			`${siteUrl(PORTAL)}&route=${encodeURIComponent('/mijn/learniq/studentDocuments')}`,
		)
		await expectTexts(page, [
			'Overeenkomsten',
			'Bakker Techniek BV',
			'Ondertekend door alle drie',
		])
		if (info.project.name === 'phone') {
			await expectNoHorizontalScroll(page)
		}
		await expectNoSeriousAxeFinding(page)
		await boardShot(page, PORTAL, 'Documenten', info)
	})

	// school-documents-on-the-portal T3: he asks for an overview of his
	// results; the set gives him one final grade (Mechatronica (niveau 4),
	// 6.7, achieved), so the overview is made and joins his documents.
	// @e2e portal-contribution::milans-results-for-a-job-application
	test('Documenten: he asks for an overview of his results', async ({
		browser,
	}, info) => {
		await ensurePortalAccount(
			MILAN.user,
			'student',
			{ learnerRef: MILAN.ref },
			MILAN.name,
		)
		const page = await signInAs(
			browser,
			PORTAL,
			MILAN.user,
			info.project.use.viewport ?? { width: 1440, height: 1000 },
		)
		await page.goto(
			`${siteUrl(PORTAL)}&route=${encodeURIComponent('/mijn/learniq/studentDocuments')}`,
		)
		// The document is rendered by docudesk with learniq's render token; an
		// instance without one answers "not available now" by design (RecordPdf).
		const ask = page
			.getByRole('button', { name: 'Vraag een cijferoverzicht aan' })
			.first()
		if (learniqConfig('docudesk_api_token') === '') {
			test.info().annotations.push({
				type: 'skipped step',
				description:
					'no learniq.docudesk_api_token on this instance: the document request is not made',
			})
			await expect(ask).toBeVisible()
		} else {
			await ask.click()
			await expect(
				page.getByText(/Cijferoverzicht, schooljaar \d{4}-\d{4}/).first(),
			).toBeVisible({ timeout: 15_000 })
		}
		if (info.project.name === 'phone') {
			await expectNoHorizontalScroll(page)
		}
		await expectNoSeriousAxeFinding(page)
	})
})

/**
 * bpv-hours-per-day: Milan writes a day, keeps the week, sends it; Petra
 * returns it naming the day with her question; Milan changes the day.
 *
 * The story weeks 40 and 41 are read only (the board), never written: the
 * flow writes a spare week of his placement that holds no week yet, and
 * removes it afterwards. Petra signs in through a Nextcloud account the run
 * creates and gives her praktijkopleider claim, the way the trainer suite
 * does (her eHerkenning boards are wave 2). Desktop only: the two projects
 * would otherwise write the same week twice.
 */
test.describe.serial('esdoornveen: hours per day (Milan and Petra)', () => {
	const RUN = Date.now().toString(36)
	const PETRA_ACCOUNT = {
		user: `e2e-petra-${RUN}`,
		pass: `Pw-${RUN}-${Math.random().toString(36).slice(2)}!`,
	}
	const created: SeededRow[] = []
	let admin: APIRequestContext
	let milan: PortalLogin | undefined
	let petra: PortalLogin | undefined
	let placementId = ''
	let monday = ''
	let weekId = ''
	let accountCreated = false

	/** The yyyy-mm-dd of a date. */
	const ymd = (d: Date): string => d.toISOString().slice(0, 10)

	/** The week as stored, read by the admin. */
	const storedWeek = async (): Promise<Record<string, any>> => {
		const res = await admin.get(
			`/apps/openregister/api/objects/learniq/bpv-hour-week/${weekId}`,
		)
		expect(res.status(), await res.text()).toBe(200)
		return await res.json()
	}

	/** One portal action, with the signed-in account's own bearer. */
	const act = async (
		login: PortalLogin,
		action: string,
		data: Record<string, unknown>,
	) =>
		await login.page.request.post(
			`/apps/portaliq/portal/api/actions/learniq/${action}`,
			{ headers: { Authorization: `Bearer ${login.token}` }, data },
		)

	/** Milan's day, as his phone form sends it. */
	const day = (startTime: string, send: 'keep' | 'send') => ({
		bpvPlacementId: placementId,
		date: monday,
		startTime,
		endTime: '16:30',
		breakMinutes: '30',
		description: `Storing aan de sorteerband gezocht (${RUN})`,
		send,
	})

	test.beforeAll(async ({ browser }, info) => {
		test.skip(
			info.project.name === 'phone',
			'the flow writes a week once; the desktop project runs it',
		)
		admin = await request.newContext({
			baseURL: baseUrl(),
			httpCredentials: ADMIN_CREDENTIALS,
			extraHTTPHeaders: { 'OCS-APIRequest': 'true' },
		})

		// His placement and its trainer, as the mbo set loaded them.
		const placements = await admin.get(
			`/apps/openregister/api/objects/learniq/bpv-placement?learnerRef=${MILAN.ref}&_limit=10`,
		)
		expect(placements.status(), await placements.text()).toBe(200)
		const placement = ((await placements.json()).results ?? []).find(
			(row: Record<string, any>) =>
				row.trainingCompanyName === 'Bakker Techniek BV',
		)
		expect(placement, "Milan's placement at Bakker Techniek BV").toBeTruthy()
		placementId = String(placement.id ?? placement.uuid)

		// A spare week: the latest Monday of the placement with no week yet.
		const weeks = await admin.get(
			`/apps/openregister/api/objects/learniq/bpv-hour-week?bpvPlacementId=${placementId}&_limit=200`,
		)
		expect(weeks.status(), await weeks.text()).toBe(200)
		const taken = new Set(
			((await weeks.json()).results ?? []).map((row: Record<string, any>) =>
				String(row.isoWeek),
			),
		)
		const isoWeekOf = (d: Date): string => {
			const t = new Date(
				Date.UTC(d.getUTCFullYear(), d.getUTCMonth(), d.getUTCDate()),
			)
			t.setUTCDate(t.getUTCDate() + 4 - (t.getUTCDay() || 7))
			const first = new Date(Date.UTC(t.getUTCFullYear(), 0, 1))
			const n = Math.ceil(
				((t.getTime() - first.getTime()) / 86_400_000 + 1) / 7,
			)
			return `${t.getUTCFullYear()}-W${String(n).padStart(2, '0')}`
		}
		const from = new Date(`${placement.periodFrom}T00:00:00Z`)
		const cursor = new Date(`${placement.periodTo}T00:00:00Z`)
		cursor.setUTCDate(cursor.getUTCDate() - ((cursor.getUTCDay() + 6) % 7))
		while (cursor >= from && taken.has(isoWeekOf(cursor))) {
			cursor.setUTCDate(cursor.getUTCDate() - 7)
		}
		expect(cursor >= from, 'a week of his placement without hours').toBeTruthy()
		monday = ymd(cursor)

		const trainers = await admin.get(
			'/apps/openregister/api/objects/learniq/praktijkopleider?familyName=Bakker&givenName=Petra&_limit=5',
		)
		expect(trainers.status(), await trainers.text()).toBe(200)
		const trainer = ((await trainers.json()).results ?? [])[0]
		expect(trainer, 'Petra Bakker, the praktijkopleider').toBeTruthy()

		await ensurePortalAccount(
			MILAN.user,
			'student',
			{ learnerRef: MILAN.ref },
			MILAN.name,
		)
		const page = await signInAs(browser, PORTAL, MILAN.user, {
			width: 1440,
			height: 1000,
		})
		const token =
			(await page.evaluate(
				(key) => sessionStorage.getItem(key),
				SITE_TOKEN_KEY,
			)) ?? ''
		expect(token, "Milan's bearer").not.toBe('')
		milan = { page, token }

		const { organisation } = await requireSignInMode(admin, PORTAL, 'nextcloud')
		await createNextcloudAccount(admin, PETRA_ACCOUNT, 'Petra Bakker')
		accountCreated = true
		await grantPortalAccount(admin, created, {
			subjectRef: PETRA_ACCOUNT.user,
			audience: 'praktijkopleider',
			organisation,
			email: `${PETRA_ACCOUNT.user}@example.org`,
			displayName: 'Petra Bakker',
			claims: {
				learniq: { practicalTrainerId: String(trainer.id ?? trainer.uuid) },
			},
		})
		petra = await signInWithNextcloudAccount(
			browser,
			PETRA_ACCOUNT,
			PORTAL,
			SHOTS,
		)
	})

	test.afterAll(async () => {
		if (admin === undefined) {
			return
		}
		if (weekId !== '') {
			created.push({
				register: 'learniq',
				schema: 'bpv-hour-week',
				id: weekId,
			})
		}
		await removeRows(admin, created, 'esdoornveen hours')
		if (accountCreated === true) {
			await removeNextcloudAccount(admin, PETRA_ACCOUNT.user)
		}
		await milan?.page.close()
		await petra?.page.close()
		await admin.dispose()
	})

	test('Monday 08.00 to 16.30 with 30 minutes break, kept for later', async () => {
		// @e2e portal-contribution::kept-for-later
		const kept = await act(milan!, 'writeHourDay', day('08:00', 'keep'))
		expect(kept.status(), await kept.text()).toBeLessThan(300)

		const weeks = await admin.get(
			`/apps/openregister/api/objects/learniq/bpv-hour-week?bpvPlacementId=${placementId}&_limit=200`,
		)
		const week = ((await weeks.json()).results ?? []).find(
			(row: Record<string, any>) =>
				(row.days ?? []).some(
					(line: Record<string, any>) => line.date === monday,
				),
		)
		expect(week, 'the week that holds his Monday').toBeTruthy()
		weekId = String(week.id ?? week.uuid)

		const row = await storedWeek()
		expect(row.lifecycle).toBe('draft')
		expect(row.days).toHaveLength(1)
		expect(Number(row.days[0].hours)).toBe(8)
		expect(Number(row.hoursSubmitted)).toBe(8)

		// A draft is not among the weeks waiting for Petra.
		const waiting = await portalRows(petra!, 'bpv-hour-week', 'poHourWeeks')
		expect(waiting.find((w) => String(w.id) === weekId)).toBeFalsy()

		// And his own week reads as kept for later.
		await milan!.page.goto(
			`${siteUrl(PORTAL)}&route=${encodeURIComponent('/mijn/learniq/studentHourWeeks')}`,
		)
		await expectTexts(milan!.page, [row.isoWeek, 'Bewaard voor later'])
	})

	test('he adds a photo to his Monday, and it stays when he saves the day again', async () => {
		// The phone form sends the day multipart with its photo beside it
		// (bpv-hours-per-day T4; portaliq an-endpoint-form-may-carry-files).
		const jpeg = Buffer.from([
			0xff, 0xd8, 0xff, 0xe0, 0x00, 0x10, 0x4a, 0x46, 0x49, 0x46, 0x00, 0xff,
			0xd9,
		])
		const withPhoto = await milan!.page.request.post(
			'/apps/portaliq/portal/api/actions/learniq/writeHourDay',
			{
				headers: { Authorization: `Bearer ${milan!.token}` },
				multipart: {
					...day('08:00', 'keep'),
					'photo[]': {
						name: 'bord.jpg',
						mimeType: 'image/jpeg',
						buffer: jpeg,
					},
				},
			},
		)
		expect(withPhoto.status(), await withPhoto.text()).toBeLessThan(300)
		expect((await withPhoto.json()).photoKept).toBe(true)
		const photoRef = String((await storedWeek()).days[0].photoRef ?? '')
		expect(photoRef, 'the Monday names its photo').not.toBe('')

		// A file that is no image is refused, and the day stays as it was.
		const pdf = await milan!.page.request.post(
			'/apps/portaliq/portal/api/actions/learniq/writeHourDay',
			{
				headers: { Authorization: `Bearer ${milan!.token}` },
				multipart: {
					...day('09:00', 'keep'),
					'photo[]': {
						name: 'notes.pdf',
						mimeType: 'application/pdf',
						buffer: Buffer.from('%PDF-1.4'),
					},
				},
			},
		)
		expect(pdf.status()).toBe(422)
		expect(Number((await storedWeek()).days[0].hours)).toBe(8)

		// Saving the day again without a photo keeps the one he added.
		const again = await act(milan!, 'writeHourDay', day('08:00', 'keep'))
		expect(again.status(), await again.text()).toBeLessThan(300)
		expect(String((await storedWeek()).days[0].photoRef ?? '')).toBe(photoRef)
	})

	test('he sends the week, and it waits for Petra', async () => {
		const sent = await act(milan!, 'writeHourDay', day('08:00', 'send'))
		expect(sent.status(), await sent.text()).toBeLessThan(300)
		expect((await storedWeek()).lifecycle).toBe('submitted')

		await expect
			.poll(
				async () =>
					(await portalRows(petra!, 'bpv-hour-week', 'poHourWeeks')).some(
						(w) => String(w.id) === weekId,
					),
				{ timeout: 20_000 },
			)
			.toBe(true)
	})

	// @e2e bpv::petras-weeks-to-approve
	test("Petra's overview names the student and the days of the waiting week", async () => {
		// The readable copies on the week, stamped on its write.
		const row = await storedWeek()
		expect(row.learnerName).toBe(MILAN.name)
		expect(String(row.weekLabel)).toMatch(
			/^\d{1,2} (\S+ )?tot en met \d{1,2} \S+$/,
		)

		// Her "Hours to approve" task reads them, not "2026-W40".
		await petra!.page.goto(
			`${siteUrl(PORTAL)}&route=${encodeURIComponent('/mijn')}`,
		)
		const tasks = petra!.page.getByTestId('mijn-tasks-block')
		await expect(
			tasks.getByText(String(row.weekLabel), { exact: false }).first(),
			'the waiting week by its days',
		).toBeVisible({ timeout: 20_000 })
		await expect(
			tasks.getByText(MILAN.name, { exact: false }).first(),
			'the waiting week by its student',
		).toBeVisible()
		await expect(
			tasks.getByText(String(row.isoWeek), { exact: true }),
		).toHaveCount(0)
	})

	test('Petra returns the week naming the Monday, with her question', async () => {
		// A return without a question is refused in words.
		const bare = await act(petra!, 'approveHourWeek', {
			hourWeekId: weekId,
			outcome: 'returned',
			returnedDate: monday,
		})
		expect(bare.status()).toBeGreaterThanOrEqual(400)

		const question = `Volgens mij ging je om 14.00 uur naar de tandarts (${RUN})`
		const returned = await act(petra!, 'approveHourWeek', {
			hourWeekId: weekId,
			outcome: 'returned',
			returnedDate: monday,
			question,
		})
		expect(returned.status(), await returned.text()).toBeLessThan(300)

		const row = await storedWeek()
		expect(row.lifecycle).toBe('rejected')
		expect(row.days[0].returnedQuestion).toBe(question)
		expect(String(row.returnSubject ?? '')).toMatch(
			/^Vraag over je uren van maandag \d{1,2} \S+$/,
		)

		// His messages name the day, with her question.
		const messages = await portalRows(
			milan!,
			'bpv-hour-week',
			'studentReturnedHours',
		)
		expect(messages.find((m) => String(m.id) === weekId)).toBeTruthy()
		await milan!.page.goto(
			`${siteUrl(PORTAL)}&route=${encodeURIComponent('/mijn/learniq/studentReturnedHours')}`,
		)
		await expectTexts(milan!.page, [String(row.returnSubject)])
	})

	test('Milan changes the day and sends the week again', async () => {
		// He went to the dentist at 14.00: 08.00 to 14.00 less the break.
		const changed = await act(milan!, 'writeHourDay', {
			...day('08:00', 'send'),
			endTime: '14:00',
		})
		expect(changed.status(), await changed.text()).toBeLessThan(300)

		const row = await storedWeek()
		expect(row.lifecycle).toBe('submitted')
		expect(row.days).toHaveLength(1)
		expect(row.days[0].endTime).toBe('14:00')
		expect(Number(row.hoursSubmitted)).toBe(5.5)

		// The week waits for Petra again, so it is no longer his to change,
		// and it has left his messages.
		const locked = await act(milan!, 'writeHourDay', day('08:00', 'keep'))
		expect(locked.status()).toBe(409)
		const messages = await portalRows(
			milan!,
			'bpv-hour-week',
			'studentReturnedHours',
		)
		expect(messages.find((m) => String(m.id) === weekId)).toBeFalsy()
	})

	// @e2e openspec/specs/portal-contribution/spec.md#requirement-a-portal-endpoint-refusal-names-the-fields-to-change
	test('Petra approves the week in the form, the hours as a number', async () => {
		// @e2e portal-contribution::the-hours-are-a-number
		const page = petra!.page
		await page.goto(`${siteUrl(PORTAL)}&route=${encodeURIComponent('/mijn')}`)
		await page.getByRole('button', { name: 'Uren goedkeuren' }).first().click()
		const form = page
			.locator('form')
			.filter({ hasText: 'De week die u goedkeurt' })
		const isoWeek = String((await storedWeek()).isoWeek)
		await form
			.getByLabel('De week die u goedkeurt')
			.selectOption({ label: isoWeek })
		await form.getByText('De week goedkeuren', { exact: true }).click()

		// `approveHourWeek` declares its schema, so the hours are a number input.
		const hours = form.getByLabel('Uren die u goedkeurt')
		await expect(hours).toHaveAttribute('type', 'number')
		await hours.fill('5.5')
		await form.getByTestId('schema-form-submit').click()

		await expect
			.poll(async () => (await storedWeek()).lifecycle, { timeout: 20_000 })
			.toBe('approved')
		const row = await storedWeek()
		// Sent as a number, stored as one.
		expect(row.hoursApproved).toBe(5.5)
	})
})

/**
 * bpv-hours-per-day T4 with portaliq a-task-on-its-own-weekdays: on a day he
 * works at Bakker Techniek his overview asks for today's hours until he has
 * written them; on any other day it does not. The run makes today one of his
 * workdays (and then a written day) on his placement and puts the placement
 * back as it was afterwards, so the check holds on whatever day it runs.
 * Desktop only: the phone draws the same block.
 */
test.describe.serial("esdoornveen: today's hours on his overview (Milan)", () => {
	let placementId = ''
	let original: { workdays: unknown; hourDayDates: unknown } = {
		workdays: [],
		hourDayDates: [],
	}
	const local = new Date().toLocaleString('sv-SE', {
		timeZone: 'Europe/Amsterdam',
	})
	const today = local.slice(0, 10)
	const weekday = ((new Date(`${today}T12:00:00Z`).getUTCDay() + 6) % 7) + 1

	const admin = async () =>
		await request.newContext({
			baseURL: baseUrl(),
			httpCredentials: ADMIN_CREDENTIALS,
			extraHTTPHeaders: { 'OCS-APIRequest': 'true' },
		})
	const placementSet = async (data: Record<string, unknown>) => {
		const api = await admin()
		const res = await api.patch(
			`/apps/openregister/api/objects/learniq/bpv-placement/${placementId}`,
			{ data },
		)
		expect(res.status(), await res.text()).toBeLessThan(300)
		await api.dispose()
	}
	const overview = async (
		browser: Parameters<Parameters<typeof test>[1]>[0]['browser'],
	) => {
		await ensurePortalAccount(
			MILAN.user,
			'student',
			{ learnerRef: MILAN.ref },
			MILAN.name,
		)
		const page = await signInAs(browser, PORTAL, MILAN.user, {
			width: 1440,
			height: 1000,
		})
		// The tasks block has read his placements, so a line that is absent is absent.
		const placements = page.waitForResponse(
			(res) =>
				res.url().includes('/collections/learniq/bpv-placement') && res.ok(),
		)
		await page.goto(`${siteUrl(PORTAL)}&route=${encodeURIComponent('/mijn')}`)
		await placements
		await expectTexts(page, ['Milan'])
		return page
	}

	test.beforeAll(async () => {
		const api = await admin()
		const res = await api.get(
			`/apps/openregister/api/objects/learniq/bpv-placement?learnerRef=${MILAN.ref}&lifecycle=active&_limit=5`,
		)
		const rows = ((await res.json()).results ?? []) as Array<Record<string, any>>
		await api.dispose()
		test.skip(
			rows.length === 0,
			'Milan has no active placement on this instance',
		)
		placementId = String(rows[0].id)
		original = {
			workdays: rows[0].workdays ?? [],
			hourDayDates: rows[0].hourDayDates ?? [],
		}
	})

	test.afterAll(async () => {
		if (placementId !== '') {
			await placementSet(original)
		}
	})

	// @e2e openspec/specs/portal-contribution/spec.md#scenario-todays-hours-not-yet-written
	test("a workday asks for today's hours, another day and a written day do not", async ({
		browser,
	}, info) => {
		test.skip(
			info.project.name === 'phone',
			'the phone draws the same block; the desktop project runs it',
		)
		const asked = 'Je uren van vandaag zijn nog niet geschreven'
		const others = [1, 2, 3, 4, 5, 6, 7].filter((day) => day !== weekday)
		const done = (
			Array.isArray(original.hourDayDates)
				? (original.hourDayDates as string[])
				: []
		).filter((day) => day !== today)

		// Not a workday today: nothing is asked.
		await placementSet({ workdays: others.slice(0, 3), hourDayDates: done })
		let page = await overview(browser)
		await expect(page.getByText(asked)).toHaveCount(0)
		await page.context().close()

		// Today is a workday and nothing is written yet: the line and its button.
		await placementSet({ workdays: [weekday], hourDayDates: done })
		page = await overview(browser)
		await expectTexts(page, [
			asked,
			'Bakker Techniek BV',
			'Uren van vandaag schrijven',
		])
		await page.context().close()

		// Today's hours are written: the line is gone.
		await placementSet({ workdays: [weekday], hourDayDates: [...done, today] })
		page = await overview(browser)
		await expect(page.getByText(asked)).toHaveCount(0)
		await page.context().close()
	})
})
