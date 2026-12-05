# Tasks: open-learning-material

Boards are canon (decision 130): `LqLearningMaterial`, `LqOpenLearningMaterial`, `LqOpenLearningMaterialDetail`,
`LqOpenLearningMaterialStates`, the media block on `LqCreateLesson`, the source rows on `LqIntegrations`.
Code is generic (decision 182): no Edurep-specific class names outside the integriq source.

## 1. Material schema

- [x] 1.1 In `lib/Settings/learniq_register.json` add to `Material`: `source` (enum `own`, `edurep`,
      `edusources`, default `own`), `sourceId`, `sourceUrl` (uri), `authors` (array of string),
      `accessRights` (enum `OpenAccess`, `RestrictedAccess`, `ClosedAccess`), `nonCommercial` (boolean,
      default false). Drop `fileRef` from `required`. Schema `version` 0.1.0 to 0.2.0.
- [x] 1.2 Bump register `info.version` 0.21.0 to 0.22.0 and say so in the PR body. Mirror in
      `learniq_mock_register.json`.
  - Built in #2111 with the versions current then: Material schema 0.1.1 to 0.2.0, register `info.version` 0.47.4 to 0.48.0 (the 0.21.0/0.22.0 above were stale when it was built).
- [x] 1.3 Unit test: a Material without `fileRef` but with `sourceUrl` validates; one with neither is
      rejected.
  - `tests/Unit/Settings/OpenLearningMaterialRegisterTest.php` (`testALinkedMaterialNeedsNoFile`, `testMaterialCarriesSourceAndAttribution`).

## 2. Licence rules, server-side

- [x] 2.1 Add a service under `lib/Service/` that takes a normalised source record (title, description, url,
      files[], embedUrl, authors[], license, accessRights, levels[], disciplines[], materialType, language,
      sourceId) and returns a decision: `link`, `copy` or `refused`, with `nonCommercial` and a reason.
      Rules and order: spec `open-learning-material`, requirement "Licence rules are enforced on the server".
- [x] 2.2 Golden tests in `tests/unit/`: one case per licence and access-rights combination. They prove ND
      never copies, RestrictedAccess and ClosedAccess files never land, attribution is always stored, NC is
      flagged, Schooltv is link only, `yes`/`no` rights are never copied.
  - `MaterialLicenceRulesTest` (golden table per licence and access right), `OpenMaterialImportServiceTest` (ND never copies, restricted never lands, NC refused in a paid course, Schooltv link only, no open licence refused).
- [x] 2.3 The add endpoint calls the service before any object or file write; refusal returns 422 with the
      reason. Copy fetches the file through integriq, never from the browser.
  - `OpenMaterialController::add` runs `MaterialLicenceRules` before any write and answers 422 on refusal.
  - Copy: integriq's learning material source gained a `download` operation (integriq#3882, spec `edurep-source` "An open file of a record is fetched for a copy": only a file the record names, on https, with open access, at most 25 MB). `OpenMaterialSourceClient::download()` asks it; `OpenMaterialFileCopy` writes the bytes into the teacher's files under `Learniq/<tenant>/materials/` and the Material gets `fileRef` and a kind from the media type. A copy that cannot be made (integriq refuses the file, it is too large, the write fails) is added as a link with the same attribution; a teacher who asks for a link gets a link. Tests: `OpenMaterialImportServiceTest` (copied through integriq, falls back to a link, link asked fetches nothing, the panel offers a copy), `OpenMaterialFileCopyTest`, `OpenMaterialSourceClientTest` (download request and refusal).
- [x] 2.4 Paid or corporate course: a `nonCommercial` Material shows as not allowed on the Lesmateriaal
      tab and is not served to learners. Test with a course that changes from free to paid.
  - `CommercialCourseCheck` refuses adding NC material to a paid or corporate course, and the Lesmateriaal tab and `LessonPlayer.vue` show it as not allowed.
  - Server side: `NonCommercialWithholdingCascade` queues `NonCommercialWithholdingJob` whenever a course, a fee item or a material is created, updated or deleted; `NonCommercialWithholding` then sets `Material.withheldReason` to `non-commercial` on the course's NC material while the course is paid or corporate, and clears it once it is free. The Material read rule (schema 0.2.1, register 0.50.0) lets learners read a Material only while `withheldReason` is empty or absent; staff groups keep reading it.
  - `NonCommercialWithholdingTest::testACourseThatBecomesPaidStopsServingItsNcMaterial` takes a course from free to paid and back, reading through the shipped rule as a learner and as an instructor.

