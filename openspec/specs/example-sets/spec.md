# example-sets Specification

## Purpose
Let an administrator start learniq with realistic, fictional example data for the kind of organisation they run. The setup wizard asks which segment this is (primary school, secondary school, MBO, HBO/WO, company or training institute), offers one shipped example set per segment under `lib/Settings/profiles/`, loads exactly the objects its descriptor declares, and can remove them again. The descriptor contract lives in `openspec/changes/archive/2026-09-28-segment-wizard-choice/contract.md`.

## Requirements

### Requirement: An example set is one descriptor file per segment
Each example set MUST be one file `lib/Settings/profiles/<id>.json`, where `<id>` is one of the six segment codes (`po`, `vo`, `mbo`, `he`, `corporate`, `training`) and equals `x-openregister.profile.id` and `x-openregister.profile.segment`. The descriptor MUST declare `x-openregister.type: profile`, MUST NOT declare `components.registers` or `components.schemas`, and MUST carry its objects in `x-openregister.seedData.objects`, keyed by learniq schema slug. Every object MUST carry `@self` with `configuration`, `register` (`learniq`) and `schema` (the bucket key), a fixed `uuid` inside the set's namespace, and a `slug`. Every property holding a reference to another object MUST hold the fixed `uuid` of an object in the same set, or null. A set MUST NOT carry `LearniqSettings` objects.

#### Scenario: A descriptor that follows the contract passes the contract test

<!-- @e2e exclude covered by ExampleSetDescriptorContractTest::testTheDescriptorHonoursTheContract (phpunit) -->

- **GIVEN** a file `lib/Settings/profiles/po.json` that follows the contract
- **WHEN** `ExampleSetDescriptorContractTest` runs
- **THEN** every check passes: keys, id, namespace, unique uuids, resolved references, declared object count, schema-valid objects

#### Scenario: A dangling reference fails the contract test

<!-- @e2e exclude covered by ExampleSetDescriptorContractTest::testEveryKindOfDefectIsReported (phpunit) -->
- **GIVEN** a set whose `Enrolment.cohortId` names a uuid no object in the set carries
- **WHEN** the contract test runs
- **THEN** it fails and names the object, the property and the missing uuid

### Requirement: The wizard lists the shipped sets next to the generated one
`SeedProfileService::listChoices()` MUST return `none` first, then every readable descriptor in `order`, then the generated set (`demo`) when `learniq_mock_register.json` ships. The setup status document MUST carry that list as `profiles`, and the `example-set` choice step MUST read it through `optionsSource: profiles`. A malformed descriptor MUST be skipped with a log line, never make the other sets unreachable.

#### Scenario: Two sets on disk

<!-- @e2e exclude covered by SeedProfileServiceTest::testChoicesListNoneThenTheSetsByOrderThenTheGeneratedSet (phpunit) -->
- **GIVEN** `po.json` (order 1) and `vo.json` (order 2) under `lib/Settings/profiles/`
- **WHEN** the setup status is requested
- **THEN** `profiles` lists `none`, `po`, `vo`, `demo` in that order

#### Scenario: A broken file does not hide the others

<!-- @e2e exclude covered by SeedProfileServiceTest::testABrokenFileIsSkippedAndLogged (phpunit) -->

- **GIVEN** `vo.json` is not valid JSON
- **WHEN** the sets are listed
- **THEN** `po` and `demo` are still listed and a warning is logged

### Requirement: Loading a set imports exactly its descriptor
The `load-example-set` action MUST import the set stored in `example_profile` through OpenRegister's `ConfigurationService::importFromApp()` with the config id `learniq.profile.<id>`, report the object count it asked for, and answer `none` as a finished decision. An unknown or missing answer MUST be refused, never replaced by a default. The id MUST be resolved by reading the files, never by building a path from the request.

#### Scenario: Loading the primary school set

<!-- @e2e exclude covered by SetupControllerTest::testLoadingImportsThePickedSetAndNamesTheCount and SeedProfileServiceTest::testInstallImportsTheDescriptorUnderItsOwnConfigId (phpunit) -->
- **GIVEN** `example_profile` is `po`
- **WHEN** `load-example-set` runs
- **THEN** `importFromApp` receives the `po` descriptor under config id `learniq.profile.po`
- **AND** the answer names the object count

#### Scenario: A path in the answer is refused

<!-- @e2e exclude covered by SetupControllerTest::testAnUnknownSetIsRefusedRatherThanStored (phpunit) -->
- **GIVEN** a request posting `example_profile: "../../config/config"`
- **WHEN** the answer is saved
- **THEN** it is refused with HTTP 400

### Requirement: Example-set rows carry the instance's organisation
Every row a shipped example set writes MUST carry the instance's default organisation (OpenRegister's `OrganisationService::ensureDefaultOrganisation()`), as a normal write does. The loader MUST resolve the organisation before it writes anything; when none resolves it MUST refuse the load with a message that names the default organisation, and write no row. A row of the set that already carries an organisation MUST keep it, so loading a set again gives the organisation to rows an earlier load wrote without one. A row that cannot be given it MUST make the load fail.

#### Scenario: A loaded row carries the instance's organisation
- **GIVEN** the instance's default organisation
- **WHEN** `occ learniq:example-set:load po` runs
- **THEN** every row of `po.json` carries that organisation
- @e2e exclude backend loader behaviour without a DOM surface; covered by SeedProfileServiceTest and ExampleSetOrganisationTest

#### Scenario: No default organisation stops the load
- **GIVEN** OpenRegister cannot resolve a default organisation
- **WHEN** `occ learniq:example-set:load po` runs
- **THEN** the command fails with a message naming the default organisation
- **AND** no row is written
- @e2e exclude backend loader behaviour without a DOM surface; covered by SeedProfileServiceTest and ExampleSetOrganisationTest

### Requirement: A loaded set can be removed exactly
`occ learniq:example-set:remove <id>` MUST hand exactly the fixed uuids that `<id>.json` declares, in reverse load order, to OpenRegister's `openregister:objects:purge` with `--force`, and MUST pass `--apply` only when it was given `--apply` itself (dry run by default). It MUST NOT delete anything itself and MUST NOT offer an HTTP route: three school schemas are archival, and OpenRegister keeps the shell as the one deliberate exit for them. The generated set has no fixed uuids and MUST be refused with an explanation, as MUST an unknown id and an instance without OpenRegister's purge command.

#### Scenario: Removing the primary school set

<!-- @e2e exclude covered by ExampleSetRemoveCommandTest::testApplyHandsEveryUuidWithForceAndApply (phpunit) -->

- **GIVEN** the `po` set was loaded
- **WHEN** `occ learniq:example-set:remove po --apply` runs
- **THEN** `openregister:objects:purge` receives every uuid in `po.json`, last-loaded first, with `--force` and `--apply`
- **AND** no other uuid

#### Scenario: A dry run changes nothing

<!-- @e2e exclude covered by ExampleSetRemoveCommandTest::testWithoutApplyThePurgeIsADryRun (phpunit) -->

- **GIVEN** the `po` set was loaded
- **WHEN** `occ learniq:example-set:remove po` runs without `--apply`
- **THEN** the purge command runs without `--apply` and only reports what it would purge

#### Scenario: The generated set is refused

<!-- @e2e exclude covered by ExampleSetRemoveCommandTest::testTheGeneratedSetIsRefused, SeedProfileServiceTest::testUuidsForRefusesTheGeneratedSet (phpunit) -->

- **GIVEN** the generated set `demo`
- **WHEN** `occ learniq:example-set:remove demo` runs
- **THEN** it exits non-zero and explains that only sets with fixed uuids can be removed

### Requirement: The wizard asks what kind of organisation this is
The setup wizard MUST offer a `segment` choice step titled "What kind of organisation is this?" with six single-select cards from the status document's `segments` list: primary school, secondary school, MBO, HBO/WO, company, training institute. Saving it MUST write `LearniqSettings.segment` (creating the record when none exists, otherwise updating the current one, stamping `setBy` and `setAt`). The step MUST report done once a valid segment is stored, and MUST pre-select the segment of the example set picked earlier. `welcome` MUST stay step 1 and `example-set` step 2.

#### Scenario: A school picks primary school

<!-- @e2e exclude covered by SetupControllerTest::testTheSegmentAnswerIsWrittenWithTheAdminAsSetter and SetupControllerTest::testAStoredSegmentClosesTheSegmentStep (phpunit) -->
- **GIVEN** no `LearniqSettings` record exists
- **WHEN** the admin picks "Primary school" and continues
- **THEN** a `LearniqSettings` record with `segment: po`, `setBy` the admin's user id and `setAt` now is created
- **AND** the status reports the `segment` step done

#### Scenario: The primary school example set pre-selects primary school
<!-- @e2e exclude covered by setupSteps.test.mjs 'the segment is pre-selected from the example set picked earlier' (node: the `segment` step suggests from `example_profile` and maps each example set to its own code, so the `po` set suggests `po`). That the pre-selected choice is drawn in the wizard is the wizard component's, not asserted here. -->
- **GIVEN** the admin picked the `po` example set
- **WHEN** the `segment` step opens
- **THEN** "Primary school" is pre-selected

#### Scenario: An unknown segment is refused

<!-- @e2e exclude covered by SetupControllerTest::testAnUnknownSegmentIsRefused (phpunit) -->
- **GIVEN** a request posting `segment: "kindergarten"`
- **WHEN** the answer is saved
- **THEN** it is refused with HTTP 400 and nothing is written

### Requirement: An administrator chooses the kind of organisation from the command line
`occ learniq:setup --segment <code> [--by <uid>]` MUST store the segment exactly as the wizard's `segment` step does, through the same SegmentService call, so a script without a web server (an image seed) can choose it. An unknown code MUST be refused with nothing written. `setBy` MUST be the `--by` user, which MUST exist, or else the alphabetically first member of the `admin` group.

#### Scenario: An image seed chooses secondary school
@e2e exclude partly covered by tests/Unit/Command/SetupSegmentCommandTest.php::testStoresTheSegmentAsTheFirstAdmin (phpunit: `learniq:setup --segment vo` stores the segment vo for the first admin and reports "Segment: vo, chosen by admin"). That the wizard's segment step then reports done is not asserted there.
- **GIVEN** a fresh install with user `admin` in group `admin`
- **WHEN** `occ learniq:setup --segment vo` runs
- **THEN** the current `LearniqSettings` record carries `segment: vo` and `setBy: admin`
- **AND** the wizard's `segment` step reports done

#### Scenario: An unknown code is refused

<!-- @e2e exclude covered by SetupSegmentCommandTest::testRefusesAnUnknownSegment (phpunit) -->

- **WHEN** `occ learniq:setup --segment kindergarten` runs
- **THEN** it exits non-zero and nothing is written

### Requirement: The company set is one consistent company
`lib/Settings/profiles/corporate.json` MUST describe one fictional company through the 2025-2026 training year: one `School` record for the company, two `Vestiging` sites, eight department cohorts ("Directie en staf", "Financiën en administratie", "ICT", "Verkoop en klantenservice", "Planning en werkvoorbereiding", "Installatie en service", "Magazijn en logistiek", "Werkplaats"), and between 190 and 210 employee profiles. Every employee MUST sit in exactly one department cohort, MUST have a manager in the set (the director excepted), and MUST be enrolled in the code of conduct and the information security courses. An HR adviser and a compliance officer MUST be on Staff. Every attendance mark MUST sit on a session of its own cohort, every session on a working day of the year that is not a public holiday, no room MAY be booked twice at once, and no employee MAY be present in two sessions at once. Every name, address, company and certificate MUST be fictional: credentials carry the signature "voorbeeldgegevens-niet-ondertekend" and an issuer DID on the reserved `.example` domain, and no object MAY carry a BSN.

#### Scenario: A mark belongs to a session of its own cohort

<!-- @e2e exclude covered by CorporateExampleSetTest::testEveryMarkBelongsToASessionOfItsOwnCohort (phpunit) -->

- **GIVEN** the set's attendance records
- **WHEN** each is compared with its session and the session's cohort
- **THEN** the cohort is the same, the employee is on its roster, and the session falls on a working day inside the year

#### Scenario: Every employee is enrolled somewhere

<!-- @e2e exclude covered by CorporateExampleSetTest::testTheCompanyHasItsPromisedShape (phpunit) -->

- **GIVEN** any employee profile
- **WHEN** their enrolments are read
- **THEN** they include the code of conduct course and the information security course

