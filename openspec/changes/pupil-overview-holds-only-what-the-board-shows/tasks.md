# Tasks: pupil-overview-holds-only-what-the-board-shows

- [x] **T1**: the overview's mentor-talk tasks block without a label; the quick actions and the messages leave the overview.
  - PHPUnit `GuardianSitePagesTest::testThePupilOverviewAndShortMenu`
- [x] **T2**: "Laatste cijfers" as rows (subject, test, grade) and "Alle cijfers" under it.
  - PHPUnit `GuardianSitePagesTest::testThePupilOverviewAndShortMenu`, `PortalManifestGoldenTest` (re-recorded)
- [x] **T3**: live: Fenna de Jong's overview on Mijn Zuiddrecht beside vaartveld/MyOverview, and `tests/e2e/portal-design/vaartveld.spec.ts`.
- [x] **T4**: `openspec validate pupil-overview-holds-only-what-the-board-shows --strict`
