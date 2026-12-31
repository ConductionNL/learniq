## MODIFIED Requirements

### Requirement: Detect expiries on a daily schedule
The system MUST detect expiries on a daily schedule and dispatch tiered notifications. The tiers are declared as
`x-openregister-notifications` on `Credential`: `expiringIn90Days`, `expiringIn60Days` and `expiringSoon` (30 days),
each a `calculatedChange` notice on `daysUntilExpiry` that fires when the days left cross its boundary. Each reaches the
learner, the learner's manager (`learnerManagerUserId`, read from `LearnerProfile.managerId`) and the
`compliance-officers` group.

#### Scenario: Daily expiry detection dispatches tiered notifications
- **GIVEN** certifications carrying expiry dates
- **WHEN** the daily expiry-detection schedule runs
- **THEN** expiries are detected and tiered notifications are dispatched at 90/60/30 days to learners, managers, and compliance officers
