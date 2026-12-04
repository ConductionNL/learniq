# Tasks: an-invited-trainer-may-assess

- [x] **T1**: register 0.34.37: `WerkprocesAssessment` 0.3.0 gains `assessorName`, `assessorCompany`, `assessorCompanyKvkNumber` and `assuranceLevel`
  - `npm run check:register`; PHPUnit `PortalWerkprocesAssessmentTest::testTheStoredRowPassesTheRealSchema`
- [x] **T2**: `createWerkprocesAssessment` becomes an `endpoint-forward` at `minTrust: low`, posting to `/apps/learniq/api/portal/werkproces-assessments`
  - PHPUnit `PortalContributionProviderTest`, `GuardianSitePagesTest`
- [x] **T3**: `PortalWerkprocesController` verifies the assertion, takes the trainer from its claim and whitelists the form's fields
  - PHPUnit `PortalWerkprocesControllerTest`, over the real verifier
- [x] **T4**: `PortalWerkprocesAssessment` stamps the identity and the assurance, checks the placement is hers, and honours the school's floor
  - PHPUnit `PortalWerkprocesAssessmentTest`
- [x] **T5**: the trainer's form in steps with a draft, once portaliq accepts `steps`, `draft` and `confirmation` on an action
  - Built: portaliq accepts them since `site-multi-step-forms` (REQ-SMF-020), and `TrainerSitePages::assessmentAction()` declares `createWerkprocesAssessment` in two steps with a review step, a draft kept 30 days, `requiredFields` and a confirmation (built with `site-workplace-trainer-portal-design` T3). PHPUnit `PlacementPagesTest::testTheAssessmentRunsInStepsWithADraft`.
- [x] **T6**: a live check on an instance with a praktijkopleider portal account (the mbo example set)
  - Live 28 Nov 2026 (sandbox NC 34.0.6 + PostgreSQL 16, OpenRegister main dc43417a, portaliq development 704aaf8, thematiq development, learniq development bda4a55; po, mbo and training sets loaded, esdoornveen portal with organisation `default-organisation`), twice each: `trainer-flows.spec.ts` 7/7 (steps c and d: her assessment is stored with her as assessor and listed on her page) and `mbo-trainer-flows.spec.ts` 3/3 on the mbo portal.

## Waiting on Ruben

- The POK signature keeps `minTrust: substantial`, so an invited trainer still cannot sign a praktijkovereenkomst, and `PokActivationGuard` needs that signature before a placement activates. Lowering it is a separate decision (see the proposal).
