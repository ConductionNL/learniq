# accessibility-evidence Specification

## Purpose
Record per WCAG criterion what was tested, how and with what result. Anyone can download that evidence from the public statement.

## Requirements

### Requirement: Per criterion conformance record

The system MUST let an accessibility owner record for each WCAG 2.1 A and AA success criterion a result, the test method, an evidence reference and the test date. A `fail` MUST link to an `AccessibilityLimitation` for the same criterion, and a statement MUST NOT be published while a `fail` has no limitation. A solved limitation MUST stay on the statement as solved, with its date, and its criterion MUST read pass with the retest.

#### Scenario: An owner records results

@e2e tests/e2e/accessibility-evidence-record-result.spec.ts
<!-- @e2e exclude covered by conformance.test.mjs 'the saved payload holds the schema fields only, and a limitation only for a failure' (1.4.3 pass with axe and manual and a report link) and 'the latest record of a criterion wins' (node test) -->

- **GIVEN** an accessibility owner on the conformance page
- **WHEN** the owner sets 1.4.3 to pass with the method axe and manual and a link to the report
- **THEN** the row shows pass with the date and the link

#### Scenario: A failure needs a limitation

<!-- @e2e exclude covered by AccessibilityStatementFailureGuardTest::testAFailureWithoutALimitationIsRefusedWithTheCriterion (phpunit) -->

- **GIVEN** a criterion set to fail with no linked limitation
- **WHEN** the owner publishes the statement
- **THEN** the publish is denied with the reason

#### Scenario: Untested criteria are visible

<!-- @e2e exclude covered by ConformanceEvidenceTest::testTheTableShowsResultsAndCountsTheUntested, ConformanceEvidenceTest::testTwelveUntestedCriteriaAreCounted (phpunit) -->

- **GIVEN** a statement with 12 criteria not tested
- **WHEN** the conformance table is read
- **THEN** those criteria show not tested and the summary counts them

#### Scenario: A solved limitation stays visible

<!-- @e2e exclude Result and limitation rows are registered data; the reorder buttons it names are asserted under course-management. -->

- **GIVEN** the limitation on 2.1.1 Toetsenbord, dragging lessons in the course builder, solved on 3 November 2026 with the buttons "Omhoog" and "Omlaag"
- **WHEN** the conformance table and the statement are read
- **THEN** 2.1.1 shows pass with the method manual and the retest of November 2026
- **AND** the statement lists the limitation as "Opgelost" with that date

### Requirement: Evidence on request

The public accessibility statement page MUST offer a download of the conformance table and statement fields as JSON and CSV without signing in. The export MUST contain no personal data.

#### Scenario: A procurement officer asks for evidence

@e2e tests/e2e/accessibility-statement-evidence.spec.ts
<!-- @e2e exclude a public file download; covered by AccessibilityEvidenceControllerTest::testAVisitorDownloadsTheCsv (phpunit) -->

- **GIVEN** an anonymous visitor on the public statement page
- **WHEN** the visitor chooses Download evidence as CSV
- **THEN** a CSV with one row per criterion, its result, method, evidence reference and date is downloaded

### Requirement: Learniq's own conformance record shows every WCAG 2.1 A and AA criterion as passing

Learniq MUST ship a conformance record for its own screens with a result for every WCAG 2.1 level A and AA criterion. Each criterion MUST read `pass` or `not-applicable`, with the method and an evidence reference, so the published statement can say the product is fully compliant.

#### Scenario: A procurement officer reads learniq's conformance

@e2e tests/e2e/accessibility-statement-evidence.spec.ts
<!-- @e2e exclude the shipped record; covered by OwnConformanceRecordTest::testEveryCriterionPassesWithItsEvidence and ::testOnlyTheAuditsNotApplicableCriteriaAreNotAPass (phpunit) -->

- **GIVEN** a fresh learniq install
- **WHEN** a procurement officer opens the conformance table
- **THEN** every level A and AA criterion reads `pass` or `not-applicable` with its method, evidence reference and date
- **AND** no criterion reads `fail` or `not-tested`

### Requirement: A video material carries its captions

A Material of kind `video` MAY name a WebVTT captions file (`captionsUrl`) and its language (`captionsLanguage`, a BCP 47 tag, default `nl`). The lesson player MUST render a named captions file as a `<track kind="captions">` that is on by default, so the video meets WCAG 2.1 SC 1.2.2 (captions, prerecorded). A material without a captions file MUST render no track.

#### Scenario: A learner who cannot hear the video reads its captions

<!-- @e2e tests/e2e/lesson-video-captions.spec.ts ('a captioned video plays with its captions on; an uncaptioned one has no track'), with captionTrack.test.mjs for the language and label -->

- **GIVEN** a lesson with a media block whose video material names `captionsUrl` `https://media.example.org/les1.nl.vtt` and no language
- **WHEN** the learner opens the lesson in the lesson player
- **THEN** the video carries a captions track with that source, language `nl` and the label "Captions (nl)", switched on by default

#### Scenario: A video without a captions file

<!-- @e2e tests/e2e/lesson-video-captions.spec.ts ('a captioned video plays with its captions on; an uncaptioned one has no track') -->

- **GIVEN** a video material without `captionsUrl`
- **WHEN** the learner opens its lesson
- **THEN** the video renders without a track

### Requirement: A video material carries a transcript and a described version

A Material MAY name a transcript (`transcriptUrl`): a text version of what is said and shown. A Material of kind `video` MAY also name a version with audio description (`describedVersionUrl`). The lesson player MUST link each one it names under the material, so a learner who cannot hear or see the video reaches its content (WCAG 2.1 SC 1.2.1 and 1.2.3, media alternative, and 1.2.5, audio description). A material that names neither MUST render no link.

#### Scenario: A learner who cannot see the video opens the described version

@e2e tests/e2e/lesson-video-captions.spec.ts
<!-- @e2e exclude covered by mediaAlternatives.test.mjs 'a video with both gets the transcript first, then the described version' (node test) -->

- **GIVEN** a lesson with a media block whose video material names `transcriptUrl` `https://media.example.org/les1.html` and `describedVersionUrl` `https://media.example.org/les1.ad.mp4`
- **WHEN** the learner opens the lesson in the lesson player
- **THEN** under the video are the links "Transcript" and "Version with audio description" to those addresses, in that order

#### Scenario: A video without alternatives

@e2e tests/e2e/lesson-video-captions.spec.ts
<!-- @e2e exclude covered by mediaAlternatives.test.mjs 'no alternatives, no links' (node test) -->

- **GIVEN** a video material without `transcriptUrl` and `describedVersionUrl`
- **WHEN** the learner opens its lesson
- **THEN** no link is drawn under the video
