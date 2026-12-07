# tests/postman: the collections CI runs

The Code Quality caller runs every `*.postman_collection.json` in this folder
(`enable-newman: true`, `newman-collection-path: tests/postman`) against a clean
Nextcloud 34 with openregister and integriq. A collection here seeds what it needs
itself and passes on such an instance; nothing here may depend on demo data.

Other collections stay where they are, each with its `@newman exclude` reason:
`tests/integration/learniq.postman_collection.json` (old URLs without
`/index.php/`, expects a seeded register) and the wedge scaffold in
`tests/wedge-scaffolds/`.

## learniq-api-read.postman_collection.json

Every GET route in `appinfo/routes.php`, one folder per controller. Each route gets:

- the admin call: status and body shape. Routes with an id are called with a
  made-up id, so they assert the error path (404, 400, 403 or 422 with an error body).
- an anonymous call that must be refused (401/403) and must not return data.
  The public routes (`/api/health`, `/api/openapi.json`, credential and
  learning-record-share verification, the display and timetable feeds) assert
  their anonymous answer instead.
- a non-admin call that must answer 403, where the route is admin-only or
  limited to a role (planner, coordinator, mentor, ...).
- brute-force protected routes (the portal routes and token links) get one
  anonymous call only: every refused call counts as an attempt against the
  runner's address, and a second one per route trips Nextcloud's 429 throttle.

`00 setup` creates the non-admin user `newman-reach-user`, an app password per
user, and force-imports the learniq register (`POST /api/settings/load`, the
same import `tests/e2e/ci-seed.sh` does), so the run never depends on
`occ app:enable` having imported it. `99 teardown` revokes the app passwords.
Basic auth with the login password costs a slow password hash per request, an
app password does not, which keeps the requests inside the request budget
(`tests/performance/budget.json`, which also holds the dated exceptions for the
setup calls and the made-up-id lookups).

Left out, and why (measured on a clean NC34 + PG16, 7 Dec 2026):

| Route | Why |
|---|---|
| `GET /api/school-activities` | answers 502 `{"error":"unavailable"}` on a clean instance: `SchoolActivityStaff::board()` gets null rows for the activity offer or sign-up schema. Add it once fixed. |
| `GET /api/open-material/search` | answers 503: the installed integriq is too old to search open learning material. Add it once integriq has the search. |

POST, PUT and DELETE routes are the next collection.
