// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * What the board dialogs send and when they may send it. Pure, so it runs
 * under `node --test` with nothing mocked; the dialogs only bind fields and
 * post what these functions build.
 *
 * @spec openspec/specs/nextcloud-app/spec.md#requirement-every-custom-page-renders-a-registered-component
 */

import { parseMark } from '../utils/customPages.js'

/**
 * @param {unknown} value A typed value.
 * @return {string} The value trimmed, '' for anything that is not a string.
 */
function text(value) {
	return typeof value === 'string' ? value.trim() : ''
}

/**
 * @param {unknown} value An optional value.
 * @return {boolean} Whether it is null, undefined or ''.
 */
function isBlank(value) {
	return value === null || value === undefined || value === ''
}

/**
 * @param {unknown} value An optional value.
 * @return {boolean} Whether it is blank, an empty list or NaN.
 */
function isEmptyValue(value) {
	return (
		isBlank(value)
		|| (Array.isArray(value) && value.length === 0)
		|| (typeof value === 'number' && Number.isNaN(value))
	)
}

/**
 * Copy the non-empty entries of `values` onto `body`.
 *
 * @param {object} body The body to extend.
 * @param {object} values Optional values; '', null, undefined and [] are left out.
 * @return {object} The body.
 */
function withOptional(body, values) {
	for (const [key, value] of Object.entries(values)) {
		if (!isEmptyValue(value)) {
			body[key] = typeof value === 'string' ? value.trim() : value
		}
	}
	return body
}

/**
 * A refusal banner in the library's notice shape.
 *
 * @param {string} title The bold first line.
 * @param {string} sentence The sentence under it.
 * @return {{variant: string, role: string, layout: string, title: string, text: string}} The notice.
 * @spec openspec/specs/nextcloud-app/spec.md#requirement-every-custom-page-renders-a-registered-component
 */
export function refusalNotice(title, sentence) {
	return {
		variant: 'error',
		role: 'alert',
		layout: 'stacked',
		title,
		text: sentence,
	}
}

/** ConcernReport.topic, in the order the boards draw them. */
export const CONCERN_TOPICS = [
	'bullying',
	'harassment',
	'discrimination',
	'violence',
	'other',
]

/**
 * Who is filing a concern, which decides how the dialog speaks: staff from a
 * pupil's page, a guardian, or the pupil.
 *
 * @param {string} learnerId The pupil the report is about, set on the pupil's page.
 * @param {string} primaryRole The signed-in user's primary role.
 * @return {'staff'|'guardian'|'learner'} The audience.
 * @spec openspec/specs/confidential-counsel/spec.md
 */
export function concernAudience(learnerId, primaryRole) {
	if (text(learnerId) !== '') {
		return 'staff'
	}
	return primaryRole === 'guardian' ? 'guardian' : 'learner'
}

/**
 * The ConcernReport a dialog creates. The server stamps the reporter.
 *
 * @param {object} form The dialog's fields.
 * @return {object} The body.
 * @spec openspec/specs/confidential-counsel/spec.md
 */
export function concernReportBody(form) {
	return withOptional(
		{
			topic: form.topic,
			description: text(form.description),
			wantsConversation: form.wantsConversation === true,
		},
		{ happenedOn: form.happenedOn, learnerId: form.learnerId },
	)
}

/**
 * Whether a concern can be sent: a known topic and a description.
 *
 * @param {object} form The dialog's fields.
 * @return {boolean} True when it can be sent.
 * @spec openspec/specs/confidential-counsel/spec.md
 */
export function canSendConcern(form) {
	return missingConcernFields(form).length === 0
}

/**
 * The required fields of a concern report still empty, in form order.
 *
 * @param {object} form The dialog's fields.
 * @return {string[]} The keys: topic, description.
 * @spec openspec/changes/archive/2026-12-07-own-conformance-record-passes-wcag-aa/tasks.md
 */
export function missingConcernFields(form) {
	const filled = {
		topic: CONCERN_TOPICS.includes(form.topic),
		description: text(form.description) !== '',
	}
	return Object.keys(filled).filter((key) => !filled[key])
}

/** AccessibilityFeedback.severity, worst first. */
export const BARRIER_SEVERITIES = ['critical', 'serious', 'moderate', 'minor']

