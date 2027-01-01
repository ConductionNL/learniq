# Tasks

- [x] 1. Check that `@conduction/nextcloud-vue` carries nextcloud-vue#3770, #3772, #3780 and #3781 (learniq pins 2.313.0-dev.48, which does; no bump)
- [ ] 2. Declare `MyTimetable` as a `type: "dashboard"` page with the week widget and the changes widget
- [ ] 3. Move the week, its controls and its dialogs into `MyTimetableWeekWidget`, and the changes list into `MyTimetableChangesWidget`; register both
- [ ] 4. Delete `src/views/MyTimetable.vue` and the CSS no longer used; update or remove its specs
- [ ] 5. Spec delta and tests (manifest assertion, widget unit tests, Playwright for the week and the functions)
