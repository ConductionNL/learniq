# Tasks: learniq's own conformance record passes WCAG 2.1 A and AA

Moved from `capability-rows-say-what-they-do` task 2.15 (decision 30 Nov 2026 02:45Z, option c). No unaudited pass rows.

## 1. Audit

- [ ] 1.1 Run axe (wcag2a, wcag2aa, wcag21a, wcag21aa) over every page in learniq's manifest on a live instance, signed in as each audience, and keep the report. Live task (LIVE-LANE).
  PARTLY DONE 2026-11-30 (`tests/e2e/wcag-audit.spec.ts`, report `audit-2026-11-30.md`): admin 235, teacher 228, learner 200 of 364 pages scanned, one violation (color-contrast on MyLearningRecordView). Open: the pages listed as unreachable (no seeded object for their schema).
- [ ] 1.2 Do the manual pass per WCAG 2.1 A and AA success criterion the axe run cannot decide (keyboard, focus order, captions, reflow, text spacing, contrast of states), recording method, finding and date per criterion.
  STARTED 2026-11-30: reflow (1.4.10) and text spacing (1.4.12) scripted over 190 pages, 0 findings; focus visible, focus order, captions and contrast of states still need a human pass (`audit-2026-11-30.md`).

## 2. Fix

- [ ] 2.1 Fix every `fail` from 1.1 and 1.2 in learniq; a failure in a shared component goes to nextcloud-vue per UNBLOCK. Where a fix is not possible in this change, record an `AccessibilityLimitation` for that criterion.
  The 1.1 fail so far is fixed: status texts use `--color-*-text` (22 components).
  1.2.2 captions: a video material had no way to carry captions. Material gains `captionsUrl`/`captionsLanguage` and the lesson player renders them as a captions track on by default (`src/utils/captionTrack.js`, `tests/unit-js/captionTrack.test.mjs`).
- [ ] 2.2 Rerun the audit on the fixed pages.

## 3. Ship the record

- [ ] 3.1 Ship learniq's own `AccessibilityCriterionResult` rows (one per WCAG 2.1 A and AA criterion) from the audit of 2.2: `pass` or `not-applicable`, each with its method, evidence reference and date. Verify: a unit test that reads the shipped rows and asserts every A and AA criterion is present, none reads `fail` or `not-tested`, and each carries method, evidence and date.
- [ ] 3.2 Set row `gov-wcag-aa` in `openspec/parity/capabilities.json` to `built` with that test as evidence.

## 4. Close out

- [ ] 4.1 Archive this change so the requirement syncs into `openspec/specs/accessibility-evidence`.
