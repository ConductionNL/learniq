# Tasks: school-activities-create-close-supervise

- [x] **T1**: create a draft activity: `POST /api/school-activities` (`title`, `kind`, `target`, `termStart`, `capacity`, and the optional fields), refused with 400 `invalid_activity`; the draft carries `status: draft` and `authorRef`
  - `SchoolActivityPlanning::create()` over `ActivityDraft::build()` (portaliq's admin rules), behind `activity.manage`. PHPUnit `ActivityDraftTest`, `SchoolActivityPlanningTest`, `SchoolActivityControllerTest`.
- [x] **T2**: close an activity: `PUT /api/school-activities/{id}/close`; the Activities page shows "Close for sign-up" on an open activity
  - `SchoolActivityPlanning::close()`; the `close-activity` action on `SchoolActivities` (`visibleWhen` status open), en/nl strings (nl marked AI-translated). Test: `tests/unit-js/schoolActivitiesPage.test.mjs`.
- [x] **T3**: replace the supervisors: `PUT /api/school-activities/{id}/supervisors` (`supervisorRefs`), answering `{activity, promoted}`; more places confirm the longest-waiting children, fewer never takes a place away
  - `SchoolActivityPlanning::setSupervisors()` and its promotion in `ActivityPlaces::waitlist()` order.
- [x] **T5**: opening keeps portaliq's consent rule: an activity with `consentRequired` and no `consentStatement` is refused with 422 `no_consent_statement` and stays a draft, so portaliq can drop its open route
  - `SchoolActivityStaff::open()`; PHPUnit `SchoolActivityStaffTest`, `SchoolActivityControllerTest`.
- [ ] **T4**: e2e: `tests/e2e/school-activities-create-close-supervise.spec.ts` for the three scenarios (written, runs in the nightly; needs portaliq on the instance)
