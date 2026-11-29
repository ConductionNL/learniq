# Tasks: past-course-days-drop-off

- [x] **T1**: `upcoming` follows the last course day when today is known (`EmployerBookingFacts`, `EmployerBookingProjection`)
  - PHPUnit `EmployerBookingFactsTest::testABookingStopsBeingComingAfterItsLastDay`, `PortalEmployerBookingsTest`
- [x] **T2**: `PastCourseDaysJob`, hourly, in info.xml
  - PHPUnit `PastCourseDaysJobTest`
- [x] **T3**: live: proof run 4
  - Live 29 Nov 2026 (sandbox NC 34.0.6 + PostgreSQL 16, OpenRegister main, learniq development; training set loaded on 28 Nov, so its story moved to this week): before the job, the confirmed bookings of Monday 23 and Thursday 26 November still read `upcoming: true` on Sunday 29 November; after `PastCourseDaysJob` ran once (`occ background-job:execute`), both read `false` and the bookings of 8 and 10 December, 22 December and 14 January stay coming. Red found on the way and fixed in the same PR: the load had moved "dinsdag 20 en woensdag 21 oktober" to "dinsdag 20 en woensdag 9 december" (`DemoDates`: a weekday after "en" ended the day list). Change archived, spec synced.
