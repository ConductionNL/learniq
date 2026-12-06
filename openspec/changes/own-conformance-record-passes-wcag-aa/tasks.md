# Tasks: learniq's own conformance record passes WCAG 2.1 A and AA

Moved from `capability-rows-say-what-they-do` task 2.15 (decision 30 Nov 2026 02:45Z, option c). No unaudited pass rows.

## 1. Audit

- [x] 1.1 Run axe (wcag2a, wcag2aa, wcag21a, wcag21aa) over every page in learniq's manifest on a live instance, signed in as each audience, and keep the report. Live task (LIVE-LANE).
  DONE 2026-11-30, second run (`tests/e2e/wcag-audit.spec.ts`, report `audit-2026-11-30.md`): every one of the 364 pages scanned as admin; teacher 326 and learner 236, the rest have no object that audience may read. Findings: GradeImpactDetail contrast, FraudCaseDetail scrollable region, FlowDetail zoom label.
- [ ] 1.2 Do the manual pass per WCAG 2.1 A and AA success criterion the axe run cannot decide (keyboard, focus order, captions, reflow, text spacing, contrast of states), recording method, finding and date per criterion.
  STARTED 2026-11-30: reflow (1.4.10) and text spacing (1.4.12) scripted over 190 pages, 0 findings. Second run: `tests/e2e/wcag-keyboard.spec.ts` decides 2.4.7, 1.4.11 for focus indicators and text-field borders, positive tabindex (2.4.3) and 2.1.2 over the same 190 pages; its 1.4.11 findings (actions-bar search field, board card checkbox) are fixed in nextcloud-vue#2569, rerun 0 findings; captions (1.2.2) fixed, see 2.1. Third run 2026-12-06: `tests/e2e/wcag-states.spec.ts` decides focus order against the visual order (2.4.3) and 1.4.11 for selected states, icon-only controls and graphics over the same 190 pages, 0 findings as admin, teacher and learner (hover indicators not required, disabled exempt), and 1.4.13 content on hover or focus (none drawn by learniq; native titles only), plus a title, language and navigation inventory; `tests/e2e/wcag-forms.spec.ts` checks 108 create dialogs for labels (3.3.2), error identification (3.3.1) and the live 'Fill in' line (4.1.3): two fails for 2.1 (date fields' accessible name drops '(optional)' in nextcloud-vue's CnFormDialog; five learniq dialogs refused silently, fixed in 2.1). Still a human pass: the criteria that need judgement (`audit-2026-11-30.md`).
  Fourth run 2026-12-06 (live-8, judgement pass as admin): `tests/e2e/wcag-judgement.spec.ts` inventories headings, links, toggle groups and non-text content over the 190 pages and the judgement per criterion is in `audit-2026-11-30.md` (2.4.2, 4.1.2, 2.4.4, 3.2.4, 2.4.6, 1.1.1, 3.3.3, 1.4.1). Three fails found and fixed in 2.1: shared page titles (2.4.2), toggle groups without `aria-pressed` (4.1.2), two menu entries called Optional lessons (2.4.4); rerun 190/190, 0 findings. Left: the same inventory as teacher and learner (`WCAG_AUDIENCE`), then 1.2 is done.

## 2. Fix

- [ ] 2.1 Fix every `fail` from 1.1 and 1.2 in learniq; a failure in a shared component goes to nextcloud-vue per UNBLOCK. Where a fix is not possible in this change, record an `AccessibilityLimitation` for that criterion.
  The 1.1 fail so far is fixed: status texts use `--color-*-text` (22 components).
  Second run: text on a success/warning/error/info background uses `--color-*-text` (18 rules, 9 components). FraudCaseDetail's scroll region, FlowDetail's zoom label, the actions-bar search field's and the board card checkbox's focus are shared components: nextcloud-vue#2569; this task closes when learniq raises to the release that holds it.
  2026-11-30: raised to `@conduction/nextcloud-vue` ^2.270.0, the first release holding nextcloud-vue#2569 (lint, build and the 1575 JS unit tests green). The task stays open only for any `fail` the human pass of 1.2 still finds.
  2026-12-06 (forms pass of 1.2): the cohort, conference report, confidential note, dossier note and concern report dialogs name their empty required fields in a live 'Fill in: ...' line (`src/dialogs/DialogMissingFields.vue`, `missing*Fields` in `src/dialogs/dialogBodies.js`, `tests/unit-js/boardDialogBodies.test.mjs`), mark them required, and the cohort dialog marks its optional selects '(optional)'. The date fields' accessible name is nextcloud-vue's CnFormDialog: nextcloud-vue#3117 (merged) and #3122 (UNBLOCK); with both applied to the build the forms pass is 190/190, 0 findings. This task closes when learniq raises to a nextcloud-vue -dev holding both and the human pass of 1.2 finds no other fail.
  2026-12-06: raised to `@conduction/nextcloud-vue` 2.312.0-dev.36, the first -dev holding both nextcloud-vue#3117 and #3122 (a required date field passes `required` to its input); lint, build and the JS unit tests unchanged against development. The task stays open only for any `fail` the human part of 1.2 finds.
  1.2.2 captions: a video material had no way to carry captions. Material gains `captionsUrl`/`captionsLanguage` and the lesson player renders them as a captions track on by default (`src/utils/captionTrack.js`, `tests/unit-js/captionTrack.test.mjs`).
  2026-12-06 (judgement pass of 1.2): the three shared page titles get their own (Compliance overview, Learner dashboard, Optional lesson offers; nl added), the substitution modal's, My timetable's and the timetable lookup's toggle groups carry `aria-pressed`, and the staff menu entry reads Optional lesson offers.
- [x] 2.2 Rerun the audit on the fixed pages.
  2026-11-30: with every fix in the bundle (nextcloud-vue#2569's build included) admin 364/364 scanned, 0 violations; teacher and learner reruns of the fixed pages clean. Repeat FlowDetail and FraudCaseDetail on the release build after the raise.
  2026-12-06: repeated on learniq development ede86a0f with `@conduction/nextcloud-vue` 2.312.0-dev.23 (holds nextcloud-vue#2569): FlowDetail and FraudCaseDetail as admin, 0 violations each (axe leaves one `color-contrast` incomplete on each for a human, as on every page). `wcag-audit.spec.ts` now opens FlowDetail on a flow from OpenRegister's native flow store (`/api/flows?app=learniq`); its lookup in the `flows` object register found none, so the page read as unreachable.

## 3. Ship the record

- [ ] 3.1 Ship learniq's own `AccessibilityCriterionResult` rows (one per WCAG 2.1 A and AA criterion) from the audit of 2.2: `pass` or `not-applicable`, each with its method, evidence reference and date. Verify: a unit test that reads the shipped rows and asserts every A and AA criterion is present, none reads `fail` or `not-tested`, and each carries method, evidence and date.
- [ ] 3.2 Set row `gov-wcag-aa` in `openspec/parity/capabilities.json` to `built` with that test as evidence.

## 4. Close out

- [ ] 4.1 Archive this change so the requirement syncs into `openspec/specs/accessibility-evidence`.
