# Tasks

- [x] 1. Check `@conduction/nextcloud-vue`: this page needs only the week grid (nextcloud-vue#3772, closed 31 Dec 20:30 UTC), which 2.313.0-dev.48 (published 31 Dec 22:20 UTC) carries; the page uses none of #3770 (public pages), #3780 (data matrix) or #3781 (multi-source index), so no bump
- [x] 2. Declare `MyTimetable` as a `type: "dashboard"` page with the week widget
- [x] 3. Move the week, its controls, its changes and its dialogs into `MyTimetableWeekWidget`; register it
- [x] 4. Remove `src/views/MyTimetable.vue` (moved into the widget, without its page root and header) and update the tests that read it
- [ ] 5. Spec delta and tests: manifest and widget assertions (done, tests/unit-js/myTimetablePage.test.mjs); Playwright for the week and the functions on a running stack (to do)
