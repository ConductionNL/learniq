---
slug: certification
title: Certification & Digital Credentials
status: done
feature_tier: must
depends_on_adrs: [adr-001, adr-003]   # TODO until ADRs land
created: 2026-05-11
---

# Certification & Digital Credentials

## Purpose
"Certification management" and "Credential management" are both top-10 canonical features (153 demand). Insight #10: "EDCI / Europass digital credentials open the diploma + microcredential market." Insight #11: "Dutch government spends €250M+ annually on employee training" — every euro requires a defensible record. Five `compliance-training` and `government-training` stories pivot on issuing, expiring, and renewing credentials.

## What
Certificate templates (visual + metadata); issuance triggered by course/exam completion; cryptographically verifiable EDCI / Europass issuance; Open Badges 3.0 issuance with verifiable URL/QR; expiry detection with tiered notifications (90/60/30 days); auto-enrol into renewal modules; delta-module enrol when content version changes; Bologna-compliant Diploma Supplement on degree award; portable transcript/edubadge for civil-service mobility.

## User Stories
- As a registrar, I want a Bologna-compliant Diploma Supplement to be generated automatically when a degree is awarded so the institution complies with EU rules.
- As a student, I want an edubadge for each completed module so I can share verifiable credentials with employers.
- As a foreign university registrar, I want a verification link on each transcript so I can confirm authenticity without contacting the issuing institution.
- As a compliance officer, I want any certification recorded with an expiry date to trigger tiered notifications at 90/60/30 days so renewals never lapse silently.
- As a learner who completed a recognised RADIO certification, I want it stored in a portable transcript with verifiable URL/QR so any ministry can validate it when I move.

## Acceptance Criteria
- GIVEN a learner completes a course with a defined certificate template, WHEN the final attempt passes, THEN the certificate is issued, signed, and pushed to the learner's wallet within 30 seconds.
- GIVEN a certification has an expiry date, WHEN the daily job runs, THEN learners + managers + compliance officers get tiered notifications at 90/60/30 days.
- GIVEN a regulation changes and the related course is marked as a new content version, WHEN the change is saved, THEN every previously certified learner is auto-enrolled in the delta module.
- GIVEN a degree is awarded, WHEN the registrar confirms, THEN a Bologna Diploma Supplement is generated and an EDCI credential is issued.

## Requirements

### Requirement: Issue EDCI/Europass and Open Badges 3.0 credentials
The system MUST issue EDCI / Europass credentials and Open Badges 3.0 with verifiable URLs, signed using the
per-tenant RSA-2048 keypair managed by `KeyAdminController`. `KeyAdminController::generateKey()` and
`::keyStatus()` MUST have a controller-level automated test asserting: key generation never returns private
key material in the JSON response; rotation of an existing key is blocked without explicit `confirm=true`;
rotation is blocked within the 24-hour throttle window; and a `tenantId` that does not match the caller's
server-resolved bound tenant is rejected (403) before any key-management call is made.

#### Scenario: Credential issued with verifiable URL

- **GIVEN** a learner who completes a course or exam with a defined certificate template
- **WHEN** the credential is issued
- **THEN** an Open Badges 3.0 badge and an EDCI / Europass credential are produced
- **AND** the credential has one `verificationUrl`, and the Open Badges payload's `id` is that URL
- **AND** the Europass form is identified by `urn:uuid:<credential id>` and carries no URL of its own
<!-- @e2e exclude Backend payloads without a DOM surface; covered by CredentialSigningServiceTest::testTheOb3PayloadIsIdentifiedByTheCredentialsVerificationUrl and EdciPayloadBuilderTest::testTheEuropassFormIsIdentifiedByAUrnUuidAndCarriesNoUrl (phpunit) -->

#### Scenario: Key rotation is throttled, confirmed, and never leaks private key material
<!-- @e2e exclude Admin-only cryptographic operation; no scholiq DOM surface — covered by KeyAdminControllerTest. -->

- **GIVEN** a tenant already has a signing keypair configured
- **WHEN** an admin calls `generateKey()` again without `confirm=true`
- **THEN** the endpoint returns 400 and no new key is generated
- **WHEN** an admin calls `generateKey()` with `confirm=true` within 24 hours of the last rotation
- **THEN** the endpoint returns 429 and no new key is generated
- **AND** in no successful or unsuccessful response does the JSON body ever contain the private key

### Requirement: Detect expiries on a daily schedule
The system MUST detect expiries on a daily schedule and dispatch notifications at 90, 60 and 30 days before the expiry, to the learner, the learner's manager and the
compliance officers, and to the learner on the expiry itself.

The tiers are declared as `x-openregister-notifications` on `Credential`, not written as a service: `expiringIn90Days`,
`expiringIn60Days` and `expiringSoon` (30 days) are `calculatedChange` notices on `daysUntilExpiry`, each firing when the
days left cross its boundary. Each reaches the learner (`learnerUserId`), the learner's manager (`learnerManagerUserId`)
and the `compliance-officers` group. `learnerManagerUserId` is a materialised calculation that reads
`LearnerProfile.managerId` through the `learner` reference, because a notification recipient reads a field of the
credential itself.

#### Scenario: Daily expiry detection dispatches tiered notifications

<!-- @e2e exclude Scheduled detection and delivery run inside OpenRegister, with no page to drive; the declared tiers and recipients are covered by tests/Unit/Register/CredentialExpiryTiersTest.php (PHPUnit). -->


- **GIVEN** certifications carrying expiry dates
- **WHEN** the daily expiry-detection schedule runs
- **THEN** the learner, the learner's manager and the compliance officers are notified when the credential comes within 90, 60 and 30 days of expiring
- **AND** the learner is notified again when it expires
- **AND** no other tier is notified
<!-- @e2e exclude Scheduled backend notification without a DOM surface; covered by CredentialExpiryNotificationsTest (phpunit) -->

### Requirement: Auto-enrol on renewal or content-version change

The system MUST auto-enrol learners in renewal or delta modules when
triggered by expiry or content-version change.

The **expiry** trigger is implemented: `CredentialRenewalListener` reacts to a
`Credential`'s `expire` transition (`issued` → `expired`) by creating a new
`Enrolment` for the same learner/course (`source: credential-renewal`,
`mandatory: true`) and writing its id back onto `Credential.renewalEnrolmentId`.

The **content-version-change** trigger is NOT implemented by this
requirement's current scope — it needs a content-version concept on `Course`
that does not exist today, and a fan-out across every credential-holder
affected by a version bump, not a single-object transition listener. This is
a named, open gap, not a silent omission.

#### Scenario: Auto-enrol on credential expiry

