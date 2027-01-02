## Tasks
- [x] Write the OpenSpec change for this report (proposal, spec delta with these scenarios, tasks)
- [x] Define the template `room-use` in learniq's register configuration (lib/Settings/register.d/31-room-use-template.json, shape test RoomUseReportTemplateTest)
- [x] Parity test: old room use report code against the template on a fixture (tests/Unit/Service/RoomUseParityTest.php: equal hours per room inside opening hours; the two differences below are pinned)
- [ ] Point the screen, route, exports and schedules at the engine (done so far: `src/utils/roomUseEngine.js` builds the engine request and reads the `use-per-room` rows, tested in tests/unit-js/roomUseEngine.test.mjs; the screen still shows occupancy, the weekday grid and the unassigned lessons, which the template does not have yet, so it is not switched over)
- [ ] Remove the old classes, routes and tests
