/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The BPV coordinator's own screens, driven in a browser by a member of
 * `coordinators`: she registers a workplace supervisor (praktijkopleider)
 * through the Praktijkopleiders list and reads her back, links her to a
 * placement at Bakkerij De Korenschoof so the placement page names her as
 * the practical trainer, picked by her name.
 *
 * Not here: bpv::a-coordinator-places-a-learner-at-a-company. A member of
 * `coordinators` may create a placement but may not read learner-profile,
 * so the Learner Ref picker of her Propose placement form finds nobody.
 * Who reads learner profiles is an access decision, so it is queued rather
 * than widened here.
 *
 * Every name carries this run's id, so ci-seed rows and other specs'
 * leftovers cannot satisfy an assertion. The temporary user, the seeded
 * placement and everything the coordinator created are removed in afterAll.
 *
 * @spec openspec/specs/bpv/spec.md
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'
import type { TempUser } from './live-fixtures.ts'

import { expect, test } from './fixtures.ts'
import { LiveFixtures, signInAs } from './live-fixtures.ts'

const APP = '/index.php/apps/learniq'
const OBJECTS = '/index.php/apps/openregister/api/objects/learniq'

/**
 * The uuid of the first object of a schema, read as admin.
 *
 * @param api The admin request context.
 * @param slug The schema slug.
 * @return The uuid.
 */
async function firstId(api: APIRequestContext, slug: string): Promise<string> {
	const res = await api.get(`${OBJECTS}/${slug}?_limit=1`)
	expect(res.status(), await res.text()).toBe(200)
	const row = (await res.json()).results?.[0]
	const id = String(row?.id ?? row?.['@self']?.id ?? '')
	expect(id, `a seeded ${slug} (ci-seed.sh)`).not.toBe('')
	return id
}

/**
 * The objects of a schema whose property has a value, read as admin.
 *
 * @param api The admin request context.
 * @param slug The schema slug.
 * @param property The property.
 * @param value The value.
 * @return The rows.
 */
async function findBy(
	api: APIRequestContext,
	slug: string,
	property: string,
	value: string,
): Promise<Array<Record<string, any>>> {
	const res = await api.get(
		`${OBJECTS}/${slug}?${property}=${encodeURIComponent(value)}&_limit=10`,
	)
	expect(res.status(), await res.text()).toBe(200)
	return ((await res.json()).results ?? []).filter(
		(row: Record<string, any>) => String(row[property] ?? '') === value,
	)
}

/**
 * Fill one field of the open create or edit dialog by its label. A reference
 * field is a picker: type into it and choose the option that names the
 * object.
 *
 * @param dialog The dialog.
 * @param label The field's label, without "(optional)".
 * @param value The value, or for a picker what to type.
 * @param option For a picker, the text of the option to choose.
 */
async function fill(
	dialog: Locator,
	label: string,
	value: string,
	option?: string,
): Promise<void> {
	const field = dialog
		.getByLabel(new RegExp(`^${label}( \\(optional\\))?$`))
		.first()
	if ((await field.getAttribute('role')) !== 'combobox') {
		await field.fill(value)
		return
	}
	await field.click()
	await field.fill(value)
	const listbox = dialog
		.page()
		.locator(`#${await field.getAttribute('aria-controls')}`)
	const choice = listbox
		.getByRole('option')
		.filter({ hasText: option ?? value })
		.first()
	await expect(choice).toBeVisible({ timeout: 30_000 })
	await choice.click()
}

/**
 * Open a page of the app and wait for its heading.
 *
 * @param page A signed-in page.
 * @param path The route under the app.
 * @param heading The page heading.
 */
async function open(page: Page, path: string, heading: string): Promise<void> {
	await page.goto(`${APP}/${path}`, { waitUntil: 'domcontentloaded' })
	await expect(page.getByRole('heading', { name: heading }).first()).toBeVisible({
		timeout: 60_000,
	})
}

