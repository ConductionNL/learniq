/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * credentials-certificate-pdf 5.1: one live issue through filinq's render
 * endpoint. A course names its filinq template (`certificateTemplateSlug`), a
 * teacher completes an enrolment, CredentialIssuanceHandler signs the
 * certificate and asks filinq for its PDF, and the learner downloads it.
 *
 * Needs filinq enabled, its `report_render_api_token` equal to learniq's
 * `docudesk_api_token`, its `report_render_storage_user` set, and Nextcloud
 * allowed to call itself (`allow_local_remote_servers`). Skipped with that
 * reason when filinq is not enabled. The spec writes its own filinq template
 * (namespace `learniq`) and removes it again.
 *
 * @e2e openspec/changes/archive/2026-12-06-credentials-certificate-pdf/specs/certification/spec.md#scenario-a-teacher-sets-the-template
 */

import { expect, test } from './fixtures.ts'
import { LiveFixtures, signInAs } from './live-fixtures.ts'

const APP = '/index.php/apps/learniq'
const TEMPLATES = '/index.php/apps/openregister/api/objects/filinq/template'

test.describe('certificate PDF', () => {
	test.describe.configure({ mode: 'serial', timeout: 360_000 })

	const fx = new LiveFixtures()
	let templateId = ''

	test.afterAll(async () => {
		if (templateId !== '') {
			await (await fx.api()).delete(`${TEMPLATES}/${templateId}`)
		}
		await fx.teardown()
	})

	test('a completed enrolment on a course with a template gets a PDF the learner downloads', async ({
		browser,
	}) => {
		const api = await fx.api()
		const apps = await api.get(
			'/ocs/v2.php/cloud/apps?filter=enabled&format=json',
		)
		const enabled: string[] =
			(await apps.json().catch(() => null))?.ocs?.data?.apps ?? []
		test.skip(
			!enabled.includes('filinq'),
			'filinq is not enabled: the certificate PDF is rendered by filinq',
		)

		await fx.ensureSigningKey()
		const slug = `e2e-certificate-${fx.run}`
		const template = await api.post(TEMPLATES, {
			data: {
				name: `e2e certificaat ${fx.run}`,
				namespace: 'learniq',
				slug,
				format: 'A4',
				orientation: 'P',
				content:
					'<h1>Certificaat</h1><p>{{ learnerName }} heeft {{ courseName }} afgerond op {{ issuedAt }}.</p><p>Controleer: {{ verificationUrl }}</p>',
			},
		})
		expect(template.ok(), await template.text()).toBe(true)
		const made = await template.json()
		templateId = String(made.id ?? made['@self']?.id)

		const teacher = await fx.user('instructor', ['instructors'])
		const learner = await fx.user('learner', ['learners'])
		await fx.object('learner-profile', { ncUserId: learner.id })
		const code = `PDF${fx.run}`.toUpperCase().slice(0, 20)
		const courseId = await fx.object('course', {
			code,
			name: `e2e VCA basis ${fx.run}`,
			level: 'corporate',
			language: 'nl',
			lifecycle: 'published',
			certificateTemplateSlug: slug,
		})
		const enrolmentId = await fx.object('enrolment', {
			learnerId: learner.id,
			courseId,
			source: 'hr',
			lifecycle: 'active',
		})

		// The teacher completes the enrolment from its lifecycle actions.
		const page = await signInAs(browser, teacher)
		try {
			await page.goto(`${APP}/enrolments/${enrolmentId}`, {
				waitUntil: 'domcontentloaded',
			})
			await expect(page.locator('[data-testid="cn-detail-page"]')).toBeVisible(
				{ timeout: 60_000 },
			)
			await page
				.getByRole('main')
				.getByRole('button', { name: /^(More|Actions)$/ })
				.first()
				.click({ timeout: 60_000 })
			await page
				.getByRole('menuitem', { name: 'Complete', exact: true })
				.click({ timeout: 30_000 })
			const confirm = page
				.getByRole('dialog')
				.getByRole('button', { name: /^(Complete|Confirm)$/ })
			if (await confirm.isVisible({ timeout: 5_000 }).catch(() => false)) {
				await confirm.click()
			}
			await expect
				.poll(
					async () => (await fx.read('enrolment', enrolmentId)).lifecycle,
					{ timeout: 30_000 },
				)
				.toBe('completed')
		} finally {
			await page.context().close()
		}

		// One signed certificate, its PDF rendered by filinq.
		let credentials: Array<Record<string, any>> = []
		await expect
			.poll(
				async () => {
					credentials = await fx.find('credential', { enrolmentId })
					return credentials.length
				},
				{ timeout: 60_000 },
			)
			.toBe(1)
		const credentialId = String(credentials[0].id)
		fx.adopt('credential', credentialId)
		const credential = await fx.read('credential', credentialId)
		expect(
			credential.pdfRenderStatus,
			String(credential.pdfRenderError ?? ''),
		).toBe('rendered')
		expect(String(credential.pdfDocumentRef ?? '')).not.toBe('')
		expect(String(credential.signature ?? '')).not.toBe('')

		// The learner downloads it; another learner is refused.
		const learnerPage = await signInAs(browser, learner)
		try {
			const pdf = await learnerPage.request.get(
				`${APP}/api/credentials/${credentialId}/pdf`,
			)
			expect(pdf.status(), await pdf.text().catch(() => '')).toBe(200)
			expect(pdf.headers()['content-type']).toContain('application/pdf')
			expect((await pdf.body()).subarray(0, 5).toString()).toBe('%PDF-')
		} finally {
			await learnerPage.context().close()
		}
		const other = await fx.user('classmate', ['learners'])
		const otherPage = await signInAs(browser, other)
		try {
			const refused = await otherPage.request.get(
				`${APP}/api/credentials/${credentialId}/pdf`,
			)
			expect(refused.status()).toBeGreaterThanOrEqual(400)
		} finally {
			await otherPage.context().close()
		}
	})
})
