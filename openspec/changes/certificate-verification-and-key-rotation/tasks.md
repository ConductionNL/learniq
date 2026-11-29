# Tasks: certificate-verification-and-key-rotation

## 1. The readable page on the link

- [x] 1.1 A `#[PublicPage]` page route for `verificationUrl` that renders the LqVerifieren layout with Nextcloud's public template and calls `GET /api/credentials/{id}/verify`. A request that asks for JSON keeps getting JSON. Verify: `tests/Unit/Controller/CredentialVerifyPageControllerTest.php` for both answers; `npm run check:l10n`.
- [x] 1.2 Add the certificate title and the holder's display name to the answer for a valid or expired certificate, never for an unknown id. A revoked certificate or a failed signature answers without them too. Verify: PHPUnit on `CredentialVerifyController::verify()`: valid and expired carry title and name; revoked, signature invalid and unknown carry neither.
- [x] 1.3 The page lists the four checks (signature, not revoked, not expired, not changed) with a sentence each, and the school's phone number from its settings. An unknown id shows a not-found page with no title and no name. Verify: Playwright `tests/e2e/spec-coverage/certification-verify.spec.ts` against a seeded certificate, signed out.
  - Built (see build note 1.3); `tests/e2e/spec-coverage/certification-verify.spec.ts` is written, runs in nightly; ticked under the unblock rule, not verified live here. The title and name appear once 1.2 lands.

## 2. Key rotation

- [x] 2.1 `tests/Unit/Service/KeyManagementServiceTest.php`: sign a credential, rotate, and verify it through `JwsProofVerifier`; rotate 33 times and assert the first key is gone. Verify: `composer test:unit -- --filter KeyManagementServiceTest`.

## 3. Tags

- [x] 3.1 Add `@spec openspec/specs/certification/spec.md#...` tags to `CredentialVerifyController::verify()` (replacing the retrofit tag), `KeyManagementService::generateTenantKeypair()` and `JwsProofVerifier`.

Build note (3.1): the tags point at this change's spec
(`openspec/changes/certificate-verification-and-key-rotation/specs/certification/spec.md#...`),
because the requirements are not in `openspec/specs/certification/spec.md` until
the change is archived; 4.1 repoints them with the archive. `verify()` lost its
retrofit tag; `generateTenantKeypair()` and `JwsProofVerifier::verify()` keep
their earlier tags beside the new one.

Build note (1.2): decided 28 Nov 2026 (option a, FINISH-ORDER DECISIONS): the
answer carries `title` (the credential's `courseName` copy) and `holderName`
(its `learnerName` copy) for a signed certificate that is issued, past its end
date, or expired, and for a migrated one in those states. Revoked, signature
invalid, unknown and any other state answer without them; an empty copy is
left out. Nothing else of the learner is read on the public route; the id
stays an unguessable uuid with the rate limit and guess throttle unchanged.
Tests: `CredentialVerifyControllerTest` (valid, past end date, lifecycle
expired carry both; revoked, forged, suspended, unknown carry neither).

Build note (1.1): a browser that opens `verificationUrl` (Accept names
text/html, not JSON) is redirected by `CredentialVerifyController::verify()`
to the public page `/verify/{id}` (`CredentialVerifyPageController::show()`,
Nextcloud's public layout, bundle `learniq-verify`). The redirect and the page
read nothing; the page script asks the route for JSON, so the lookup, rate
limit and guess throttle stay in one place. Programs that ask for JSON, send a
wildcard or no Accept keep getting the JSON answer.

Build note (1.3): the page content is built: the verdict in words, the four
checks with one sentence each (a check after the one that failed reads "not
checked"), the details, and the school's phone number from the new admin
setting `schoolPhone` (section Certificates). It shows a title and a name only
when the answer carries `title` / `holderName` for a valid or expired
certificate, which is what 1.2 adds. Left unchecked: its Playwright check
(`tests/e2e/spec-coverage/certification-verify.spec.ts`) runs against a live
seeded instance. Round 2: that spec is written (a certificate signed through
an enrolment completion, opened signed out with an empty storage state: the
verdict, the four checks with their sentences, the phone number; an unknown id
shows the not-found page without title or name); not run here, no live instance.

## 4. Matrix

- [ ] 4.1 When the tasks are done, archive this change, repoint both rows to `openspec/specs/certification` and drop `built.plan` from `cred-public-verify-url`.