/**
 * The AccessibilityFeedback a user files about a barrier.
 *
 * @param {object} form The dialog's fields.
 * @return {object} The body.
 * @spec openspec/specs/accessibility-conformance/spec.md
 */
export function barrierBody(form) {
	return {
		affectedSurface: text(form.affectedSurface),
		description: text(form.description),
		severity: form.severity,
	}
}

/**
 * Whether a barrier report can be sent: where, what and how bad.
 *
 * @param {object} form The dialog's fields.
 * @return {boolean} True when it can be sent.
 * @spec openspec/specs/accessibility-conformance/spec.md
 */
export function canSendBarrier(form) {
	const body = barrierBody(form)
	return (
		body.affectedSurface !== ''
		&& body.description !== ''
		&& BARRIER_SEVERITIES.includes(body.severity)
	)
}

/** The reasons a certificate is withdrawn for, as the revoke dialog offers them. */
export const REVOKE_REASONS = [
	'issued-in-error',
	'requirements-not-met',
	'fraud',
	'replaced',
	'other',
]

/**
 * The reason a revoked certificate carries: the chosen reason, then the
 * explanation when there is one.
 *
 * @param {string} reasonLabel The chosen reason as the user read it.
 * @param {string} explanation The optional explanation.
 * @return {string} The revocation reason.
 * @spec openspec/specs/certification/spec.md
 */
export function revocationReason(reasonLabel, explanation) {
	const more = text(explanation)
	return more === '' ? text(reasonLabel) : `${text(reasonLabel)}: ${more}`
}

/** Cohort.kind, as the new-group choice cards order them. */
export const COHORT_KINDS = ['teaching', 'care', 'plusklas']

/**
 * The Cohort a new-group dialog creates. It starts `planned`; the lifecycle
 * moves it on.
 *
 * @param {object} form The dialog's fields.
 * @param {string|null} tenant The caller's tenant.
 * @return {object} The body.
 * @spec openspec/specs/school-structure/spec.md
 */
export function cohortBody(form, tenant) {
	const year = Number.parseInt(form.programmeYear, 10)
	return withOptional(
		{
			name: text(form.name),
			academicYear: text(form.academicYear),
			period: text(form.period),
			kind: COHORT_KINDS.includes(form.kind) ? form.kind : 'teaching',
		},
		{
			programmeId: form.programmeId,
			programmeYear: Number.isNaN(year) ? null : year,
			teacherIds: form.teacherIds,
			learnerIds: form.learnerIds,
			courseId: form.courseId,
			locationId: form.locationId,
			ncGroupId: form.ncGroupId,
			reportCardTemplateId: form.reportCardTemplateId,
			notes: form.notes,
			tenant_id: tenant,
		},
	)
}

/**
 * Whether a group can be made: a name, a school year and a period.
 *
 * @param {object} form The dialog's fields.
 * @return {boolean} True when it can be made.
 * @spec openspec/specs/school-structure/spec.md
 */
export function canCreateCohort(form) {
	return missingCohortFields(form).length === 0
}

/**
 * The required fields of a new group still empty, in form order.
 *
 * @param {object} form The dialog's fields.
 * @return {string[]} The keys: name, academicYear, period.
 * @spec openspec/changes/archive/2026-12-07-own-conformance-record-passes-wcag-aa/tasks.md
 */
export function missingCohortFields(form) {
	return ['name', 'academicYear', 'period'].filter((key) => text(form[key]) === '')
}

/**
 * The "Fill in: ..." line of a dialog, or '' when nothing is missing.
 *
 * @param {string[]} labels The labels of the empty required fields.
 * @param {function(string): string} phrase Turns the joined labels into the translated line.
 * @return {string} The line.
 * @spec openspec/changes/archive/2026-12-07-own-conformance-record-passes-wcag-aa/tasks.md
 */
export function missingFieldsLine(labels, phrase) {
	const named = (Array.isArray(labels) ? labels : []).filter(
		(label) => typeof label === 'string' && label !== '',
	)
	return named.length === 0 ? '' : phrase(named.join(', '))
}

/** DossierNote.category, in the order the board draws them. */
export const NOTE_CATEGORIES = [
	'observation',
	'conversation',
	'phone-call-home',
	'concern',
	'positive',
]

