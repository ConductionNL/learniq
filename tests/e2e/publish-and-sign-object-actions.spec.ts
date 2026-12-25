/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * publish-and-sign-as-object-actions, task 5.1: publishing a course to the
 * course store and signing a verified external-training record run as
 * declared object actions through OpenRegister's action route
 * (`POST /api/objects/{register}/{schema}/{id}/actions/{key}`). Each run
 * leaves one `action.run` entry in the object's action history, and a person
 * the action matrix does not admit is refused.
 *
 * Actors: a temporary team lead (`course-package.share`), a compliance officer
 * (`external-training.issue-credential`) and a learner (neither). Admin
 * creates the course and the verified record.
 *
 * A published run needs a course registry: on an instance without one the
 * publish step fails with its message (422), which still writes the run's
 * audit entry. Signing needs the tenant's signing key, which the spec makes.
 *
 * @e2e openspec/changes/publish-and-sign-as-object-actions/tasks.md#5-tests-and-retirement
 */

import { expect, test } from './fixtures.ts'
import { apiAs, LiveFixtures } from './live-fixtures.ts'

const OBJECTS = '/index.php/apps/openregister/api/objects/learniq'

/**
 * The action-run entries in an object's action history. The history route
 * answers `{results: [...]}`; each entry names the declared action in
 * `action` and the audit kind in `auditAction` (`action.run`).
 *
 * @param body The parsed history response.
 * @param key The declared action's key.
 * @return The entries that are runs of that action.
 */
function actionRuns(body: any, key: string): any[] {
	const entries = Array.isArray(body)
		? body
		: (body?.results ?? body?.history ?? [])
	return entries.filter(
		(entry: any) => entry?.auditAction === 'action.run' && entry?.action === key,
	)
}

/**
 * A verified external-training record, made as a user would: the learner's
 * profile, the record the learner submitted, an evidence file on it, and
 * admin verifying it (the verification guard asks for evidence and refuses a
 * verifier who submitted the record).
 *
 * @param fx The run's fixtures.
 * @param learnerUid The learner's Nextcloud user id.
 * @param record The record's own fields.
 * @return The record's uuid.
 */
async function verifiedRecord(
	fx: LiveFixtures,
	learnerUid: string,
	record: Record<string, unknown>,
): Promise<string> {
	const profileId = await fx.object('learner-profile', { ncUserId: learnerUid })
	const recordId = await fx.object('external-training-record', {
		...record,
		learnerId: profileId,
		submittedBy: learnerUid,
	})
	const admin = await fx.api()
	const evidence = await admin.post(
		`${OBJECTS}/external-training-record/${recordId}/files`,
		{
			data: {
				name: `bewijs-${fx.run}.txt`,
				content: 'Certificaat van deelname',
			},
		},
	)
	if (!evidence.ok()) {
		throw new Error(
			`uploading the evidence was refused: HTTP ${evidence.status()} ${(await evidence.text()).slice(0, 400)}`,
		)
	}
	const verified = await admin.patch(
		`${OBJECTS}/external-training-record/${recordId}`,
		{
			data: { lifecycle: 'verified' },
		},
	)
	const body = await verified.json().catch(() => null)
	if (!verified.ok() || body?.lifecycle !== 'verified') {
		throw new Error(
			`verifying the record was refused: HTTP ${verified.status()} ${JSON.stringify(body).slice(0, 400)}`,
		)
	}
	return recordId
}

