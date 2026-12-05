---
kind: code
depends_on: []
---

# Proposal: pupil-overview-holds-only-what-the-board-shows

## Why

A live pass of Mijn Zuiddrecht (education demo, vo set, Fenna de Jong) on
3 Dec 2026 beside board vaartveld/MyOverview found the overview showing four
things the board does not draw, and one drawn differently:

- an empty "Kies een tijd" block ("U hoeft nu niets te doen.") when there is
  no mentor talk to book;
- the buttons "Werk inleveren" and "Afwezig melden" under the absence strip;
- an empty "Berichten" block;
- "Laatste cijfers" as a table (Vak, Datum, Cijfer), where the board draws
  rows: the subject, the test under it, the grade on the right, then
  "Alle cijfers".

The requirement "The pupil overview follows the designed board" still names
the quick actions and the messages, from the older design of record
`MijnOverzicht.png`; the current board (identity.conduction.nl/screens,
vaartveld/MyOverview) has neither. Handing in, reporting an absence and the
messages stay in the menu (Inleveren, Afwezig melden, Berichten).

## What changes

- The mentor-talk task block on the overview has no label of its own: a talk
  to book reads under "Huiswerk en toetsen", and with none the block shows
  nothing (portaliq: a tasks block without a label continues the one above).
- "Laatste cijfers" is `display: rows`: title `courseName`, sub line
  `methodName`, the grade `value` as the row's value; "Alle cijfers" follows
  it as a link to the grades page.
- The two quick actions and the messages block leave the overview.

The decimal comma in a row's value is portaliq's
(rows-write-numbers-in-the-page-language).

## Impact

- `lib/Portal/StudentPortalPages.php`, `lib/Portal/StudentSelfBooking.php`;
  the golden student manifest; `GuardianSitePagesTest`.
- Configuration only; no schema, no data.
