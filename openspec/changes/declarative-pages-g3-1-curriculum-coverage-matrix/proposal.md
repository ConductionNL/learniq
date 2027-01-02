# The curriculum coverage matrix is manifest config

## Why

`CurriculumCoverageMatrix` is a 397-line hand-written page: a framework picker, a subject picker, a read-only matrix of goals by year and a gap list. It shares none of the fleet's header, actions or cards (ConductionNL/learniq#4621, split from #4159).

## What changes (plan, built over several runs)

- `@conduction/nextcloud-vue` moves to 2.313.0-dev.94, which carries the endpoint-backed read-only `data-matrix` widget (ConductionNL/nextcloud-vue#3969) and the picker parameters (#3965). The bump is the first slice.
- `CurriculumCoverageMatrix` becomes a reports page with a framework picker and a subject picker, a `data-matrix` widget with a `source` endpoint, and a table of the gaps per subject and year.
- A small read endpoint answers both widgets, as the caller: the matrix as `{ rows: [{ id, label, group? }], columns: [{ key, label }], cells }` and the gap list as rows. It ports the layout rules of `src/utils/curriculumCoverage.js` (goal tree order, planned and assessed words, year columns) to PHP, so the rules are tested once, server side.
- `CurriculumCoverageMatrixView.vue`, its registry entry, its CSS and its unit test are deleted once the page is live.

## Out of scope

The rollup that keeps the `CurriculumCoverage` rows current does not change.
