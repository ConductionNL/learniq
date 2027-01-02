# The conference schedule board page is manifest config

`ConferenceScheduleBoard` on `/conferences/schedule-board` becomes a declared `type: "dashboard"` page (story 4638). The shared header and the title come from the manifest. The body is one section, `ConferenceScheduleBoard`, registered as `kind: "section"`.

The section keeps the round picker, the waitlisted signups with their unmet teacher request, the manual slot action and the regenerate trigger. They act on one round together, so no stat, chart or table widget replaces it. The view loses its own page header.
