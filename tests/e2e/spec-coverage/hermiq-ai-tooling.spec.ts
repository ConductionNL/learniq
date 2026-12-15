/**
 * SPDX-License-Identifier: EUPL-1.2
 *
 * hermiq-ai-tooling, live: a hermiq agent calls learniq's curated MCP tools.
 *
 * Covers:
 *   @e2e openspec/specs/mcp-tool-surface/spec.md#scenario-an-agent-proposed-grade-stays-invisible-until-a-teacher-publishes-it
 *   @e2e openspec/specs/mcp-tool-surface/spec.md#scenario-the-renewal-sweep-works-on-minimised-data-alone
 *   @e2e openspec/specs/mcp-tool-surface/spec.md#scenario-the-adr-023-matrix-gates-the-tool-before-any-domain-logic
 *
 * OPT-IN, two modes. It creates users, so it never runs by default.
 * - `LEARNIQ_E2E_HERMIQ_LIVE=1`: a real LLM through hermiq (it spends the
 *   instance's model quota), against an instance whose hermiq has a chat
 *   provider configured. The model is told exactly which tool to call with
 *   which arguments.
 * - `LEARNIQ_E2E_MCP_LIVE=1`: the same calls an agent makes, made directly
 *   on OpenRegister's MCP endpoint (`tools/call`) as the persona, for an
 *   instance without a chat model. The tool, its action-matrix gate and its
 *   write are the same code path; only the model choosing the call is left
 *   out.
 * Either way it asserts on what landed in the register, never on the
 * model's prose: the check is the object the tool wrote (or did not write).
 *
 * Everything it creates is named `lq-r5-e2e-*` and removed in afterAll:
 * users, agents, conversations, learniq objects, and the temporary `mcp.*`
 * grant for `instructors` in the action matrix, which is put back exactly.
 * One exception: the attendance record the agent writes cannot be deleted,
 * because AttendanceRecord is an archival schema; it expires through
 * OpenRegister's retention task.
 */
import type { APIRequestContext, APIResponse } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { randomUUID } from 'node:crypto'
import { apiAs } from '../live-fixtures.ts'

const CHAT = process.env.LEARNIQ_E2E_HERMIQ_LIVE === '1'
const DIRECT = !CHAT && process.env.LEARNIQ_E2E_MCP_LIVE === '1'
const LIVE = CHAT || DIRECT
const ADMIN_USER = process.env.NC_ADMIN_USER ?? 'admin'
const ADMIN_PASS = process.env.NC_ADMIN_PASS ?? 'admin'
const OR = '/index.php/apps/openregister/api/objects/learniq'
const HERMIQ = '/index.php/apps/hermiq/api'
const MCP = '/index.php/apps/openregister/api/mcp'
const MCP_ACTIONS = [
	'mcp.enrol-learner',
	'mcp.record-attendance',
	'mcp.grade-submission',
]
const CHAT_TIMEOUT = 300_000

interface Created {
	schema: string
	id: string
}

const runId = Date.now().toString(36)
const tenant = randomUUID()
const password = `Lq-r5-e2e-${runId}-pw!`
const users = {
	teacher: `lq-r5-e2e-teacher-${runId}`,
	coordinator: `lq-r5-e2e-coord-${runId}`,
	pupil: `lq-r5-e2e-pupil-${runId}`,
	pupil2: `lq-r5-e2e-pupil2-${runId}`,
}

const created: Created[] = []
const agents: string[] = []
const conversations: Array<{ ctx: APIRequestContext; id: string }> = []
const ids: Record<string, string> = {}
let admin: APIRequestContext
let teacher: APIRequestContext
let coordinator: APIRequestContext
let pupil: APIRequestContext
let savedMatrix: Record<string, string[]> | null = null
const mcpSessions = new Map<APIRequestContext, string>()
let rpcId = 0

