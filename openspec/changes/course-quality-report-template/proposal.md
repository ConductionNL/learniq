# Course quality report as an engine template

## Why
The course quality report computes its score trend in the browser (`CourseQualityReport.vue`). OpenRegister's report engine already renders a rows section with filters, sorting and the csv, xlsx, ods, html, pdf and json writers, and applies the reader's rights. A report template makes exports and schedules available without app code.

## What changes
- A template `course-quality` ships as a seed object in `lib/Settings/learniq_register.json`: the quality scores of one course (parameter `course`, required) and optionally one teacher (parameter `teacher`), with the five figures of the old trend table, oldest period first.
- `CourseQualityReportTemplateTest` checks the template's source, parameters, columns and formats.
- Next slice: the screen reads the trend from `POST /api/reports/generate` (format json) and offers the engine's exports.

## Deliberate differences
- The free-text answers and the "draft improvement action" link stay in the screen: they are not report figures. The answers are read from the response objects, as before.
- The engine sorts by academic year; the old screen sorted by year and period together. The period is shown as its own column.
