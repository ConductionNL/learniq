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