/** DossierNote.confidentiality, widest first. */
export const NOTE_CONFIDENTIALITY = [
	'team-visible',
	'care-team-only',
	'private-to-author',
]

/**
 * The DossierNote a dialog creates. The care team only travels with a note
 * that is for the care team.
 *
 * @param {object} form The dialog's fields.
 * @param {string} authorId The signed-in user.
 * @param {string|null} tenant The caller's tenant.
 * @return {object} The body.
 * @spec openspec/specs/pupil-dossier/spec.md
 */
export function dossierNoteBody(form, authorId, tenant) {
	return withOptional(
		{
			learnerId: text(form.learnerId),
			authorId,
			date: text(form.date),
			category: form.category,
			body: text(form.body),
			confidentiality: form.confidentiality,
		},
		{
			careTeamUserIds:
				form.confidentiality === 'care-team-only'
					? form.careTeamUserIds
					: [],
			tenant_id: tenant,
		},
	)
}

/**
 * Whether a dossier note can be saved: a pupil, a day, a kind, the note and
 * who sees it.
 *
 * @param {object} form The dialog's fields.
 * @return {boolean} True when it can be saved.
 * @spec openspec/specs/pupil-dossier/spec.md
 */
export function canSaveDossierNote(form) {
	return missingDossierNoteFields(form).length === 0
}

/**
 * The required fields of a dossier note still empty, in form order.
 *
 * @param {object} form The dialog's fields.
 * @return {string[]} The keys: learnerId, date, category, body, confidentiality.
 * @spec openspec/changes/archive/2026-12-07-own-conformance-record-passes-wcag-aa/tasks.md
 */
export function missingDossierNoteFields(form) {
	const filled = {
		learnerId: text(form.learnerId) !== '',
		date: text(form.date) !== '',
		category: NOTE_CATEGORIES.includes(form.category),
		body: text(form.body) !== '',
		confidentiality: NOTE_CONFIDENTIALITY.includes(form.confidentiality),
	}
	return Object.keys(filled).filter((key) => !filled[key])
}

/**
 * The ConfidentialNote a counsellor creates.
 *
 * @param {object} form The dialog's fields.
 * @param {string} authorId The signed-in counsellor.
 * @param {string|null} tenant The caller's tenant.
 * @return {object} The body.
 * @spec openspec/specs/confidential-counsel/spec.md
 */
export function confidentialNoteBody(form, authorId, tenant) {
	return withOptional(
		{
			title: text(form.title),
			note: text(form.note),
			authorId,
			participantIds: Array.isArray(form.participantIds)
				? form.participantIds
				: [],
			status: form.status === 'closed' ? 'closed' : 'open',
		},
		{ destroyAfter: form.destroyAfter, tenant_id: tenant },
	)
}

/**
 * Whether a confidential note can be saved: a case name and the note.
 *
 * @param {object} form The dialog's fields.
 * @return {boolean} True when it can be saved.
 * @spec openspec/specs/confidential-counsel/spec.md
 */
export function canSaveConfidentialNote(form) {
	return missingConfidentialNoteFields(form).length === 0
}

/**
 * The required fields of a confidential note still empty, in form order.
 *
 * @param {object} form The dialog's fields.
 * @return {string[]} The keys: title, note.
 * @spec openspec/changes/archive/2026-12-07-own-conformance-record-passes-wcag-aa/tasks.md
 */
export function missingConfidentialNoteFields(form) {
	return ['title', 'note'].filter((key) => text(form[key]) === '')
}

/**
 * The transitions that decide an exemption case: a case still `submitted`
 * goes into assessment first.
 *
 * @param {string} lifecycle The case's state.
 * @param {'grant'|'reject'} decision The decision.
 * @return {string[]} The transitions, in order.
 * @spec openspec/specs/exam-board/spec.md
 */
export function exemptionSteps(lifecycle, decision) {
	return lifecycle === 'submitted' ? ['startAssessment', decision] : [decision]
}

/**
 * Whether the exam board can decide: a decision and its rationale.
 *
 * @param {object} form The dialog's fields.
 * @return {boolean} True when it can be sent.
 * @spec openspec/specs/exam-board/spec.md
 */
export function canDecideExemption(form) {
	return (
		['grant', 'reject'].includes(form.decision)
		&& text(form.decisionRationale) !== ''
	)
}

