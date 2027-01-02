## ADDED Requirements

### Requirement: The learning record share verify page is a declared public detail page
The system MUST declare `LearningRecordShareVerifyView` (route `/learning-record-shares/:id/verify`) in the manifest as a `type: "detail"` page with `mode: "public"` and `entitySource: "endpoint"` over `GET /apps/learniq/api/learning-record-shares/{id}/verify`, and it MUST NOT be a routed `type: "custom"` page or name a component. It MUST show the issuer and the generation time of the shared bundle and the full record content, and MUST say for a denied share the text declared in `notFoundReasons` for the reason the endpoint answered its 404 with.

#### Scenario: The page is a public detail page over the endpoint
- **GIVEN** the app's manifest
- **WHEN** the `LearningRecordShareVerifyView` entry is read
- **THEN** its type is `detail`, its mode is `public`, its source is the verify endpoint, it names no component, and `LearningRecordShareVerifyView` is not in the registry

#### Scenario: Every function of the old page is reachable
- **GIVEN** a share the verify endpoint accepts
- **WHEN** the page loads
- **THEN** the issuer, the generation time and the full record content are shown, with the same rights check as before because the endpoint decides

#### Scenario: A denied share says why
- **GIVEN** a share the verify endpoint denies (404 with `{ reason }`: expired, revoked, unreadable or unknown)
- **WHEN** the page loads without a session
- **THEN** the not-found state shows the message `notFoundReasons` declares for that reason, on the public route
