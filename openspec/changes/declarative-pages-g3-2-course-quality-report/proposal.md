# The course quality report is manifest config

## Why
`CourseQualityReport` is a 489-line hand-written page: two pickers (course, optional teacher), a score trend table, a list of free-text answers and a button that opens the improvement action form. It shares none of the fleet's header, actions or cards.

## What changes (plan, built over several runs)
- `CourseQualityReport` becomes a reports page: the score trend is an index over `course-quality-score` with the course and teacher as sidebar filters (columns: period, average score, responses, invitations, response rate), and the free-text answers are a second table over `course-evaluation-response` answers narrowed by the same filters.
- The free-text answers are flattened by a small endpoint (`GET /api/course-evaluation/free-text`, read as the caller), since a table cannot list the nested `answers[].textValue` of a response record.
- "Draft improvement action" becomes a header action that navigates to `ImprovementActionCreate` with the course, teacher and the latest campaign that scopes the course; the campaign pick moves server side into the same endpoint's answer.
- `CourseQualityReport.vue`, its registry entry, its CSS and its unit test are deleted.