/**
 * The inputs of a decision transition.
 *
 * @param {object} form The dialog's fields.
 * @return {object} The transition data.
 * @spec openspec/specs/exam-board/spec.md
 */
export function decisionData(form) {
	return withOptional(
		{ decisionRationale: text(form.decisionRationale) },
		{
			policyReference: form.policyReference,
			validFrom: form.validFrom,
			validUntil: form.validUntil,
		},
	)
}

/**
 * Whether a regulation exemption can be granted: a rationale, a policy
 * reference and an end date, as the board says.
 *
 * @param {object} form The dialog's fields.
 * @return {boolean} True when it can be granted.
 * @spec openspec/specs/compliance-exemptions/spec.md
 */
export function canGrantRegulationExemption(form) {
	return (
		text(form.decisionRationale) !== ''
		&& text(form.policyReference) !== ''
		&& text(form.validUntil) !== ''
	)
}

/**
 * Whether a regulation exemption can be rejected: a rationale.
 *
 * @param {object} form The dialog's fields.
 * @return {boolean} True when it can be rejected.
 * @spec openspec/specs/compliance-exemptions/spec.md
 */
export function canRejectRegulationExemption(form) {
	return text(form.decisionRationale) !== ''
}

/**
 * The inputs of the Enrolment `withdraw` transition a staff member runs.
 *
 * @param {string} reason The reason as typed.
 * @return {{withdrawReason: string}} The transition data.
 * @spec openspec/specs/enrolment/spec.md
 */
export function withdrawData(reason) {
	return { withdrawReason: text(reason) }
}

/**
 * The inputs of the Submission `reopen` transition.
 *
 * @param {string} due The new hand-in moment, as a datetime-local value.
 * @param {(local: string) => string} [toIso] Turns a local moment into ISO 8601.
 * @return {{resubmissionDueAt: string}} The transition data.
 * @spec openspec/specs/assignments/spec.md
 */
export function reopenData(due, toIso = (local) => new Date(local).toISOString()) {
	return { resubmissionDueAt: toIso(text(due)) }
}

/**
 * Whether a new hand-in moment lies ahead of `now`.
 *
 * @param {string} due The new hand-in moment, as a datetime-local value.
 * @param {Date} [now] The current moment.
 * @return {boolean} True when it can be set.
 * @spec openspec/specs/assignments/spec.md
 */
export function canReopen(due, now = new Date()) {
	const moment = new Date(text(due))
	return !Number.isNaN(moment.getTime()) && moment > now
}

/**
 * Who were at a conversation, from a comma separated line.
 *
 * @param {string} line The names as typed.
 * @return {string[]} One entry per name.
 * @spec openspec/specs/parent-conferences/spec.md
 */
export function attendeeList(line) {
	return text(line)
		.split(',')
		.map((name) => name.trim())
		.filter((name) => name !== '')
}

/**
 * The ConferenceReport a teacher writes for one booked conversation. It is a
 * draft until the `record` transition fixes it.
 *
 * @param {object} args The parts.
 * @param {object} args.slot The ConferenceSlot.
 * @param {string} args.slotId The slot's uuid.
 * @param {string} args.narrative The report.
 * @param {string} args.attendees Who were there, comma separated.
 * @param {string} args.recordedBy The signed-in teacher.
 * @param {string} args.recordedAt ISO 8601 moment.
 * @param {string|null} args.tenant The caller's tenant.
 * @return {object} The body.
 * @spec openspec/specs/parent-conferences/spec.md
 */
export function conferenceReportBody({
	slot,
	slotId,
	narrative,
	attendees,
	recordedBy,
	recordedAt,
	tenant,
}) {
	return withOptional(
		{
			conferenceSlotId: slotId,
			learnerId: text(slot?.learnerId),
			teacherId: text(slot?.teacherId),
			recordedBy,
			recordedAt,
		},
		{
			learnerRef: slot?.learnerRef,
			narrative,
			attendeeIds: attendeeList(attendees),
			tenant_id: tenant,
		},
	)
}

/**
 * @param {string} time A time as HH:MM.
 * @return {number} Minutes after midnight.
 */
function minutesOf(time) {
	const [hours, minutes] = String(time)
		.split(':')
		.map((part) => Number.parseInt(part, 10))
	return hours * 60 + minutes
}

