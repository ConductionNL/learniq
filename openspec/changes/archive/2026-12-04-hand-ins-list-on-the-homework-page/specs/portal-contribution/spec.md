## ADDED Requirements

### Requirement: A hand-in names its assignment and subject

A submission MUST carry `assignmentTitle`, the title of its assignment, and `courseName`, the name of that assignment's course, written by the server on every save; a value sent for either MUST be replaced, and a submission whose assignment or course cannot be read MUST carry none for it.

#### Scenario: Fenna's draft of the leesverslag
- **GIVEN** an assignment "Leesverslag inleveren" whose course is Nederlands
- **WHEN** a submission for it is saved
- **THEN** its `assignmentTitle` reads "Leesverslag inleveren" and its `courseName` reads "Nederlands"
- @e2e exclude server copy, covered by PHPUnit HandInsOnTheHomeworkPageTest

### Requirement: The homework page lists her own hand-ins

The pupil's homework page MUST end with "Je inleveringen", the rows of her own submissions with the intro "Dit schooljaar, nieuwste bovenaan", sorted by `submittedAt` newest first. Each row MUST carry the subject above the assignment's title and a pill with the submission's stage: "Concept", "Ingeleverd", "Te laat ingeleverd" or "Nagekeken". A draft MUST offer the `handIn` row action.

#### Scenario: Fenna opens Huiswerk en toetsen
- **GIVEN** the vo example set, and Fenna de Jong signed in to Mijn Zuiddrecht
- **WHEN** she opens her homework page
- **THEN** "Je inleveringen" lists the leesverslag as "Concept" with "Inleveren", Paragraaf 3.2 as "Ingeleverd" and Hoofdstuk 2 as "Te laat ingeleverd"
- **AND** each row names its subject above its title, such as "Nederlands"
- @e2e exclude the manifest is data served to portaliq; covered by PHPUnit HandInsOnTheHomeworkPageTest and the student manifest golden; not yet checked on a live instance
