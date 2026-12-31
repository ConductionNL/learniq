---
kind: spec
---

# Proposal: teacher-note-requirement-drift

## Summary
The course-management requirement on teacher notes still says `Lesson.blocks[].type` MUST accept `teacherNote`. Since teacher-notes-protection the register refuses it, and `tests/unit-js/lessonOnboarding.test.mjs` asserts that. The requirement now says where teacher notes live and names the test behind each scenario. No code changes.

## Affected Projects
- [x] Project: `learniq`: `openspec/specs/course-management/spec.md`.