/**
 * @param {number} minutes Minutes after midnight.
 * @return {string} The time as HH:MM.
 */
function timeOf(minutes) {
	const hours = Math.floor(minutes / 60)
	return `${String(hours).padStart(2, '0')}:${String(minutes % 60).padStart(2, '0')}`
}

/** The length of one availability toggle, in minutes. */
export const HALF_HOUR = 30

/**
 * The half hours of one evening a teacher can mark free: from its start up
 * to, not including, its end.
 *
 * @param {{from: string, until: string}} evening The evening (HH:MM).
 * @return {string[]} The start of each half hour (HH:MM).
 * @spec openspec/specs/parent-conferences/spec.md
 */
export function eveningHalfHours(evening) {
	const out = []
	for (
		let at = minutesOf(evening.from);
		at < minutesOf(evening.until);
		at += HALF_HOUR
	) {
		out.push(timeOf(at))
	}
	return out
}

/**
 * What the free half hours of one evening amount to: from the first to the
 * end of the last, and about how many conversations fit.
 *
 * @param {string[]} picked The free half hours (HH:MM).
 * @param {number} slotMinutes The length of one conversation.
 * @param {number} bufferMinutes The pause between two conversations.
 * @return {{from: string, until: string, count: number}|null} The summary, or null when none is free.
 * @spec openspec/specs/parent-conferences/spec.md
 */
export function eveningSummary(picked, slotMinutes, bufferMinutes) {
	if (picked.length === 0) {
		return null
	}
	const sorted = [...picked].map(minutesOf).sort((a, b) => a - b)
	const step = Math.max(1, (slotMinutes || 0) + (bufferMinutes || 0))
	return {
		from: timeOf(sorted[0]),
		until: timeOf(sorted[sorted.length - 1] + HALF_HOUR),
		count: Math.floor((sorted.length * HALF_HOUR) / step),
	}
}

/**
 * The free half hours of one date as runs of neighbouring half hours, in
 * minutes since midnight.
 *
 * @param {string} date The date (YYYY-MM-DD).
 * @param {string[]} halfHours Its free half hours (HH:MM).
 * @return {{date: string, start: number, end: number}[]} The runs, earliest first.
 */
function dateBlocks(date, halfHours) {
	const starts = [...halfHours].map(minutesOf).sort((a, b) => a - b)
	const blocks = []
	for (const start of starts) {
		const open = blocks[blocks.length - 1]
		if (open && open.end === start) {
			open.end = start + HALF_HOUR
		} else {
			blocks.push({ date, start, end: start + HALF_HOUR })
		}
	}
	return blocks
}

/**
 * TeacherAvailability.blocks from the free half hours: neighbouring half
 * hours of one evening merge into one block.
 *
 * @param {Record<string, string[]>} pickedByDate Free half hours per date (YYYY-MM-DD).
 * @param {(local: string) => string} [toIso] Turns a local moment into ISO 8601.
 * @return {{startsAt: string, endsAt: string}[]} The blocks, by date and time.
 * @spec openspec/specs/parent-conferences/spec.md
 */
export function availabilityBlocks(
	pickedByDate,
	toIso = (local) => new Date(local).toISOString(),
) {
	const blocks = Object.keys(pickedByDate)
		.sort()
		.flatMap((date) => dateBlocks(date, pickedByDate[date]))
	return blocks.map((block) => ({
		startsAt: toIso(`${block.date}T${timeOf(block.start)}:00`),
		endsAt: toIso(`${block.date}T${timeOf(block.end)}:00`),
	}))
}

/**
 * The free half hours a saved availability marks, per date, in local time.
 *
 * @param {{startsAt: string, endsAt: string}[]} blocks TeacherAvailability.blocks.
 * @return {Record<string, string[]>} Free half hours per date (YYYY-MM-DD).
 * @spec openspec/specs/parent-conferences/spec.md
 */
export function pickedFromBlocks(blocks) {
	const out = {}
	for (const block of Array.isArray(blocks) ? blocks : []) {
		for (const at of halfHourMoments(block)) {
			const date = localDay(at)
			out[date] = [
				...(out[date] ?? []),
				timeOf(at.getHours() * 60 + at.getMinutes()),
			]
		}
	}
	return out
}