test.describe('bpv: the coordinator registers a supervisor and links her to a placement', () => {
	test.describe.configure({ mode: 'serial', timeout: 240_000 })

	const fx = new LiveFixtures()
	const run = fx.run
	const created: Array<{ slug: string; id: string }> = []
	let coordinator: TempUser
	let learnerRef = ''
	let planId = ''
	let korenschoof = ''
	let anjaId = ''

	test.beforeAll(async () => {
		const api = await fx.api()
		learnerRef = await firstId(api, 'learner-profile')
		planId = await firstId(api, 'curriculum-plan')
		coordinator = await fx.user('coordinator', ['coordinators'])
		// A placement at the bakery that has no supervisor yet.
		korenschoof = await fx.object('bpv-placement', {
			learnerId: coordinator.id,
			learnerRef,
			curriculumPlanId: planId,
			schoolCoachId: coordinator.id,
			periodFrom: '2098-09-01',
			periodTo: '2099-01-31',
			trainingCompanyName: `Bakkerij De Korenschoof ${run}`,
			trainingCompanyKvkNumber: '87654321',
		})
	})

	test.afterAll(async () => {
		const api = await fx.api()
		for (const { slug, id } of created.reverse()) {
			await api.delete(`${OBJECTS}/${slug}/${id}`).catch(() => null)
		}
		await fx.teardown()
	})

	// @e2e bpv::a-coordinator-registers-a-workplace-supervisor
	test('she registers Anja Visser as a supervisor and reads her back', async ({
		browser,
	}) => {
		const page = await signInAs(browser, coordinator)
		try {
			await open(page, 'bpv/praktijkopleiders', 'Praktijkopleiders')
			await page.getByRole('button', { name: 'Add Praktijkopleider' }).click()
			const dialog = page.getByRole('dialog', {
				name: 'Create Praktijkopleider',
			})
			await expect(dialog).toBeVisible({ timeout: 30_000 })
			await fill(dialog, 'Given Name', 'Anja')
			await fill(dialog, 'Family Name', `Visser ${run}`)
			await fill(
				dialog,
				'Email Address',
				`anja.visser.${run}@korenschoof.example`,
			)
			await fill(dialog, 'Leerbedrijf Name', `Bakkerij De Korenschoof ${run}`)
			await fill(dialog, 'Leerbedrijf KVK Number', '87654321')
			await dialog.getByRole('button', { name: 'Create', exact: true }).click()
			await expect(dialog).toBeHidden({ timeout: 30_000 })

			// The server holds her, and nothing else by that address.
			const stored = await findBy(
				await fx.api(),
				'praktijkopleider',
				'email',
				`anja.visser.${run}@korenschoof.example`,
			)
			expect(stored).toHaveLength(1)
			anjaId = String(stored[0].id)
			created.push({ slug: 'praktijkopleider', id: anjaId })
			expect(stored[0].trainingCompanyKvkNumber).toBe('87654321')

			// And she reads her back: the list names her, her page shows her data.
			await open(page, 'bpv/praktijkopleiders', 'Praktijkopleiders')
			const row = page.locator('tbody tr').filter({ hasText: `Visser ${run}` })
			await expect(row).toHaveCount(1, { timeout: 60_000 })
			await page.goto(`${APP}/bpv/praktijkopleiders/${anjaId}`, {
				waitUntil: 'domcontentloaded',
			})
			await expect(
				page.getByText(`anja.visser.${run}@korenschoof.example`).first(),
			).toBeVisible({
				timeout: 60_000,
			})
			await expect(
				page.getByText(`Bakkerij De Korenschoof ${run}`).first(),
			).toBeVisible()
		} finally {
			await page.context().close()
		}
	})

	// @e2e bpv::a-coordinator-records-a-supervisor
	test('linked to the placement, the placement page names Anja Visser', async ({
		browser,
	}) => {
		test.skip(anjaId === '', 'needs the supervisor from the previous test')
		const page = await signInAs(browser, coordinator)
		try {
			await page.goto(`${APP}/bpv/placements/${korenschoof}`, {
				waitUntil: 'domcontentloaded',
			})
			await expect(
				page.getByText(`Bakkerij De Korenschoof ${run}`).first(),
			).toBeVisible({
				timeout: 60_000,
			})
			await page
				.getByRole('button', { name: 'Edit', exact: true })
				.first()
				.click()
			const dialog = page
				.getByRole('dialog')
				.filter({ hasText: /BPV Placement/i })
				.last()
			await expect(dialog).toBeVisible({ timeout: 30_000 })
			await fill(
				dialog,
				'Praktijkopleider ID',
				`Visser ${run}`,
				`Anja Visser ${run}`,
			)
			await dialog.getByRole('button', { name: /^(Save|Update)$/ }).click()
			await expect(dialog).toBeHidden({ timeout: 30_000 })
			const linked = await (
				await fx.api()
			).get(`${OBJECTS}/bpv-placement/${korenschoof}`)
			const body = await linked.json()
			expect(body.practicalTrainerId, JSON.stringify(body).slice(0, 900)).toBe(
				anjaId,
			)

			await page.reload({ waitUntil: 'domcontentloaded' })
			const trainer = page
				.getByText('Practical trainer', { exact: true })
				.first()
			await expect(trainer).toBeVisible({ timeout: 60_000 })
			await expect(page.getByText(`Anja Visser ${run}`).first()).toBeVisible()
		} finally {
			await page.context().close()
		}
	})
})
