# Tasks

- [ ] 1. Check that `@conduction/nextcloud-vue` carries nextcloud-vue#3770, #3772, #3780 and #3781 (learniq pins 2.313.0-dev.48; #3772, the week grid, is in it, the other three are still to check)
- [x] 2. Declare `MyTimetable` as a `type: "dashboard"` page with the week widget
- [x] 3. Move the week, its controls, its changes and its dialogs into `MyTimetableWeekWidget`; register it
- [x] 4. Remove `src/views/MyTimetable.vue` (moved into the widget, without its page root and header) and update the tests that read it
- [ ] 5. Spec delta and tests: manifest and widget assertions (done, tests/unit-js/myTimetablePage.test.mjs); Playwright for the week and the functions on a running stack (to do)
