// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// course-management: the register shapes the LTI placement, the teacher
// onboarding inbox and the package import report rely on. A placement names
// its openconnector registration and its grade-passback mapping as stored
// fields, a lesson can take the lti content type, a dropped Word or slides
// file starts as detected, and an import report keeps its entries and counts.
//
// @spec openspec/specs/course-management/spec.md#scenario-an-ltitoolplacement-names-its-openconnector-registration
// @spec openspec/specs/course-management/spec.md#scenario-a-placement-configured-for-grade-passback-names-its-curriculum-mapping
// @spec openspec/specs/course-management/spec.md#scenario-a-teacher-drops-a-word-file-in-the-folder
// @spec openspec/specs/course-management/spec.md#scenario-an-instructional-designer-uploads-a-package-and-sees-the-report
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { test } from 'node:test'

const SCHEMAS = JSON.parse(
	readFileSync(new URL('../../lib/Settings/learniq_register.json', import.meta.url), 'utf8'),
).components.schemas

test('a placement stores the lesson it sits in and its openconnector registration', () => {
	const placement = SCHEMAS.LtiToolPlacement
	assert.ok(placement.properties.lessonId, 'lessonId is a stored field')
	assert.ok(placement.required.includes('openconnectorDeploymentId'), 'the registration is required')
	assert.ok(SCHEMAS.Lesson.properties.contentType.enum.includes('lti'), 'a lesson can be an lti lesson')
	assert.ok(SCHEMAS.Material.properties.kind.enum.includes('lti'))
})

test('grade passback fields are stored on the placement and optional', () => {
	const placement = SCHEMAS.LtiToolPlacement
	for (const field of ['curriculumPlanId', 'gradeEntryComponentId', 'gradeScaleId']) {
		assert.ok(placement.properties[field], `${field} is stored on the placement`)
		assert.ok(!placement.required.includes(field), `${field} is optional`)
	}
})

test('a dropped file is stored for one teacher and starts as detected', () => {
	const file = SCHEMAS.LessonOnboardingFile
	assert.ok(file.required.includes('teacherId'))
	assert.deepEqual(file.properties.format.enum, ['docx', 'pptx'], 'other file types are not onboarded')
	assert.equal(file.properties.format.enum.includes('png'), false)
	assert.equal(file['x-openregister-lifecycle'].initial, 'detected')
	assert.deepEqual(Object.keys(file['x-openregister-lifecycle'].transitions).sort(), ['dismiss', 'import', 'restore'])
})

test('an import report keeps its entries, its counts and starts running', () => {
	const report = SCHEMAS.CoursePackageImportReport
	for (const field of ['entries', 'resourcesImported', 'resourcesDegraded', 'resourcesDropped', 'resourcesTotal']) {
		assert.ok(report.properties[field], `${field} is stored on the report`)
	}
	assert.equal(report['x-openregister-lifecycle'].initial, 'running')
	assert.deepEqual(Object.keys(report['x-openregister-lifecycle'].transitions).sort(), [
		'resolveFailed',
		'resolvePartial',
		'resolveSucceeded',
	])
})
