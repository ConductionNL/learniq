# Tasks

- [x] Check that `@conduction/nextcloud-vue` in `package.json` is a release carrying ConductionNL/nextcloud-vue#3770, #3772, #3780, #3781; bump it if not.
- [x] `LearningRecordShareVerifyView`: declare as a `type: "detail"` page with `mode: "public"`, `entitySource: "endpoint"` on `/apps/learniq/api/learning-record-shares/{id}/verify`, and `notFoundReasons` with one message per denial reason.
- [x] Delete `LearningRecordShareVerifyView` and any CSS that is no longer used, and update or remove its specs.
- [x] Write this OpenSpec change, then the tests.
