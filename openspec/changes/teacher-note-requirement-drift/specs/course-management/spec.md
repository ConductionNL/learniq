# Course management

## MODIFIED Requirements

### Requirement: A teacher note is shown to staff in the composer and never rendered by the lesson player

<!-- @e2e exclude Covered by tests/unit-js/teacherNotes.test.mjs ("notes leave the lesson blocks with their anchor and position", "merge puts each note back after its block, in position order", "the serialiser never sends a note inside a lesson, whatever it is given") and tests/unit-js/lessonOnboarding.test.mjs ("the player's block list leaves teacher notes out and keeps the order"). -->

A teacher note is not a lesson block. It is kept as a `LessonTeacherNote` object (staff-only, see "Teacher notes live in a store only staff can read"), tied to its lesson by `lessonId` and to the block it follows by `afterBlockId`. `Lesson.blocks[].type` MUST NOT accept `teacherNote`. `LessonComposer` MUST load the lesson's notes and show each one inline after the block it follows, with a label saying learners do not see it in the lesson player, MUST let a teacher add one, and MUST save the notes to `LessonTeacherNote` separately from the lesson's blocks. `LessonPlayer` MUST NOT render a note.

#### Scenario: Notes stay out of the player

<!-- @e2e exclude The player's block list is a pure function; proven by tests/unit-js/lessonOnboarding.test.mjs ("the player's block list leaves teacher notes out and keeps the order"). -->

- **GIVEN** a lesson with a `richText` block and a teacher note that follows it
- **WHEN** a learner opens it in the lesson player
- **THEN** only the `richText` block renders

#### Scenario: A note is shown after the block it follows

<!-- @e2e exclude Placement is a pure merge of blocks and notes; proven by tests/unit-js/teacherNotes.test.mjs ("merge puts each note back after its block, in position order"). -->

- **GIVEN** a lesson with two blocks and a note whose `afterBlockId` is the first block
- **WHEN** a teacher opens the lesson in `LessonComposer`
- **THEN** the note is shown between the two blocks

#### Scenario: A note is never saved inside the lesson

<!-- @e2e exclude The save payload is built by a pure function; proven by tests/unit-js/teacherNotes.test.mjs ("the serialiser never sends a note inside a lesson, whatever it is given") and tests/unit-js/lessonOnboarding.test.mjs ("a teacher note is not a lesson block any more (teacher-notes-protection)"). -->

- **GIVEN** a teacher who added a note in `LessonComposer`
- **WHEN** the teacher saves the lesson
- **THEN** the lesson's blocks hold no note and the note is stored as a `LessonTeacherNote`

