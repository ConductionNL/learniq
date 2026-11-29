# Tasks: trainer-reads-whose-week-it-is

- [x] **T1**: `bpv-hour-week` copies `learnerName` and `weekLabel`; `HourWeekLabel`; backfill; register 0.87.0
  - PHPUnit `ReadableCopyStampTest::testAWeekOfHoursNamesItsStudentAndDays`, `ReadableCopyStampTest::testStampedRowsPassTheRealSchemas`
- [x] **T2**: the trainer's "Hours to approve" task and list read the student and the days
  - PHPUnit `GuardianSitePagesTest` (the praktijkopleider overview's `titleFields`)
- [x] **T3**: the guardian's absence form asks one "Wanneer?" question that fills `dateFrom` and `dateTo` (illness open-ended), keeping the reason field. This needs a date-range answer in portaliq's multi-step form first (a dependency in portaliq).
  - portaliq#3075 adds the date-range answer (a `dateChoices` field with `rangeEnd` and `openEndWhen`, REQ-SDR-001); the guardian's `dateFrom` is now `When?` with `rangeEnd: dateTo` and `openEndWhen` on `reasonKind` `illness`, and `PortalLabelTranslator` leaves the open-end rule untranslated.
  - PHPUnit `GuardianSitePagesTest::testTheGuardianSaysWhenInOneQuestion`, `PortalLabelTranslatorTest::testARangeOpenEndIsNotTranslated`, golden `PortalManifests.json` re-recorded
- [x] **T4**: the pupil reads "je"
  - PHPUnit `PupilWordingTest::testThePupilReadsJe`
- [x] **T5**: live: Petra's overview on esdoornveen shows "Milan de Groot" and the week's days on her waiting week
  - e2e `portal-design/esdoornveen.spec.ts` "Petra's overview names the student and the days of the waiting week" (live 7/7 hours flow, 29 Nov 2026, NC 34 + MariaDB sandbox); the scenario names the seeded student (mbo set: Milan de Groot)
