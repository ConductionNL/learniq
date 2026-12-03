---
kind: code
depends_on: []
---

# Proposal: homework-reads-where-her-work-stands

## Why

Board vaartveld/MyOverview draws the pupil's "Huiswerk en toetsen" as rows:
the day it is due and the subject above each title ("Vandaag · Nederlands",
"Vrijdag 2 okt · Economie"), and a pill with where her own work stands:
"Open", "Ingeleverd", "Te laat ingeleverd". Handed-in work stays in the
list, so she sees what she did. Above the timetable the board's card under
the greeting carries the first thing to hand in.

Mijn Zuiddrecht showed homework as large highlight cards and dropped every
assignment she had handed in (portaliq REQ-SMO-025). The assignment had no
subject a portal could show: its course is a uuid, and the portal does not
read a course for a pupil.

## What changes

- An assignment carries `courseName`, a readable copy the server writes from
  its course on every save (ReadableCopies, as on a grade).
- The overview: the first work still to hand in as the card under the
  greeting (one highlight, no heading); "Huiswerk en toetsen" as a rows
  block over her homework with the day and subject above the title (portaliq
  `overlineDateField`, `overlineFields`), her own submission's stage as the
  pill (a lookup with stand-in `not-handed-in`; portaliq `statusLabels` and
  `statusTones`), four rows by due date, then "Alles van deze week" to the
  homework page.
- The label translator keeps a lookup's `fallback` as it is when the lookup
  has no `values` (it then stands in for a stored value, not words), and
  translates a rows block's `statusLabels`.
- The vo example set: Fenna de Jong has handed in Paragraaf 3.2 on time and
  Hoofdstuk 2 (economie, due Friday 2 October) late, as the board shows.

Needs portaliq `a-row-may-carry-a-line-above-its-title`; an older portaliq
drops the new keys and draws the rows without the line and with the stored
value in the pill.