test.describe('publish and sign as object actions', () => {
	test.describe.configure({ mode: 'serial', timeout: 240_000 })

	const fx = new LiveFixtures()

	test.afterAll(async () => {
		await fx.teardown()
	})

	test('a team lead runs publish on a course; the run is audited once', async () => {
		const lead = await fx.user('teamlead', ['team-leads'])
		const courseId = await fx.object('course', {
			code: `OA${fx.run}`.toUpperCase().slice(0, 20),
			name: `Object action course ${fx.run}`,
			level: 'corporate',
			language: 'nl',
			lifecycle: 'published',
		})

		const api = await apiAs(lead.id, lead.password)
		const listed = await api.get(`${OBJECTS}/course/${courseId}/actions`)
		expect(listed.ok()).toBe(true)
		expect(JSON.stringify(await listed.json())).toContain('publish')

		const run = await api.post(`${OBJECTS}/course/${courseId}/actions/publish`, {
			data: { inputs: { noPupilData: true, rightsCleared: true } },
		})
		const body = await run.json().catch(() => null)
		if (run.status() === 422) {
			// No course registry on this instance: the step fails with its message,
			// and the store outcome rides along as details for the export page.
			expect(JSON.stringify(body)).toMatch(/course store/i)
			expect(body.details?.outcome).toBe('not_configured')
		} else {
			expect(run.status()).toBe(200)
			expect(JSON.stringify(body)).toContain('storeSlug')
		}

		const history = await api.get(
			`${OBJECTS}/course/${courseId}/actions/history`,
		)
		expect(history.ok()).toBe(true)
		expect(actionRuns(await history.json(), 'publish')).toHaveLength(1)
	})

	test('publish refuses confirmations that are not true, per field', async () => {
		const lead = await fx.user('teamlead2', ['team-leads'])
		const courseId = await fx.object('course', {
			code: `OB${fx.run}`.toUpperCase().slice(0, 20),
			name: `Object action course two ${fx.run}`,
			level: 'corporate',
			language: 'nl',
			lifecycle: 'published',
		})

		const api = await apiAs(lead.id, lead.password)
		// OpenRegister names the field it refuses (`errors[].field`); it reports
		// the first failing field, so each confirmation is refused on its own.
		for (const [field, inputs] of [
			['noPupilData', { noPupilData: false, rightsCleared: true }],
			['rightsCleared', { noPupilData: true, rightsCleared: false }],
		] as const) {
			const run = await api.post(
				`${OBJECTS}/course/${courseId}/actions/publish`,
				{
					data: { inputs },
				},
			)
			expect(run.status()).toBe(422)
			const body = await run.json()
			expect(body.error).toBe('invalid-inputs')
			expect((body.errors ?? []).map((e: any) => e.field)).toContain(field)
		}

		// Nothing ran: a refused input writes no run.
		const history = await api.get(
			`${OBJECTS}/course/${courseId}/actions/history`,
		)
		expect(actionRuns(await history.json(), 'publish')).toHaveLength(0)
	})

	test('a learner may not run publish', async () => {
		const learner = await fx.user('learner', ['learners'])
		const courseId = await fx.object('course', {
			code: `OC${fx.run}`.toUpperCase().slice(0, 20),
			name: `Object action course three ${fx.run}`,
			level: 'corporate',
			language: 'nl',
			lifecycle: 'published',
		})

		const api = await apiAs(learner.id, learner.password)
		const run = await api.post(`${OBJECTS}/course/${courseId}/actions/publish`, {
			data: { inputs: { noPupilData: true, rightsCleared: true } },
		})
		expect(run.status()).toBe(403)
	})

	test('a compliance officer signs a verified record once; the run is audited once', async () => {
		await fx.ensureSigningKey()
		const officer = await fx.user('officer', ['compliance-officers'])
		const learner = await fx.user('signlearner', ['learners'])
		const recordId = await verifiedRecord(fx, learner.id, {
			title: `BHV herhaling ${fx.run}`,
			provider: 'Extern opleidingsinstituut',
			kind: 'classroom',
			completedAt: '2026-11-02T09:00:00+01:00',
			validUntil: '2028-11-02T00:00:00+01:00',
		})

		const api = await apiAs(officer.id, officer.password)
		const run = await api.post(
			`${OBJECTS}/external-training-record/${recordId}/actions/sign`,
			{
				data: { inputs: {} },
			},
		)
		expect(run.status()).toBe(200)

		const record = await fx.read('external-training-record', recordId)
		expect(typeof record.credentialId).toBe('string')
		expect(record.credentialId).not.toBe('')

		// The record has its credential: `when` no longer holds.
		const again = await api.post(
			`${OBJECTS}/external-training-record/${recordId}/actions/sign`,
			{
				data: { inputs: {} },
			},
		)
		expect(again.status()).toBe(409)
		expect(JSON.stringify(await again.json())).toContain(
			'action-precondition-unmet',
		)

		const history = await api.get(
			`${OBJECTS}/external-training-record/${recordId}/actions/history`,
		)
		expect(history.ok()).toBe(true)
		expect(actionRuns(await history.json(), 'sign')).toHaveLength(1)
	})

	test('a learner may not run sign', async () => {
		const learner = await fx.user('signlearner2', ['learners'])
		const recordId = await verifiedRecord(fx, learner.id, {
			title: `EHBO ${fx.run}`,
			provider: 'Extern opleidingsinstituut',
			kind: 'classroom',
			completedAt: '2026-11-03T09:00:00+01:00',
		})

		const api = await apiAs(learner.id, learner.password)
		const run = await api.post(
			`${OBJECTS}/external-training-record/${recordId}/actions/sign`,
			{
				data: { inputs: {} },
			},
		)
		expect(run.status()).toBe(403)
	})
})
