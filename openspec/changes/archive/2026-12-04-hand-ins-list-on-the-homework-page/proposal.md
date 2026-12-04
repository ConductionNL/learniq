# The homework page lists her own hand-ins

## Why

Board vaartveld/HandIn ("Mijn Zuiddrecht: werk inleveren") draws the pupil's homework page as the
hand-in form with, under it, "Je inleveringen": her own hand-ins of this school year, newest first,
each with its subject above the assignment's title and where it stands as a pill (Concept,
Ingeleverd, Te laat, Nagekeken), a draft offering "Inleveren". Today the page holds the form and the
list of homework only; a draft she saved is reachable nowhere on her menu pages, so the `handIn` row
action (REQ-PCON-009) has no place to show.

A submission points at its assignment by id only, so a list of submissions cannot name what each is
for.

## What changes

- A submission carries `assignmentTitle` and `courseName`, readable copies the server writes from
  its assignment and that assignment's course on every save (ReadableCopies, as `assignment` carries
  `courseName`). Schema submission 0.6.0, register 0.98.0.
- `studentSubmissions` projects both copies and carries the intro "Dit schooljaar, nieuwste bovenaan".
- The homework page (`studentHomework`) ends with a rows block over `studentSubmissions`: title
  "Je inleveringen", subject as the line above, `lifecycle` as the pill, sorted by `submittedAt`
  descending. The collection's `rowActions: [handIn]` gives a draft its "Inleveren".
- The vo set gives Fenna a draft of "Leesverslag inleveren", so her list shows all three stages the
  board shows (Concept, Ingeleverd, Te laat ingeleverd). Her overview keeps the leesverslag "Open".

## Out of scope (board parts that need portaliq first)

- "Bewaren als concept" beside "Inleveren" on the form, and "Toelichting": a second submit button on
  a create action is a portaliq contract change; a note needs a schema field. Today the form saves a
  draft, which the list then hands in.
- Rows for homework without a hand-in yet ("Nog inleveren") in the same list, and the grade in the
  "Nagekeken" pill.