### Requirement: Certificates expire and renew the way the listener does it
A credential whose `expiresAt` falls on or before 2026-07-10 MUST be `expired`, every other credential `issued`. A credential that expires inside the year MUST name a `renewalEnrolmentId` whose enrolment has `source: credential-renewal`, the same learner, and the course that the expired credential's course names as `renewalCourseSlug`. A completed renewal MUST have issued exactly one new credential, issued after the old one expired. Everyone a certification applies to (VCA for Operatie, NEN 3140 for Installatie en service and Werkplaats, the forklift certificate for Magazijn en logistiek) MUST hold a current credential for it or have an open enrolment for it.

#### Scenario: An expired certificate opened its renewal

<!-- @e2e exclude covered by CorporateExampleSetTest::testAnExpiryOpensARenewalThatIssuesTheNextCredential (phpunit) -->

- **GIVEN** a BHV certificate issued in September 2024 for twelve months
- **WHEN** the set is read
- **THEN** the certificate is `expired`, names a renewal enrolment in "BHV herhaling", and the employee attended a herhaling day after the expiry and holds a new certificate issued at the end of that day

#### Scenario: The year ends with renewals still open
<!-- @e2e exclude covered by CorporateExampleSetTest::testANen3140CertificateThatLapsesAfterTheLastHerinstructieStaysOpen (phpunit) -->
- **GIVEN** a NEN 3140 certificate that expires after the last herinstructie session of the year
- **WHEN** the set is read
- **THEN** its renewal enrolment is still active and no new certificate exists for it

