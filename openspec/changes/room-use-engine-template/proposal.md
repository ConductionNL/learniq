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
