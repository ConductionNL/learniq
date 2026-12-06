## ADDED Requirements

### Requirement: The trainer reads whose week it is

A week of BPV hours waiting for the workplace trainer MUST show the student's name and the week's working days in words, next to the hours. The server MUST write both from the week, and from its placement when the week names no student, and replace any value a client sends.

#### Scenario: Petra's weeks to approve
- **GIVEN** Milan sent his hours for ISO week 2026-W40
- **WHEN** Petra opens her overview
- **THEN** the waiting week reads "Milan de Groot" and "28 september tot en met 2 oktober"
- Covered by PHPUnit `ReadableCopyStampTest::testAWeekOfHoursNamesItsStudentAndDays` and live by `tests/e2e/portal-design/esdoornveen.spec.ts` ("Petra's overview names the student and the days of the waiting week")
