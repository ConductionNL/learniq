## ADDED Requirements

### Requirement: An example account may declare its email address

An account in a portal declaration MAY declare an `email`. The load MUST write it on the account when the account has no email address of its own, and MUST keep an address the account already has. A demo uses the address to give the account a mailbox. Every declared address MUST be fictitious (an `.example` domain).

#### Scenario: Pieter Jansen gets his school address
- **GIVEN** a fresh instance
- **WHEN** the operator runs `occ learniq:example-set:load vo`
- **THEN** account `vo-docent-01` has email `pieter.jansen@zuiddrechtcollege.example`, and an account that already had an address keeps it
- @e2e exclude covered by PHPUnit `ExampleAccountProvisionerTest::testADeclaredEmailIsWrittenOnlyWhereNoneIsSet`
