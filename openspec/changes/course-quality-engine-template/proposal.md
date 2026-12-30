# Course quality report as an engine template

## Why
The course quality report computes its figures in the browser (`src/views/CourseQualityReport.vue`, 489 lines). OpenRegister's report engine already produces, exports and schedules reports, so the app should carry a template and no report code.

## What changes
- A report template `course-quality` ships in `lib/Settings/register.d/30-course-quality-template.json`, owned by learniq. It reads the `CourseQualityScore` roll-ups, for one course and optionally one teacher.
- The screen asks the engine for the figures and exports; the user's read rights limit what is counted.
- `CourseQualityReport.vue`, its registry entry and its tests are removed once the page reads the engine.

## Deliberate differences from the old view
- The old table listed one row per `academicYear` plus `period`. The template groups the period table by `period` alone, because a grouped section has one grouping field; the average score per academic year has its own section.
- The response rate is computed as responses divided by invitations, as a whole percentage, instead of reading the stored `responseRate` of each row. A period without invitations reads 0, where the old view showed a dash.
- The averages are the engine's average over the rows of a group; the old view showed each row's own average, which is the same figure when a period holds one row.

## Open points
- The free-text answers and the "Draft improvement action" button are not figures. They stay as a small custom view until the engine has a list section for them, or move to a detail page.
- Where the app loads `register.d` objects is to be confirmed against the register import before the old view is removed.