## 3. Search panel

- [x] 3.1 Panel on nextcloud-vue components (dialog, search field, facet checkboxes with counts, result
      cards, pagination) opened from the media block in the lesson editor and from the Lesmateriaal tab.
      Pixel target: `LqOpenLearningMaterial`. A missing widget goes into nextcloud-vue (decision 153 to 156).
- [x] 3.2 Result detail with the licence in plain Dutch and the link-or-copy sentence, target
      `LqOpenLearningMaterialDetail`. The texts per licence live in `l10n`, keyed by licence code.
- [x] 3.3 The three states, target `LqOpenLearningMaterialStates`: not searched yet (suggestions from the
      course subject), nothing found (fewer words, filters off, include KlasCement with its count), source
      unreachable (retry, own files keep working, status under Koppelingen).
- [x] 3.4 School profile (po/vo/mbo/he/corporate) sets the default level filter; KlasCement off by default.
- [x] 3.5 `tests/e2e/spec-coverage/open-learning-material.spec.ts` against recorded integriq responses:
      search from the editor, add as link, the source-down state.
  - `tests/e2e/spec-coverage/open-learning-material.spec.ts`: search and add as a link, filters, source down.

## 4. Material cards and attribution

- [x] 4.1 Material card shows source line ("Uit Edurep · Wikiwijs Maken" or "Nextcloud, map ...") and the
      attribution sentence from `authors`, `license`, collection; badge Koppeling, Kopie in Nextcloud or
      Eigen bestand. Target `LqLearningMaterial`.
- [x] 4.2 Learner view renders the same attribution under the material; Schooltv opens at schooltv.nl in a
      new tab, no player.
- [x] 4.3 Editing the title keeps attribution: unit test.
  - Decision (no edit screen exists, so the rule sits on the write, not on a screen): `MaterialAttributionKeeper` listens on every Material update and puts the stored `source`, `sourceId`, `sourceUrl`, `sourceCollection`, `authors`, `license`, `accessRights` and `nonCommercial` back on a Material from an open source, whatever edits it (the API, a future edit screen); the school's own material is left alone. Test: `MaterialAttributionKeeperTest` (a renamed material keeps its makers and licence, an edit cannot change them, own material and other schemas pass, registered on `ObjectUpdatingEvent`).

## 5. Connections

- [x] 5.1 Declare Open lesmateriaal via Edurep (on/off, collections on/off, terms link to Kennisnet) and
      Open lesmateriaal via Edusources (not available, reason) where learniq declares its connections, so
      `LqIntegrations` shows them with the status integriq reports.
- [x] 5.2 Edurep off hides Zoek open lesmateriaal in the editor and on the tab; existing links keep working.
  - `LessonComposer.vue` and the Lesmateriaal tab show the search only when the panel reports `enabled`; existing linked materials keep their `sourceUrl`.

## 6. Verify

- [x] 6.1 Diff check while building; one `composer check:strict` with openregister development beside it,
      `npm run lint`, vitest, build at the end; exit codes in the PR body.
  - Run 21 Nov 2026 on the 6.2 branch, exit codes in its PR body: diff check 1 (only the repo-wide tenant-class gate finding, inherited; no new phpmd), `composer check:strict` 1 with the same PHPUnit failing set as development (the unit bootstrap stubs OpenRegister, so a checkout beside it changes nothing), `npm run lint` 0, `npm run test:js-unit` 1 (9 inherited failures, none in open material), `npm run build` 0. 2.3 and 4.3 were built later on `cloud/b-learniq-help-open-learning-material`.
- [x] 6.2 `@spec openspec/specs/open-learning-material/spec.md` on every changed method.
  - Every method of the change's PHP classes (`lib/Service/OpenMaterial/*`, `OpenMaterialController`, `NonCommercialWithholdingJob`, `NonCommercialWithholdingCascade`, `MaterialImportRefusedException`) and of its frontend (`src/components/openMaterial/*`, `OpenMaterialSearchModal.vue`, `src/services/openMaterial.js`, `OpenMaterialSettingsSection.vue`) now carries a tag; the ones that had none take the requirement their class already names. Vue `data()` initialisers carry none, as elsewhere in the app.