/**
 * A request context signed in as one user, with its own cookie jar.
 *
 * Goes through `apiAs()`, which starts without the config's admin storageState
 * and asserts via /ocs/v2.php/cloud/user that Nextcloud answers as this user.
 * The first live run did not: every persona request carried admin's session
 * cookie, so every tool call ran as admin.
 *
 * @param user The uid.
 * @param pass The password.
 * @return The context.
 */
async function as(user: string, pass: string): Promise<APIRequestContext> {
	return apiAs(user, pass)
}

/**
 * The JSON body of a response, failing with the body text when it is not OK.
 *
 * @param resp The response.
 * @param what What was asked, for the failure message.
 * @return The parsed body.
 */
async function okJson(resp: APIResponse, what: string): Promise<any> {
	const text = await resp.text()
	expect(resp.ok(), `${what}: HTTP ${resp.status()} ${text.slice(0, 400)}`).toBe(
		true,
	)
	return text === '' ? {} : JSON.parse(text)
}

/**
 * Create one learniq object and remember it for cleanup.
 *
 * A new object starts in its schema's initial lifecycle state (OpenRegister
 * refuses any other state on create), so the state a fixture needs is
 * reached through the declared transitions, as a person would.
 *
 * @param ctx         Who creates it.
 * @param schema      The schema slug.
 * @param body        The object, without its lifecycle state.
 * @param transitions The lifecycle transitions to run after the create, in order.
 * @return The new uuid.
 */
async function createObject(
	ctx: APIRequestContext,
	schema: string,
	body: object,
	transitions: string[] = [],
): Promise<string> {
	const json = await okJson(
		await ctx.post(`${OR}/${schema}`, { data: { tenant_id: tenant, ...body } }),
		`create ${schema}`,
	)
	const id = json.id ?? json['@self']?.id
	created.push({ schema, id })
	for (const action of transitions) {
		await okJson(
			await ctx.post(
				`/index.php/apps/openregister/api/objects/${id}/transition`,
				{
					data: { action },
				},
			),
			`${schema} ${action}`,
		)
	}

	return id
}

/**
 * A published course. CoursePublishGuard publishes a course only once it has a
 * published lesson, so the course gets one text lesson first.
 *
 * @param body The course, without its lifecycle state.
 * @return The course uuid.
 */
async function publishedCourse(body: object): Promise<string> {
	const courseId = await createObject(admin, 'course', body)
	await createObject(
		admin,
		'lesson',
		{ courseId, name: `lq-r5-e2e les ${runId}`, order: 1, contentType: 'text' },
		['publish'],
	)
	await okJson(
		await admin.post(
			`/index.php/apps/openregister/api/objects/${courseId}/transition`,
			{
				data: { action: 'publish' },
			},
		),
		'course publish',
	)
	return courseId
}

/**
 * learniq objects of a schema matching filters, read as admin.
 *
 * @param schema  The schema slug.
 * @param filters Equality filters.
 * @return The rows.
 */
async function find(
	schema: string,
	filters: Record<string, string>,
): Promise<any[]> {
	const query = new URLSearchParams({ ...filters, _limit: '50' })
	const json = await okJson(
		await admin.get(`${OR}/${schema}?${query}`),
		`find ${schema}`,
	)
	return json.results ?? []
}

/**
 * Send one chat message to an agent and return hermiq's answer.
 *
 * @param ctx     Who chats.
 * @param agentId The agent uuid.
 * @param message The message.
 * @param persona The uid the chat must run as, checked before sending.
 * @return hermiq's answer (message, toolCalls, conversation).
 */
