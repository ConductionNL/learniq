## ADDED Requirements

### Requirement: A pupil is addressed with je

Every Dutch string of the pupil's and student's portal MUST address her with "je", never "u" or "uw".

#### Scenario: Milan reports an absence
- **GIVEN** Milan reads his portal in Dutch
- **WHEN** he opens the absence form
- **THEN** it reads "Eerste dag dat je afwezig bent", not "u"
- @e2e exclude covered by PHPUnit `PupilWordingTest::testThePupilReadsJe`

### Requirement: A guardian says when in one question

The guardian's absence form MUST ask "Wanneer?" once, filling both `dateFrom` and `dateTo`: its `dateFrom` field is a named-days question that names `dateTo` as its `rangeEnd` (portaliq REQ-SDR-001). A one-day answer MUST send that day as `dateTo` as well, so the register's required last day is met without a listener; for the kind `illness` the last day MUST stay open (`openEndWhen`), so the child can be reported better later. The reason field stays. The open-end rule MUST NOT be translated: its values are answers the site compares.

#### Scenario: Sami is at the dentist today
- **GIVEN** his mother opens the absence form on Monday 5 October 2026
- **WHEN** she picks Sami, "Vandaag" under "Wanneer?" and "Dokter of tandarts"
- **THEN** the report is sent with `dateFrom` and `dateTo` both 5 October 2026
- @e2e exclude covered by PHPUnit `GuardianSitePagesTest::testTheGuardianSaysWhenInOneQuestion` (the form's declaration) and portaliq `node --test tests/date-range-answer.spec.mjs` (what a one-day answer sends); the live walk is T5

#### Scenario: Sami is ill and not better yet
- **GIVEN** the same form
- **WHEN** she picks "Vandaag" and "Ziek"
- **THEN** the report is sent without a last day
- @e2e exclude covered by PHPUnit `GuardianSitePagesTest::testTheGuardianSaysWhenInOneQuestion` and `PortalLabelTranslatorTest::testARangeOpenEndIsNotTranslated`, and portaliq `node --test tests/date-range-answer.spec.mjs`
