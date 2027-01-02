## MODIFIED Requirements

### Requirement: A public verification page resolves an active, unexpired share and denies otherwise
`LearningRecordShareVerifyController` MUST answer a denial as 404 with `{ reason }`, where reason is `expired`, `revoked`, `unreadable` or `unknown`, and MUST NOT answer a denial as 200. The page at `/apps/learniq/learning-record-shares/{id}/verify` MUST be a public page that loads without a session.

#### Scenario: A valid share resolves
- **GIVEN** a valid, unexpired, unrevoked share
- **WHEN** `GET /apps/learniq/api/learning-record-shares/{id}/verify` is called without a session
- **THEN** it answers 200 with the verified bundle, as today
- @e2e exclude covered by LearningRecordShareVerifyControllerTest::testActiveUnexpiredShareResolvesBundle (phpunit)

#### Scenario: A denial is a 404 with its reason
- **GIVEN** an expired, revoked or unreadable share, or an unknown id
- **WHEN** the endpoint is called
- **THEN** it answers 404 with `{ reason: "expired" | "revoked" | "unreadable" | "unknown" }`, no longer 200 with `{ valid: false, reason }`
- @e2e exclude covered by LearningRecordShareVerifyControllerTest::testEveryRefusalReasonInCheckOrder and testUnknownShareIsDenied (phpunit)

#### Scenario: The verify page opens without a session
- **GIVEN** the verify page URL `/apps/learniq/learning-record-shares/{id}/verify`
- **WHEN** it is opened without a session
- **THEN** the page loads (a `#[PublicPage]` page route), not the login screen
- @e2e exclude covered by LearningRecordShareVerifyPageControllerTest::testThePageRouteIsPublicAndRateLimited (phpunit)