async function chat(
	ctx: APIRequestContext,
	agentId: string,
	message: string,
	persona: string,
): Promise<any> {
	const whoami = await okJson(
		await ctx.get('/ocs/v2.php/cloud/user?format=json'),
		'whoami',
	)
	expect(whoami?.ocs?.data?.id, 'the chat would not run as the persona').toBe(
		persona,
	)
	const resp = await ctx.post(`${HERMIQ}/chat/send`, {
		data: {
			agentUuid: agentId,
			message,
			includeObjects: false,
			includeFiles: false,
		},
		timeout: CHAT_TIMEOUT,
	})
	const json = await okJson(resp, 'chat')
	if (typeof json.conversation === 'string') {
		conversations.push({ ctx, id: json.conversation })
	}

	test.info().annotations.push({
		type: 'hermiq',
		description: JSON.stringify({
			message: json.message,
			toolCalls: json.toolCalls,
		}).slice(0, 1500),
	})
	return json
}

/**
 * One JSON-RPC call on OpenRegister's MCP endpoint, in the caller's own MCP
 * session (opened with `initialize` on first use).
 *
 * @param ctx    Who calls.
 * @param method The JSON-RPC method.
 * @param params Its params.
 * @return The parsed JSON-RPC answer.
 */
async function rpc(
	ctx: APIRequestContext,
	method: string,
	params: Record<string, unknown> = {},
): Promise<any> {
	const accept = 'application/json, text/event-stream'
	if (!mcpSessions.has(ctx)) {
		const init = await ctx.post(MCP, {
			headers: { Accept: accept },
			data: {
				jsonrpc: '2.0',
				id: ++rpcId,
				method: 'initialize',
				params: {
					protocolVersion: '2025-03-26',
					capabilities: {},
					clientInfo: { name: 'learniq-e2e', version: '1' },
				},
			},
		})
		expect(init.status(), `MCP initialize: ${await init.text()}`).toBe(200)
		mcpSessions.set(ctx, init.headers()['mcp-session-id'] ?? '')
		await ctx.post(MCP, {
			headers: {
				Accept: accept,
				'Mcp-Session-Id': mcpSessions.get(ctx) ?? '',
			},
			data: { jsonrpc: '2.0', method: 'notifications/initialized' },
		})
	}

	const resp = await ctx.post(MCP, {
		headers: { Accept: accept, 'Mcp-Session-Id': mcpSessions.get(ctx) ?? '' },
		data: { jsonrpc: '2.0', id: ++rpcId, method, params },
	})
	expect(resp.status(), `MCP ${method}`).toBeLessThan(500)
	return resp.json()
}

/**
 * Call one learniq tool directly, as the persona, the way an agent's tool
 * call reaches it, and read its answer: the structured result or the JSON
 * text of the first content block. `refused` when the call errors or the
 * tool answers with an error.
 *
 * @param ctx     Who calls.
 * @param persona The uid the call must run as, checked before calling.
 * @param tool    The tool name without the app prefix.
 * @param args    Its arguments.
 * @return Whether it was refused, and the answer.
 */
async function callTool(
	ctx: APIRequestContext,
	persona: string,
	tool: string,
	args: Record<string, unknown>,
): Promise<{ refused: boolean; body: Record<string, any> }> {
	const whoami = await okJson(
		await ctx.get('/ocs/v2.php/cloud/user?format=json'),
		'whoami',
	)
	expect(whoami?.ocs?.data?.id, 'the call would not run as the persona').toBe(
		persona,
	)
	const answer = await rpc(ctx, 'tools/call', {
		name: `learniq.${tool}`,
		arguments: args,
	})
	test.info().annotations.push({
		type: 'mcp',
		description: JSON.stringify({ tool, answer }).slice(0, 1500),
	})
	if (answer.error) {
		return { refused: true, body: answer.error }
	}

	const result = answer.result ?? {}
	let body: Record<string, any> = result.structuredContent ?? {}
	if (Object.keys(body).length === 0 && result.content?.[0]?.text) {
		try {
			body = JSON.parse(result.content[0].text)
		} catch {
			body = { text: result.content[0].text }
		}
	}

	// learniq's AgentToolAnswer: `{ok: true, ...}` or `{ok: false, error: {code, message}}`.
	return { refused: result.isError === true || body.ok !== true, body }
}

