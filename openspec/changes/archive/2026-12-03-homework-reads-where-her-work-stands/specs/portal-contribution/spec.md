## ADDED Requirements

### Requirement: The pupil overview lists her homework with where her work stands

The pupil's overview MUST show "Huiswerk en toetsen" as rows over her homework, at most four, by due date. Each row MUST carry the day it is due and its subject above its title, and a pill with the stage of her own submission: "Open" without one or with a draft, "Ingeleverd", "Te laat ingeleverd" or "Nagekeken". Handed-in work MUST stay in the list. "Alles van deze week" MUST follow the rows and open the homework page. The first work still to hand in MUST show as the card under the greeting.

#### Scenario: Fenna's week on Mijn Zuiddrecht
- **GIVEN** the vo example set, and Fenna de Jong signed in to Mijn Zuiddrecht
- **AND** she has handed in Paragraaf 3.2 on time and Hoofdstuk 2 of economie late, and not yet her leesverslag
- **WHEN** she opens her overview
- **THEN** "Huiswerk en toetsen" lists Hoofdstuk 2 as "Te laat ingeleverd", the leesverslag as "Open" and Paragraaf 3.2 as "Ingeleverd"
- **AND** each row names its subject above its title, such as "Economie"
- **AND** the card under the greeting offers the leesverslag
- @e2e tests/e2e/portal-design/vaartveld.spec.ts "MyOverview"

### Requirement: A homework assignment names its subject

An assignment MUST carry `courseName`, the name of its course, written by the server on every save; a value sent for it MUST be replaced, and an assignment without a readable course MUST carry none.

#### Scenario: The leesverslag for Nederlands
- **GIVEN** an assignment whose course is Nederlands
- **WHEN** it is saved
- **THEN** its `courseName` reads "Nederlands"
- @e2e exclude server copy, covered by PHPUnit HomeworkCourseNameCopyTest; the rendered line by tests/e2e/portal-design/vaartveld.spec.ts
