# Tasks

- [x] Check that `@conduction/nextcloud-vue` in `package.json` is a release carrying ConductionNL/nextcloud-vue#3767; bump it if not.
- [x] `ContactHoursReport`: declare as reports page, endpoint source, table/stat widgets.
- [x] Delete `ContactHoursReport` and any CSS that is no longer used, and update or remove its specs.
- [x] Write the OpenSpec change `openspec/changes/declarative-pages-g3-1-contact-hours-report/` (proposal, tasks, spec delta) with this story's Given/When/Then as its scenarios.
- [x] Tests for both scenarios: `tests/unit-js/contactHoursCsv.test.mjs` (the declared page, the export and its rows); a Playwright run on a live stack is still to do.
