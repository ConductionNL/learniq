# Tasks: show the learner the wallet offer for their certificate

## 1. Register and services

- [x] 1.1 `lib/Settings/learniq_register.json` `credential`: add `walletOfferUri` (string, nullable, format uri, title "Wallet offer link"); bump the register version. Verify: validate a real credential payload against the fragment (Opis).
- [x] 1.2 `WalletOfferDelegationService::offer()`: store integriq's `offerUrl` (the `openid-credential-offer://` link; built from `credentialOfferUri` when missing) in `walletOfferUri` on success, clear it on failure. Verify: PHPUnit with a recorded integriq response.
- [x] 1.3 `WalletClaimSyncService` and `WalletRevocationPropagationService`: clear `walletOfferUri`. Verify: PHPUnit, constructing the real transition event.
- [x] 1.4 The setup check (`WalletOfferTokenCheck`, a warning once an offer failed on it, else a note) names `learniq.openconnector_api_token` when it is empty. Verify: PHPUnit on the check.

## 2. Learner section

- [x] 2.1 `src/components/sections/CredentialWalletOffer.vue`: renders only when `getCurrentUser().uid === object.learnerUserId`; the QR is nextcloud-vue's `CnQrCode` over `walletOfferUri` (no new library), the "Naar wallet" link, the claim date, a sentence after a failed offer and the empty sentence. Registered in `src/registry.js` as `kind: 'section'`. The learner does not start an offer: "Nieuwe code maken" and "Opnieuw proberen" on LqLearnerCertificate stay with the school (design D2), so the failed and empty states ask the school. Verify: tests/unit-js/credentialWalletOffer.test.mjs.
- [x] 2.2 `src/manifest.d/people.json` CredentialDetail: `bodyWidgets` entry `credential-wallet-offer`. Verify: `npm run check:manifest`.
- [x] 2.3 Strings in English and Dutch (design). Verify: `npm run check:l10n`.

## 3. Portal

- [x] 3.1 `lib/Portal/ParticipantSitePages.php` `participantCertificates`: add `walletOfferUri` to `fields` and a column `{field: walletOfferUri, label: "Wallet", render: "qr", linkLabel: "Add to wallet"}` (portaliq link-field-qr-code T10; a `link` render drops a non-http link). `linkLabel` is translated. Verify: PHPUnit on the provider output.

## 4. Tests and close out

- [x] 4.1 Node test on the section's state (learniq has no vitest): holder with offer, claimed, failed, none, staff user (tests/unit-js/credentialWalletOffer.test.mjs).
- [x] 4.2 Playwright `tests/e2e/credential-wallet-offer.spec.ts`: as staff run "offer to wallet" against the integriq test double, sign in as the learner, see the QR and link. Tag the scenarios with `@e2e`.
  - Written, and the two scenarios it covers are tagged. Without integriq on the instance the staff step skips and the offer integriq would write is seeded, so the learner's half still runs.
  - **Live 29 Nov 2026, 3/3 passed with integriq.** Sandbox: Nextcloud 34.0.6 on MariaDB, OpenRegister main, learniq and integriq development. The setup: an integriq consumer `learniq-wallet` with `authorizationType: jwt` (HS256), and a consumer JWT (at most 1 h) in `learniq.openconnector_api_token`. The staff transition stored integriq's `openid-credential-offer://` link, and the holder saw the QR code and the link. Two reds were found and fixed:
    - **App:** the wallet block (and LearningPlanVersionChanges, PupilGuardianConversation) read `cnSectionContext.value`. Vue 3 unwraps the injected ref, so the block drew nothing. `sectionObject()` now reads both shapes. The block also keeps its own `data-testid`.
    - **Spec:** the fixture's `learnerId` was not a uuid, and the credential carried no `edciPayload` to offer.
- [x] 4.3 Set row `cred-push-to-eudi-wallet` to `built` once 4.2 passes live with integriq; archive this change. The portal QR stays with portaliq.
