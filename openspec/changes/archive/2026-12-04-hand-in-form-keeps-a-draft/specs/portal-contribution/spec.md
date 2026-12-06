## ADDED Requirements

### Requirement: The hand-in form hands in at once or keeps a draft

The pupil's hand-in form (`createSubmission`) SHALL offer "Inleveren", which creates the submission
and hands it in through the `handIn` row action on `studentSubmissions` (portaliq `followUp`), and
"Bewaren als concept", which creates the submission as a draft only, with under both "Na Inleveren
ziet je docent je werk meteen. Een concept ziet alleen jij, tot je het inlevert." The form SHALL ask
an optional "Toelichting" (`learnerNote`, at most 2000 characters), and her own hand-in SHALL show it.
Handing in SHALL stay the `handIn` endpoint's decision (SubmissionWindowGuard: `submit` or
`submitLate`).

#### Scenario: Fenna hands in her leesverslag with a note
- **WHEN** Fenna chooses Leesverslag inleveren, adds her file, writes "Hoofdstuk 4 heb ik samen met Eva besproken, de rest is van mij." and presses "Inleveren"
- **THEN** the submission is created with her note and handed in, and "Je inleveringen" shows it as Ingeleverd

#### Scenario: Fenna keeps a concept
- **WHEN** she presses "Bewaren als concept" instead
- **THEN** the submission stays a draft and "Je inleveringen" shows it as Concept with "Inleveren"
