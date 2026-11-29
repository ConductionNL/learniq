## ADDED Requirements

### Requirement: The student contribution declares the pupil's own audience

The student contribution MUST declare `learnerAudience`: her school from the `schoolId` of her own profile (`studentOwnSchool`, reached through her own enrolments, not listable, only `schoolId` projected) and her groups from the `cohortId` of her enrolments (`studentEnrolments`). Portaliq reads both for the pupil alone, so the events of her school and groups reach her and she may answer the ones that let her answer for herself.

#### Scenario: Fenna reads the evening of her school
- **GIVEN** the vo set is loaded and the evening is published for Zuiddrecht College
- **WHEN** Fenna signs in to Vaartveld as a pupil and opens the evening
- **THEN** the event feed lists it and she may answer for herself with her seats
- @e2e exclude asserted in PHPUnit (`PortalContributionProviderTest::testTheStudentContributionDeclaresHerOwnAudience`) and live in T3

#### Scenario: Her own school is all she reads
- **GIVEN** the `studentOwnSchool` collection
- **WHEN** portaliq reads it for her
- **THEN** only her own profile qualifies, reached through her own enrolments, and only `schoolId` is projected
- @e2e exclude asserted in PHPUnit
