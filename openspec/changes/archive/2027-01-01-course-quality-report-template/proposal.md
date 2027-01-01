# Course quality report as an engine template

## Why
The course quality report computes its score trend in the browser (`CourseQualityReport.vue`). OpenRegister's report engine already renders a rows section with filters, sorting and the csv, xlsx, ods, html, pdf and json writers, and applies the reader's rights. A report template makes exports and schedules available without app code.

## What changes
- A template `course-quality` ships as a seed object in `lib/Settings/learniq_register.json`: the quality scores of one course (parameter `course`, required; every teacher's rows come back), with the five figures of the old trend table, oldest period first.
- `CourseQualityReportTemplateTest` checks the template's source, parameters, columns and formats.
- The screen reads the trend from `POST /api/reports/generate` (format json, section `trend`, one call per course) through `src/utils/courseQualityTrend.js`; the browser-side score fetch, filter and sort are gone.
- Export buttons on the screen for the engine's csv, xlsx, ods, html and pdf writers (second slice).

## Deliberate differences
- The free-text answers and the "draft improvement action" link stay in the screen: they are not report figures. The answers are read from the response objects, as before.
- The engine sorts by academic year; the old screen sorted by year and period together. The period is shown as its own column.
- There is no `teacher` parameter: the engine refuses a render that omits an optional parameter used in a filter. The template lists a `teacherId` column and the screen narrows by teacher (and picks the course-level rows) from the one answer.
- The screen sorts each year's periods itself, because the engine sorts by academic year only.
