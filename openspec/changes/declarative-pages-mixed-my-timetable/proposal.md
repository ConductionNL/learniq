# My timetable as a declared page

## Why

`MyTimetable` on `/my-timetable` is a routed `type: "custom"` page (learniq#4634, split from learniq#4161). Its component, `src/views/MyTimetable.vue`, is 1,249 lines and draws its own page root (`lq-board-page`), header and cards instead of a shared page type. The fleet's pages are manifest configuration over shared widgets, so this page should be too.

## What the page offers today

Every one of these stays reachable, with the same rights check (the endpoints are unchanged and scope the data on the server):

| Function | Today | In the declared page |
| --- | --- | --- |
| Page title and week caption | `CnPageHeader` in the view, "Week timetable" over the lesson-hour grid | The dashboard page's header reads "My timetable"; over the lesson-hour grid the widget keeps the heading "Week timetable" ("Weekrooster") with the week caption under it |
| Whose timetable (own, mentor class, other allowed timetables) | `CnSegmentedControl` in the header | Inside the week widget |
| Previous week, This week, Next week | Header buttons | Inside the week widget |
| Views: lesson hours, week, today | Options menu (radio) | Inside the week widget |
| Subscribe in your calendar (secret feed address) | Options menu, opens `CnSecretAddressCard` | A header action of the week widget, same card |
| School timetable note (source planninq) | `NcNoteCard` | Inside the week widget |
| Today's changes (cancelled, moved, substituted) | A `CnDetailCard` list | Inside the week widget, same card |
| The week as day columns and lesson hours | `CnWeekGrid` | Inside the week widget |
| Standby duties | Rows in the week | Inside the week widget |
| Open a session (deep link to `SessionDetail`) | Click on an item | Unchanged |
| Join an online lesson | Button on the session | Unchanged |
| Add a note to a lesson (teacher) | Button, opens the note dialog | Unchanged |
| Manage a session: cancel or assign a substitute (teacher) | Button, opens `SubstitutionModal` | Unchanged |

## What changes

- `MyTimetable` becomes a `type: "dashboard"` page in `src/manifest.d/my-learning.json`, with no component of its own.
- The week, its controls, its changes and its dialogs become one registered `kind: "widget"` entry, `MyTimetableWeekWidget`, rendered on the shared widget chrome. No built-in widget can express it: it reads three learniq endpoints (`/api/timetable/mine`, `/api/timetable/of`, `/api/standby/mine`) and opens learniq's own dialogs.
- The changes card stays inside the week widget, because it is computed from the same response; splitting it into its own widget would fetch the week twice.
- `src/views/MyTimetable.vue` moves to `src/views/widgets/MyTimetableWeekWidget.vue`, without its page root (`lq-board-page`) and its `CnPageHeader`.

The shared index page with `calendar.view: "week"` (nextcloud-vue#3772) was considered. It draws the week from one endpoint by date range, but it has no place for the scope switch, the standby rows, the notes or the substitution dialog, so the week stays a registered widget over `CnWeekGrid`.

## Impact

- `src/manifest.d/my-learning.json`, `src/registry.js`, `src/views/MyTimetable.vue` (moved to `src/views/widgets/MyTimetableWeekWidget.vue`), `src/dialogs/SubstitutionModal.vue` (comment).
- Spec `personal-timetable`: a requirement for the page as a declared dashboard page.
- No backend change.