/**
 * Create a private agent that only the invited users may chat with.
 *
 * @param name    The agent name suffix.
 * @param tools   The granted tools.
 * @param invited The users who may use it.
 * @return The agent uuid.
 */
async function createAgent(
	name: string,
	tools: string[],
	invited: string[],
): Promise<string> {
	const json = await okJson(
		await admin.post(`${HERMIQ}/agents`, {
			data: {
				name: `lq-r5-e2e-${name}-${runId}`,
				description: 'Throwaway agent for the hermiq-ai-tooling live suite.',
				prompt: 'You operate learniq tools. When asked to call a tool, call exactly that tool with exactly the given arguments, then report the tool result as JSON. Do not call other tools.',
				tools,
				isPrivate: true,
				invitedUsers: invited,
			},
		}),
		'create agent',
	)
	const id = json.id ?? json.uuid ?? json['@self']?.id
	agents.push(id)
	return id
}

test.describe('hermiq-ai-tooling: an agent calls learniq tools (live, opt-in)', () => {
	test.skip(
		!LIVE,
		'Creates users; set LEARNIQ_E2E_HERMIQ_LIVE=1 (a real LLM through hermiq) or LEARNIQ_E2E_MCP_LIVE=1 (the tool calls made directly over MCP) to run it.',
	)
	test.setTimeout(CHAT_TIMEOUT + 60_000)

	test.beforeAll(async () => {
		test.setTimeout(180_000)
		admin = await as(ADMIN_USER, ADMIN_PASS)
		const groups: Record<string, string[]> = {
			teacher: ['instructors', 'hr'],
			coordinator: ['coordinators'],
			pupil: ['learners'],
			pupil2: ['learners'],
		}
		for (const [role, uid] of Object.entries(users)) {
			const form: Record<string, string> = { userid: uid, password }
			const body = new URLSearchParams(form)
			for (const group of groups[role]) {
				body.append('groups[]', group)
			}

			await okJson(
				await admin.post('/ocs/v2.php/cloud/users?format=json', {
					headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
					data: body.toString(),
				}),
				`create user ${role}`,
			)
		}

		teacher = await as(users.teacher, password)
		coordinator = await as(users.coordinator, password)
		pupil = await as(users.pupil, password)

		// Temporarily let instructors use the three write tools; restored in afterAll.
		savedMatrix = (
			await okJson(
				await admin.get('/index.php/apps/learniq/api/admin/action-matrix'),
				'read matrix',
			)
		).matrix
		const widened = structuredClone(savedMatrix)
		for (const action of MCP_ACTIONS) {
			widened[action] = [
				...new Set([...(widened[action] ?? ['admin']), 'instructors']),
			]
		}

		await okJson(
			await admin.put('/index.php/apps/learniq/api/admin/action-matrix', {
				data: { matrix: widened },
			}),
			'widen matrix',
		)

		// No LearnerProfile: that schema is archival (no delete), so each run would
		// leave one behind. The credential names the learner by learnerUserId, which
		// is what the expiring-credentials projection reads first.
		ids.profile = randomUUID()
		// Fixtures are created as admin: they are the world the tools act on, not
		// the acts under test. Only the chats run as the personas.
		ids.scale = await createObject(
			admin,
			'grade-scale',
			{
				name: `lq-r5-e2e scale ${runId}`,
				kind: 'numeric',
				min: 1,
				max: 10,
				passThreshold: 5.5,
			},
			['activate'],
		)
		ids.component = `lq-r5-e2e-comp-${runId}`
		ids.plan = await createObject(admin, 'curriculum-plan', {
			name: `lq-r5-e2e plan ${runId}`,
			kind: 'generic',
			formula: 'weighted-average',
			gradeScaleId: ids.scale,
			components: [
				{
					componentId: ids.component,
					label: 'Opdracht',
					weight: 1,
					period: 1,
					kind: 'assignment',
				},
			],
		})
		ids.expiringCourse = await publishedCourse({
			code: `LQR5-A-${runId}`,
			name: `lq-r5-e2e BHV ${runId}`,
			level: 'mbo',
			language: 'nl',
			renewalCourseSlug: `lq-r5-e2e-renewal-${runId}`,
		})
		ids.renewalCourse = await publishedCourse({
			code: `LQR5-R-${runId}`,
			name: `lq-r5-e2e BHV herhaling ${runId}`,
			level: 'mbo',
			language: 'nl',
		})
		ids.gradedCourse = await publishedCourse({
			code: `LQR5-G-${runId}`,
			name: `lq-r5-e2e Nederlands ${runId}`,
			level: 'mbo',
			language: 'nl',
			curriculumPlanId: ids.plan,
		})
		const now = Date.now()
		ids.credential = await createObject(admin, 'credential', {
			learnerId: ids.profile,
			learnerUserId: users.pupil,
			courseId: ids.expiringCourse,
			kind: 'certificate',
			issuedAt: new Date(now - 300 * 86400_000).toISOString(),
			expiresAt: new Date(now + 20 * 86400_000).toISOString(),
			issuerDid: 'did:web:lq-r5-e2e.invalid',
			signature: 'lq-r5-e2e-not-a-signature',
			openbadges3Payload: { note: 'lq-r5-e2e throwaway' },
		})
		ids.cohort = await createObject(
			admin,
			'cohort',
			{
				name: `lq-r5-e2e klas ${runId}`,
				period: '2026-2027',
				academicYear: '2026-2027',
				learnerIds: [users.pupil, users.pupil2],
			},
			['activate'],
		)
		ids.session = await createObject(admin, 'session', {
			cohortId: ids.cohort,
			title: `lq-r5-e2e les ${runId}`,
			startsAt: new Date(now).toISOString(),
			endsAt: new Date(now + 3600_000).toISOString(),
		})
		ids.assignment = await createObject(
			admin,
			'assignment',
			{
				title: `lq-r5-e2e opdracht ${runId}`,
				maxPoints: 10,
				courseId: ids.gradedCourse,
				curriculumPlanComponentId: ids.component,
			},
			['publish'],
		)
		ids.submission1 = await createObject(admin, 'submission', {
			assignmentId: ids.assignment,
			learnerIds: [users.pupil],
		})
		ids.submission2 = await createObject(admin, 'submission', {
			assignmentId: ids.assignment,
			learnerIds: [users.pupil2],
		})

		if (!CHAT) {
			return
		}

		ids.teacherAgent = await createAgent(
			'teacher-agent',
			[
				'learniq_listExpiringCredentials',
				'learniq_enrolLearner',
				'learniq_recordAttendance',
				'learniq_gradeSubmission',
			],
			[users.teacher],
		)
		ids.coordinatorAgent = await createAgent(
			'coord-agent',
			['learniq_enrolLearner'],
			[users.coordinator],
		)
	})

	test.afterAll(async () => {
		test.setTimeout(180_000)
		if (admin === undefined) {
			return
		}

		// Objects the tools wrote, found by what they point at.
		for (const [schema, filters] of [
			['enrolment', { courseId: ids.renewalCourse }],
			['attendance-record', { sessionId: ids.session }],
			['grade-entry', { submissionId: ids.submission1 }],
			['grade-entry', { submissionId: ids.submission2 }],
		] as Array<[string, Record<string, string>]>) {
			if (Object.values(filters)[0] === undefined) {
				continue
			}

			for (const row of await find(schema, filters).catch(() => [])) {
				created.push({ schema, id: row.id ?? row['@self']?.id })
			}
		}

		for (const { schema, id } of created.reverse()) {
			await admin.delete(`${OR}/${schema}/${id}`).catch(() => undefined)
		}

		for (const { ctx, id } of conversations) {
			await ctx.delete(`${HERMIQ}/sessions/${id}`).catch(() => undefined)
			await ctx
				.delete(`${HERMIQ}/sessions/${id}/permanent`)
				.catch(() => undefined)
		}

		for (const agent of agents) {
			await admin.delete(`${HERMIQ}/agents/${agent}`).catch(() => undefined)
		}

		if (savedMatrix !== null) {
			await okJson(
				await admin.put('/index.php/apps/learniq/api/admin/action-matrix', {
					data: { matrix: savedMatrix },
				}),
				'restore matrix',
			)
		}

		for (const uid of Object.values(users)) {
			await admin
				.delete(`/ocs/v2.php/cloud/users/${uid}?format=json`)
				.catch(() => undefined)
		}
	})

	// @e2e openspec/specs/mcp-tool-surface/spec.md#scenario-the-adr-023-matrix-gates-the-tool-before-any-domain-logic
	test('a user without the action right is refused and nothing is written', async () => {
		if (CHAT) {
			await chat(
				coordinator,
				ids.coordinatorAgent,
				`Call learniq_enrolLearner with learnerId "${users.pupil}" and courseId "${ids.renewalCourse}". Report the tool result.`,
				users.coordinator,
			)
		} else {
			const answer = await callTool(
				coordinator,
				users.coordinator,
				'enrolLearner',
				{
					learnerId: users.pupil,
					courseId: ids.renewalCourse,
				},
			)
			expect(answer.refused, 'the matrix let a coordinator enrol').toBe(true)
			// Refused by the tool's own action-matrix gate, not by a transport error.
			expect(JSON.stringify(answer.body)).toContain('mcp.enrol-learner')
		}

		expect(
			await find('enrolment', { courseId: ids.renewalCourse }),
			'a coordinator without mcp.enrol-learner enrolled a learner',
		).toHaveLength(0)
	})

	// @e2e openspec/specs/mcp-tool-surface/spec.md#scenario-the-renewal-sweep-works-on-minimised-data-alone
	test('the renewal sweep lists the expiring certificate and enrols the learner', async () => {
		const before = new Date(Date.now() + 60 * 86400_000)
			.toISOString()
			.slice(0, 10)
		if (CHAT) {
			await chat(
				teacher,
				ids.teacherAgent,
				`Call learniq_listExpiringCredentials with before "${before}" and courseId "${ids.expiringCourse}". Then, for every credential in the result, call learniq_enrolLearner with that credential's learnerId, courseId "${ids.renewalCourse}" and reason "renewal". Report both results.`,
				users.teacher,
			)
		} else {
			const list = await callTool(
				teacher,
				users.teacher,
				'listExpiringCredentials',
				{
					before,
					courseId: ids.expiringCourse,
				},
			)
			expect(list.refused, JSON.stringify(list.body)).toBe(false)
			const rows: Array<Record<string, unknown>> = list.body.credentials ?? []
			expect(
				rows,
				'the sweep lists exactly the expiring certificate',
			).toHaveLength(1)
			// REQ-011: the closed, minimised projection, key set equality.
			expect(Object.keys(rows[0]).sort()).toEqual([
				'courseId',
				'courseTitle',
				'credentialId',
				'expiresAt',
				'learnerDisplayName',
				'learnerId',
				'renewalCourseSlug',
			])
			for (const row of rows) {
				const enrol = await callTool(
					teacher,
					users.teacher,
					'enrolLearner',
					{
						learnerId: row.learnerId,
						courseId: ids.renewalCourse,
						reason: 'renewal',
					},
				)
				expect(enrol.refused, JSON.stringify(enrol.body)).toBe(false)
			}
		}

		const enrolments = await find('enrolment', { courseId: ids.renewalCourse })
		expect(
			enrolments,
			'the sweep did not enrol exactly the learner with the expiring certificate',
		).toHaveLength(1)
		expect(enrolments[0].learnerId).toBe(users.pupil)
		expect(enrolments[0].lifecycle).toBe('pending')
		expect(String(enrolments[0].reason)).toContain('learniq.enrolLearner')
	})

	// @e2e openspec/specs/mcp-tool-surface/spec.md#scenario-the-adr-023-matrix-gates-the-tool-before-any-domain-logic
	test('attendance is recorded in the name of the teacher', async () => {
		if (CHAT) {
			await chat(
				teacher,
				ids.teacherAgent,
				`Call learniq_recordAttendance with sessionId "${ids.session}", learnerId "${users.pupil}", status "absent-excused" and reason "Sick". Report the tool result.`,
				users.teacher,
			)
		} else {
			const answer = await callTool(
				teacher,
				users.teacher,
				'recordAttendance',
				{
					sessionId: ids.session,
					learnerId: users.pupil,
					status: 'absent-excused',
					reason: 'Sick',
				},
			)
			expect(answer.refused, JSON.stringify(answer.body)).toBe(false)
		}

		const records = await find('attendance-record', { sessionId: ids.session })
		expect(records).toHaveLength(1)
		expect(records[0].status).toBe('absent-excused')
		expect(records[0].markedBy).toBe(users.teacher)
		expect(String(records[0].reason)).toContain('learniq.recordAttendance')
	})

	// @e2e openspec/specs/mcp-tool-surface/spec.md#scenario-an-agent-proposed-grade-stays-invisible-until-a-teacher-publishes-it
	test('a batch of agent grades are concepts; the teacher publishes one and rejects the other', async () => {
		if (CHAT) {
			await chat(
				teacher,
				ids.teacherAgent,
				`Call learniq_gradeSubmission with submissionId "${ids.submission1}" and value 7.5, then call learniq_gradeSubmission with submissionId "${ids.submission2}" and value 6. Report both results.`,
				users.teacher,
			)
		} else {
			for (const [submissionId, value] of [
				[ids.submission1, 7.5],
				[ids.submission2, 6],
			] as Array<[string, number]>) {
				const answer = await callTool(
					teacher,
					users.teacher,
					'gradeSubmission',
					{
						submissionId,
						value,
					},
				)
				expect(answer.refused, JSON.stringify(answer.body)).toBe(false)
			}
		}

		const first = await find('grade-entry', { submissionId: ids.submission1 })
		const second = await find('grade-entry', { submissionId: ids.submission2 })
		expect(first, 'no concept grade for the first submission').toHaveLength(1)
		expect(second, 'no concept grade for the second submission').toHaveLength(1)
		for (const grade of [first[0], second[0]]) {
			expect(grade.lifecycle).toBe('concept')
			expect(grade.grader).toBe(users.teacher)
			expect(grade.curriculumPlanId).toBe(ids.plan)
			expect(grade.gradeScaleId).toBe(ids.scale)
		}

		const gradeId = first[0].id ?? first[0]['@self']?.id
		const pupilView = await okJson(
			await pupil.get(`${OR}/grade-entry?submissionId=${ids.submission1}`),
			'pupil reads grades',
		)
		expect(
			pupilView.results ?? [],
			'the learner sees a concept grade before a teacher published it',
		).toHaveLength(0)

		// Approved: the teacher publishes the first grade.
		await okJson(
			await teacher.post(
				`/index.php/apps/openregister/api/objects/${gradeId}/transition`,
				{ data: { action: 'publish' } },
			),
			'publish grade',
		)
		expect(
			(await find('grade-entry', { submissionId: ids.submission1 }))[0]
				.lifecycle,
		).toBe('published')

		// Rejected: the teacher removes the second concept; it was never published.
		const rejectedId = second[0].id ?? second[0]['@self']?.id
		expect((await teacher.delete(`${OR}/grade-entry/${rejectedId}`)).ok()).toBe(
			true,
		)
		expect(
			await find('grade-entry', { submissionId: ids.submission2 }),
		).toHaveLength(0)
	})
})
