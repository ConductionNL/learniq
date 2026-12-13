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
  All portal routes share one throttle action (`learniq_portal_assertion`), so
  after Nextcloud's ten attempts the later portal calls of the run are refused
  with 429 instead of 401. The portal anonymous calls therefore accept 401 or
  429 and assert that neither answer carries portal data.

`00 setup` creates the non-admin user `newman-reach-user`, an app password per
user, and force-imports the learniq register (`POST /api/settings/load`, the
same import `tests/e2e/ci-seed.sh` does), so the run never depends on
`occ app:enable` having imported it. `99 teardown` revokes the app passwords.
Basic auth with the login password costs a slow password hash per request, an
app password does not, which keeps the requests inside the request budget
(`tests/performance/budget.json`, which also holds the dated exceptions for the
setup calls and the made-up-id lookups).

Error paths that depend on an optional app being absent (measured on a clean NC34 +
PG16 with openregister and integriq, 7 Dec 2026, the same apps CI installs) are asserted
as such, and need updating when CI installs that app:

| Route | Answer on the CI instance |
|---|---|
| `GET /api/school-activities` | 502 `{"error":"unavailable"}`: the activity offers and sign-ups live in portaliq's register, and portaliq is not installed. |
| `GET /api/open-material/search` | 200 with a search page (`total`, `page`, `pageSize`, `records` each with a licence `decision`) when integriq reaches Wikiwijs; its own JSON 503 when the source is unreachable. Both answers are asserted (13 Dec 2026: integriq searches open learning material now). |

## learniq-api-write.postman_collection.json

Every POST, PUT and DELETE route in `appinfo/routes.php`, one folder per controller,
in the same pattern:

- an anonymous call that must be refused (401/403), or for the public routes (LRS,
  cmi5 fetch, credential verification, the portal) its anonymous answer.
- a non-admin call that must answer 403 where the route is admin-only or role-gated.
- the admin call with an empty JSON body and made-up ids: the error path (400, 404,
  409, 422), or the app's own JSON 503/409 when an optional app or service is missing
  (shillinq, planninq, cmi5 playback). The few idempotent ones (`PUT
  /api/lesson-onboarding/folder`, `PUT /api/preferences/{key}`, `POST` then `DELETE
  /api/timetable/feed`) assert their answer and its shape.

Admin calls left out on purpose (their anonymous and non-admin refusals still run):
key generation and rotation (`/api/credentials/admin/generate-key`,
`/api/settings/signing-key/rotate`, `/api/cmi5/admin/generate-key`), settings writes
(`/api/settings`, `/api/setup/config`, `/api/admin/action-matrix`,
`/api/admin/store-registry`, `/api/admin/timetable-exchange`,
`/api/l10n/ai-translated/reviewed`), `/api/credentials/migrate` (migrates every
credential), the two `/api/today/.../reminders` routes (notify people) and
`/api/settings/load` (the setup step calls it).

Happy paths with seeded objects (create, then read back) are the next step; these
two collections reach all 241 API routes.

## learniq-api-parameter-range.postman_collection.json

An int `limit` outside 1..500 (Nextcloud's dispatcher range check) answers 400
`{"error": "parameter_out_of_range", "parameter", "value", "min", "max"}` as JSON
since #3285, never the HTML 500 page. Asserted on the one learniq action that takes
one, `GET /api/lrs/statements`: bounds 1 and 500, the default 50, a course filter,
0/501/1000/-4/abc, a non-admin user (their own statements only; 400 out of range)
and an anonymous caller (401). Seeds its own user and removes it. With the
middleware unregistered 18 of 50 assertions fail. Generated by `gen_lq_range.py`
(cov tools on the state branch).
