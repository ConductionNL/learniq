# Tasks: homework-reads-where-her-work-stands

- [x] **T1**: `Assignment.courseName` in the register; ReadableCopies writes it from the course.
  - PHPUnit `HomeworkCourseNameCopyTest`.
- [x] **T2**: the overview: the first open homework as the card under the greeting; "Huiswerk en toetsen" as rows with the day and subject above the title and her submission's stage as the pill; "Alles van deze week".
  - PHPUnit `GuardianSitePagesTest::testThePupilOverviewAndShortMenu`, `PortalManifestGoldenTest` (re-recorded), `StudentTimetableTest`.
- [x] **T3**: the label translator keeps a stored-value `fallback` and translates `statusLabels`; "Alles van deze week" in nl.
  - PHPUnit `PortalLabelTranslatorTest`.
- [x] **T4**: vo example set: Fenna's two hand-ins and economie due Friday 2 October (`scripts/example-sets/vo.py`).
  - PHPUnit `SecondarySchoolExampleSetTest`.
- [x] **T5**: live: Fenna's overview on Mijn Zuiddrecht beside vaartveld/MyOverview; `tests/e2e/portal-design/vaartveld.spec.ts`.
- [x] **T6**: `openspec validate homework-reads-where-her-work-stands --strict`
