## MODIFIED Requirements

### Requirement: Staff reach the proctoring flag review page

Learniq MUST offer a page at `/assessments/proctoring/review` that lists, one row per flag, every flag of a `ProctoringSession` whose `reviewDecision` is `pending`, oldest first. The page MUST be a manifest `index` page over the endpoint `GET /api/proctoring/review-queue`, not a custom view, and the endpoint MUST answer only users in `instructors` or `compliance-officers` and administrators. The page MUST be reachable from the Assessments menu and from the Proctoring sessions list for users in `instructors` or `compliance-officers`, and the menu entry MUST NOT show for anyone else.

#### Scenario: A teacher opens the queue

- **GIVEN** a native test-mode session with two pending flags and a user in `instructors`
- **WHEN** the user opens Assessments and chooses "Proctoring review"
- **THEN** the page lists two rows for that session, one per open flag

#### Scenario: A learner does not see the entry

- **GIVEN** a user in no staff group
- **WHEN** the user opens the navigation
- **THEN** no proctoring review entry is shown

#### Scenario: A learner cannot read the queue

- **GIVEN** a user in no staff group
- **WHEN** the user requests `GET /api/proctoring/review-queue`
- **THEN** the request is refused with 403

### Requirement: Each session card says whose test it was and what happened

Each row MUST show the assessment title, the learner's display name, the flag's kind in words, the date and time it happened, the provider and, when the attempt has a start time, the whole minutes since the start. A lookup that fails MUST show the id rather than an empty cell. A decided flag MUST leave the queue; the session keeps the decision, the reviewer and the date.

#### Scenario: A flag reads as a sentence

- **GIVEN** a `tab-hidden` flag at 10.14 on an attempt that started at 10.02
- **WHEN** the reviewer opens the queue
- **THEN** the row reads "Switched tab or minimised the window" with 12 minutes in

#### Scenario: A decided flag leaves the queue

- **GIVEN** a reviewer allows a pending flag from its row
- **WHEN** the page refreshes
- **THEN** the flag's row is gone and the session's flag carries `allowed` with the reviewer and the time

## ADDED Requirements

### Requirement: A flag is decided through the review endpoint

Learniq MUST offer `POST /api/proctoring/sessions/{sessionId}/flags/{flagId}/decision` with a body `{decision}` of `allowed` or `annulled`. It MUST refuse a caller outside the staff groups and administrators with 403, an unknown session with 404, and an unknown or already decided flag or another decision with 422. It MUST save the flag through OpenRegister, so the flag guard stamps who decided and when, and it MUST NOT change the assessment result. The Annul row action MUST ask for confirmation first.

#### Scenario: A compliance officer annuls a flag

- **GIVEN** a user in `compliance-officers` and a pending flag
- **WHEN** the user chooses Annul on the flag's row and confirms
- **THEN** the flag's `reviewDecision` is `annulled`, `reviewedBy` is the user, and the assessment result is unchanged

#### Scenario: A decided flag is not decided again

- **GIVEN** a flag that is already `allowed`
- **WHEN** a reviewer posts `annulled` for it
- **THEN** the request is refused with 422 and the flag stays `allowed`
