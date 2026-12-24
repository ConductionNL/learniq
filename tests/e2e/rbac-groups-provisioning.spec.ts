/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * rbac-groups REQ-005: importing the register provisions the canonical groups
 * as real Nextcloud groups, restores one an administrator deleted, and never
 * provisions the pseudo-principal `authenticated`.
 *
 * @e2e rbac-groups::an-import-that-previously-created-nothing-now-creates-all-eight-groups
 * @e2e rbac-groups::a-group-deleted-by-an-administrator-is-restored-on-the-next-import-even-if-content-is-otherwise-unchanged
 * @e2e rbac-groups::a-ninth-group-authenticated-is-not-provisioned-it-is-a-reserved-pseudo-principal
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from './fixtures.ts'
import { LiveFixtures } from './live-fixtures.ts'

const EIGHT = [
	'instructors',
	'hr',
	'compliance-officers',
	'team-leads',
	'learners',
	'coordinators',
	'guardians',
	'administration-managers',
]

/**
 * The group ids Nextcloud lists, via the OCS groups endpoint.
 *
 * @param api The admin request context.
 * @return Every group id.
 */
async function groupIds(api: APIRequestContext): Promise<string[]> {
	const res = await api.get('/ocs/v2.php/cloud/groups?format=json&limit=500')
	expect(res.ok()).toBe(true)
	return (await res.json()).ocs.data.groups as string[]
}

/**
 * The members of one group.
 *
 * @param api The admin request context.
 * @param group The group id.
 * @return The member user ids.
 */
async function members(api: APIRequestContext, group: string): Promise<string[]> {
	const res = await api.get(
		`/ocs/v2.php/cloud/groups/${encodeURIComponent(group)}?format=json`,
	)
	expect(res.ok()).toBe(true)
	return (await res.json()).ocs.data.users as string[]
}

/**
 * Run the forced configuration import, as the admin settings page does.
 *
 * @param api The admin request context.
 */
async function forceImport(api: APIRequestContext): Promise<void> {
	const res = await api.post('/index.php/apps/learniq/api/settings/load', {
		data: {},
	})
	expect(res.status()).toBe(200)
}

test.describe('rbac-groups provisioning', () => {
	test.describe.configure({ mode: 'serial', timeout: 240_000 })

	const fx = new LiveFixtures()

	test.afterAll(async () => {
		await fx.teardown()
	})

	test('an import creates all eight groups and no ninth one named authenticated', async () => {
		const api = await fx.api()
		await forceImport(api)

		const ids = await groupIds(api)
		for (const id of EIGHT) {
			expect(ids, `group ${id} is provisioned`).toContain(id)
		}
		// 'authenticated' is a pseudo-principal OpenRegister never tests
		// membership of, so the collector reserves it (RESERVED_PRINCIPALS).
		expect(ids).not.toContain('authenticated')
		expect(ids).not.toContain('public')
	})

	test('a group an administrator deleted is restored by the next import, empty', async () => {
		const api = await fx.api()
		await forceImport(api)

		const del = await api.delete('/ocs/v2.php/cloud/groups/learners?format=json')
		expect(del.ok()).toBe(true)
		expect(await groupIds(api)).not.toContain('learners')

		await forceImport(api)

		expect(await groupIds(api)).toContain('learners')
		expect(await members(api, 'learners')).toEqual([])
	})
})
