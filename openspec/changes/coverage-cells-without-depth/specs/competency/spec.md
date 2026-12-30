## MODIFIED Requirements

### Requirement: A coverage matrix shows goals by year with planned and assessed marked

The frontend MUST offer one custom page, `CurriculumCoverageMatrix` at `/curriculum/coverage`, rendering the registered
component `CurriculumCoverageMatrixView`, reachable from a "Curriculum coverage" entry in the Learning menu next to
"Curriculum" and visible to the staff roles that may read `CurriculumCoverage` (instructor, coordinator, team lead,
administration manager, admin). It MUST NOT also be a card on the Reports page. The page MUST render a read-only
`CnDataMatrix` built from the selected framework's `CurriculumCoverage` rows and `Competency` rows: the active goals as
rows in tree order with each domain as a heading row, the framework's year labels as columns in natural order (a
single "All years" column when there are none), and in each leaf goal's cell, only for the years the goal applies to,
one of "Planned and assessed", "Planned", "Assessed" or "Not covered", without a depth. Status MUST
be carried by words, not colour alone. A framework and a subject filter (all subjects, each subject, no subject) MUST
narrow the matrix, and `?framework=<id>` MUST preselect a framework. The page MUST say that it shows the plan, not
what learners have mastered.

#### Scenario: A coordinator sees which goals of groep 5 are taught and tested

- **GIVEN** a framework whose domain "Getallen" holds K1 (planned and assessed, deepest depth "master") and K2
  (planned only), both for groep 5, and a root goal K3 that applies to every year and nothing covers
- **WHEN** a coordinator opens Curriculum coverage and picks that framework
- **THEN** the matrix lists Getallen as a heading, then K1 and K2 under it, then K3
- **AND** the groep 5 column reads "Gepland en getoetst" for K1, "Gepland" for K2 and "Niet gedekt" for K3, without a depth in the cell
- **AND** K1 and K2 show nothing in any other year column

#### Scenario: Picking a subject narrows the matrix

<!-- @e2e exclude covered by tests/unit-js/curriculumCoverage.test.mjs 'a subject selection narrows the rows; a framework without years gets one column' (node unit test, npm run test:js-unit) -->

- **GIVEN** the framework above, with K1 and K2 linked to the subject rekenen
- **WHEN** the coordinator picks rekenen in the subject filter
- **THEN** the matrix shows Getallen, K1 and K2 only, with the groep 5 column

#### Scenario: The report is a menu entry, not a card

- **GIVEN** the merged manifest
- **WHEN** the Learning menu and the Reports page are read
- **THEN** a "Curriculum coverage" entry routes to `CurriculumCoverageMatrix`, and no Reports card does
