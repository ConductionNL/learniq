# Tasks: school-activities-create-close-supervise

- [ ] **T1**: create a draft activity: `POST /api/school-activities` (`title`, `kind`, `target`, `termStart`, `capacity`, and the optional fields), refused with 400 `invalid_activity`; the draft carries `status: draft` and `authorRef`
- [ ] **T2**: close an activity: `PUT /api/school-activities/{id}/close`; the Activities page shows "Close for sign-up" on an open activity
- [ ] **T3**: replace the supervisors: `PUT /api/school-activities/{id}/supervisors` (`supervisorRefs`), answering `{activity, promoted}`; more places confirm the longest-waiting children, fewer never takes a place away
- [ ] **T4**: e2e: `tests/e2e/school-activities-create-close-supervise.spec.ts` for the three scenarios (written, runs in the nightly)
