# timetable-student-choice Specification

## Purpose
A learner's chosen electives place their lessons in her own timetable, although they belong to another group, and the picker warns when two chosen electives meet at the same time; with planninq as the timetable source the lessons are read from planninq by course (contract v2). Archived from change timetabling-student-choice-placement on 29 Nov 2026.

## Requirements

### Requirement: Elective sessions in the personal timetable

The personal timetable MUST include the sessions of every course in which the caller holds an active enrolment, in addition to the sessions of the caller's cohorts, without duplicates. The sessions MUST respect the school's timetable visibility policy.

#### Scenario: A chosen elective appears

<!-- @e2e exclude backend merge of an enrolment's course sessions, covered by PersonalTimetableElectiveEnrolmentTest::testAChosenElectiveAppearsInTheTimetable (phpunit); the timetable grid itself is covered by personal-timetable -->

- **GIVEN** a learner whose approved subject choice created an enrolment in Drama, whose sessions belong to another cohort
- **WHEN** the learner opens My timetable
- **THEN** the Drama sessions are listed in their time slots

#### Scenario: A withdrawn enrolment disappears

<!-- @e2e exclude backend enrolment filter, covered by PersonalTimetableElectiveEnrolmentTest::testAnEndedEnrolmentBringsNoLessons (phpunit) -->

- **GIVEN** a learner who withdrew from Drama
- **WHEN** the learner opens My timetable
- **THEN** no Drama session is listed

#### Scenario: No duplicates

<!-- @e2e exclude backend merge by session id, covered by PersonalTimetableElectiveEnrolmentTest::testALessonReachedTwiceIsListedOnce (phpunit) -->

- **GIVEN** a course the learner attends through their cohort and also through an enrolment
- **WHEN** the learner opens My timetable
- **THEN** each session appears once

### Requirement: Clash warning when choosing

The subject choice picker MUST show the time slots of each elective and MUST warn the learner when the chosen electives overlap with each other or with the learner's core lessons.

#### Scenario: Two electives overlap

<!-- @e2e exclude pure slot comparison logic; the warning pair and slot are covered by tests/unit-js/electiveSlots.test.mjs ('Scheikunde and Aardrijkskunde in the same Tuesday hour clash, named as the picker words it'). -->

- **GIVEN** a learner choosing Scheikunde and Aardrijkskunde that meet on Tuesday in the third hour
- **WHEN** the learner selects both
- **THEN** the picker warns "Scheikunde en Aardrijkskunde zijn op hetzelfde moment: dinsdag 3e uur."
