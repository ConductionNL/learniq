# Proposal: coverage matrix cells without a depth

## Why

The scenario "A coordinator sees which goals of groep 5 are taught and tested" was amended to the drawn board: a cell reads only its status ("Gepland en getoetst", "Gepland", "Niet gedekt"), without a depth. The requirement text, the matrix builder and its test still added the deepest depth's level label to the cell, so the page did not match the board and the scenario could not be linked to a passing test.

## What changes

- `coverageMatrix` fills a cell with the status word only; `statusLabel` (status plus depth) stays for any other caller.
- The view no longer passes the framework's level labels to the matrix.
- The requirement sentence says "without a depth", matching its scenario, which now links to the unit test that asserts it.

## Impact

- `src/utils/curriculumCoverage.js`, `src/views/CurriculumCoverageMatrixView.vue`, `tests/unit-js/curriculumCoverage.test.mjs`, `openspec/specs/competency/spec.md`.
- Story: ConductionNL/learniq#3946.