/**
 * The start of every half hour a saved block covers; none when the block
 * cannot be read.
 *
 * @param {{startsAt: string, endsAt: string}} block One saved block.
 * @return {Date[]} The moments, in local time.
 */
function halfHourMoments(block) {
	const start = new Date(block.startsAt)
	const end = new Date(block.endsAt)
	if (Number.isNaN(start.getTime()) || Number.isNaN(end.getTime())) {
		return []
	}
	const moments = []
	for (let at = start; at < end; at = new Date(at.getTime() + HALF_HOUR * 60000)) {
		moments.push(at)
	}
	return moments
}

/**
 * @param {Date} at A moment.
 * @return {string} Its local date (YYYY-MM-DD).
 * @spec openspec/specs/parent-conferences/spec.md
 */
export function localDay(at) {
	return `${at.getFullYear()}-${String(at.getMonth() + 1).padStart(2, '0')}-${String(at.getDate()).padStart(2, '0')}`
}

/**
 * A day as a reader writes it ("14 oktober 2025"), or '' for no date.
 *
 * @param {string} iso An ISO 8601 date or moment.
 * @param {string} locale The reader's language (BCP 47).
 * @param {object} [extra] More Intl.DateTimeFormat options (a weekday, a time).
 * @return {string} The day.
 * @spec openspec/specs/nextcloud-app/spec.md#requirement-every-custom-page-renders-a-registered-component
 */
export function dayLabel(iso, locale, extra = {}) {
	const moment = new Date(text(iso))
	if (text(iso) === '' || Number.isNaN(moment.getTime())) {
		return ''
	}
	return new Intl.DateTimeFormat(locale || 'nl', {
		day: 'numeric',
		month: 'long',
		year: 'numeric',
		...extra,
	}).format(moment)
}

/** GradeEntry.sourceKind, as the grade dialog offers them. */
export const GRADE_SOURCES = [
	'manual',
	'assessment-result',
	'assignment-submission',
	'method-test',
	'participation',
	'exemption',
	'portfolio',
]

/**
 * The plan component a grade is for.
 *
 * @param {object} plan The CurriculumPlan.
 * @param {string} componentId The component's id.
 * @return {object} The component, or {}.
 * @spec openspec/specs/grading/spec.md
 */
export function planComponent(plan, componentId) {
	return (
		(Array.isArray(plan?.components) ? plan.components : []).find(
			(entry) => entry.componentId === componentId,
		) ?? {}
	)
}

/**
 * A picked day (YYYY-MM-DD) as the start of that day in UTC, for a
 * date-time property; '' stays ''.
 *
 * @param {string} day The picked day.
 * @return {string} ISO 8601 moment, or ''.
 * @spec openspec/specs/grading/spec.md
 */
export function dayStart(day) {
	const picked = text(day)
	return /^\d{4}-\d{2}-\d{2}$/.test(picked) ? `${picked}T00:00:00Z` : picked
}

/**
 * The GradeEntry a teacher saves as a concept. An empty weight, scale or
 * period falls back to the plan component's; an empty grader is the teacher.
 *
 * @param {object} form The dialog's fields.
 * @param {object} plan The chosen CurriculumPlan.
 * @param {string} teacherId The signed-in teacher.
 * @param {string|null} tenant The caller's tenant.
 * @return {object} The body.
 * @spec openspec/specs/grading/spec.md
 */
export function gradeEntryCreateBody(form, plan, teacherId, tenant) {
	const component = planComponent(plan, form.componentId)
	const body = gradeEntryRequired(form, { plan, component })
	body.grader = text(form.grader) || teacherId
	return withOptional(body, {
		...gradeEntryOptional(form, component),
		tenant_id: tenant,
	})
}

/**
 * The fields every GradeEntry carries, the grader aside.
 *
 * @param {object} form The dialog's fields.
 * @param {{plan: object, component: object}} grading The chosen plan and its component.
 * @return {object} The fields.
 */
function gradeEntryRequired(form, grading) {
	return {
		learnerId: text(form.learnerId),
		curriculumPlanId: text(form.curriculumPlanId),
		componentId: text(form.componentId),
		gradeScaleId: gradeScaleOf(form, grading),
		sourceKind: GRADE_SOURCES.includes(form.sourceKind)
			? form.sourceKind
			: 'manual',
		value: parseMark(form.value),
	}
}

