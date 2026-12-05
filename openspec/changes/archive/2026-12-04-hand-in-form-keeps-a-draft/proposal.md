# The hand-in form hands in at once or keeps a draft

## Why

Board vaartveld/HandIn ("Mijn Zuiddrecht: werk inleveren") ends the hand-in form with "Toelichting
(hoeft niet)", the buttons "Inleveren" and "Bewaren als concept", and the sentence "Na Inleveren ziet
mevrouw Kramer je werk meteen. Een concept ziet alleen jij, tot je het inlevert." Today the form has
one button, "Werk inleveren", that only writes a draft: the work reaches the teacher only after the
pupil presses "Inleveren" again on "Je inleveringen" (hand-ins-list-on-the-homework-page, out of
scope there because it needed portaliq first). A pupil cannot say anything with her work.

## What changes

- `createSubmission` declares portaliq's `followUp` (portaliq create-action-follow-up): "Inleveren"
  creates the submission and runs the existing `handIn` row action on it through
  `studentSubmissions`, so SubmissionWindowGuard decides `submit` or `submitLate` as before;
  "Bewaren als concept" keeps the draft; the note stands under both. Configuration only.
- A submission carries `learnerNote` ("Toelichting"), an optional text of at most 2000 characters the
  pupil writes with her work (submission 0.7.0, register 0.99.0). The form asks it, her hand-in shows
  it (`studentSubmissions` fields).
- PortalLabelTranslator reads `followUp.skipLabel` and `followUp.note` in the reader's language, its
  ids never.

## Out of scope

- The board's teacher name in the note ("mevrouw Kramer"): the form is the same for every assignment,
  so the sentence says "je docent".
- Homework without a hand-in in the same list, and the grade in the "Nagekeken" pill.