<!-- @e2e exclude covered by CredentialRenewalListenerTest::testExpiredCredentialCreatesAndLinksRenewalEnrolment (a credential-renewal Enrolment is created for the same learner and course and the credential's renewalEnrolmentId is set) (phpunit) -->

- **GIVEN** a previously certified learner whose `Credential` transitions `issued` → `expired`
- **WHEN** the `expire` transition is applied
- **THEN** a new `Enrolment` is created for the same learner and course, with `source: credential-renewal`
- **AND** the expiring `Credential`'s `renewalEnrolmentId` is set to the new Enrolment's id

#### Scenario: Auto-enrol on renewal or content-version change

<!-- @e2e exclude The content-version-change half is not implemented in this change — Course carries no content-version concept today; tracked as an explicit open gap in openspec/changes/archive/2026-09-29-credential-renewal-listener/proposal.md Out of Scope, not silently assumed covered. The expiry half is covered by the scenario above. -->

- **GIVEN** a previously certified learner whose certification expires or whose related course gets a new content version
- **WHEN** the expiry or content-version change is triggered
- **THEN** the learner is auto-enrolled in the corresponding renewal or delta module

### Requirement: Credential schema carries wallet-offer state

The `Credential` schema (`lib/Settings/scholiq_register.json`) MUST carry five nullable properties
describing EUDI-wallet offer delivery, orthogonal to the existing `lifecycle` enum
(`issued`/`revoked`/`expired`), which continues to describe the credential's own validity and not wallet
delivery: `walletOfferStatus` (enum `offered | claimed | revoked`, `null` until first pushed),
`walletOfferedAt` (date-time, set when the offer is dispatched), `walletClaimedAt` (date-time, set when
openconnector reports the wallet holder claimed the offer), `walletAttestationRef` (string, the opaque
correlation key openconnector's OpenID4VCI adapter returns for the credential-offer/issuance session), and
`walletOfferError` (string, the last push/propagation failure message, cleared on the next successful
offer).

#### Scenario: A Credential without a wallet offer has null wallet-offer fields

<!-- @e2e exclude Pure OpenRegister schema field; no scholiq DOM surface, verified by schema fixtures. -->

- **GIVEN** a `Credential` that has never been pushed to a wallet
- **WHEN** the object is read
- **THEN** `walletOfferStatus`, `walletOfferedAt`, `walletClaimedAt`, `walletAttestationRef`, and
  `walletOfferError` are all `null`
- **AND** the existing `lifecycle` value (`issued`/`revoked`/`expired`) is unaffected by any of these
  fields

### Requirement: offerToWallet transition pushes an issued Credential to the EUDI wallet

The `Credential` schema MUST declare an `offerToWallet` `x-openregister-lifecycle` transition, a self-loop
on the existing `lifecycle` field (`from: ["issued"], to: "issued"`) so it never collides with the
credential's own issued/revoked/expired meaning. The transition `requires`
`OCA\Scholiq\Service\WalletOfferDelegationService`, built to the `check(array &$transitionContext): bool`
hook contract `CredentialSigningService` already establishes. On invocation it POSTs the credential
payload to openconnector's merged OpenID4VCI adapter endpoint `POST /api/eudi/credential-offers`
(`EudiWalletController::createOffer`), over the same REST seam scholiq already uses for cross-app calls
(`DataExchangeRunHandler::callOpenConnector()` — the `IClientService` + `IURLGenerator` + `IAppConfig`
bearer shape, reusing the `scholiq.openconnector_api_token` config value), rather than an OpenRegister
integration-registry leaf. It MUST fail closed: when openconnector is absent, returns a non-2xx, or the
call throws, it sets `walletOfferError` and returns `false`, blocking the transition. On a 2xx response it
writes `walletOfferStatus=offered`, `walletOfferedAt=now`, `walletAttestationRef=<returned reference>`, and
clears `walletOfferError`.

#### Scenario: Pushing an issued credential to the wallet records the offer

<!-- @e2e exclude Surfaces via the existing generic lifecycleActions button on the Credential detail page (src/manifest.json:1812-1814); no new scholiq DOM. Covered by WalletOfferDelegationService PHPUnit per tasks.md. -->

- **GIVEN** a `Credential` with `lifecycle: "issued"` and `walletOfferStatus: null`
- **WHEN** an authorized user triggers the `offerToWallet` transition and openconnector's OpenID4VCI
  adapter accepts the offer (2xx)
- **THEN** `walletOfferStatus` becomes `"offered"`, `walletOfferedAt` is set to the transition time,
  `walletAttestationRef` is set to the reference openconnector returned, `walletOfferError` is cleared,
  and `lifecycle` remains `"issued"`

#### Scenario: openconnector unreachable blocks the offer and records the error

<!-- @e2e exclude Failure-path of a backend lifecycle hook; no scholiq DOM surface beyond the generic transition-error toast. Covered by WalletOfferDelegationService PHPUnit per tasks.md. -->

- **GIVEN** a `Credential` with `lifecycle: "issued"`
- **WHEN** an authorized user triggers the `offerToWallet` transition and openconnector is absent or the
  `POST /api/eudi/credential-offers` call returns a non-2xx or throws
- **THEN** the transition is blocked (`lifecycle` stays `"issued"` and `walletOfferStatus` stays
  unchanged), `walletOfferError` is set to a description of the failure, and no partial wallet-offer state
  is written

### Requirement: recordWalletClaim transition syncs wallet-claim status back onto the Credential

The `Credential` schema MUST declare a `recordWalletClaim` `x-openregister-lifecycle` transition, a
self-loop on `lifecycle` (`from: ["issued"], to: "issued"`), invoked only by the system when openconnector
reports the wallet holder claimed the offer — never a user-facing action. The transition `requires`
`OCA\Scholiq\Service\WalletClaimSyncService`, which writes `walletOfferStatus=claimed` and
`walletClaimedAt=now`. The inbound trigger is `WalletOfferConcludedListener` (`lib/Listener/`), registered
in `lib/AppInfo/Application.php` under a `class_exists` guard on
`\OCA\OpenConnector\Event\WalletOfferConcludedEvent`. openconnector's merged adapter does not emit that
event today (it fires a status callback only on `revoke`), so the listener is a fail-closed
forward-compatibility shim that stays inert until a wallet-claim notification path is added on the
openconnector side; the transition and `WalletClaimSyncService` are complete and unit-tested so the sync
works the moment that trigger exists.

#### Scenario: A claimed wallet offer updates the Credential's wallet-offer status

<!-- @e2e exclude System-triggered by an inbound cross-app notification; no scholiq DOM interaction to drive. Covered by WalletClaimSyncService + WalletOfferConcludedListener PHPUnit per tasks.md. -->

- **GIVEN** a `Credential` with `walletOfferStatus: "offered"` and a `walletAttestationRef` matching an
  outstanding wallet-offer session
- **WHEN** openconnector notifies that the session was claimed and `WalletOfferConcludedListener` runs the
  `recordWalletClaim` transition
- **THEN** the matching `Credential`'s `walletOfferStatus` becomes `"claimed"` and `walletClaimedAt` is set
  to the claim time

### Requirement: Revoking a Credential propagates to any outstanding wallet offer, fail-soft

The existing `revoke` transition (`from: "issued", to: "revoked"`) MUST gain a second `requires` entry,
`OCA\Scholiq\Service\WalletRevocationPropagationService`, so revoking a credential propagates to any
outstanding wallet offer. This hook MUST be fail-soft by design: revoking a credential is the compliance
action of record and MUST NOT be blocked by the wallet rail being unavailable. It fires only when
`walletOfferStatus` is `"offered"` or `"claimed"` (nothing to revoke otherwise), calls openconnector's
`POST /api/eudi/credential-offers/{id}/revoke` (`EudiWalletController::revoke`) best-effort over the same
REST seam and bearer-token convention as the offer path, catches `Throwable`, logs the failure, and always
returns `true` so `revoke` proceeds regardless of wallet-rail outcome; on a successful propagation it also
sets `walletOfferStatus=revoked`.

#### Scenario: Revoking a credential with an outstanding wallet offer propagates the revocation

<!-- @e2e exclude Backend lifecycle hook triggered from the existing revoke action; no new scholiq DOM. Covered by WalletRevocationPropagationService PHPUnit per tasks.md. -->

- **GIVEN** a `Credential` with `lifecycle: "issued"` and `walletOfferStatus: "offered"`
- **WHEN** an authorized user triggers the existing `revoke` transition and openconnector's OpenID4VCI
  adapter successfully revokes the wallet attestation
- **THEN** `lifecycle` becomes `"revoked"` and `walletOfferStatus` becomes `"revoked"`

#### Scenario: Revoking a credential proceeds even when the wallet rail is unavailable

<!-- @e2e exclude Fail-soft backend path; no scholiq DOM surface — the revoke button behaves identically to today regardless of this hook's outcome. Covered by WalletRevocationPropagationService PHPUnit per tasks.md. -->

- **GIVEN** a `Credential` with `lifecycle: "issued"` and `walletOfferStatus: "claimed"`
- **WHEN** an authorized user triggers the `revoke` transition and openconnector is absent or the
  `POST /api/eudi/credential-offers/{id}/revoke` call throws
- **THEN** `lifecycle` still becomes `"revoked"` (the compliance action of record is never blocked)
- **AND** the failure is logged rather than surfaced as a transition error
- **AND** `walletOfferStatus` is left unchanged (not set to `"revoked"`) since propagation did not
  succeed

### Requirement: Cross-app wallet delegation over openconnector's REST adapter

scholiq MUST delegate all EUDI-wallet wire operations to openconnector's merged OpenID4VCI adapter over
REST, and MUST NOT implement any OpenID4VCI wire protocol, credential signing/sealing, or status-list
logic itself. `WalletOfferDelegationService` and `WalletRevocationPropagationService` are the only
egress points; both call `EudiWalletController` endpoints (`POST /api/eudi/credential-offers`,
`POST /api/eudi/credential-offers/{id}/revoke`) using the `IClientService` + `IURLGenerator` + `IAppConfig`
seam and the `scholiq.openconnector_api_token` bearer credential established by
`DataExchangeRunHandler::callOpenConnector()`. The request payload MUST carry enough for openconnector to
build a wallet offer: the credential `kind`, its `openbadges3Payload`/`edciPayload`, `learnerId`,
`issuerDid`, `expiresAt`, and the Credential UUID as the idempotency `externalReference`. Where a first-
class app-to-app auth handshake (consumer-JWT registration) or an inbound wallet-claim notification is
required for full round-trip operation, those are documented follow-ups on the openconnector side, not
scholiq responsibilities.

#### Scenario: The offer delegation call carries enough payload for openconnector to build a wallet offer

<!-- @e2e exclude Cross-app REST contract; no scholiq DOM surface. Covered by unit tests asserting the request body shape per tasks.md. -->

- **GIVEN** the `offerToWallet` transition invokes `WalletOfferDelegationService` for a `Credential`
- **WHEN** the outbound `POST /api/eudi/credential-offers` request body is constructed
- **THEN** it carries `subjectSchema='Credential'`, the credential UUID as `externalReference`, and a
  payload containing `kind`, `openbadges3Payload`, `edciPayload`, `learnerId`, `issuerDid`, and
  `expiresAt`

#### Scenario: Absent openconnector fails closed rather than silently no-opping

<!-- @e2e exclude Cross-app REST contract failure path; no scholiq DOM surface. Covered by unit tests per tasks.md. -->

- **GIVEN** openconnector is not reachable on the running instance
- **WHEN** `WalletOfferDelegationService` attempts the `POST /api/eudi/credential-offers` call
- **THEN** the call fails closed, the `offerToWallet` transition is blocked, and `walletOfferError` is set
  to a message indicating the wallet integration is unavailable

### Requirement: Credential declares which competencies it attests

The `Credential` object MUST support a `competencyIds` field (array of `format: uuid` `$ref: Competency`,
default `[]`) declaring which competencies this issued credential attests the learner has attained — e.g.
a diploma attesting every competency in its `Programme`'s `requiredCompetencyIds`, or a microcredential
attesting one leaf competency. The field MUST be additive and MUST NOT be required; issuance logic is
unchanged by this change (no new issuance trigger is added).

#### Scenario: A microcredential attests one leaf competency

<!-- @e2e exclude Pure OpenRegister schema field; no scholiq DOM surface beyond the declarative manifest pages this spec already covers. -->

- **GIVEN** a `Credential` of `kind: microcredential` being issued
- **WHEN** the issuer sets `competencyIds` to one leaf `Competency` UUID
- **THEN** the value persists on the `Credential` object and is available to any consumer cross-referencing
  what a credential attests against `CompetencyAttainment`

#### Scenario: An existing credential without declared competencies is unaffected

<!-- @e2e exclude Additive-field default-value handling; no DOM surface. -->

- **GIVEN** a pre-existing `Credential` row with no `competencyIds` set
- **WHEN** it is read
- **THEN** `competencyIds` resolves to an empty array and issuance/revocation behave exactly as they did
  before this change

### Requirement: Staff reissue every certificate of a course in one action

Users in `hr` or `compliance-officers` MUST be able to reissue every `issued` credential of a course from the course page, with a required reason, after a preview that shows how many credentials will be reissued and how many revoked or expired ones are left alone. The work MUST run as a queued job, MUST be idempotent per run, and MUST NOT stop at one failed credential.

#### Scenario: A compliance officer reissues after the wording changed

<!-- @e2e exclude covered by CredentialReissueServiceTest::testThePreviewCountsWhatIsTouchedAndLeft, CredentialReissueServiceTest::testAReissueKeepsWhoAndWhenAndRecordsWhy (phpunit) -->

- **GIVEN** the course "BHV basisopleiding" with twelve issued, one revoked and one expired certificate
- **WHEN** a compliance officer opens the course, chooses "Reissue certificates", reads "12 certificates will be reissued, 2 are left alone", enters the reason and confirms
- **THEN** the twelve issued certificates carry new signed content built from the current course
- **AND** the revoked and the expired certificate are unchanged

#### Scenario: An instructor cannot start a reissue

<!-- @e2e exclude Access rule on an endpoint; covered by CredentialReissueControllerTest::testAnInstructorIsRefused. -->

- **GIVEN** a user in `instructors` only
- **WHEN** they post to `POST /api/courses/{courseId}/credentials/reissue`
- **THEN** the request is refused and no job is queued

### Requirement: A reissue keeps who and when and records why

A reissue MUST NOT change a credential's `id`, `learnerId`, `courseId`, `issuedAt`, `expiresAt` or `kind`. It MUST set `reissuedAt`, `reissuedBy` and `reissueReason`, increase `reissueCount`, and leave an entry in the credential's audit trail.

#### Scenario: The certificate's history shows the reissue

@e2e tests/e2e/credential-reissue.spec.ts
<!-- @e2e exclude covered by CredentialReissueServiceTest::testAReissueKeepsWhoAndWhenAndRecordsWhy (phpunit: the reissue writes who and why and never the issue date) and CredentialReissueServiceTest::testTheCredentialPagesReadAsRecorded -->

- **GIVEN** a certificate issued on 12 June 2026 and reissued on 20 September 2026 by Sanne Jansen with the reason "tekst van de cursus aangepast"
- **WHEN** an HR officer opens the certificate
- **THEN** it still shows 12 June 2026 as the issue date
- **AND** its history shows the reissue on 20 September 2026, by Sanne Jansen and why

### Requirement: A learner hears that their certificate was reissued

Each learner whose certificate was reissued in a run MUST get one notification with a link to the certificate. A certificate that had been offered to the EUDI wallet MUST get its wallet offer status cleared, so staff can offer the new version.

#### Scenario: A learner is told

<!-- @e2e exclude Notification delivery through the register dialect; covered by the gate-18 dialect check and CredentialReissueServiceTest. -->

- **GIVEN** a learner with one certificate in a reissue run
- **WHEN** the run reissues it
- **THEN** the learner gets one notification naming the course, linking to the certificate

### Requirement: An issued certificate carries a signed Europass form

When learniq issues a `Credential` of kind `certificate`, `diploma` or `microcredential`, it MUST also write `edciPayload`: a European Digital Credential in one pinned version of the European Learning Model, built only from values learniq holds (course, learner name, issuer, dates, credits, level, learning outcomes), and signed with the same tenant key and key id as `openbadges3Payload`. An element without a source value MUST be left out, never filled with a placeholder.

#### Scenario: A training certificate gets its Europass form

<!-- @e2e exclude Issue-time payload assembly and signing; covered by EdciPayloadBuilderTest and CredentialSigningServiceTest. -->

- **GIVEN** a learner completes the course "BHV basisopleiding", which has a certificate template and no credits
- **WHEN** learniq issues the certificate
- **THEN** the credential holds a signed `edciPayload` naming the course, the learner and the issuing organisation
- **AND** the payload has no credit element

### Requirement: A learner downloads their certificate for Europass

The learner a credential belongs to, and staff who may read the credential, MUST be able to download its `edciPayload` as a JSON-LD file from the credential page and from `GET /api/credentials/{id}/europass`. Any other caller MUST get a not-found answer.

#### Scenario: A learner saves a certificate to their Europass profile

<!-- @e2e exclude covered by CredentialEuropassControllerTest::testTheLearnerAndStaffDownload (phpunit: a JSON-LD file named after the course and date, holding the signed form) and ::testALearnerDownloadsTheirOwnCredential -->

- **GIVEN** learner f.elamrani with an issued certificate for "Minor duurzame bedrijfsvoering"
- **WHEN** f.elamrani opens the certificate and chooses "Download for Europass"
- **THEN** a file named after the course and the issue date downloads
- **AND** the file is the signed European Digital Credential of that certificate

#### Scenario: Another learner cannot download it

<!-- @e2e exclude Access rule on an endpoint; covered by CredentialEuropassControllerTest::testAnotherLearnerGetsNotFound. -->

- **GIVEN** a certificate that belongs to f.elamrani
- **WHEN** another learner requests `GET /api/credentials/{id}/europass`
- **THEN** the answer is not found

### Requirement: Staff create the Europass form for an earlier certificate

Users in `hr` or `compliance-officers` MUST be able to create the Europass form for a credential issued before this change, once, from the credential page. A revoked credential MUST be refused.

#### Scenario: An HR officer backfills an old certificate

@e2e tests/e2e/credential-europass.spec.ts
<!-- @e2e exclude covered by CredentialEuropassControllerTest::testStaffBackfillOnceAndNeverForARevokedCredential (phpunit: HR creates the form once, after which the download is served) -->

- **GIVEN** a certificate issued last year with an empty `edciPayload`
- **WHEN** an HR officer opens it and chooses "Create Europass version"
- **THEN** the certificate shows "Download for Europass"

### Requirement: The Europass form is checkable on the verification route

The verification route MUST accept a Europass file for a credential, check its signature against the tenant key and against the stored `edciPayload`, and answer with validity only. It MUST report a file changed after signing as not valid, and it MUST NOT return the stored payload or any personal data.

#### Scenario: A tampered file fails verification

<!-- @e2e exclude Signature check on a public route; covered by CredentialVerifyControllerTest::testATamperedEuropassFileFailsVerification. -->

- **GIVEN** a downloaded Europass file whose achievement title was edited after download
- **WHEN** an employer sends it to `POST /api/credentials/{id}/verify`
- **THEN** the answer says the credential is not valid
- **AND** the answer holds no name and no payload

### Requirement: An exam registration list closes at its moment and names who is incomplete

For a course day whose exam is taken by an external examining body, learniq MUST keep a registration list with the body, the moment it closes, and per participant whether the fields the body requires are complete. An incomplete participant's employer MUST receive a task to complete the missing field. The list MUST close at its moment, and only a closed list MUST be exported. The birth date MUST appear only in the export.

#### Scenario: Youssef's birth date

<!-- @e2e exclude covered by ExamRegistrationLinesTest::testTheSummaryCountsTheCompleteParticipants and ExamRegistrationLinesTest::testAMissingBirthDateNamesTheFieldAndTellsTheEmployerOnce (phpunit) -->
- **GIVEN** the exam of Thursday 8 October closes Wednesday 12.00 and Youssef El Amrani has no birth date
- **WHEN** the administration opens Today on Monday
- **THEN** the card reads "10 van de 11 deelnemers zijn compleet" and names Youssef, and Linda Jansen has the task "Geboortedatum invullen"

### Requirement: The certificates of a finished course day are issued in one action

For a course day in rounding off, a member of the administration MUST be able to issue the certificate to every participant with a passing result in one action, recording who issued and when per certificate; participants without a passing result MUST be named and skipped.

#### Scenario: Thursday's F-gassen day

<!-- @e2e exclude covered by CertificateIssueServiceTest::testRobIssuesTenCertificatesAndTheParticipantWithoutAResultIsNamed (phpunit) -->

- **GIVEN** 11 participants, 10 passed and 1 without a result
- **WHEN** Rob Maas issues the certificates of that day
- **THEN** 10 certificates are issued and the participant without a result is named

### Requirement: A certificate shows the days left before it lapses

A `Credential` with an `expiresAt` MUST compute `daysUntilExpiry` and `expiryStatus`. `expiryStatus` MUST be `none` without an expiry date, `expired` at zero days or fewer, `expiring-soon` at thirty days or fewer, and `expiring` at ninety days or fewer.

#### Scenario: A certificate that lapses in 20 days
<!-- @e2e exclude covered by ExpiryAndDeadlineCalculationsTest::testACertificateThatLapsesInTwentyDaysIsExpiringSoon (phpunit, evaluates the shipped calculation) -->

- **GIVEN** an issued certificate whose `expiresAt` is 20 days from today
- **WHEN** its holder opens the certificate
- **THEN** it shows 20 days left and `expiryStatus` is `expiring-soon`

#### Scenario: A certificate without an expiry date
<!-- @e2e exclude covered by ExpiryAndDeadlineCalculationsTest::testACertificateWithoutAnExpiryDateHasStatusNone (phpunit, evaluates the shipped calculation) -->

- **GIVEN** an issued certificate with no `expiresAt`
- **WHEN** it is read
- **THEN** `daysUntilExpiry` is null and `expiryStatus` is `none`

### Requirement: Revoking a certificate requires a reason

The `revoke` transition of a `Credential` (`issued` to `revoked`) MUST require a non-empty `revocationReason` and MUST store it on the credential.

#### Scenario: An HR officer revokes with a reason
<!-- @e2e exclude covered by CredentialRevokeReasonTest::testAnHrOfficerRevokesWithAReason, which reads the revoke transition and its reason field from the shipped schema (phpunit) -->

<!-- @e2e exclude covered by credentialRevokeTransition.test.mjs (node test runner) -->

- **GIVEN** an issued certificate
- **WHEN** an HR officer revokes it with the reason "Issued for the wrong course"
- **THEN** the certificate is `revoked` and carries that reason

#### Scenario: A revoke without a reason is refused
<!-- @e2e exclude covered by CredentialRevokeReasonTest::testARevokeWithoutAReasonIsRefused, which asserts the reason is a required input of the revoke transition from `issued` (phpunit) -->

<!-- @e2e exclude covered by credentialRevokeTransition.test.mjs (node test runner) -->

- **GIVEN** an issued certificate
- **WHEN** an HR officer revokes it without a reason
- **THEN** the transition is refused and the certificate stays `issued`

### Requirement: A certificate is read by its holder and the certificate managers only

The `Credential` authorization MUST grant read to `hr`, to `compliance-officers` and to the signed-in user named in `learnerUserId`. Administrators read through the admin bypass. Nobody else MUST be able to read a credential.

#### Scenario: The holder reads their own certificate

<!-- @e2e exclude covered by CredentialReadAccessTest::testOnlyTheHolderReadsItBesideTheOfficers (phpunit) -->

- **GIVEN** a certificate whose `learnerUserId` is `f.elamrani`
- **WHEN** `f.elamrani` lists credentials
- **THEN** that certificate is returned

#### Scenario: Another learner cannot read it

<!-- @e2e exclude covered by CredentialReadAccessTest::testOnlyTheHolderReadsItBesideTheOfficers (phpunit) -->

- **GIVEN** the same certificate
- **WHEN** another learner lists credentials
- **THEN** that certificate is not returned

### Requirement: Anyone checks a certificate from its link without logging in

Every issued `Credential` SHALL carry a `verificationUrl` that points at `GET /api/credentials/{id}/verify`. The route SHALL need no account, and SHALL be rate limited and protected against guessing. It SHALL check the signature against the school's key and answer whether the certificate is valid, with its issue date, expiry date and issuer. A revoked certificate SHALL answer not valid, with the revocation date and reason. An expired one SHALL answer not valid with its expiry date. A failed signature SHALL answer not valid with `signature_invalid`. An unknown id SHALL answer 404 and count as a guess. The answer SHALL carry the certificate title and the holder's display name only for a valid or an expired certificate, never for an unknown id.

#### Scenario: An employer checks a valid certificate

<!-- @e2e exclude covered by CredentialVerifyControllerTest::testVerifyReturnsValidForIssuedNonExpiredCredential, CredentialVerifyControllerTest::testVerifyReadsTheCredentialWithoutRbacForASignedOutVisitor (phpunit) -->

- **GIVEN** an issued certificate with an intact signature and no expiry
- **WHEN** an employer opens its verification link, signed out
- **THEN** the answer says valid, with the issue date and the school as issuer

#### Scenario: A revoked certificate

<!-- @e2e exclude covered by tests/unit-js/credentialVerdict.test.mjs 'a revoked certificate shows the date and reason and never a title or a name' (node unit test, npm run test:js-unit) -->

- **GIVEN** a certificate the school revoked with the reason "issued in error"
- **WHEN** someone opens its verification link
- **THEN** the answer says not valid, with the revocation date and "issued in error"

#### Scenario: Guessing ids is slowed down

<!-- @e2e exclude covered by CredentialVerifyControllerTest::testGuessingIdsAnswers404EachTimeAndCountsEveryGuess (phpunit: three unknown ids each answer 404 and each registers one throttle attempt) -->

- **GIVEN** an anonymous caller
- **WHEN** the caller requests ids that do not exist, one after another
- **THEN** each answers 404 and the brute-force throttle slows the next request

#### Scenario: An unknown id reveals no name

<!-- @e2e exclude covered by CredentialVerifyControllerTest::testGuessingIdsAnswers404EachTimeAndCountsEveryGuess and testVerifyReturns404ForUnknownCredential (phpunit: the 404 body is exactly valid false and not_found) -->

- **GIVEN** an anonymous caller
- **WHEN** the caller requests an id that does not exist
- **THEN** the 404 answer carries no certificate title and no holder name

### Requirement: Rotating the signing key keeps earlier certificates checkable

An administrator SHALL be able to rotate the school's credential signing key. Rotation SHALL make a new key pair active and keep the previous public key for checking only, up to the 32 most recent previous keys. The private key of a previous pair SHALL NOT be kept. A certificate's proof SHALL name its key (`kid`), and checking SHALL use the key it names, active or kept. New certificates SHALL be signed with the active key only.

#### Scenario: A certificate from before the rotation

<!-- @e2e exclude covered by KeyManagementServiceTest::testACertificateFromBeforeTheRotationStillVerifies (phpunit) -->

- **GIVEN** a certificate signed in 2025 with the key that was active then
- **WHEN** the administrator rotates the key and an employer checks the certificate afterwards
- **THEN** the answer says valid

#### Scenario: A certificate after the rotation

<!-- @e2e exclude covered by KeyManagementServiceTest::testACertificateFromAfterTheRotationNamesTheNewKey (phpunit) -->

- **GIVEN** a rotated key
- **WHEN** a new certificate is issued
- **THEN** its proof names the new key

### Requirement: The verification link opens a page that says in words what was checked

Opening `verificationUrl` in a browser SHALL show a public page, as LqVerify draws it, without an account. The page SHALL say whether the certificate is real and still valid. For a valid or an expired certificate it SHALL show the certificate title, the holder's name, the issuer, the issue date, the expiry date or "no end date", and when it was checked. It SHALL list the four checks with one sentence each: the signature is right, it is not revoked, it is not expired, and its content has not changed. It SHALL show nothing else from the learner's record. For an unknown id it SHALL say that no certificate was found, and show no title and no name. A program asking for JSON SHALL keep getting the answer of the route.

#### Scenario: Someone opens a link they were given

<!-- @e2e exclude covered by credentialVerifyPage.test.mjs (node test runner) -->

- **GIVEN** a valid certificate "Certificaat rekenen 2F" for Fenna de Jong
- **WHEN** someone opens its verification link in a browser, signed out
- **THEN** the page says "Echt en geldig" with the title, the name and the four checks

#### Scenario: A revoked certificate in the browser

<!-- @e2e exclude covered by credentialVerifyPage.test.mjs (node test runner) -->

- **GIVEN** a revoked certificate
- **WHEN** someone opens its link in a browser
- **THEN** the page says it is no longer valid, with the revocation date, and shows no title or name

#### Scenario: An expired certificate in the browser

<!-- @e2e exclude covered by credentialVerifyPage.test.mjs (node test runner) -->

- **GIVEN** a certificate "Certificaat rekenen 2F" for Fenna de Jong that expired on 1 September 2026
- **WHEN** someone opens its link in a browser
- **THEN** the page says it is no longer valid, with the expiry date, the title and the name

#### Scenario: An unknown id in the browser

<!-- @e2e exclude covered by credentialVerifyPage.test.mjs (node test runner) -->

- **GIVEN** an id that matches no certificate
- **WHEN** someone opens a verification link with that id in a browser
- **THEN** the page says no certificate was found and shows no title and no name

### Requirement: Completing a course issues its certificate without a staff action

When an `Enrolment` moves from `active` to `completed` and its course has a certificate template, the system MUST create a signed `Credential` for that learner in state `issued`, dated at the completion moment. When the credential cannot be signed, the system MUST save no credential and MUST log that the signing key is missing.

#### Scenario: A learner finishes a course with a certificate

<!-- @e2e exclude covered by CredentialIssuanceHandlerTest::testTheCertificateIsIssuedAtTheCompletionMoment, CredentialIssuanceHandlerTest::testACompletedEnrolmentSavesACredentialWithEveryRequiredProperty, CredentialIssuanceHandlerTest::testTheSignatureVerifiesAndThePayloadNamesTheSavedId, CredentialIssuanceHandlerTest::testIssuedByIsTheNameOfTheTenantsSchool (phpunit) -->

- **GIVEN** a course with a certificate template and a learner with an `active` enrolment in it
- **WHEN** the enrolment moves to `completed`
- **THEN** a `Credential` for that learner exists in state `issued` with `issuedAt` equal to the completion moment
- **AND** it carries a signature, an Open Badges 3.0 payload and the issuer

#### Scenario: No signing key is set up

<!-- @e2e exclude covered by CredentialIssuanceHandlerTest::testNoCredentialIsSavedWhenTheTenantHasNoSigningKey, CredentialIssuanceHandlerTest::testWithoutASigningKeyTheLogNamesTheMissingKey (phpunit) -->

- **GIVEN** a school without a credential signing key
- **WHEN** a learner's enrolment in a course with a certificate template completes
- **THEN** no credential is saved and the log names the missing signing key

### Requirement: A certificate whose signature was altered is answered as not genuine

The verification route MUST check a certificate's stored signature against the school's key before it answers valid. When the signature does not match the certificate's content, it MUST answer not valid with `signature_invalid`.

#### Scenario: Someone alters the signature of a certificate

<!-- @e2e exclude covered by CredentialVerifyControllerTest::testVerifyReturnsFalseForInvalidJwsSignature (phpunit) -->

- **GIVEN** an issued certificate whose stored signature was changed after issue
- **WHEN** an employer opens its verification link, signed out
- **THEN** the answer says not valid with `signature_invalid`

### Requirement: Hr and compliance officers read every certificate of their school

A user in `hr` or `compliance-officers` MUST be able to read and list every `Credential` of their school, whoever holds it.

#### Scenario: A compliance officer opens a learner's certificate

<!-- @e2e exclude covered by CredentialReadAccessTest::testAComplianceOfficerOpensALearnersCertificate (phpunit) -->

- **GIVEN** a certificate held by learner `f.elamrani`
- **WHEN** a user in `compliance-officers` lists credentials
- **THEN** that certificate is returned and its details can be opened

### Requirement: Certificates from the previous system are uploaded with a dry run first

The system MUST let hr and compliance-officers upload a CSV of existing certificates with the columns learner (id or email), course code or regulation, issued on, valid until, old certificate number and issuing body. It MUST first return a per-row result (ready, or refused with the reason) without writing anything, and MUST write only the ready rows when the user confirms.

#### Scenario: A clean file

- **GIVEN** a CSV with 3 rows whose learners and courses exist
- **WHEN** a compliance officer uploads it
- **THEN** the preview shows 3 rows as ready and nothing is stored
- **AND** after "Overnemen" 3 certificates exist with `source: migrated`
<!-- @e2e exclude covered in part by CredentialMigrationRunTest::testACleanFileOfThreeRowsPreviewsReadyThenIsTakenOver (phpunit): the preview shows three ready rows and stores nothing, the commit stores three with source migrated; the upload and the "Overnemen" button need a browser -->

#### Scenario: A row with an unknown learner

<!-- @e2e exclude covered by tests/Unit/Service/CredentialMigrationRunTest.php::testARowWithAnUnknownLearnerIsRefusedAndTheOthersAreStillWritten (phpunit; the refusal reason is the service's English text, shown translated by the page) -->

- **GIVEN** a CSV row with an email nobody at the organisation has
- **WHEN** it is uploaded
- **THEN** the preview shows that row as refused with "Geen medewerker met dit e-mailadres"
- **AND** the other rows are still written on confirm

#### Scenario: The same file twice

- **GIVEN** a file that was already taken over
- **WHEN** it is uploaded again
- **THEN** every row shows as already present and nothing new is written
<!-- @e2e exclude covered in part by CredentialMigrationRunTest::testTheSameFileTwiceWritesNothingNew (phpunit): the second upload shows every row as already migrated and writes nothing; the page rendering needs a browser -->

### Requirement: A migrated certificate keeps its dates and is not signed as learniq's own

A migrated `Credential` MUST keep `issuedAt` and `expiresAt` as given, MUST carry `legacyNumber`, `legacyIssuer`, `migratedAt` and `migratedBy`, and MUST NOT get a learniq signature or Open Badges payload. Its public verification page MUST say that it was taken over from the previous system, when, and that learniq did not issue it.

#### Scenario: Someone verifies a migrated certificate

<!-- @e2e exclude covered by CredentialVerifyControllerTest::testAMigratedCertificateAnswersWithItsMigrationFacts (phpunit) -->

- **GIVEN** a migrated certificate with old number VCA-2023-0112
- **WHEN** an employer opens its verification link
- **THEN** the page shows the holder, the course, the validity, the old number and the issuing body
- **AND** it says the certificate was taken over on that date and not issued by learniq

### Requirement: Migrated certificates count like any other

Migrated certificates MUST count toward compliance coverage while valid, and the expiry warnings and the refresher sign-up MUST run on them.

#### Scenario: Coverage on day one

<!-- @e2e exclude covered by MigratedCoverageDayOneTest::testCoverageOnDayOne (phpunit) -->

- **GIVEN** a regulation with 10 learners in scope and 8 migrated certificates still valid for it
- **WHEN** the compliance officer opens the coverage page
- **THEN** the regulation shows 80 percent

#### Scenario: A migrated certificate lapses
<!-- @e2e tests/e2e/credential-migration.spec.ts; also covered by CredentialRenewalListenerTest::testAMigratedCertificateLapsesIntoTheRefresher (phpunit) -->

<!-- @e2e exclude covered by CredentialRenewalListenerTest::testAMigratedCertificateLapsesIntoTheRefresher (phpunit); a backend listener with no screen of its own -->

- **GIVEN** a migrated certificate that expires today, for a course with a refresher
- **WHEN** it expires
- **THEN** the learner is signed up for the refresher

### Requirement: The credential keeps the wallet offer link while the offer is open

When `offerToWallet` succeeds, `Credential.walletOfferUri` MUST hold the link a wallet app opens: the `offerUrl` integriq returned (`openid-credential-offer://?credential_offer_uri=...`, the same value as its `qrPayload`), or that link built from `credentialOfferUri` when `offerUrl` is missing. When the offer is claimed, revoked or fails, `walletOfferUri` MUST be cleared in the same save. On a revocation it MUST be cleared even when integriq could not be told.

#### Scenario: An offer is created

- **GIVEN** an issued credential and integriq answering with `{offerUrl, credentialOfferUri, qrPayload}`
- **WHEN** a user in `hr` runs `offerToWallet`
- **THEN** `walletOfferStatus` is `offered` and `walletOfferUri` is the `offerUrl`
- @e2e exclude service outcome; covered by tests/Unit/Service/WalletOfferDelegationServiceTest.php (testHandledResponseRecordsOfferFields) and tests/Unit/Settings/CredentialWalletOfferUriRegisterTest.php

#### Scenario: The wallet claims it

- **GIVEN** a credential with an open offer
- **WHEN** `recordWalletClaim` records the claim
- **THEN** `walletOfferUri` is empty and `walletClaimedAt` is set
- @e2e exclude service outcome; covered by tests/Unit/Service/WalletClaimSyncServiceTest.php

#### Scenario: The credential is revoked

- **GIVEN** a credential with an open offer
- **WHEN** it is revoked
- **THEN** `walletOfferUri` is empty
- @e2e exclude service outcome; covered by tests/Unit/Service/WalletRevocationPropagationServiceTest.php

### Requirement: The setup check names the missing wallet token

The admin overview MUST name `learniq.openconnector_api_token` while it is empty: as a warning once a wallet offer has failed on it, as a note before any offer was tried. With the token set it MUST report that certificates can be offered.

#### Scenario: An offer failed for want of the token

<!-- @e2e exclude covered by WalletOfferTokenCheckTest::testAFailedOfferWithoutATokenWarnsAndNamesTheKey (phpunit) -->

- **GIVEN** no `learniq.openconnector_api_token` and a wallet offer that failed on it
- **WHEN** the admin opens the overview
- **THEN** a warning names `learniq.openconnector_api_token`

### Requirement: The holder sees the offer on their own certificate

On `CredentialDetail`, a section MUST show the holder (the user whose id is `learnerUserId`) a QR code (`CnQrCode`) and an "Naar wallet" link for `walletOfferUri` while the offer is open, the claim date once claimed, a sentence that the certificate stays valid after a failed offer, and a sentence to ask the school when there is no offer (learniq/LqLearnerCertificate, "In je wallet"). The holder MUST NOT start an offer from this section (design D2). The section MUST NOT render for any other user.

#### Scenario: The learner scans the offer

- **GIVEN** a learner whose certificate has an open wallet offer
- **WHEN** the learner opens the certificate
- **THEN** the page shows a QR code that encodes `walletOfferUri` and an "Naar wallet" link to it
- @e2e tests/e2e/credential-wallet-offer.spec.ts

#### Scenario: No offer yet

<!-- @e2e exclude covered by credentialWalletOffer.test.mjs 'a certificate without an offer tells the holder to ask the school' (node test) -->
- **GIVEN** a learner whose certificate has no wallet offer
- **WHEN** the learner opens it
- **THEN** the section says "Ask your school to put this certificate in your wallet."

#### Scenario: Staff do not get the QR code

- **GIVEN** a user in `hr` and a certificate with an open offer
- **WHEN** that user opens the certificate
- **THEN** the wallet section is not shown
- @e2e tests/e2e/credential-wallet-offer.spec.ts

### Requirement: The course participant finds the offer in the portal

The participant portal's "My certificates" collection MUST include `walletOfferUri` and MUST show it as a `qr` column (portaliq `link-field-qr-code`): a QR code with an "Add to wallet" link on a certificate with an open offer. A `link` column cannot carry it: portaliq follows only http(s) and site links there.

#### Scenario: A participant with an open offer

<!-- @e2e exclude covered by ParticipantSitePagesTest::testTheOverviewShowsTheNextCourseDayFirst (phpunit) -->

- **GIVEN** a course participant signed in to the portal and an issued certificate of theirs with an open offer
- **WHEN** they open "My certificates"
- **THEN** that certificate shows an "Add to wallet" link to `walletOfferUri` and a QR code for it

### Requirement: A course names the template its certificates are printed on

A `Course` MUST be able to carry a `certificateTemplateSlug` that names a filinq document template. The course edit form MUST offer it as "Certificaatsjabloon". The old `certificateTemplate` file path MUST be retired without stopping any issue: it MUST leave the course form at once, a certificate MUST still be issued for a course that carries only the path, the upgrade MUST log every such course, and the path MUST leave the schema one release later.

#### Scenario: A teacher sets the template

<!-- @e2e exclude the course form is rendered from the register schema; covered by CourseCertificateTemplateRegisterTest::testATeacherSetsTheTemplate (phpunit) -->

- **GIVEN** a course without a certificate template
- **WHEN** a teacher sets "Certificaatsjabloon" to `vca-basis` and saves
- **THEN** the course stores `certificateTemplateSlug: vca-basis`

#### Scenario: A course that still carries only the old path keeps issuing

@e2e exclude server-side listener or upgrade step: a write-time stamp or repair with no page of its own

- **GIVEN** a course with `certificateTemplate` set to a file path and no `certificateTemplateSlug`
- **WHEN** a learner completes the course
- **THEN** a certificate is issued
- **AND** the upgrade logs the course as carrying only the retired path
- **AND** the course edit form does not show the path

### Requirement: Issuing a certificate renders its PDF, fail soft

When a `Credential` is issued for a course with a `certificateTemplateSlug`, the system MUST ask filinq's render endpoint for a PDF with the learner's name, the course name, the issue date, the expiry date, the validity label and the verification URL. On success it MUST store `pdfDocumentRef` and set `pdfRenderStatus` to `rendered`. On any failure it MUST set `pdfRenderStatus` to `failed` or `unavailable` and keep the reason in `pdfRenderError`. A failed render MUST NOT block or undo the issue.

#### Scenario: The PDF is rendered

<!-- @e2e exclude covered by CertificatePdfDelegationServiceTest::testARenderedPdfStoresItsReference (phpunit) -->

- **GIVEN** a course with `certificateTemplateSlug` set and filinq reachable
- **WHEN** a learner completes the course and the certificate is issued
- **THEN** the certificate has `pdfRenderStatus: rendered` and a `pdfDocumentRef`

#### Scenario: filinq is not installed

<!-- @e2e exclude covered by CertificatePdfDelegationServiceTest::testWithoutFilinqThePdfIsUnavailable (phpunit) -->

- **GIVEN** a course with `certificateTemplateSlug` set and no filinq on the instance
- **WHEN** the certificate is issued
- **THEN** the certificate is issued and signed as before
- **AND** it has `pdfRenderStatus: unavailable` with a reason that names filinq

#### Scenario: Every PDF shows how to check it

<!-- @e2e exclude covered by CertificatePdfDelegationServiceTest::testThePayloadPrintsHowToCheckIt (phpunit) -->

- **GIVEN** a rendered certificate PDF
- **WHEN** someone reads it
- **THEN** it prints the certificate's verification URL

### Requirement: Only the holder and the certificate's managers download the PDF

The system MUST offer "PDF downloaden" on the certificate when `pdfRenderStatus` is `rendered`. The download MUST be allowed for the holder, hr and compliance-officers, and MUST be refused for anyone else.

#### Scenario: The holder downloads

<!-- @e2e exclude covered by CredentialControllerTest::testTheHolderDownloads (phpunit) -->

- **GIVEN** a rendered certificate held by Tom
- **WHEN** Tom chooses "PDF downloaden"
- **THEN** he receives the PDF

#### Scenario: Another learner tries the download URL

<!-- @e2e exclude covered by CredentialControllerTest::testAnotherLearnerAndATeacherAreRefused (phpunit) -->

- **GIVEN** a rendered certificate held by Tom
- **WHEN** Sanne calls its download URL
- **THEN** the request is refused

### Requirement: Reissuing renders the PDF again

A reissue of a certificate MUST render its PDF again from the course's current template and replace `pdfDocumentRef`.

#### Scenario: A new template after a rebrand

<!-- @e2e exclude covered by CredentialReissueServiceTest::testAReissueRendersThePdfAgainOnTheCurrentTemplate (phpunit) -->

- **GIVEN** fifty certificates rendered on template `vca-basis`
- **WHEN** the course's template changes to `vca-basis-2027` and an officer reissues all certificates
- **THEN** every reissued certificate has a new `pdfDocumentRef` rendered on `vca-basis-2027`

## Standards
EDCI (Europass), Open Badges 3.0, E-Portfolio NL, Bologna Diploma Supplement, Schema.org `EducationalOccupationalCredential`.

## Data Model
See `docs/ARCHITECTURE.md`. Uses: `Certificate`, `CertificateTemplate`, `CredentialIssuance`, `RenewalRule`, `ContentVersion`. All in OpenRegister.

## Out of Scope
- Blockchain-anchored credential storage (V2; verifiable URL + signed JSON is enough at MVP).
- Manual paper certificate printing (handed to docudesk if needed).
- Cross-institution badge wallet (handled by edubadges.nl federation).
