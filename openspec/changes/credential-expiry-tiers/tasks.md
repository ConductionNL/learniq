# Tasks

- [x] Add `expiringIn90Days` and `expiringIn60Days` `calculatedChange` notices on `daysUntilExpiry`, next to `expiringSoon` (30 days)
- [x] Give Credential a materialised `learnerManagerUserId`, read from `LearnerProfile.managerId` through a `learner` reference
- [x] Recipients of each tier: the learner, the learner's manager and the `compliance-officers` group
- [x] Bump Credential to 0.5.0 and the register to 0.110.0
- [x] A register unit test per tier and recipient (`tests/Unit/Register/CredentialExpiryTiersTest.php`) and the scenario's `@e2e` annotation names it
