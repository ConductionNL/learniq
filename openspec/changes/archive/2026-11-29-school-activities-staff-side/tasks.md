# Tasks: school-activities-staff-side

- [x] **T1**: the staff page `Activiteiten` in learniq's menu, drawn on `learniq/LqActiviteiten`: the activities of the school with their places, confirmed sign-ups and waiting list
  - The index page `SchoolActivities` (`/school-activities`, `src/manifest.d/school-calendar.json`) reads its rows from `GET /api/school-activities` (`entitySource: endpoint`): activity, status, start, places, confirmed and waiting list, with "Open for sign-up" on a draft (`PUT /api/school-activities/{id}/open`). The menu entry `Activities` sits beside the School calendar, for the roles `activity.manage` is seeded for, and not for a company; the simple structure profile lists it among its removals. No Add, import or delete: guardians sign up on the portal. Test: `tests/unit-js/schoolActivitiesPage.test.mjs`.
- [x] **T2**: open an activity: places are the lower of the capacity and the supervisors times the children per supervisor; an activity without a place is refused with `no_places` and stays a draft
  - `SchoolActivityStaff::open()` behind `PUT /api/school-activities/{id}/open`; places in `ActivityPlaces::placesFor()`.
- [x] **T3**: the roster of one activity, with a photo consent mark per child when the activity takes photos
  - `GET /api/school-activities/{id}/roster`: confirmed and waiting children, each with the signing guardian's `news` photo consent when `photosTaken`.
- [x] **T4**: attendance per session: present, absent or excused per confirmed child, a second mark updates the first, a child without a confirmed place is refused with `not_confirmed`
  - `PUT /api/school-activities/{id}/attendance` (`sessionId`, `childRef`, `status`), refused with 422 `unknown_session`, `not_confirmed` or `invalid_status`.
- [x] **T5**: read and write portaliq's `activityOffer`, sign-up and attendance records through OpenRegister (see the assumption in the proposal)
  - `ActivityRecords` reads and writes portaliq's `activityOffer`, `activitySignup`, `activityAttendance` and `guardianAudienceFixture` through OpenRegister; every endpoint sits behind the action `activity.manage`.
- [x] **T6**: move the staff calls out of portaliq's admin once the learniq page works, so one staff side remains
  - Coordinator decision 29 Nov 2026, option (b): learniq took create, close and supervisors (learniq#2927, change `school-activities-create-close-supervise`) and portaliq's consent rule on open (learniq#2929); portaliq dropped every staff activity route except contributions (portaliq#2991, change `activity-staff-side-lives-in-learniq`). Nothing was deleted from data.
