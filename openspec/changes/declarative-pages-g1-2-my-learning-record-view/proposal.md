# My learning record is manifest config

`MyLearningRecordView` (`/learning-records/me`) is an 859-line hand-written view inside its own page root, registered as a `type: "custom"` page. It shows the learner's aggregate record (credentials, final grades, lesson completion, competency attainments, portfolios, report cards, verified external training, work-placement) read from `GET /api/learning-records/me`, and offers two panels: export my record (generate, coverage report, download) and share my export (create with a mandatory expiry, list, revoke).

The page becomes a manifest `type: "detail"` page over that endpoint as a singleton record (`entitySource: "endpoint"`, `sourceConfig.singleton`), so it shares the fleet's header, tabs and cards. The aggregate figures become widgets over the record's fields. The export and share panels are OpenRegister schemas (`learning-record-export`, `learning-record-share`), so they show as related collections, or stay as registered section components the page mounts through `bodyWidgets` where a collection cannot carry the generate and revoke actions.

Every function of the old page stays reachable with the same rights check: the read is the same endpoint, and export and share keep their own schemas' authorisation.

Story: ConductionNL/learniq#4642 (split from #4158).

## Build order

1. Bump `@conduction/nextcloud-vue` to a release with ConductionNL/nextcloud-vue#3765 and #3766.
2. Declare the page and the aggregate widgets.
3. Export and share panels as related collections or section components.
4. Delete `MyLearningRecordView.vue` and its CSS, and move its specs to the manifest assertions.
