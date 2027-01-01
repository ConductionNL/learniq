# board-dialogs Specification

## Purpose
What the register keeps from the board dialogs: a revocation reason, a reason for withdrawing, a conference round's evenings, and a name for every list row's menu.

## Requirements

### Requirement: A transition stores the reason its board dialog sends

Credential `revoke` MUST declare `revocationReason` as a required input. Enrolment `withdraw` MUST declare `withdrawReason` as an optional input, so a learner's own sign-off still withdraws without one.

#### Scenario: A certificate is revoked with a reason
<!-- @e2e tests/e2e/board-dialogs-credential-revoke.spec.ts -->
- **GIVEN** an issued Credential
- **WHEN** a staff member revokes it with the reason "Fraude vastgesteld: examen ongeldig"
- **THEN** the Credential is revoked and stores that `revocationReason`

#### Scenario: A learner signs off without a reason
<!-- @e2e exclude covered by BoardDialogInputsTest::testWithdrawingAnEnrolmentStoresAnOptionalReason (phpunit) -->
- **GIVEN** an active Enrolment of the learner
- **WHEN** the learner withdraws from the catalogue
- **THEN** the Enrolment is withdrawn with no `withdrawReason`

### Requirement: A conference round lists its evenings

ConferenceRound MUST carry `evenings`, a list of a date with a start and end time (`HH:MM`), from which the availability dialog draws one row per evening.

#### Scenario: The availability dialog of the vo mentor round

@e2e tests/e2e/board-dialogs-availability-evenings.spec.ts
<!-- @e2e exclude covered in part by tests/Unit/Register/BoardDialogInputsTest.php::testAConferenceRoundListsItsEvenings and ::testTheVoMentorRoundCarriesItsEvenings (phpunit: a round's `evenings` are a date with `HH:MM` start and end, and the vo mentor round's evenings are its mentor's availability blocks). Not asserted: the dialog drawing one row per evening -->
- **GIVEN** the vo mentor round of 3HV-B
- **WHEN** its mentor opens the availability dialog
- **THEN** it shows Tuesday 13 October 16:10 to 17:20 and Thursday 15 October 18:30 to 19:40

### Requirement: A list row has a name

Application MUST name its row with the applicant's given and family name, and ExchangePartnerApproval with its partner name, so the row menu reads "Acties voor <name>".

#### Scenario: An application row
<!-- @e2e exclude covered by BoardDialogInputsTest::testListRowsCarryAName (phpunit) -->
- **GIVEN** an Application of Daan Visser
- **WHEN** the admissions list shows it
- **THEN** its row menu is labelled with "Daan Visser"
