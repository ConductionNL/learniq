# Tasks: trainer-reads-whose-week-it-is

- [x] **T1**: `bpv-hour-week` copies `learnerName` and `weekLabel`; `HourWeekLabel`; backfill; register 0.87.0
  - PHPUnit `ReadableCopyStampTest::testAWeekOfHoursNamesItsStudentAndDays`, `ReadableCopyStampTest::testStampedRowsPassTheRealSchemas`
- [x] **T2**: the trainer's "Hours to approve" task and list read the student and the days
  - PHPUnit `GuardianSitePagesTest` (the praktijkopleider overview's `titleFields`)
- [x] **T3**: the guardian's absence form asks one "Wanneer?" question that fills `dateFrom` and `dateTo` (illness open-ended), keeping the reason field. This needs a date-range answer in portaliq's multi-step form first (a dependency in portaliq).
  - Built on portaliq change `a-date-answer-may-span-days` (branch `cloud/b-learniq-dep-date-range-answer`): `dateFrom` declares `rangeEnd: dateTo` and `openEndLabel` "Until my child is better" ("Tot mijn kind weer beter is"); `PortalLabelTranslator` translates `openEndLabel`. A portaliq without the keys drops them and asks both days apart, as before. PHPUnit `GuardianSitePagesTest::testTheGuardianAsksOneWhenForTheFirstAndLastDay`, `PortalLabelTranslatorTest::testTheParentManifestArrivesInDutch`; e2e `po-parent-flows.spec.ts` fills the one question (`fillAbsenceDays`), written, runs in nightly.
- [x] **T4**: the pupil reads "je"
  - PHPUnit `PupilWordingTest::testThePupilReadsJe`
- [ ] **T5**: live: Petra's overview on esdoornveen shows "Milan de Boer" and "28 september tot en met 2 oktober" on her waiting week
