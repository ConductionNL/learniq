# Tasks: trainer-saves-an-assessment-for-later

- [x] **T1**: `werkproces-assessment-draft` schema (register 0.77.0) and `createWerkprocesAssessment.draftSchema`
  - Files: lib/Settings/learniq_register.json, lib/Portal/TrainerSitePages.php, l10n/en.json, l10n/nl.json, tests/Unit/Portal/golden/PortalManifests.json
  - Test: PHPUnit `PlacementPagesTest::testTheUnfinishedAssessmentIsKeptOnItsDraftSchema`, `PortalManifestGoldenTest`
- [x] **T2**: Live: the trainer saves an assessment halfway and finishes it later (site-workplace-trainer-portal-design T9, `tests/e2e/mbo-trainer-flows.spec.ts`; needs portaliq#2829)
  - Live 28 Nov 2026 (sandbox NC 34.0.6 + PostgreSQL 16, OpenRegister main dc43417a, portaliq development 704aaf8, thematiq development, learniq development bda4a55; po, mbo and training sets loaded, esdoornveen portal with organisation `default-organisation`), twice each: `mbo-trainer-flows.spec.ts` 3/3. Change archived, requirement synced into `openspec/specs/bpv/spec.md`.
