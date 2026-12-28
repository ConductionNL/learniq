// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// course-management: a new Course starts in draft and only a published one is
// readable to every signed-in user, publishing passes CoursePublishGuard, and a
// Course carries a Dutch name next to its name. The register declares all of
// it, so the test reads the register and the guard's file.
//
// @spec openspec/specs/course-management/spec.md#scenario-a-new-course-stays-out-of-sight-until-it-is-published
// @spec openspec/specs/course-management/spec.md#scenario-publishing-makes-the-course-available
// @spec openspec/specs/course-management/spec.md#scenario-a-teacher-gives-a-course-its-dutch-name
//
// Run via `node --test tests/unit-js/` (package.json `test:js-unit`).

import assert from 'node:assert/strict'
import { existsSync, readFileSync } from 'node:fs'
import { test } from 'node:test'

const register = JSON.parse(
	readFileSync(new URL('../../lib/Settings/learniq_register.json', import.meta.url), 'utf8'),
)
const course = register.components.schemas.Course
const lifecycle = course['x-openregister-lifecycle']

test('a new course starts in draft', () => {
	assert.equal(lifecycle.property, 'lifecycle')
	assert.equal(lifecycle.initial, 'draft')
	assert.ok(course.properties.lifecycle.enum.includes('draft'))
})

test('a signed-in user reads a course only once it is published', () => {
	const open = course.authorization.read.filter(
		(rule) => typeof rule === 'object' && rule.group === 'authenticated',
	)
	assert.equal(open.length, 1, 'one rule opens reading to everyone signed in')
	assert.deepEqual(open[0].match, { lifecycle: { $eq: 'published' } })
	for (const rule of course.authorization.read) {
		if (typeof rule === 'string') {
			assert.notEqual(rule, 'authenticated', 'no unconditional read for everyone')
		}
	}
})

test('publishing moves draft to published through CoursePublishGuard', () => {
	const publish = lifecycle.transitions.publish
	assert.equal(publish.from, 'draft')
	assert.equal(publish.to, 'published')
	assert.equal(publish.requires, 'OCA\\Learniq\\Lifecycle\\CoursePublishGuard')
	assert.ok(
		existsSync(new URL('../../lib/Lifecycle/CoursePublishGuard.php', import.meta.url)),
		'the guard class exists',
	)
	assert.deepEqual(course.authorization.publish, ['admin', 'team-leads'])
})

test('a course keeps a Dutch name next to its name', () => {
	assert.equal(course.properties.name.type, 'string')
	assert.equal(course.properties.name_nl.type, 'string')
	assert.equal(course.properties.name_nl.nullable, true)
	assert.equal(course.properties.language.pattern, '^[a-z]{2}$')
})
