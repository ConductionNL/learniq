# Room use report as an engine template

## Why
The room use report computes its figures in the app: `RoomUtilisationService` (390 lines) and `RoomUtilisationController` (237 lines) behind `GET /api/reports/room-use`, drawn by `RoomUtilisationReport.vue`. OpenRegister's report engine already computes, exports and schedules reports, and it now does arithmetic between metrics (openregister#17178), which occupancy needs. So learniq should carry a template and no report code.

## What changes
- A report template `room-use` ships in learniq's register configuration (`lib/Settings/register.d/`), owned by learniq. Per room it gives the hours in use, the open hours, the occupancy rate (hours in use divided by open hours) and the average fill (group size against capacity), filterable by room kind and building, for a chosen period.
- The Reports page reads the figures, exports and schedules from the engine; the user's read rights limit what is counted.
- `RoomUtilisationService`, `RoomUtilisationController`, the `roomUtilisation#report` route, `RoomUtilisationReport.vue` and their tests are removed once the page reads the engine.

## Deliberate differences from the old code
To be filled in by the parity test. Candidates to check first: the weekday by hour grid (share of rooms in use) and the count of lessons without a room are not per-room metrics, so they may become their own sections; open hours depend on the opening hours per weekday and the holiday calendar, which the engine has to read as data.

## Open points
- The opening-hours routes (`roomUtilisation#openingHours`, `#saveOpeningHours`) are settings, not report figures. They stay until they have a settings home of their own.
- The lessons do not come from one schema. `RoomUtilisationService` reads them through `TimetableSourceResolverInterface`: either learniq's own sessions (`LocalSessionTimetableSource`) or Planninq's (`PlanninqTimetableSource`). An engine template has one data source per section, so the plan is a `source` parameter that picks the learniq session schema or Planninq's task schema (both are OpenRegister objects), with the resolver's current choice as the screen's default. Open hours come from the opening-hours setting and the teaching days, not from objects; until the engine can read them as data, the template reports hours in use and average fill, and the occupancy rate is named as a deliberate difference or computed against a stored open-hours figure per room.

## Template as defined (first slice)
The template `room-use` reads `Session` objects for the chosen period (`dateField` is `startsAt`), optionally for one room or one cohort. `use-per-room` gives lessons, minutes and hours in use and the average lesson length per room; `use-per-week` gives lessons and minutes per week bucket. Deliberate differences from the old code, to be confirmed by the parity test:
- Occupancy rate and open hours are not template sections. Open hours per room for a period are the opening hours per weekday over the period's teaching days, minus the holidays and closed study days of the report periods (`RoomUtilisationService::teachingDays`): calendar and settings, not a count over objects. That one calculation stays as `GET /api/reports/room-use/open-hours?from=&to=` (`roomUtilisation#openHoursForPeriod`: teaching days, open hours per room and the window per weekday), next to the opening-hours routes that already stay (see Open points), and the screen divides the engine's `hoursInUse` per room and the weekday by hour minutes by it. Everything else in `RoomUtilisationService` and `RoomUseTally` can then go.
- Average fill (group size against capacity) is not in this slice: group size lives on the cohort, not on the session.
- The room kind and building filters are the optional parameters `roomKind` and `building`, bound to the relation paths `roomId.kind` and `roomId.buildingCode` (OpenRegister's report engine reads a filter through a reference). Difference: with either bound, a lesson without a room is not counted in `lessons-without-room`, where the old report counted it whatever the room filter.
- The weekday by hour grid is the section `use-per-weekday-hour`: minutes in use pivoted by `sessionWeekday` (0 is Monday, as in the old grid) and `sessionStartHour`, two calculations materialised on Session from `startsAt` with `formatDate` (register 0.112.0 to 0.113.0). The screen divides a cell by 60 minutes times the rooms shown times the opening days, as the old share did. Deliberate difference: a lesson is booked under the hour it starts in, where the old code spread it over every clock hour it covers. Stored sessions get the two values on their next save or OpenRegister's temporal sweep. The count of lessons without a room is the section `lessons-without-room` (a `total` count of sessions whose `roomId` is null); the old report's list of the first such lessons is not in the template, the screen can link to the sessions filtered the same way.
- The `source` parameter for Planninq's task schema is not in this slice; the template reads learniq's own sessions.

## Parity test result
`RoomUseParityTest` runs the old `RoomUtilisationService` and a stand-in for the template's `use-per-room` section over one fixture. For lessons inside the opening hours the hours in use per room are equal. Two more cases, found by the test and pinned by it:
- The template counts a lesson whole; the old code clips it to the opening hours (a 07:00 to 09:00 lesson is 2 hours in the template and 1 hour in the old report).
- Cancelled lessons: no longer a difference. The data source filters `lifecycle` with `{"ne": "cancelled"}` (an operator OpenRegister's aggregation filters take), so a cancelled lesson is left out on both sides, and the parity test pins that.
