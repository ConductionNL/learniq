## MODIFIED Requirements

### Requirement: Frontend is declarative with two named custom views

The frontend MUST be declarative: `src/manifest.json` index/detail pages for `PortfolioTemplate`,
`Portfolio`, `PortfolioEntry`, `ExternalAssessor`, and `PortfolioShare`. One custom Vue component is
permitted: `PortfolioBuilder.vue` (the learner assembles a portfolio by referencing existing evidence
rather than typing raw UUIDs). The review surface for the teacher, praktijkopleider and external assessor
is a detail page over `GET /api/portfolios/{id}/review`, which answers the portfolio, `canGrade` and its
entries with each reference resolved to a label, read with the caller's own rights. The teacher's
`gradeValue` entry and `grade` transition live on the portfolio's detail page. No PHP CRUD controllers.

#### Scenario: A teacher reviews and grades a submitted course-bound portfolio

- **GIVEN** a `course-bound` `Portfolio` in `submitted` state
- **WHEN** the grading teacher opens the portfolio's review page, reviews the entries, enters a `gradeValue`
  on the portfolio page, and transitions the portfolio to `graded`
- **THEN** the portfolio moves to `graded` and the emitted `GradeEntry` is visible in the existing
  `GradebookView` as a `concept` entry

#### Scenario: The review shows each entry's evidence
@e2e exclude covered by PortfolioReviewServiceTest::testEntriesAreResolvedAndASubmittedCourseBoundPortfolioCanBeGraded and PortfolioReviewServiceTest::testAMissingReferenceShowsNothingAndAnUnlabelledOneItsId (phpunit)


- **GIVEN** a portfolio with a reflection, a file and a submission entry
- **WHEN** a reader who may read the portfolio opens its review page
- **THEN** each entry shows its kind and title, with the reflection text, the file reference or the
  submission's title under it

#### Scenario: A reader who may not read the portfolio gets nothing
@e2e exclude covered by PortfolioReviewControllerTest::testAReadablePortfolioIsAnsweredAndAnUnreadableOneIsNotFound (phpunit); the rights themselves are OpenRegister's (_rbac)


- **GIVEN** a portfolio the caller may not read
- **WHEN** they request `GET /api/portfolios/{id}/review`
- **THEN** the answer is 404 and no entry is shown
