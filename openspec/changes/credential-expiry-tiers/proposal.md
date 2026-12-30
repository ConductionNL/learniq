# A certificate's expiry is announced at 90, 60 and 30 days

## Why

The certification spec says expiries are announced at 90, 60 and 30 days to the learner, the learner's manager and the
compliance officers. The register declared only `expiringSoon` (30 days, learner only) and `expired`, so a compliance
officer never heard of a lapsing certificate and a manager only learned of it afterwards (learniq#3703).

## What changes

- `Credential` 0.5.0 declares `expiringIn90Days` and `expiringIn60Days` next to `expiringSoon`. All three are
  `calculatedChange` notices on `daysUntilExpiry` and reach the learner, the learner's manager and the
  `compliance-officers` group.
- The manager is a new materialised property, `learnerManagerUserId`, read from `LearnerProfile.managerId` through a
  `learner` reference on `Credential`. A notice's recipient reads a field of the credential itself, which is why the
  manager needs a property of its own.
- Register 0.110.0.

No service code: the tiers are configuration delivered by OpenRegister.