### Requirement: Skills gaps, plans, points and payments agree with their sources
The skills gap computed the way `SkillsGapDashboard.vue` computes it (programme requirements of enrolled courses plus competencies required for the employee's roles, minus attainments with a proficiency level) MUST have an open goal in that employee's development plan for every gap, and a DIG-01 gap MUST mean the information security course is unfinished. Every plan MUST be coordinated by the employee's manager (HR for the director), and every mid-year review MUST be held by that coordinator and cover every goal of the plan. The set MUST carry one point award per completed enrolment, each employee's `totalPoints` MUST equal the sum of their awards and their level the highest one that total reaches, and an engagement risk flag MUST follow an unfinished course. A paid order MUST have exactly one successful payment and an active entitlement, an open order a pending entitlement and a pending enrolment, a cancelled order no entitlement and a withdrawn enrolment.

#### Scenario: A gap is on the plan

<!-- @e2e exclude covered by CorporateExampleSetTest::testTheSkillsGapIsWhatThePlansAddress (phpunit) -->

- **GIVEN** a service technician without an attainment for "Warmtepompen installeren en in bedrijf stellen"
- **WHEN** their development plan is read
- **THEN** it has an open goal that starts with that competency's title

#### Scenario: The leaderboard adds up

<!-- @e2e exclude covered by CorporateExampleSetTest::testPointsLevelsAndScoresAddUp (phpunit) -->

- **GIVEN** an employee's point awards
- **WHEN** their `LearnerEngagement` row is read
- **THEN** `totalPoints` is the sum of the awards and `levelId` is the highest level whose `minPoints` that total reaches

### Requirement: The company set loads and removes cleanly
The set MUST pass `ExampleSetDescriptorContractTest`, MUST be offered by `SeedProfileService` as "Company" with an `objectCount` equal to the objects it ships, and its removal list (`uuidsFor('corporate')`) MUST name every object exactly once, the last-loaded first and the company last. The file MUST equal what `scripts/example-sets/corporate.py` generates.

#### Scenario: The set is offered with its true size

<!-- @e2e exclude covered by SeedProfileServiceTest::testTheShippedCompanySetIsOfferedWithItsTrueSize (phpunit) -->
- **GIVEN** the shipped `corporate.json`
- **WHEN** the wizard lists the example sets
- **THEN** "Company" appears with an object count equal to the objects in the file

#### Scenario: The file is reproducible

<!-- @e2e exclude covered by CorporateExampleSetTest::testTheFileIsWhatTheGeneratorProduces (phpunit) -->

- **GIVEN** the generator
- **WHEN** `python3 scripts/example-sets/corporate.py --check` runs
- **THEN** it exits 0

### Requirement: The register no longer carries the dark corporate seed
The `ExternalTrainingRecord` `x-openregister-seed` block MUST be empty, and the promoted row ("NIS2 board awareness session") MUST live in the set as a verified external record with regulation `NIS2` for the director, found by title.

#### Scenario: The promoted row lives in the set

<!-- @e2e exclude covered by CorporateExampleSetTest::testThePromotedSeedMovedOutOfTheRegister (phpunit) -->

- **GIVEN** the register and the set
- **WHEN** both are read
- **THEN** the register's `ExternalTrainingRecord` seed is empty and the set holds the NIS2 board awareness session for `corporate-directeur-01`

### Requirement: The higher education set is one consistent institution
`lib/Settings/profiles/he.json` MUST describe one fictional university of applied sciences through the 2025-2026 academic year: one `School`, two `Vestiging` faculties, four programmes whose required learning outcomes each sit under one of the five Dublin descriptors, courses with ECTS credits (60 in the first year of every programme), a cohort per programme per study year, between 380 and 420 students each in exactly one cohort and enrolled only in courses of that cohort's programme, study advisers on Staff, internship portfolios for every third-year student and a peer reviewed group project. Every final grade MUST equal what `GradeAggregationEngine` computes from the published grade entries of its curriculum plan, and its enrolment MUST be completed when it passed and failed when it did not. Every attendance mark MUST sit on a workgroup session of the student's own cohort, marked by the teacher assigned to that course. A peer reviewer MUST NOT review their own group's submission. Every name, address, institution, company and code MUST be fictional, and no object MAY carry a BSN.

#### Scenario: A final grade is what the engine computes

<!-- @e2e exclude covered by HigherEducationExampleSetTest::testEveryFinalGradeIsWhatTheEngineComputes (phpunit) -->

- **GIVEN** a final grade in the set
- **WHEN** `GradeAggregationEngine::applyFormula()` runs over the published entries of the same learner and curriculum plan
- **THEN** the value and breakdown equal the stored ones, `passed` equals `GradePassEvaluator`'s answer, and the enrolment is completed exactly when it passed

#### Scenario: An absence belongs to the student's own workgroup

<!-- @e2e exclude covered by HigherEducationExampleSetTest::testEveryMarkBelongsToTheStudentsOwnWorkgroup (phpunit) -->

- **GIVEN** the set's attendance records
- **WHEN** each is compared with its session, the student's enrolments and the subject teacher assignments
- **THEN** the session's cohort is the student's cohort and `markedBy` is the teacher of that session's course

#### Scenario: A peer reviewer never reviews their own group

<!-- @e2e exclude covered by HigherEducationExampleSetTest::testPeerReviewsNeverReviewTheirOwnGroup (phpunit) -->

- **GIVEN** the group project's peer reviews
- **WHEN** each reviewer is compared with the reviewed submission's `learnerIds`
- **THEN** the reviewer is never a member, and every member's project grade entry names the group's submission

### Requirement: The binding study advice follows the grades
Every first-year student who did not withdraw MUST have exactly one `BsaDecision`; a student who withdrew before the check date MUST have none. `ectsAchieved` MUST equal the ECTS credits of the student's passed final grades on courses of the programme, which is what `BsaProgressEvaluator` sums. A decision MUST be positive exactly when `ectsAchieved` reaches `ectsNormRequired`. A negative decision MUST reference at least one issued or acknowledged `BsaWarning` of the same student, and MUST carry a rationale and the moment the student was heard. A `BsaProgressFlag` MUST record fewer credits than the interim norm it was raised against.

#### Scenario: The advice counts the passed credits

<!-- @e2e exclude covered by HigherEducationExampleSetTest::testTheBindingStudyAdviceCountsThePassedCredits (phpunit) -->

- **GIVEN** a BSA decision
- **WHEN** the ECTS credits of the student's passed final grades in the programme are summed
- **THEN** the sum equals `ectsAchieved`, and the decision is positive exactly when it reaches the norm

#### Scenario: A negative advice follows a warning

<!-- @e2e exclude covered by HigherEducationExampleSetTest::testTheBindingStudyAdviceCountsThePassedCredits (phpunit) -->

- **GIVEN** a negative BSA decision
- **WHEN** its `warningIds` are read
- **THEN** each names an issued or acknowledged warning of the same student, and the decision carries a rationale and `studentHeardAt`

### Requirement: The item bank exams agree with their statistics
Every item an exam references MUST belong to the item bank of that item, every assessment result MUST answer exactly its exam's items and name the grade entry it produced, every `ItemStatistics` row MUST carry the sample size and the share of full-mark responses computed from the stored results, and every `ItemRevisionFlag` MUST be justified by its statistic under the default thresholds. The proctoring session MUST point at a result that points back at it, on an exam that runs in native test mode.

#### Scenario: A p-value matches the stored responses

<!-- @e2e exclude covered by HigherEducationExampleSetTest::testTheItemBankExamsAgreeWithTheirStatistics (phpunit) -->

- **GIVEN** an item statistic of a main sitting
- **WHEN** the full-mark responses to that item are counted over the sitting's results
- **THEN** `sampleSize` equals the number of results and `pValue` equals the full-mark share

### Requirement: The higher education set loads and removes cleanly
The set MUST pass `ExampleSetDescriptorContractTest`, MUST be offered by `SeedProfileService` as "Higher education (HBO or university)" with an `objectCount` equal to the objects it ships, and its removal list (`uuidsFor('he')`) MUST name every object exactly once, the last-loaded first and the institution last. The file MUST equal what `scripts/example-sets/he.py` generates.

#### Scenario: The set is offered with its true size (higher education set loads and removes cleanly)

<!-- @e2e exclude covered by HigherEducationExampleSetTest::testTheServiceOffersAndRemovesExactlyThisSet (phpunit) -->

- **GIVEN** the shipped `he.json`
- **WHEN** the wizard lists the example sets
- **THEN** "Higher education (HBO or university)" appears with an object count equal to the objects in the file

#### Scenario: Removal covers every object once

<!-- @e2e exclude covered by HigherEducationExampleSetTest::testTheServiceOffersAndRemovesExactlyThisSet (phpunit) -->

- **GIVEN** the shipped `he.json`
- **WHEN** `uuidsFor('he')` is read
- **THEN** it holds as many unique uuids as the file has objects, the last-loaded first, the institution last

#### Scenario: The file is reproducible (higher education set loads and removes cleanly)

<!-- @e2e exclude covered by HigherEducationExampleSetTest::testTheFileIsWhatTheGeneratorProduces (phpunit) -->

- **GIVEN** the generator
- **WHEN** `python3 scripts/example-sets/he.py --check` runs
- **THEN** it exits 0

### Requirement: The vocational college set is one consistent college
`lib/Settings/profiles/mbo.json` MUST describe one fictional MBO college through the 2025-2026 school year: one `School`, two `Vestiging` locations, three `Programme` objects at level `mbo` (Logistiek medewerker, Verzorgende IG, Software developer) each with a `CompetencyFramework` whose `sourceAuthority` is `sbb-kwalificatiedossier`, a class per programme and leerjaar (LOG2-1A, LOG2-2A, VIG3-1A, VIG3-2A, VIG3-3A, SD4-1A, SD4-2A, SD4-3A), between 230 and 270 students each with exactly one enrolment in a class that lists them, and a stagecoordinator on `Staff`. No lesson (`Session`) MAY fall in a holiday or on a study day the semester periods list, or on a day the student of that class has a placement visit or assessment. Every attendance mark MUST sit on a lesson of the student's own class and be marked by a teacher assigned to that class and unit who works that weekday. Every name, address, college, company and code MUST be fictional, and no object MAY carry a BSN.

#### Scenario: An absence belongs to the lesson's own teacher

<!-- @e2e exclude covered by VocationalCollegeExampleSetTest::testEveryMarkIsMadeByTheTeacherOfThatLesson (phpunit) -->

- **GIVEN** the set's attendance records
- **WHEN** each is compared with its session, the student's enrolment and the class's subject teacher assignments
- **THEN** the session's class is the student's class, `markedBy` is assigned to that class and unit, and that teacher's `workingDays` include the weekday

#### Scenario: A placement day carries no lesson

<!-- @e2e exclude covered by VocationalCollegeExampleSetTest::testLessonsNeverFallOnClosedOrPlacementDays (phpunit) -->

- **GIVEN** a work placement visit report or werkproces assessment
- **WHEN** the lessons of the student's class are listed
- **THEN** none falls on that date

### Requirement: Work placements are signed, visited and assessed
Every `BpvPlacement` MUST have one `Praktijkovereenkomst` over the same period, signed by the student, the school and the placement's praktijkopleider before the period starts. Every `BpvVisitReport` MUST fall inside its placement's period and be made by the placement's BPV-docent on one of that docent's working days. Every `WerkprocesAssessment` MUST fall inside a completed placement's period, be made by the placement's praktijkopleider against the placement's curriculum plan, and name a werkproces `Competency` of the student's own programme whose code equals `werkprocesCode`. Each PVB result (`GradeEntry` graded by `praktijkopleider`) MUST carry the value of the last confirmed assessment of its component, as `WerkprocesGradeEmitHandler` writes it.

#### Scenario: A placement is signed before it starts

<!-- @e2e exclude covered by VocationalCollegeExampleSetTest::testPlacementsAreSignedVisitedAndAssessed (phpunit) -->

- **GIVEN** a praktijkovereenkomst
- **WHEN** its signatures are read
- **THEN** there is one per role (student, school, praktijkopleider), the student and praktijkopleider are the placement's own, and each is dated before `periodFrom`

#### Scenario: A PVB result follows the last assessment

<!-- @e2e exclude covered by VocationalCollegeExampleSetTest::testPlacementsAreSignedVisitedAndAssessed (phpunit) -->

- **GIVEN** a student's werkproces assessments for one PVB component
- **WHEN** the latest one is `competent`
- **THEN** the PVB grade entry for that component has value 1.0, otherwise 0.0

### Requirement: Results and study advice agree with the engines
Every `FinalGrade` MUST equal what `GradeAggregationEngine` and `GradePassEvaluator` compute from the learner's published grade entries for that plan, and every learner with a published entry for a plan MUST have one. Every first-year student MUST have one `BsaDecision` whose `ectsAchieved` equals the credits of the programme's courses with a passed final grade (as `BsaProgressEvaluator` counts them). A negative decision MUST reference an issued or acknowledged `BsaWarning` of the same student and MUST leave the enrolment `withdrawn`; a positive decision MUST meet `ectsNormRequired`. A granted `ExemptionCase` MUST point at an exemption grade entry for the same learner and component, and a proven `FraudCase` at an invalidated entry followed by a published resit.

#### Scenario: A final grade is what the engine computes (results and study advice agree with the engines)

<!-- @e2e exclude covered by VocationalCollegeExampleSetTest::testFinalGradesAreWhatTheGradeEngineComputes (phpunit) -->

- **GIVEN** a learner's published grade entries for one curriculum plan
- **WHEN** the grade engine applies the plan's formula and pass rules
- **THEN** its value, passed flag and breakdown equal the set's final grade

#### Scenario: A negative advice follows a warning (results and study advice agree with the engines)

<!-- @e2e exclude covered by VocationalCollegeExampleSetTest::testFirstYearAdviceCountsThePassedUnits (phpunit) -->

- **GIVEN** a first-year student with a negative decision
- **WHEN** its `warningIds` are resolved
- **THEN** each is an issued or acknowledged warning for that student, and the student's enrolment is `withdrawn`

### Requirement: The vocational college set loads and removes cleanly
The set MUST pass `ExampleSetDescriptorContractTest`, MUST be offered by `SeedProfileService` as "Vocational education (MBO)" with an `objectCount` equal to the objects it ships, and its removal list (`uuidsFor('mbo')`) MUST name every object exactly once, the last-loaded first and the college last. The file MUST equal what `scripts/example-sets/mbo.py` generates.

#### Scenario: The set is offered with its true size (vocational college set loads and removes cleanly)

<!-- @e2e exclude covered by VocationalCollegeExampleSetTest::testTheServiceOffersAndRemovesExactlyThisSet (phpunit) -->

- **GIVEN** the shipped `mbo.json`
- **WHEN** the wizard lists the example sets
- **THEN** "Vocational education (MBO)" appears with an object count equal to the objects in the file

#### Scenario: The file is reproducible (vocational college set loads and removes cleanly)

<!-- @e2e exclude covered by VocationalCollegeExampleSetTest::testTheFileIsWhatTheGeneratorProduces (phpunit) -->

- **GIVEN** the generator
- **WHEN** `python3 scripts/example-sets/mbo.py --check` runs
- **THEN** it exits 0

### Requirement: The training institute set is one consistent institute
`lib/Settings/profiles/training.json` MUST describe one fictional training institute through the 2025-2026 year: one `School` with a code that ends in a digit, one `Vestiging`, at least twelve published courses each with a `FeeItem` price, between 130 and 170 participants (`roles: ["learner"]`) from at least five client companies, each with at least one enrolment in an edition (`cohortId`) of a course, and trainers on `Staff`. Participants MUST carry no guardian (`guardianRefs` and `parentIds` empty), no BSN and no ECK iD. Every attendance mark MUST sit on a held session of an edition the participant is enrolled in for that session's course, marked by the trainer assigned to that edition or the session's stand-in. No trainer and no room MAY be booked for two sessions at the same time, and every session MUST fall on a weekday of the school year. A cancelled session MUST carry its reason and no marks. Every name, address, company and code MUST be fictional.

#### Scenario: A mark belongs to an enrolled participant and the trainer on duty

<!-- @e2e exclude covered by TrainingExampleSetTest::testEveryMarkBelongsToAnEnrolledParticipantAndTheTrainerOnDuty (phpunit) -->

- **GIVEN** the set's attendance records
- **WHEN** each is compared with its session, the enrolments and the edition's teacher assignment
- **THEN** the session was held, the participant is enrolled in that edition for that course, and `markedBy` is the assigned trainer or the session's `substituteTeacherId`

#### Scenario: Nobody is in two places at once

<!-- @e2e exclude covered by TrainingExampleSetTest::testNoTrainerOrRoomIsInTwoPlacesAtOnce (phpunit) -->

- **GIVEN** every held session
- **WHEN** sessions are grouped by trainer and by room per start time
- **THEN** no group holds more than one session

### Requirement: Certificates, evaluations and waiting lists agree with what happened
A certificate or badge with `source: auto` MUST follow a completed enrolment of the same course and learner. An enrolment in a regulated course (a course with a `regulationSlug`) MUST only be completed when the participant attended every session of the edition, and MUST then carry a signed attestation. An enrolment in an edition with a knowledge test MUST only be completed after an attempt scoring at least the pass mark; a failed enrolment MUST show every attempt below it. Withdrawn and failed enrolments MUST earn nothing and MUST say why. A participant rebooked after missing an edition MUST have an enrolment in a later edition of the same course. Every migrated certificate MUST have expired before the first session of the renewal enrolment it names. Converted applications MUST name the participant and the `admission` enrolments they created, placements per intake round MUST stay within its capacity, and the programme MUST keep a waiting list. Course evaluation responses MUST match, per campaign, course and edition, the invitations that say they responded; each course quality score MUST count exactly those invitations and responses and carry their mean. Every improvement action MUST answer a measured score. Every package import report MUST account for each resource once, and an export read back in MUST become a draft course.

#### Scenario: No certificate without the full edition and a passed test

<!-- @e2e exclude covered by TrainingExampleSetTest::testCertificatesFollowAttendanceAndTests (phpunit) -->

- **GIVEN** a completed enrolment in BHV basis
- **WHEN** its marks and knowledge test results are read
- **THEN** no mark is an absence, one attempt reaches the pass mark, a certificate names the enrolment and a signed attestation names the learner and course

#### Scenario: The quality score counts the evaluations

<!-- @e2e exclude covered by TrainingExampleSetTest::testEvaluationsAddUpToTheQualityScores (phpunit) -->

- **GIVEN** the course quality score of a course in a quarter
- **WHEN** the invitations and responses of that course and quarter are counted
- **THEN** `invitationCount`, `responseCount` and `averageOverallScore` equal the counts and the mean

#### Scenario: An improvement action shows in the next quarter

<!-- @e2e exclude covered by TrainingExampleSetTest::testEvaluationsAddUpToTheQualityScores (phpunit) -->

- **GIVEN** the improvement actions for "Werken met spreadsheets, gevorderd" and "Heftruckchauffeur" in quarter 1
- **WHEN** their quality scores of quarter 1 and quarter 2 are compared
- **THEN** quarter 2 scores higher

### Requirement: The training institute set loads and removes cleanly
The set MUST pass `ExampleSetDescriptorContractTest`, MUST be offered by `SeedProfileService` as "Training institute" with an `objectCount` equal to the objects it ships, and its removal list (`uuidsFor('training')`) MUST name every object exactly once, the last-loaded first and the institute last. The file MUST equal what `scripts/example-sets/training.py` generates.

#### Scenario: The set is offered with its true size (training institute set loads and removes cleanly)

<!-- @e2e exclude covered by TrainingExampleSetTest::testTheServiceOffersAndRemovesExactlyThisSet (phpunit) -->

- **GIVEN** the shipped `training.json`
- **WHEN** the wizard lists the example sets
- **THEN** "Training institute" appears with an object count equal to the objects in the file

#### Scenario: Removal covers every object once (training institute set loads and removes cleanly)

<!-- @e2e exclude covered by TrainingExampleSetTest::testTheServiceOffersAndRemovesExactlyThisSet (phpunit) -->

- **GIVEN** the shipped `training.json`
- **WHEN** `uuidsFor('training')` is read
- **THEN** it holds as many unique uuids as the file has objects, the last-loaded first, the institute last

#### Scenario: The file is reproducible (training institute set loads and removes cleanly)

<!-- @e2e exclude covered by TrainingExampleSetTest::testTheFileIsWhatTheGeneratorProduces (phpunit) -->

- **GIVEN** the generator
- **WHEN** `python3 scripts/example-sets/training.py --check` runs
- **THEN** it exits 0

### Requirement: The secondary school set is one consistent school
`lib/Settings/profiles/vo.json` MUST describe one fictional havo/vwo school through the 2025-2026 school year: one `School` with a BRIN ending in a digit, two `Vestiging` locations, eleven classes covering leerjaar 1 to 6 (a havo/vwo brugklas, then havo 2 to 5 and vwo 2 to 6), between 250 and 350 pupils each with at least one guardian profile (`roles: ["parent"]`) and exactly one enrolment on a class of their own leerjaar, a mentor and subject teachers per class (`SubjectTeacherAssignment`), a decaan and a zorgcoördinator on `Staff`, and three report periods with a report card per pupil per period. Every attendance mark MUST sit on a session of the pupil's own class, on a school day on or after the pupil's inschrijving; an absence MUST be marked by the attendance desk and a late arrival by a teacher of that class who works that weekday. No session MAY fall in a holiday or on a study day the report periods list, and no exam class session MAY fall after its last lesson day. Every report card's `attendanceSummary` MUST count exactly the marks of its period. Every name, address, school and code MUST be fictional, and no object MAY carry a BSN.

#### Scenario: A late arrival belongs to the pupil's own class and a teacher on duty

<!-- @e2e exclude covered by SecondarySchoolExampleSetTest::testEveryMarkBelongsToThePupilsOwnClassAndATeacherOnDuty (phpunit) -->

- **GIVEN** the set's attendance records
- **WHEN** each is compared with its session, the pupil's enrolment, the class's teachers and the staff working days
- **THEN** the session's class is the pupil's class, the day is a weekday on or after the inschrijving, and a `late` mark is marked by a teacher of that class whose `workingDays` include that weekday

#### Scenario: The report card and the attendance list agree

<!-- @e2e exclude covered by SecondarySchoolExampleSetTest::testReportCardsCountTheMarksOfTheirPeriod (phpunit) -->

- **GIVEN** a pupil's report card for periode 2
- **WHEN** the pupil's marks between the period's start and end are counted per status
- **THEN** the counts equal the card's `absentExcusedCount`, `absentUnexcusedCount`, `lateCount` and `leftEarlyCount`

### Requirement: Grades agree with the records derived from them
Every `GradeEntry` MUST score a component its `CurriculumPlan` declares, in the period that component names, on a session of the pupil's own class that falls on a toetsweek day. Every `FinalGrade` MUST equal the weighted average of that pupil's grade entries on its plan, with a `breakdown` of per-period averages and per-component contributions shaped as `GradeAggregationEngine` computes them. Every exam class pupil MUST have a `FinalGrade` on a PTA plan (`kind: pta`) for each subject in their package. A report card subject line with a `FinalGrade` behind it MUST carry that grade's period average and list exactly the grade entries of that period.

#### Scenario: An SE final grade is the weighted average of its SE grades

<!-- @e2e exclude covered by SecondarySchoolExampleSetTest::testFinalGradesAreTheWeightedAverageOfTheirGrades (phpunit) -->

- **GIVEN** a havo 5 pupil's final grade for Nederlands on the PTA plan
- **WHEN** the pupil's grade entries on that plan are averaged with the plan's component weights
- **THEN** the result equals the final grade's `value`, and `breakdown.periods` holds the average per period

#### Scenario: The report card shows the period average of the stored grades

<!-- @e2e exclude covered by SecondarySchoolExampleSetTest::testReportCardLinesShowTheStoredGradesOfTheirPeriod (phpunit) -->

- **GIVEN** an exam class pupil's report card for periode 1
- **WHEN** its subject line for a PTA plan is compared with the final grade and the grade entries
- **THEN** `periodAverage` equals `breakdown.periods["1"]` and `sourceGradeEntryIds` are the pupil's entries on that plan in period 1

### Requirement: The school's own records tell the secondary school story
The set MUST carry a `SubjectChoice` for every leerjaar 3 pupil against the havo or vwo package plan for 2026-2027; an approved choice MUST satisfy that plan's `electiveRules`, and a choice in `needs-revision` MUST list the validator's message for the rule it breaks. It MUST carry exactly one `SchoolAdvies`, for a brugklas pupil, whose converted `Application` points at that pupil's profile and enrolment. It MUST carry a leerplicht threshold with at least one `AttendanceFlag` whose breaching records are that pupil's unexcused absences in the window and add up to more than 16 hours, and an attendance-percentage flag whose value equals that pupil's report card percentage for the period.

#### Scenario: An approved profielkeuze satisfies the package rules

<!-- @e2e exclude covered by SecondarySchoolExampleSetTest::testTheProfielkeuzeFollowsThePackageRules (phpunit) -->

- **GIVEN** an approved leerjaar 3 subject choice
- **WHEN** its selected electives are checked against the plan's `minElectives`, `maxElectives` and `mutuallyExclusive` rules
- **THEN** no rule is broken

#### Scenario: The incoming schooladvies belongs to a brugklas pupil

<!-- @e2e exclude covered by SecondarySchoolExampleSetTest::testTheIncomingSchooladviesBelongsToABrugklasPupil (phpunit) -->

- **GIVEN** the set's one `SchoolAdvies`
- **WHEN** its learner is looked up
- **THEN** the learner is enrolled in a brugklas, and a converted application names that learner's profile and enrolment

### Requirement: The secondary school set loads and removes cleanly
The set MUST pass `ExampleSetDescriptorContractTest`, MUST be offered by `SeedProfileService` with an `objectCount` equal to the objects it ships, and its removal list (`uuidsFor('vo')`) MUST name every object exactly once, the last-loaded first and the school last. The file MUST equal what `scripts/example-sets/vo.py` generates.

#### Scenario: The set is offered with its true size (secondary school set loads and removes cleanly)

<!-- @e2e exclude covered by SecondarySchoolExampleSetTest::testTheServiceOffersAndRemovesExactlyThisSet (phpunit) -->

- **GIVEN** the shipped `vo.json`
- **WHEN** the wizard lists the example sets
- **THEN** "Secondary school" appears with an object count equal to the objects in the file

#### Scenario: The file is reproducible (secondary school set loads and removes cleanly)

<!-- @e2e exclude covered by SecondarySchoolExampleSetTest::testTheFileIsWhatTheGeneratorProduces (phpunit) -->

- **GIVEN** the generator
- **WHEN** `python3 scripts/example-sets/vo.py --check` runs
- **THEN** it exits 0

### Requirement: The primary school set is one consistent school
`lib/Settings/profiles/po.json` MUST describe one fictional primary school through the 2025-2026 school year: one `School`, two `Vestiging` locations, seven classes named "Groep 1" to "Groep 8" with a combined "Groep 5/6", between 180 and 220 pupils each with at least one guardian profile (`roles: ["parent"]`) and one enrolment, staff with subject assignments, two report periods with report cards, LVS results, dossier notes and support requests. Every attendance mark MUST sit on a session of the pupil's own class, on a school day on or after the pupil's inschrijving, marked by the teacher whose `teacherAssignments.days` cover that weekday. No session MAY fall in a holiday or on a study day the report periods list. Every report card's `attendanceSummary` MUST count exactly the marks of its period. Every name, address, school and code MUST be fictional, and no object MAY carry a BSN.

#### Scenario: An absence belongs to the pupil's own class and teacher

<!-- @e2e exclude covered by PrimarySchoolExampleSetTest::testEveryMarkBelongsToThePupilsOwnClassAndTeacher (phpunit) -->

- **GIVEN** the set's attendance records
- **WHEN** each is compared with its session, the pupil's enrolment and the class's teacher assignments
- **THEN** the session's class is the pupil's class, the day is a weekday on or after the inschrijving, and `markedBy` is the teacher on duty that weekday

#### Scenario: The report card and the attendance list agree (primary school set is one consistent school)

<!-- @e2e exclude covered by PrimarySchoolExampleSetTest::testReportCardsCountTheMarksOfTheirPeriod (phpunit) -->

- **GIVEN** a pupil's report card for Rapport 1
- **WHEN** the pupil's marks between the period's start and end are counted per status
- **THEN** the counts equal the card's `absentExcusedCount`, `absentUnexcusedCount`, `lateCount` and `leftEarlyCount`

#### Scenario: The curated seed lives on in the set

<!-- @e2e exclude covered by PrimarySchoolExampleSetTest::testThePromotedSeedMovedOutOfTheRegister (phpunit) -->
- **GIVEN** the register's former `x-openregister-seed` rows (De Wilgenboom, "Groep 5/6" with its duo split, "Groep 7" notes, Herfstvakantie, the technisch lezen group plan)
- **WHEN** the set is read
- **THEN** each is present, found by name, with fictional names and codes

### Requirement: The primary school set loads and removes cleanly
The set MUST pass `ExampleSetDescriptorContractTest`, MUST be offered by `SeedProfileService` with an `objectCount` equal to the objects it ships, and its removal list (`uuidsFor('po')`) MUST name every object exactly once, the last-loaded first and the school last. The file MUST equal what `scripts/example-sets/po.py` generates.

#### Scenario: The set is offered with its true size (primary school set loads and removes cleanly)
<!-- @e2e exclude covered by PrimarySchoolExampleSetTest::testTheServiceOffersAndRemovesExactlyThisSet (phpunit) -->
- **GIVEN** the shipped `po.json`
- **WHEN** the wizard lists the example sets
- **THEN** "Primary school" appears with an object count equal to the objects in the file

#### Scenario: Removal covers every object once (primary school set loads and removes cleanly)

<!-- @e2e exclude covered by PrimarySchoolExampleSetTest::testTheServiceOffersAndRemovesExactlyThisSet (phpunit) -->

- **GIVEN** the shipped `po.json`
- **WHEN** `uuidsFor('po')` is read
- **THEN** it holds as many unique uuids as the file has objects, the last-loaded first, the school last

#### Scenario: The file is reproducible (primary school set loads and removes cleanly)

<!-- @e2e exclude covered by PrimarySchoolExampleSetTest::testTheFileIsWhatTheGeneratorProduces (phpunit) -->

- **GIVEN** the generator
- **WHEN** `python3 scripts/example-sets/po.py --check` runs
- **THEN** it exits 0

### Requirement: The register no longer carries dark primary school seeds
The ten `x-openregister-seed` blocks promoted into the set (`School`, `Vestiging`, `Cohort`, `Enrolment`, `ReportPeriod`, `GroupPlan`, `GroupPlanSubgroup`, `GroupPlanEvaluation`, `Staff`, `SubjectTeacherAssignment`) MUST be empty, and the tests that read them MUST read the set instead, finding rows by name or uuid and asserting floors.

#### Scenario: A seed test reads the set

<!-- @e2e exclude covered by SchoolAndLocationRegisterTest::testSeedFixturesExerciseRelationAndBackfill, which reads lib/Settings/profiles/po.json (phpunit) -->
- **GIVEN** `SchoolAndLocationRegisterTest` and the five other repointed tests
- **WHEN** they run
- **THEN** they read `lib/Settings/profiles/po.json` and pass

### Requirement: A schema with its own slug pattern takes the slug from the object
When a learniq schema declares a `pattern` on its own `slug` property, an example object of that schema MUST use its own `slug` as the envelope slug: the value MUST match the schema's pattern and MUST be unique within the descriptor, and the `<id>-<schema>-<NNN>` form MUST NOT be required of it. Every other contract rule, including the fixed `uuid` inside the set's namespace, MUST still apply. For a schema whose `slug` property has no pattern, or that has no `slug` property, the `<id>-<schema>-<NNN>` form MUST still apply. `ExampleSetDescriptorContractTest` MUST enforce both branches.

#### Scenario: A Regulation row with its code as slug passes

<!-- @e2e exclude covered by ExampleSetDescriptorContractTest::testEveryKindOfDefectIsReported (phpunit) -->

- **GIVEN** a descriptor with a `regulation` object whose `slug` is `VCA` and whose `uuid` is inside the set's namespace
- **WHEN** the contract test runs
- **THEN** it reports no finding for that object

#### Scenario: A Regulation row with the envelope form fails the pattern

<!-- @e2e exclude covered by ExampleSetDescriptorContractTest::testEveryKindOfDefectIsReported (phpunit) -->

- **GIVEN** a `regulation` object whose `slug` is `corporate-regulation-001`
- **WHEN** the contract test runs
- **THEN** it reports that `slug` does not match `^[A-Z0-9_-]+$`

#### Scenario: Two rows with the same code

<!-- @e2e exclude covered by ExampleSetDescriptorContractTest::testEveryKindOfDefectIsReported (phpunit) -->

- **GIVEN** two `regulation` objects whose `slug` is `VCA`
- **WHEN** the contract test runs
- **THEN** it reports the second one as not unique

### Requirement: A set does not re-ship a row the register seeds
An example object of a schema with its own slug pattern MUST NOT reuse a `slug` that `learniq_register.json` already seeds for that schema, because the importer matches seed objects by `uuid` and would create a second row with the same identifier. The contract test MUST report such an object.

#### Scenario: A set that ships AVG

<!-- @e2e exclude covered by ExampleSetDescriptorContractTest::testEveryKindOfDefectIsReported (phpunit) -->

- **GIVEN** the register seeds the regulation `AVG`
- **WHEN** a descriptor ships a `regulation` object with `slug` `AVG`
- **THEN** the contract test reports that the register already seeds it

### Requirement: The company and training sets carry the regulations they reference
The company set MUST ship a published, active Regulation row for every `regulationSlug` its objects carry, except the ones the register seeds, and so MUST the training set. Each row's audience MUST describe who that set actually trains: for the company, `department` scopes for VCA (`Operatie`), NEN 3140 (`Operatie/Installatie en service`, `Operatie/Werkplaats`) and the forklift certificate (`Operatie/Magazijn en logistiek`); `all-employees` for the code of conduct and information security; `board` with the `manager` and `compliance-officer` roles for NIS2; and an empty `role-specific` audience for BHV and F-gassen, whose obligation falls on designated people. The training institute obliges none of its participants, so its rows carry an empty `role-specific` audience and describe the certificate they lead to. `profile.objectCount` MUST equal the real count.

#### Scenario: Every company regulation reference resolves

<!-- @e2e exclude covered by CorporateExampleSetTest::testEveryRegulationReferenceResolves (phpunit) -->

- **GIVEN** the company set
- **WHEN** every `regulationSlug` in it is collected
- **THEN** each one is the `slug` of a Regulation row in the set, or `AVG`

#### Scenario: The company scopes drive the certification check

<!-- @e2e exclude covered by CorporateExampleSetTest::testEveryoneACertificationAppliesToHoldsItOrIsBooked (phpunit) -->

- **GIVEN** the company set's Regulation rows with a `department` audience
- **WHEN** `CorporateExampleSetTest` checks that everyone in scope holds the certificate or is booked on it
- **THEN** it reads the scopes from those rows, and they include VCA, NEN 3140 and the forklift certificate

#### Scenario: Every training regulation reference resolves

<!-- @e2e exclude covered by TrainingExampleSetTest::testEveryRegulationReferenceResolves (phpunit) -->

- **GIVEN** the training set
- **WHEN** every `regulationSlug` in it is collected
- **THEN** each one is the `slug` of a Regulation row in the set, or `AVG`

### Requirement: The training set writes its items as QTI 2.1
Every item in the training example set MUST carry QTI 2.1 markup in the `imsqti_v2p1` namespace, in the form the app's item editor writes: an `assessmentItem` with a `responseDeclaration`, and a `choiceInteraction` of `simpleChoice` options. No item MUST carry QTI 3.0 markup. The app's own choice reader MUST find every option of every item, with the correct answer among them.

#### Scenario: Reading a training item

<!-- @e2e exclude covered by TrainingExampleSetTest::testEveryItemIsQti21TheAppCanRead (phpunit) -->

- **GIVEN** the training set's item "BHV kennistoets, vraag 1"
- **WHEN** the app's choice reader reads its `qtiBody`
- **THEN** it finds three options, one of which is the item's correct response

### Requirement: A second example set does not duplicate a regulation code
Before a shipped example set is imported, the app MUST leave out each row of the `regulation` bucket whose code (`slug`) already exists in the learniq register under a different uuid. A row whose code exists under its own uuid MUST be kept. When the existing rows cannot be read, every row MUST be kept and the import MUST go on.

#### Scenario: The training set after the company set

<!-- @e2e exclude covered by SharedCodeFilterTest::testTrainingAfterTheCompanySetSkipsVcaAndNis2 (phpunit) -->

- **GIVEN** the company set is loaded, with its own VCA and NIS2 rows
- **WHEN** the training set is loaded
- **THEN** its VCA and NIS2 rows are left out, its other regulations are imported, and no other bucket changes

#### Scenario: Loading the same set again

<!-- @e2e exclude covered by SharedCodeFilterTest::testTheSameSetAgainKeepsItsRows (phpunit) -->

- **GIVEN** the training set is loaded
- **WHEN** it is loaded again
- **THEN** every one of its regulation rows is imported, so a changed row is updated

### Requirement: The wizard removes a loaded example set through OpenRegister's import jobs

The setup wizard MUST NOT offer a step that removes example data. The setup action `remove-example-set` stays on the server: its action MUST remove the example set stored as the wizard's answer by calling OpenRegister's `ConfigurationService::softDeleteAppImports()` with that set's import app id: `learniq.profile.<id>` for a shipped set, `learniq.demo` for the generated one. The call MUST be duck-typed: when the method does not exist, the action MUST NOT fail silently and MUST answer `success: false` with the `occ` command that removes the set instead (`php occ learniq:example-set:remove <id> --apply` for a shipped set). When no set was loaded (no answer, or "None"), or no import job was recorded, the action MUST say so and remove nothing. When OpenRegister reports errors, the action MUST answer `success: false`, name the count, and name `occ openregister:objects:purge --import-job <id>` to finish. A successful removal MUST keep the load step answered, so the wizard does not reopen.

#### Scenario: The wizard has no removal step
<!-- @e2e exclude covered by setupSteps.test.mjs 'the wizard has no removal step' and 'welcome, then the example-set offer, then segment and done (gate 100)' (node: the steps are welcome, example data, kind of organisation and done, and none starts with `remove-`) -->

- **GIVEN** the setup wizard as the manifest declares it
- **WHEN** an administrator goes through it
- **THEN** its steps are welcome, example data, kind of organisation and done, and none removes data

#### Scenario: Removing the company set
<!-- @e2e exclude partly covered by SetupControllerTest::testRemovingTheLoadedSetReportsTheTrashedCount and testAPerSetStepRemovesThatSet, ExampleSetLoaderTest::testRemoveDone (phpunit: posting `remove-example-set` removes the loaded set once and answers how many objects moved to the trash). The call of `softDeleteAppImports` is behind the profile service, which these tests replace. -->
- **GIVEN** the wizard loaded the company set and OpenRegister records one import job for `learniq.profile.corporate`
- **WHEN** an administrator posts the `remove-example-set` action
- **THEN** `softDeleteAppImports('learniq.profile.corporate')` is called once
- **AND** the answer says how many objects moved to the trash

#### Scenario: An OpenRegister without the method

<!-- @e2e exclude covered by SetupControllerTest::testWithoutTheMethodTheAnswerNamesTheOccCommand (phpunit) -->

- **GIVEN** OpenRegister's ConfigurationService has no `softDeleteAppImports`
- **WHEN** an administrator posts the `remove-example-set` action for the company set
- **THEN** the answer is `success: false` and names `php occ learniq:example-set:remove corporate --apply`

#### Scenario: Nothing was loaded

<!-- @e2e exclude covered by SetupControllerTest::testNothingLoadedRemovesNothing (phpunit) -->

- **GIVEN** the wizard's example set answer is "None"
- **WHEN** an administrator posts the `remove-example-set` action
- **THEN** nothing is called and the answer says there is nothing to remove

### Requirement: The removal step never runs by itself
The setup status MUST report the `remove-example-set` step as done at all times, so the shared wizard neither starts it on entering the step (it auto-runs an outstanding run-action step) nor reopens itself for it (it opens while any optional step is outstanding). The step MUST run only when the admin clicks its button.

#### Scenario: Opening the wizard after loading a set
<!-- @e2e exclude covered by SetupControllerTest::testTheRemovalStepIsAlwaysDone (phpunit: after a profile is loaded, and in the other stored states, `steps.remove-example-set.done` is true) -->
- **GIVEN** an example set was just loaded
- **WHEN** the setup status is read
- **THEN** `steps.remove-example-set.done` is true

### Requirement: Only an administrator or an administration manager chooses the kind of organisation
The wizard's segment answer MUST be written to `LearniqSettings.segment` only when the current user is in the `admin` or the `administration-managers` group, the groups the lane brief assigns to the segment. Any other caller MUST get a 403 with a reason, and nothing MUST be written.

#### Scenario: A delegated admin outside both groups

@e2e tests/e2e/example-sets-segment-groups.spec.ts
<!-- @e2e exclude covered by SetupControllerTest::testTheSegmentIsRefusedOutsideTheTwoGroups (phpunit) -->
- **GIVEN** a user who may open the setup wizard but is in neither group
- **WHEN** they post `segment: corporate`
- **THEN** the answer is 403 and `setSegment` is not called

#### Scenario: An administration manager

@e2e tests/e2e/example-sets-segment-groups.spec.ts
<!-- @e2e exclude covered by SetupControllerTest::testAnAdministrationManagerChoosesTheSegment (phpunit) -->
- **GIVEN** a user in `administration-managers`
- **WHEN** they post `segment: po`
- **THEN** the segment is written with them as the one who set it

### Requirement: The register seeds reference rows only
`lib/Settings/learniq_register.json` MUST NOT carry example rows in `components.objects`. It MAY seed shared reference rows that the example sets point at by code (the `regulation` `AVG`). Learners, staff, courses, cohorts, programmes, enrolments and every other example row MUST live in a set under `lib/Settings/profiles/`, so an install holds only the set its admin picked, or nothing.

#### Scenario: A clean primary school install holds no company rows

<!-- @e2e exclude covered by ExampleSetPoRowsTest::testThePrimarySchoolSetHoldsNoCompanyRows (phpunit) -->

- **GIVEN** a clean install where the admin loads only the primary school set
- **WHEN** the admin opens the courses, cohorts and learners lists
- **THEN** every row belongs to the primary school set
- **AND** there is no NIS2, AVG or BIO2 course, no "All Employees 2026" cohort and no learner Anna or Bram

### Requirement: The example portal offers the sign-in modes its audiences need

The portal learniq provisions for an example set MUST declare the sign-in modes the audiences in that set use: `nextcloud` where the set has pupils, workplace trainers or external assessors, and `digid` where it has guardians. Re-provisioning MUST NOT overwrite the modes of a portal that already exists, because a school may have chosen its own.

#### Scenario: A school with pupils and BPV
- GIVEN the mbo example set is loaded on a fresh instance
- WHEN its portal is provisioned
- THEN the portal offers `digid` and `nextcloud`
- @e2e exclude asserted on the provisioner, from the caller

#### Scenario: A portal the school already changed
<!-- @e2e exclude covered by ExamplePortalProvisionerTest::testOnlyAChosenModeListLogsWhatItLacks (phpunit) -->
- GIVEN a portal that offers only `digid`, chosen by the school
- WHEN the set is loaded again
- THEN its modes are left exactly as they are

### Requirement: A test suite never edits a portal's sign-in modes

An e2e suite MUST NOT write a portal's `authentication.modes`. Where a suite needs a mode the portal does not offer, it MUST skip with a reason naming the portal and the mode.

#### Scenario: The instance does not offer the mode
- GIVEN a portal that offers only `digid`
- WHEN the pupil suite runs against it
- THEN it skips, naming the portal and the mode it needs
- @e2e exclude the skip is the suite's own behaviour, asserted by reading its result

### Requirement: Each example set is the school its portal was designed for

The curated example sets MUST carry the schools of the four portal designs: po MUST be "Basisschool De Wilgenboom", vo MUST be "Zuiddrecht College", mbo MUST be "Esdoornveen" and training MUST be the "Warmtepompacademie", each in the fictional town of Zuiddrecht. Each set MUST contain the people its design names, with the dates and numbers its boards show, pinned to Monday 5 October 2026. A number on a board MUST come out of the data (an average from its grade entries, an hours total from its hour weeks), not from a stored copy that disagrees with them.

#### Scenario: The po set holds the Hulstkamp family's autumn
- **GIVEN** a fresh instance
- **WHEN** the operator loads the po set
- **THEN** Fatima Hulstkamp is the guardian of Vera (Groep 7, po-leerkracht-09) and Sami (Groep 4, po-leerkracht-07)
- **AND** Sami has an undecided absence report for 5 October 2026 reading "Sami heeft buikgriep", marked by his teacher at 8.12
- **AND** for school year 2026-2027 Vera has 1 day absent and 1 late arrival of 10 minutes, Sami 2 days absent
- **AND** Vera's parent-evening time is Thursday 29 October 2026 18.00 to 18.10, acknowledged
- @e2e exclude seed data with no screen of its own, covered by PHPUnit `PrimarySchoolExampleSetTest::testTheWilgenboomStoryIsInTheData`; the portal screens over it are checked by `tests/e2e/portal-design/wilgenboom.spec.ts`

#### Scenario: The vo set holds Noor Bakker's Monday
- **GIVEN** a fresh instance
- **WHEN** the operator loads the vo set
- **THEN** Zuiddrecht College has a pupil Noor Bakker in class H4b with seven sessions on 5 October 2026, of which lesson 3 has a room change and lesson 7 is cancelled
- **AND** her wiskunde A grade entries 6,1 (weight 1), 4,7 (weight 3) and 5,8 (weight 1) average 5,2
- @e2e exclude seed data, covered by PHPUnit `SecondarySchoolExampleSetTest`

#### Scenario: The mbo set holds Milan de Groot's placement
- **GIVEN** a fresh instance
- **WHEN** the operator loads the mbo set
- **THEN** Esdoornveen has a student Milan de Groot in Mechatronica niveau 4 (crebo 25743) with a placement at Bakker Techniek BV whose agreed hours are 480
- **AND** his hour weeks give 96 hours approved, 16 waiting and 8 returned
- @e2e exclude seed data, covered by PHPUnit `VocationalCollegeExampleSetTest`

#### Scenario: The training set holds Jansen Installatietechniek's enrolments
- **GIVEN** a fresh instance
- **WHEN** the operator loads the training set
- **THEN** the Warmtepompacademie has Tom Verbeek, Youssef El Amrani and Sanne Kok enrolled for "F-gassen: herhaling en examen" on 8 October 2026, and Youssef has no birth date
- **AND** their F-gassen certificates expire on 30 November 2026
- @e2e exclude seed data, covered by PHPUnit `TrainingExampleSetTest`

#### Scenario: Reloading a renamed set moves no stored object
- **GIVEN** an instance that loaded the po set before this change
- **WHEN** the operator loads the po set again
- **THEN** every object keeps its uuid and slug, the story objects are added, and `occ learniq:example-set:remove po` still removes exactly the set's objects
- @e2e exclude covered by `python3 scripts/example-sets/po.py --check` and PHPUnit `ExampleSetDescriptorContractTest`

### Requirement: An administrator removes a loaded example set on the admin page

learniq's admin settings page MUST show an Example data section that lists every loaded example set (`example_sets_loaded`) by its label, read through the admin-only `GET /api/setup/example-sets`. Each set MUST have its own Remove button. A click MUST ask for confirmation first, and only a confirmation MUST post `POST /api/setup/action/remove-example-set-<id>`, which moves the set's objects to OpenRegister's trash. The section MUST show the answer's message as a success or an error, and MUST read the list again, so a set removed without errors disappears and a set with errors stays. With no set loaded, the section MUST say so.

#### Scenario: Removing the company set (administrator removes a loaded example set on the admin)
@e2e tests/e2e/example-sets-ui.spec.ts
<!-- @e2e exclude partly covered by exampleSetRemoval.test.mjs 'a removal posts the per-set setup action, not the occ hard delete' and 'the question names how many objects go to the trash when the list says so' (node: the confirmed removal posts to `remove-example-set-corporate`, and the question names the object count). The click on the page itself is not run. -->

- **GIVEN** the company and training sets are loaded
- **WHEN** the administrator clicks Remove next to "Company" and confirms
- **THEN** `POST /api/setup/action/remove-example-set-corporate` is sent
- **AND** the question before the confirmation named how many objects go to the trash
- **AND** only the training set is still listed

#### Scenario: The administrator changes their mind
<!-- @e2e exclude covered by exampleSetRemoval.test.mjs 'nothing is posted when the admin cancels or closes the question' (node: a cancelled or closed question posts nothing and answers `cancelled`). That the set stays listed on the page is not asserted. -->

- **GIVEN** the company set is loaded
- **WHEN** the administrator clicks Remove and cancels the question
- **THEN** nothing is posted and the set stays listed

#### Scenario: Nothing loaded
<!-- @e2e exclude partly covered by SetupControllerTest::testTheAdminPageListsNothingWhenNothingWasLoaded (phpunit: the admin list answers no sets when none was loaded). That the Example data section prints the sentence is the section's, not asserted here. -->

- **GIVEN** no example set was loaded
- **WHEN** the administrator opens the admin page
- **THEN** the Example data section says no example set is loaded

### Requirement: Loading an example set gives its school a themed portal

When portaliq is installed, loading an example set MUST leave its school with a portal in portaliq whose `theme` is the matching thematiq example set: po `example-basisschool`, vo `example-voortgezet`, mbo `example-college`, he `example-college`, training `example-opleider`, corporate `example-opleider`. The portal MUST be found by its slug (po `wilgenboom`). A missing portal MUST be created with `status: published`. An existing portal without a theme MUST get the example theme and keep every other field. A portal whose theme is set MUST NOT be changed. Without portaliq nothing MUST be read or written. A failure to write the portal MUST NOT fail the import of the set.

#### Scenario: A set whose school has no portal gets a new themed one
- **GIVEN** portaliq is installed and no portal has the slug `vaartveld`
- **WHEN** the operator loads the vo set
- **THEN** a published portal `vaartveld` titled "Mijn Zuiddrecht" exists with theme `example-voortgezet`, or with `vaartveld` when thematiq ships that set (example-portal-declares-its-site)
- @e2e exclude a write through OpenRegister with no screen of its own, covered by PHPUnit `ExamplePortalProvisionerTest::testAFreshLoadWritesTheSiteAndASecondLoadWritesNothing` (created, published, titled, fallback theme) and `ExamplePortalProvisionerTest::testThePortalGetsTheDesignedThemeWhenThematiqShipsIt`

#### Scenario: An existing portal without a theme gets the example theme
- **GIVEN** the hand-made portal `wilgenboom` with no theme
- **WHEN** the operator loads the po set, or runs `occ learniq:example-set:portal po`
- **THEN** `wilgenboom` has theme `example-basisschool` and keeps its title, authentication and organisation
- @e2e exclude covered by PHPUnit `ExamplePortalProvisionerTest::testAnUnthemedPortalGetsTheThemeAndKeepsItsFields`; the themed page itself is portaliq's to test

#### Scenario: A theme an administrator chose is kept
@e2e exclude partly covered by tests/Unit/Portal/ExamplePortalProvisionerTest.php::testAnExistingPortalKeepsItsChoicesAndGetsWhatIsEmpty (phpunit: a portal with the theme rijkshuisstijl keeps it when the po set is loaded again, and is updated in place, not duplicated) and ::testAFreshLoadWritesTheSiteAndASecondLoadWritesNothing (a second load of a complete portal writes nothing). A portal with an empty setting still gets that setting filled in, so "nothing is written" holds only when nothing is empty.
- **GIVEN** portal `wilgenboom` with theme `rijkshuisstijl`
- **WHEN** the operator loads the po set again
- **THEN** the theme stays `rijkshuisstijl` and nothing is written

#### Scenario: Without portaliq loading a set writes no portal

<!-- @e2e exclude covered by ExamplePortalProvisionerTest::testWithoutPortaliqNothingIsReadOrWritten (phpunit) -->
- **GIVEN** portaliq is not installed
- **WHEN** the operator loads the po set
- **THEN** the set is imported, one log line says the set gets no portal, and OpenRegister is not asked for a portal

#### Scenario: A school setup without portaliq loads its set cleanly
- **GIVEN** portaliq (and buildiq) are not installed, as in the education demo without the school portal
- **WHEN** the operator runs `occ learniq:example-set:load vo`
- **THEN** the command exits 0, its output says `Portal vaartveld: skipped, portaliq is not installed; the rest of the set works without it` and `Portal accounts: skipped, portaliq is not installed.`, and the staff accounts are still created
- @e2e exclude covered by PHPUnit `ExamplePortalProvisionerTest::testTheSummaryLineNamesEveryPart` and `ExampleSetLoadCommandTest::testDescribeGrantsWordsEachOutcome`; checked live on Nextcloud 34 with PostgreSQL 16

### Requirement: The primary school set has a record for every drawn detail page

The po example set MUST contain an aanmelding in an open admissions round, an issued certificate of one of its pupils, an assessment item in an item bank, a peer review by a pupil other than the one who handed in, and a lesson delivered as cmi5, each with a fixed uuid in the set's namespace.

#### Scenario: The certificate page opens
<!-- @e2e tests/e2e/example-sets-ui.spec.ts; the record by WilgenboomDetailRecordsTest::testTheCertificateBelongsToAPupil (phpunit) -->

- **GIVEN** the po set is loaded
- **WHEN** a user opens `/credentials/ee010025-0000-4000-8000-000000000001`
- **THEN** the page shows the verkeersdiploma of a groep 8 pupil

#### Scenario: The peer review page opens
<!-- @e2e tests/e2e/example-sets-ui.spec.ts; the record by WilgenboomDetailRecordsTest::testThePeerReviewIsByAnotherPupil (phpunit) -->

- **GIVEN** the po set is loaded
- **WHEN** a teacher opens the peer review `ee010028-0000-4000-8000-000000000001` of its assignment
- **THEN** the review names a reviewer who is not the pupil who handed in

### Requirement: The primary-school set has a guardian with two children

The po example set MUST give guardian Fatima Hulstkamp a second child, Sami Hulstkamp, enrolled in a groep 3 cohort of De Wilgenboom, beside Vera. Sami MUST share Vera's `guardianRefs`. He MUST have attendance, a summary for the current school year and at least one published grade, so the overview of `site-guardian-portal-design` has something to show for him.

#### Scenario: The child switcher has two children

<!-- @e2e exclude covered by ExampleSetPoRowsTest::testTheGuardianOfTheHulstkampsHasTwoChildren (phpunit) -->

- GIVEN the po example set loaded
- WHEN guardian Fatima Hulstkamp signs in on the Wilgenboom site
- THEN her overview offers Vera and Sami

#### Scenario: The set still loads and removes cleanly
- GIVEN the po set with Sami added
- WHEN the set is checked and loaded
- THEN `python3 scripts/example-sets/po.py --check` passes and every row passes its schema
- @e2e exclude descriptor contract; covered by ExampleSetDescriptorContractTest

### Requirement: The secondary school set holds the records the 3HV-B boards draw

The vo example set MUST hold, for class 3HV-B, the pupils Daan Visser, Julia Peters and Lucas van Dijk with an active enrolment in the class; Daan's care note and support request; Julia's concept grade for Nederlands; Lucas's unexcused absence at Nederlands; a Biologie test open to take on the reference day, a published one not yet open and a closed Nederlands test; the assignment Betoog schrijven with its submissions and marks; and, for the school, an admission after the intake in a 2027-2028 round, an own 8-hour attendance threshold, a bilingual course and the Meldcode regulation. The records MUST be added after every other object without a random draw, so no existing uuid moves.

#### Scenario: A fresh load carries the board records
- **GIVEN** a fresh instance
- **WHEN** the operator loads the vo set
- **THEN** Daan Visser's dossier holds the care note of 2 October, Julia Peters has a concept 8,2 for Nederlands, Lucas van Dijk is unexcused absent at Monday's Nederlands, 3HV-B has an open Biologie test, and Betoog schrijven has 14 handed-in submissions
- @e2e exclude covered by PHPUnit `SecondarySchoolBoardRecordsTest` and the generator check (`scripts/example-sets/vo.py --check`)

### Requirement: The secondary school set holds the lesson, the Wednesday and the shared courses the pupil boards draw

The vo example set MUST hold a published course Biologie leerjaar 3 havo/vwo with ten lessons, its own group and an active enrolment in that group for every pupil of 3HV-B, whose third lesson carries a reading block, a video block, a quiz block and an assignment block that point at rows of the set. On Wednesday 7 October 2026, 3HV-B MUST have a cancelled Frans lesson in the 6th hour and a mentor hour in another room in the 7th, and its Biologie lesson that day MUST point at the third lesson. The set MUST hold three shared course packages, each with a course and lessons to install. The records MUST be added after every other object without a random draw, so no existing uuid moves.

#### Scenario: A fresh load carries the lesson, the Wednesday and the store
<!-- @e2e exclude not driven: this needs a fresh instance loading the vo set, then three reads (lesson 3 content, the week's timetable, the store page with registry_url local); no test performs the load and the three reads together -->
- **GIVEN** a fresh instance
- **WHEN** the operator loads the vo set
- **THEN** Fenna de Jong opens lesson 3 of Biologie leerjaar 3 havo/vwo and sees its reading text, video, quiz and assignment
- **AND** her timetable for the week of the load shows Frans cancelled and the mentor hour moved on the Wednesday
- **AND** with `registry_url` set to `local` the store page lists three shared courses

### Requirement: The homes mark the lead photo, and Esdoornveen invites training companies with links

The po, vo and mbo homes MUST mark where the lead news photo goes with the board's words. Esdoornveen's home MUST offer training companies a card with the links "Inloggen als leerbedrijf" and "Leerbedrijf worden", not a second sign-in card.

#### Scenario: Esdoornveen's home
@e2e tests/e2e/example-set-mbo-esdoornveen-home.spec.ts
- **GIVEN** the mbo set loaded on a fresh instance
- **WHEN** a visitor opens Esdoornveen's home
- **THEN** one dark sign-in card shows (Mijn Esdoornveen), and "Voor leerbedrijven" is a light card with two links
- @e2e exclude covered by PHPUnit `ExamplePortalDeclarationsTest::testTheHomesMarkTheLeadPhotoAndInviteCompaniesWithLinks`: one sign-in card and the "Voor leerbedrijven" link card with its two links, read from the declaration; how the card is painted is a portaliq board check

### Requirement: The board checks run against any instance that loaded the sets

The board checks in `tests/e2e/portal-design/` MUST run against an instance that loaded the four example sets, without edits. Admin requests MUST send their credentials without waiting for a challenge. A text check MUST pass only on a visible match. The sign-in step MUST use the Nextcloud sign-in button the portal declares. Signed-in pages MUST be opened at the route portaliq gives them (`/mijn/<app>/<page>`). With `PORTAL_DESIGN_EXTERNAL_STUB=1` a sign-in test MUST use the stub broker that already answers at the issuer instead of starting its own.

#### Scenario: The suite runs on the proof instance as checked in
- **GIVEN** an instance that loaded po, vo, mbo and training, with a long-lived DigiD stub at the issuer
- **WHEN** the operator runs `PORTAL_DESIGN_EXTERNAL_STUB=1 npx playwright test -c tests/e2e/portal-design.config.ts`
- **THEN** the admin calls are answered, the sign-in reaches the account pages, and every failure names the portal, not the test
- @e2e exclude this requirement is about the e2e suite itself; it is checked by running `tests/e2e/portal-design/`

### Requirement: A school's menu and search show what its board shows

The vo portal MUST leave the BPV hours page (`learniq:studentHourWeeks`) out of its pupils' menu. The po portal's search MUST search its news.

#### Scenario: Noor's menu
@e2e tests/e2e/portal-design/vaartveld.spec.ts
- **GIVEN** Noor, a pupil at Vaartveld College
- **WHEN** she opens Mijn Vaartveld
- **THEN** her menu has no "BPV en uren"
- @e2e exclude covered by PHPUnit `ExamplePortalDeclarationsTest::testEverySchoolPortalLeavesOutTheCaseItems`: the vo declaration leaves `learniq:studentHourWeeks` out of the resident menu and the mbo one keeps it

### Requirement: The training set holds the employer's story

The training set MUST seed Jansen Installatietechniek BV as a `client-organisation` with its four employees pointing at it, and the bookings I-2026-0377, I-2026-0412, I-2026-0425 and I-2026-0431 with their participants' enrolments, carrying exactly the readable copies and status the server would derive. The training portal declaration MUST give Linda Jansen (`training-contactpersoon-007`) a Nextcloud account.

#### Scenario: The seeded bookings agree with the server
- **GIVEN** the training set
- **WHEN** EmployerBookingFacts derives each seeded booking
- **THEN** every derived field equals the seeded one, and the statuses are completed, waiting-for-you, confirmed and received
- @e2e exclude seed check, covered by PHPUnit `EmployerBookingFactsTest::testTheSeededBookingsAgreeWithTheServer`

### Requirement: A load moves every date to the week it runs in

Loading an example set MUST move every date of the set by the whole weeks between Monday 5 October 2026 and the Monday of the week the load runs in (Europe/Amsterdam). This covers ISO dates, ISO date-times, ISO weeks, Dutch day-month phrases and day-month-year numbers, in the seed objects and in the portal's pages and news. A date-time MUST keep its weekday and its wall-clock time. A value without a date MUST NOT change.

#### Scenario: A load three weeks after the boards' week
<!-- @e2e exclude covered by ExampleSetDatesTest::testTheAppliedOffset, DemoDatesTest::testTheOffsetIsWholeWeeksToTheLoadsMonday, DemoDatesTest::testEveryKindOfDateMovesAndNothingElse (phpunit) -->
- **GIVEN** the vo set and a load on Thursday 22 October 2026
- **WHEN** the operator loads it
- **THEN** Noor's lessons of Monday 5 October are on Monday 19 October at the same times, and a lesson titled "maandag 5 oktober 2026" reads "maandag 19 oktober 2026"

### Requirement: A reload in another week moves what exists, and a reload in the same week writes nothing

The load MUST remember the offset each set carries. A load in another week MUST first move the set's existing objects, and its portal's declared pages and news, by the difference, then import what is missing. A load in the same week MUST move nothing. A set loaded before offsets were kept MUST count as offset 0.

#### Scenario: A reload two weeks later
- **GIVEN** the po set loaded with offset 7
- **WHEN** the operator loads it again with offset 21
- **THEN** the existing objects move by 14 days before the import, and the offset 21 is remembered
- @e2e exclude covered by PHPUnit `SeedProfileServiceTest::testAReloadInALaterWeekMovesWhatExistsFirst` and `ExampleSetDatesTest`

#### Scenario: A reload in the same week

<!-- @e2e exclude covered by SeedProfileServiceTest::testASameWeekReloadMovesNothingThatExists (phpunit) -->

- **GIVEN** the po set loaded this week
- **WHEN** the operator loads it again
- **THEN** no existing object is written

### Requirement: Noor has a timetable on every school day of the story week

The vo example set MUST give H4b lessons on every school day of the story week, Monday to Friday, so a pupil's "Je rooster vandaag" is never empty on a school day after the load moves the week.

#### Scenario: Noor on a Thursday
<!-- @e2e exclude not driven: tests/e2e/vo-pupil-flows.spec.ts 'a. her overview shows her homework, today first, and today's lessons' checks the "Je rooster vandaag" heading and lesson titles for the pupil Noa, on the day the test runs; no test opens the overview as Noor on a Thursday -->
- **GIVEN** the vo set is loaded this week
- **WHEN** Noor opens her overview on Thursday
- **THEN** "Je rooster vandaag" lists that day's lessons

### Requirement: The install guide names every step a fresh portal install needs

The installation guide MUST name, in order, the steps that make a loaded school set a working portal: the loads, `occ maintenance:repair` with cron, the portal's organisation, the organisation's DigiD and eHerkenning issuer, and that a second load after the organisation gives the learners their portal accounts.

#### Scenario: An operator follows the guide on a fresh instance
- **GIVEN** a fresh instance with openregister, thematiq, portaliq and learniq enabled
- **WHEN** the operator follows "Example portals: load a set from the command line" in `docs/installation.md`
- **THEN** every step portal proof run 1 had to work out by hand is in the guide
- @e2e exclude documentation only

### Requirement: Loading a set gives its declared learners a portal account

A declared account with a `portal` entry MUST get, on load, an active portal account for the `nextcloud` sign-in of its set's portal, with that audience and the declared claims, through portaliq's events and never through portaliq's register. An account that already has the audience, the active status and every declared claim MUST be kept without any request to portaliq. Without an organisation on the portal the account MUST wait and the load MUST say so. A portaliq without the Nextcloud provisioning MUST be asked nothing. A refusal MUST be reported with its reason and MUST NOT be followed by a claim.

#### Scenario: Tom gets his participant account once
- **GIVEN** the training set's portal `warmtepompacademie` with organisation `default-organisation`, and Tom Verbeek's Nextcloud account
- **WHEN** the operator loads the training set, then loads it again
- **THEN** the first load gives Tom an active `participant` account with `learnerRef` `ee06000c-0000-4000-8000-000000000158`, and the second load asks portaliq nothing
- @e2e exclude covered by PHPUnit `ExamplePortalAccountGrantsTest`; the sign-in itself by `tests/e2e/portal-design/warmtepompacademie.spec.ts`

### Requirement: The demo trainer gets her accounts through the load

The mbo set MUST declare a demo account for the trainer Petra Bakker of Bakker Techniek BV, with a `praktijkopleider` portal entry whose `practicalTrainerId` claim is her trainer record in the set. The load MUST give her the Nextcloud account and the portal account the same way it gives the learners theirs. A real trainer MUST keep the invitation, which completes on her first eHerkenning sign-in.

#### Scenario: Petra approves Milan's hours on a fresh install
<!-- @e2e exclude not driven: this needs a fresh instance with the mbo set loaded twice and the portal linked; tests/e2e/trainer-flows.spec.ts covers a trainer approving hours on a prepared instance, not Petra's account created by the load -->
- **GIVEN** a fresh instance where the mbo set was loaded, the portal linked to its organisation, and the set loaded again
- **WHEN** Petra signs in to Esdoornveen with her Nextcloud account
- **THEN** she sees Milan's placement and can approve his week, without any account made by hand

### Requirement: Each example set declares its portal site in one file

The po, vo, mbo and training example sets MUST each ship `lib/Settings/portals/<set>.json` naming the portal (slug, title, tagline, theme and fallback theme, sign-in modes, footer), its menus, its website pages, its news items and the accounts its pages name. Every menu link inside the site MUST point at a page the same declaration declares or at `/mijn`. Every account MUST be a person of the set and every news audience an object of the set. The copy MUST contain no em or en dashes.

#### Scenario: The four designed schools declare their sites
- **GIVEN** the shipped declarations
- **WHEN** they are read
- **THEN** po declares `wilgenboom` "Mijn Wilgenboom" with mode `digid`, vo `vaartveld` with `nextcloud` and `digid`, mbo `esdoornveen` and training `warmtepompacademie` with `nextcloud` and `eherkenning`, each with a home page, a header menu and a colophon
- @e2e exclude configuration files, covered by PHPUnit `ExamplePortalProvisionerTest::testEveryDesignedSchoolDeclaresItsSite` and `ExamplePortalDeclarationsTest`

### Requirement: Loading a set writes its declared site once

Loading an example set MUST create a missing portal with the whole declaration, and every declared menu, page and news item the portal does not have. A menu MUST be matched by position and title, a page by route, a news item by title; a match MUST NOT be written. An existing portal MUST keep every value it has and MUST only get declared values for fields that are empty, key by key inside `authentication` and `footer`. A failure MUST NOT fail the import of the set.

#### Scenario: A second load writes nothing
- **GIVEN** the po set was loaded and its site written
- **WHEN** the operator loads the po set again
- **THEN** the portal is `unchanged`, zero menus, pages and news items are created, and OpenRegister receives no write
- @e2e exclude covered by PHPUnit `ExamplePortalProvisionerTest::testAFreshLoadWritesTheSiteAndASecondLoadWritesNothing`; the rendered pages are checked by `tests/e2e/portal-design/`

#### Scenario: An existing portal keeps what was chosen

<!-- @e2e exclude covered by ExamplePortalProvisionerTest::testAnExistingPortalKeepsItsChoicesAndGetsWhatIsEmpty (phpunit) -->

- **GIVEN** portal `wilgenboom` with theme `rijkshuisstijl`, modes `digid` and `nextcloud`, and a colophon
- **WHEN** the operator loads the po set
- **THEN** the theme, the modes, the title, the organisation and the colophon stay, and the empty footer description and the mode labels are filled

#### Scenario: An edited page is never written over

<!-- @e2e exclude covered by ExamplePortalProvisionerTest::testAnEditedPageOrMenuIsKept (phpunit) -->

- **GIVEN** portal `wilgenboom` already has a page at `/` and a header menu
- **WHEN** the operator loads the po set
- **THEN** neither is written and both are counted as kept

#### Scenario: An older set's portal under the slug is left alone

<!-- @e2e exclude covered by ExamplePortalProvisionerTest::testAnOlderSetsPortalUnderTheSlugIsLeftAlone (phpunit) -->

- **GIVEN** portal `esdoornveen` titled "Ouderportaal Esdoornveen" from the old vo set
- **WHEN** the operator loads the mbo set
- **THEN** the answer is `kept-legacy` and nothing is written

### Requirement: A portal gets its designed theme and falls back when thematiq lacks it

A new portal MUST get the declaration's `theme` when the installed thematiq names that id in `token-sets.json` and ships `css/tokens/<id>.css`, and the declaration's `themeFallback` otherwise. A missing set MUST be logged and MUST NOT fail the load.

#### Scenario: Thematiq without the new set
- **GIVEN** thematiq does not ship `wilgenboom`
- **WHEN** the operator loads the po set
- **THEN** the portal gets `example-basisschool` and the answer says it is the fallback
- @e2e exclude covered by PHPUnit `ExamplePortalProvisionerTest::testAFreshLoadWritesTheSiteAndASecondLoadWritesNothing`, `testANamedSetWithoutItsTokenFileGivesTheFallback` and `testThePortalGetsTheDesignedThemeWhenThematiqShipsIt`

### Requirement: The staff a portal names have accounts with those names

`occ learniq:example-set:load <set>` MUST give every account the declaration lists a Nextcloud account whose display name is the declared one, unless `--no-accounts` is given. A missing account MUST be created with a random password that is never shown or logged. An existing account MUST be named only when its display name is empty or its user id. The account MUST join each declared group that exists; no group is created and no membership removed. The setup wizard MUST NOT create accounts.

#### Scenario: Meester Daan has his name

<!-- @e2e exclude covered by ExampleAccountProvisionerTest::testAccountsAreCreatedOrNamedAndAChosenNameIsKept and ::testThePoAndVoSetsDeclareTheStoryAccounts (phpunit) -->
- **GIVEN** a fresh instance
- **WHEN** the operator runs `occ learniq:example-set:load po`
- **THEN** account `po-leerkracht-09` exists with display name "Meester Daan" in group `instructors`, and a second run reports it as kept

### Requirement: An example account may declare its email address

An account in a portal declaration MAY declare an `email`. The load MUST write it on the account when the account has no email address of its own, and MUST keep an address the account already has. A demo uses the address to give the account a mailbox. Every declared address MUST be fictitious (an `.example` domain).

#### Scenario: Pieter Jansen gets his school address

<!-- @e2e exclude covered by ExampleAccountProvisionerTest::testADeclaredEmailIsWrittenOnlyWhereNoneIsSet and ::testThePoAndVoSetsDeclareTheStoryAccounts (phpunit) -->
- **GIVEN** a fresh instance
- **WHEN** the operator runs `occ learniq:example-set:load vo`
- **THEN** account `vo-docent-01` has email `pieter.jansen@zuiddrechtcollege.example`, and an account that already had an address keeps it

### Requirement: An example set loads from occ

`occ learniq:example-set:load <set>` MUST import the set as the setup wizard does, provision its portal and site, print what it did, and exit non-zero for an unknown set, a failed import, a failed portal or a failed account.

#### Scenario: A spin-up loads the four sets
- **GIVEN** a fresh instance with OpenRegister, portaliq and thematiq
- **WHEN** a script runs `occ learniq:example-set:load` for po, vo, mbo and training
- **THEN** each exits 0 and prints the object count, the portal status with its theme, and the menus, pages, news and accounts created
- @e2e exclude an occ command; its parts are covered by PHPUnit, the result by `tests/e2e/portal-design/`

### Requirement: The website of an example portal is public

Every example portal declaration MUST list `public` first among its sign-in modes, because portaliq serves no site content to a signed-out visitor on a portal without it. A portal that already exists keeps the mode list somebody chose; when it lacks a declared mode the load MUST name the missing modes in its answer and its log, and MUST NOT add them.

#### Scenario: A fresh portal is public
@e2e tests/e2e/portal-design/wilgenboom.spec.ts
- **GIVEN** a fresh instance
- **WHEN** the operator loads the po set
- **THEN** portal `wilgenboom` offers `public` and `digid`, and its home page is served to a visitor who is not signed in
- @e2e tests/e2e/portal-design/wilgenboom.spec.ts

#### Scenario: A chosen mode list is kept and the gap is named

<!-- @e2e exclude covered by ExamplePortalProvisionerTest::testAnExistingPortalKeepsItsChoicesAndGetsWhatIsEmpty (phpunit) -->

- **GIVEN** portal `wilgenboom` with modes `digid` and `nextcloud`
- **WHEN** the operator loads the po set
- **THEN** the modes stay as they are and the answer says the portal does not offer `public`

### Requirement: The vocational set seeds an assessor with work to read

The vocational college set MUST seed one active `ExternalAssessor`, and at least two `PortfolioShare` rows granted to that assessor, each `active` and each naming a `Portfolio` of the same set. Every share MUST carry the readable copies the server stamps on a live save: the portfolio's own title and the learner's name. The portfolios MUST belong to students who are on a placement in the set, so the assessor reads about people the rest of the set knows.

#### Scenario: The assessor has candidates
@e2e tests/e2e/example-set-mbo-assessor-candidates.spec.ts
- GIVEN the vocational set is loaded
- WHEN the assessor's portal reads the shares granted to him
- THEN he sees two candidates, each with the portfolio title and the date his access runs to

#### Scenario: The seeded rows pass the schemas that validate them

<!-- @e2e exclude covered by VocationalCollegeExampleSetTest::testTheNewRowsPassTheRealSchemas (phpunit) -->

- GIVEN the seeded assessor, portfolios, entries and shares
- WHEN each is validated against its shipped fragment
- THEN each is accepted, and a share without its portfolio is refused

### Requirement: An example set's papers carry a readable file

An example set MAY list files for the rows it loads under its descriptor key `x-example-files`: per file the row's `uuid` and `schema`, a `fileName`, and the `title` and `lines` of the page. After the import, loading the set MUST attach to each listed row that exists a one-page PDF of that title and those lines under that name, tagged `example-set`, and MUST NOT hand the list to OpenRegister's import. A row that already holds a file of that name MUST keep it, so a second load adds no file. A row the import left out MUST be counted as waiting, and a file that cannot be kept MUST be logged and counted while the set stays loaded. `occ learniq:example-set:load` MUST report the files added and kept. The po set MUST carry De Wilgenboom's "Schoolgids 2026-2027" and "Jaarkalender 2026-2027" as `school-document` records published for guardians, each with its PDF, a draft newsletter without one, and a PDF on each of Vera's and Sami Hulstkamp's report cards in `published-to-parents`.

#### Scenario: A load attaches the report PDFs and the school guide
- GIVEN the po set is loaded on an instance where none of its rows hold a file
- WHEN the load attaches the declared files
- THEN Vera's report card "Rapport 1" holds "Rapport 1, februari 2026.pdf", a PDF with her grades and her teacher's words
- AND De Wilgenboom's published "Schoolgids 2026-2027" holds "Schoolgids 2026-2027.pdf"
- AND the draft newsletter holds no file
- @e2e exclude the attach step and the data are covered by PHPUnit `ExampleSetFilesTest`, `ExamplePdfTest`, `SeedProfileServiceTest` and `PrimarySchoolExampleSetTest`; what a guardian then reads is the documents page of the portal-contribution requirement

#### Scenario: A second load adds no file

<!-- @e2e exclude covered by ExampleSetFilesTest::testASecondLoadKeepsTheFile (phpunit) -->

- GIVEN the po set was loaded and its rows hold their files
- WHEN the set is loaded again
- THEN no file is added and each declared file is reported as kept

### Requirement: The board data has a place in the schemas and in the seeds

The cohort MUST offer an optional `capacity`. The placement MUST offer optional `workdaysLabel`, `workplaceAddress`, `qualificationName` and `crebo`. A student's hours and own estimate per work process MUST live in `werkproces-progress`, a sibling of `werkproces-assessment`. These additions MUST NOT change the type, format or required list of an existing property. The example sets MUST fill them from the boards, and every seeded row MUST validate against the shipped schema fragment.

#### Scenario: A fresh load carries the board's data
- **GIVEN** a fresh instance
- **WHEN** the operator loads the mbo and training sets
- **THEN** the F-gassen course date has 4 places, Milan's placement names his workdays and crebo 25743, and his six work processes carry their hours
- @e2e exclude covered by PHPUnit `BoardDataSchemaAdditionsTest` (the real seed payloads against the real schema fragments) and the generator checks (`scripts/example-sets/*.py --check`)

### Requirement: A set may declare events and a news item may name one

An example set's portal declaration MAY list `events`, each a portaliq `schoolEvent`. Loading the set MUST write each declared event that does not exist yet, matched by title, as `published`, and MUST NOT write over an event that exists. A declared news item MAY name an event by its title in `event`; the load MUST write that event's id as the item's `eventRef` and MUST NOT write the `event` key. The events' dates MUST move with the load week like the pages and news.

#### Scenario: the vo set publishes the evening with its event
<!-- @e2e exclude covered by ExamplePortalContentEventsTest::testAFirstLoadWritesTheEventAndTheNewsItemNamesIt (phpunit) -->
- GIVEN the vo set declares the event "Informatieavond profielkeuze, klas 3" and a news item that names it
- WHEN the set is loaded on a portal without them
- THEN the event is written once, published, with `rsvpBy` guardian and learner and seats asked
- AND the news item carries the event's id as `eventRef` and no `event` key

#### Scenario: a second load writes no second event

<!-- @e2e exclude covered by ExamplePortalContentEventsTest::testASecondLoadKeepsTheEvent (phpunit) -->

- GIVEN the event exists
- WHEN the set is loaded again
- THEN no event is written and the load reports it as kept

#### Scenario: a news item names an event that is not there

<!-- @e2e exclude covered by ExamplePortalContentEventsTest::testANewsItemNamingAMissingEventIsWrittenWithoutAReference (phpunit) -->

- GIVEN a news item names an event the set does not declare
- WHEN the set is loaded
- THEN the item is written without `eventRef` and without `event`

### Requirement: The portal declarations follow their boards

Each portal declaration MUST give the footer one Contact column, from `footer.contact`, and no footer menu named "Contact". Every school hero MUST declare `variant: plain`, and a hero with a search box MUST declare `headingVisible: true`. A banner MUST be the notice strip: `kind: notice`, a lead, `band: true`, not closable. On the po and vo home pages the sign-in card and the calendar MUST stand beside the news, the calendar right under the card. The content page that explains how to report absence (po, vo, mbo) or enrol staff (training) MUST open with its title as a level-1 `nlHeading`, put its side list at the top of the right column, keep every other block in the left 8 columns, and show its table `boxed`. The mbo home MUST show "Kies je richting" over four cards. No school board shows portaliq's own case, task or access items, so every school portal MUST declare `residentMenu.leaveOut: [cases, tasks, access]`. The academy hero MUST hold its course days as an `nlEventList` aside that reads the portal's own catalogue, with the authored days as a fallback; the Esdoornveen hero MUST mark its photo with `asideImage`.

#### Scenario: A fresh load renders one footer Contact column and one page title
@e2e tests/e2e/portal-design/wilgenboom.spec.ts
- **GIVEN** a fresh instance
- **WHEN** the operator loads the po set
- **THEN** the footer has one Contact column and the page opens with "Uw kind afwezig melden" as its level-1 heading
- @e2e exclude covered by PHPUnit `ExamplePortalDeclarationsTest::testTheDeclarationsFollowTheBoards`: the declaration has `footer.contact` and no Contact footer menu, and the page opens with its title as a level-1 `nlHeading`

### Requirement: An example portal may bind the instance's default organisation

A portal declaration MAY say `bindsDefaultOrganisation: true`. Loading the set MUST then write the slug of the instance's default organisation (the organisation the set's rows carry) as the portal's `organisation`, on a new portal and on a stored portal whose `organisation` is empty, so the same load gives the declared learners their portal account. A portal whose `organisation` is set MUST keep it. A declaration without the key, or an instance whose default organisation cannot be resolved, MUST leave the portal unbound, as before. The vo set (Zuiddrecht College, portal `vaartveld`) declares it.

#### Scenario: one load binds the vo portal and gives its pupil a portal account
- **GIVEN** a fresh instance with portaliq installed
- **WHEN** the operator runs `occ learniq:example-set:load vo` once
- **THEN** portal `vaartveld` carries the default organisation's slug and the load reports its declared pupil's portal account as given
- @e2e exclude provisioning step, covered by PHPUnit `ExamplePortalProvisionerTest::testAPortalThatBindsTheDefaultOrganisationGetsItOnce`

#### Scenario: an operator's organisation is kept
- **GIVEN** portal `vaartveld` is bound to another organisation
- **WHEN** the set is loaded again
- **THEN** the portal keeps that organisation
- @e2e exclude provisioning step, covered by PHPUnit `ExamplePortalProvisionerTest::testOnlyAnEmptyOrganisationIsFilledAndOnlyWhenAsked`

### Requirement: The po set holds what the guardian boards show

The po example set MUST hold a gym lesson for groep 7 on the story's day at 13.15 uur, in the gym, on the gym course, so a child card and the child page can say "Gym om 13.15 uur". The photographer's event MUST read "In de ochtend, voor het uitje.", as the Detail board.

#### Scenario: Vera's group has gym on the story's day

<!-- @e2e exclude covered by ExampleSetPoRowsTest::testGroupSevenHasGymAtQuarterPastOneInTheGymzaal (phpunit) -->

- **GIVEN** the po set is loaded in the week of its story
- **WHEN** the guardian's child page reads groep 7's sessions of today
- **THEN** one of them is "Gym" from 13.15 to 14.00 uur in the Gymzaal

### Requirement: The child page says where the child is today and what comes next

The guardian's child page MUST open, under its two buttons, with a line from the child card's own status and the first lesson of the child's groups that starts later today: "Vera is vandaag op school. Om 13:15 uur heeft Vera Gym." A lesson MUST carry the pupils of its group (`learnerRefs`, stamped by the server as on an assignment, never projected), so the guardian reads only her own children's lessons.

#### Scenario: Thursday morning
<!-- @e2e exclude partly covered by tests/Unit/Portal/ParentRecordPageTest.php::testMyChildrenIsTheRecordPageOfEachChild (phpunit): the page block's template {givenName} {today}. At {nextTime} {givenName} has {nextTitle}. is pinned; the loaded set's Thursday data and the rendered sentence at 10:00 are not driven -->
- **GIVEN** the po set is loaded and no absence report covers Vera today
- **WHEN** Fatima opens Vera's page at 10:00 on the story's day
- **THEN** it reads "Vera is vandaag op school. Om 13:15 uur heeft Vera Gym."
