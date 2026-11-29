## ADDED Requirements

### Requirement: A pupil is addressed with je

Every Dutch string of the pupil's and student's portal MUST address her with "je", never "u" or "uw".

#### Scenario: Milan reports an absence
- **GIVEN** Milan reads his portal in Dutch
- **WHEN** he opens the absence form
- **THEN** it reads "Eerste dag dat je afwezig bent", not "u"
- @e2e exclude covered by PHPUnit `PupilWordingTest::testThePupilReadsJe`

### Requirement: A guardian answers one question for when her child is absent

The guardian's absence form MUST ask the first and the last day of the absence as one question, "Wanneer?", through portaliq's date range answer (`rangeEnd: dateTo` on `dateFrom`). A named day MUST answer both days; "Tot mijn kind weer beter is" MUST start today and leave the last day empty, which the register accepts for an illness only; "Een andere dag" MUST open a first and a last day. The reason field MUST stay. A portaliq without the date range answer MUST still ask both days apart.

#### Scenario: Sami is ill today
- **GIVEN** Fatima opens the absence form on the Wilgenboom site
- **WHEN** she chooses Sami, "Vandaag" under "Wanneer?", "Ziekte" and a reason
- **THEN** the report is sent with today as both its first and its last day, and no separate question asked for the last day
- @e2e tests/e2e/po-parent-flows.spec.ts

#### Scenario: Ill until he is better
- **GIVEN** the same form
- **WHEN** she chooses "Tot mijn kind weer beter is" and "Ziekte"
- **THEN** the report starts today with no last day, and she reports him better later
- @e2e exclude covered by PHPUnit `GuardianSitePagesTest::testTheGuardianAsksOneWhenForTheFirstAndLastDay` and portaliq `node --test tests/date-answer-spans-days.spec.mjs`
