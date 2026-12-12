## MODIFIED Requirements

### Requirement: The pupil overview follows the designed board

The pupil's overview MUST open, in this order, with: a `greeting` block (today's date and "Goedemorgen, {first name}"); today's timetable from `studentSessions`; her homework and tests as a `tasks` block over `studentHomework` with `display: highlight`, labelled "Huiswerk en toetsen"; her three newest grades, labelled "Laatste cijfers"; and her absence this school year as a `kpi` block over `studentAttendanceSummary`: days absent, times late and days without a report. Design of record: board vaartveld/MyOverview.

#### Scenario: Noor opens her overview
- **GIVEN** Noor Bakker of H4b signs in with her school account
- **WHEN** she opens `/mijn`
- **THEN** she reads "Goedemorgen, Noor", then "Huiswerk en toetsen" with her leesverslag, then "Laatste cijfers", then her absence this school year: 1 day absent, 2 times late
- @e2e tests/e2e/portal-design/vaartveld.spec.ts

## ADDED Requirements

### Requirement: The pupil overview holds only what the board shows

The mentor talk to book MUST be a `tasks` block without a label, so it reads under "Huiswerk en toetsen" and shows nothing when there is no talk. "Laatste cijfers" MUST use `display: rows`: the subject as title, the test as sub line, the grade as value, then a link "Alle cijfers". Nothing MUST follow the absence: handing in, reporting an absence and the messages stay in the menu.

#### Scenario: No talk to book, no buttons, no messages
- **GIVEN** Fenna de Jong has no mentor talk to book
- **WHEN** she opens `/mijn`
- **THEN** she sees no "Kies een tijd" heading and no empty text for it
- **AND** "Laatste cijfers" lists each grade as the subject with the grade beside it, then "Alle cijfers"
- **AND** after "Afwezigheid dit schooljaar" there is no "Werk inleveren", "Afwezig melden" or "Berichten" block
- @e2e tests/e2e/portal-design/vaartveld.spec.ts
