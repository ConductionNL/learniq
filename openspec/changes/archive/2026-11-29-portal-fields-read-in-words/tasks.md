# Tasks: portal-fields-read-in-words

- [x] **T1**: `PortalFieldWords`, applied in `PortalContributionProvider::getContribution()`
  - PHPUnit `PortalFieldWordsTest::testEveryReadFieldHasALabelAndEveryValueWords`, `testDeclaredWordsWinAndTheSchemaFillsTheRest`
- [x] **T2**: attendance reads minutes late; dates without seconds on attendance and conference rounds
  - PHPUnit `PortalFieldWordsTest::testAttendanceReadsMinutesLate`, `PortalContributionProviderTest`
- [x] **T3**: live: proof run 4
  - Live 29 Nov 2026 (sandbox NC 34.0.6 + PostgreSQL 16, OpenRegister main, portaliq and learniq development; po, vo, mbo and training sets). Every page of the account menu was opened and its text searched for raw values, English labels and seconds (`illness`, `approved`, `submitted`, "Lifecycle", "Submitted at", "Booking mode", "minutes present", `hh:mm:ss`, ISO times): Fatima Hulstkamp on De Wilgenboom (13 pages, through a stub DigiD broker), Fenna de Jong on Vaartveld (12 pages) and Milan de Groot on Esdoornveen (11 pages). One red: the pupil's own absence list read `illness` and `approved`. Learniq sent the value words on the fields, but portaliq's list draws a column's value words only, and the pupil's collection had no columns. `studentExcuseRequests` now has the columns her guardian's list has, with the absence kinds and statuses as value labels (PHPUnit `PortalFieldWordsTest::testThePupilsAbsenceListReadsInWords`, golden updated); rerun clean on all three. Change archived, spec synced.
