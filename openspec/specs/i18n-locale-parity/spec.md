# i18n-locale-parity Specification

## Purpose
Every translation learniq ships stays in step with the English source. The parity check in
`tests/l10n/check-l10n-parity.js` runs on every pull request through `npm run check:specs`, as a ratchet
against `l10n/.l10n-parity-baseline.json`: Dutch may gain no new gap, no other shipped locale may lose a
translation it already has, and an improvement is only accepted once the tighter baseline is committed.

## Requirements

### Requirement: Every shipped locale MUST be checked for key parity against the English source on every PR
The existing `tests/l10n/check-l10n-parity.js` checker (which enumerates the 36 shipped `l10n/*.json` locales) MUST be invoked by `npm run check:specs` (the composite command already run by
`.github/workflows/spec-validation.yml`), not left as dead code reachable only via a manual
`node tests/l10n/check-l10n-parity.js` invocation. A PR that adds an English-source string without adding
the corresponding key to every required locale MUST fail this check (or, if the coverage-ratchet sequencing
in tasks.md §3 is chosen, MUST fail for any *newly introduced* gap). The ratchet was chosen (tasks.md 3.1): the
strict locale `nl` MUST gain no new gap, and every other required locale MUST NOT lose a translation it has
against `l10n/.l10n-parity-baseline.json`. An improvement MUST also fail until the baseline is rewritten, so
the tighter number is committed.

#### Scenario: A new English string ships without a Dutch translation
<!-- @e2e exclude covered by tests/unit-js/l10nParityRatchet.test.mjs 'Scenario "A new English string ships without a Dutch translation"' (node unit test, npm run test:js-unit; build-tooling gate, no DOM surface) -->

- **GIVEN** a PR adds a new key to `l10n/en.json` only
- **WHEN** CI runs `npm run check:specs`
- **THEN** the `check:l10n` step fails and blocks the merge, naming the missing key and the locale(s) missing it

#### Scenario: The full locale set is validated, not just the primary NL locale
<!-- @e2e exclude covered by tests/unit-js/l10nParityRatchet.test.mjs 'Scenario "The full locale set is validated, not just the primary NL locale"' (node unit test, npm run test:js-unit; build-tooling gate, no DOM surface) -->

- **GIVEN** `l10n/nl.json` gains no new gap but `l10n/de.json` drops a translation it had at the baseline
- **WHEN** `npm run check:l10n` runs
- **THEN** the check still fails, naming `de` and how many translations it lost, because every one of the 36
  required locales is ratcheted, not only the primary NL Design System locale

### Requirement: A user on the Dutch locale reads the screens and notifications in Dutch

Every string learniq shows on a screen MUST have a Dutch value in `l10n/nl.json`, every schema shown in a form MUST carry a Dutch name, and every notification MUST carry an `nl` subject. A user whose Nextcloud language is Dutch MUST see the screens and receive the notifications in Dutch.

#### Scenario: A Dutch teacher opens the app

<!-- @e2e exclude covered by tests/unit-js/dutchLocale.test.mjs 'Scenario "A Dutch teacher opens the app"' and 'every string of the browser catalogue has a Dutch value' (node unit test, npm run test:js-unit) -->

- **GIVEN** a teacher whose Nextcloud language is Dutch
- **WHEN** they open the learning plans list and a plan's page
- **THEN** the menu, the page titles, the column labels and the buttons read in Dutch

#### Scenario: A Dutch parent gets a notification

<!-- @e2e exclude covered by tests/unit-js/dutchLocale.test.mjs 'Scenario "A Dutch parent gets a notification"' (node unit test, npm run test:js-unit) -->

- **GIVEN** a parent whose Nextcloud language is Dutch, and a lesson of their child is cancelled
- **WHEN** the notification is delivered
- **THEN** its subject is the `nl` subject of the rule