/**
 * The scale of a grade: the form's, else the component's, else the plan's.
 *
 * @param {object} form The dialog's fields.
 * @param {{plan: object, component: object}} grading The chosen plan and its component.
 * @return {string} The scale id, or ''.
 */
function gradeScaleOf(form, grading) {
	return (
		text(form.gradeScaleId)
		|| grading.component.gradeScaleId
		|| grading.plan?.gradeScaleId
		|| ''
	)
}

/**
 * The optional fields of a GradeEntry, before the empty ones are left out.
 *
 * @param {object} form The dialog's fields.
 * @param {object} component The plan component the grade is for.
 * @return {object} The fields.
 */
function gradeEntryOptional(form, component) {
	return {
		weight: parseMark(form.weight) ?? component.weight ?? null,
		period: text(form.period) || componentPeriod(component),
		courseId: form.courseId,
		courseName: form.courseName,
		cohortId: form.cohortId,
		gradedAt: dayStart(form.gradedAt),
		visibleFrom: dayStart(form.visibleFrom),
		methodName: form.methodName,
		methodBlock: form.methodBlock,
		comment: form.comment,
	}
}

/**
 * @param {object} component A plan component.
 * @return {string} Its period as text, or '' when it has none.
 */
function componentPeriod(component) {
	return component.period === undefined ? '' : String(component.period)
}

/**
 * Whether a grade can be saved: a pupil, a plan component, a scale and a
 * number.
 *
 * @param {object} form The dialog's fields.
 * @param {object} plan The chosen CurriculumPlan.
 * @return {boolean} True when it can be saved.
 * @spec openspec/specs/grading/spec.md
 */
export function canSaveGrade(form, plan) {
	const body = gradeEntryCreateBody(form, plan, 'x', null)
	return (
		body.learnerId !== ''
		&& body.curriculumPlanId !== ''
		&& body.componentId !== ''
		&& body.gradeScaleId !== ''
		&& body.value !== null
	)
}

/** Who a group enrolment reaches, as the dialog's cards order them. */
export const ENROL_AUDIENCES = ['section', 'team', 'hr-function']

/**
 * The query of the group enrol preview: the audience lists only until an
 * audience is chosen, then that audience. The server refuses a kind without a
 * value ("Unknown audience"), so a kind alone must not be sent: the dialog then
 * showed "No preview" and an empty list to choose from.
 *
 * @param {string} audienceKind The chosen card.
 * @param {string|null} audience The chosen audience, or null.
 * @return {object} The query parameters.
 * @spec openspec/specs/compliance-rule-coverage/spec.md#requirement-the-assignment-is-previewed-per-audience
 */
export function groupEnrolPreviewParams(audienceKind, audience) {
	const value = text(audience)
	if (value === '') {
		return {}
	}

	return {
		audienceKind: ENROL_AUDIENCES.includes(audienceKind)
			? audienceKind
			: 'section',
		audience: value,
	}
}

/**
 * Whether the group enrol dialog may send: an audience is chosen, its preview
 * counts somebody to enrol, and the regulation has a mandatory course. Without
 * a course the server enrols nobody (`courses: 0`) and the dialog closed as if
 * it had worked (live 25 Nov 2026, NIS2 in the corporate set).
 *
 * @param {object} preview The server's preview.
 * @param {string|null} audience The chosen audience.
 * @return {boolean}
 * @spec openspec/specs/compliance-rule-coverage/spec.md#requirement-the-assignment-is-previewed-per-audience
 */
export function groupEnrolCanSend(preview, audience) {
	return (
		text(audience) !== ''
		&& typeof preview?.toEnrol === 'number'
		&& preview.toEnrol > 0
		&& text(preview.courseName) !== ''
	)
}

/**
 * The body that enrols one audience in a regulation's mandatory course.
 *
 * @param {object} form The dialog's fields.
 * @return {object} The body.
 * @spec openspec/specs/compliance-audit/spec.md
 */
export function groupEnrolBody(form) {
	return withOptional(
		{
			audienceKind: ENROL_AUDIENCES.includes(form.audienceKind)
				? form.audienceKind
				: 'section',
			audience: text(form.audience),
		},
		{ dueDate: form.dueDate, message: form.message },
	)
}
