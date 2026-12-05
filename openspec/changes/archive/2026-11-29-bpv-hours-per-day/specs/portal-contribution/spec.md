## ADDED Requirements

### Requirement: A student writes hours per day and keeps a draft

The student audience MUST offer `writeHourDay`, which adds or replaces the day line of her own week that holds the date (creating that week as a draft when absent), and MUST let her keep the week as a draft or submit it. Her overview MUST name a placement workday of today without a day line. She MUST be able to set her own estimate on her own `werkproces-progress` rows.

#### Scenario: Kept for later
- **GIVEN** Milan writes Monday and chooses "Bewaren voor later"
- **WHEN** Petra opens her hours to approve
- **THEN** week 41 is not among them, and Milan's week reads as a draft
- @e2e tests/e2e/portal-design/esdoornveen.spec.ts

#### Scenario: Today's hours not yet written
- **GIVEN** Milan's placement at Bakker Techniek BV with workdays Monday to Wednesday and day lines up to Monday 5 October
- **WHEN** he opens his overview on Tuesday 6 October
- **THEN** it reads "Je uren van vandaag zijn nog niet geschreven" with the button "Uren van vandaag schrijven" to his hours page, and on Thursday 8 October, or once Tuesday is written, it does not
- @e2e exclude the rule is portaliq's `today` key (node test `tests/task-on-its-own-weekdays.spec.mjs` there); here PHPUnit `HourWeekListenersTest::testThePlacementListsTheDaysWithHours`, `VocationalCollegeExampleSetTest::testMilansPlacementListsHisWorkdaysAndWrittenDays` and `GuardianSitePagesTest::testThePupilOverviewAndShortMenu`

#### Scenario: Not her own work process
- **GIVEN** a `werkproces-progress` row of another student
- **WHEN** Milan sets an estimate on it
- **THEN** it is refused and nothing changes
- @e2e exclude refusal asserted in the action's unit tests

### Requirement: A student adds a photo to a day

`writeHourDay` MUST declare one photo (`files: {field: photo, max: 1, maxBytes: 10485760, label: "Add a photo"}`), sent by portaliq multipart beside the day's fields. The receiver MUST refuse with 422, before the day is written, more than one file, a file that is no image (JPEG, PNG, WebP, HEIC or HEIF), one over 10 MB or one it cannot read. A day written with a photo MUST keep the photo in its week's folder, named after the day, and MUST write the file's id as `photoRef` on that day's line only; the answer MUST say whether the photo was kept. Saving the day again without a photo MUST keep its `photoRef`. The form MUST never take a `photoRef` itself.

#### Scenario: Milan adds a photo of the board
- **GIVEN** Milan's Monday kept for later
- **WHEN** he saves it again with `bord.jpg` under "Foto toevoegen"
- **THEN** the week's folder holds `foto-<date>.jpg`, the Monday's line names it in `photoRef`, and saving the Monday again without a photo keeps it
- @e2e tests/e2e/portal-design/esdoornveen.spec.ts

#### Scenario: A file that is no photo
- **GIVEN** the same form
- **WHEN** he sends `notes.pdf` with his Monday
- **THEN** it is refused and the Monday stays as it was
- @e2e tests/e2e/portal-design/esdoornveen.spec.ts

