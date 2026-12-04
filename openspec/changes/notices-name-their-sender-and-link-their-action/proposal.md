---
kind: code
depends_on: []
---

# Proposal: notices-name-their-sender-and-link-their-action

## Why

Portaliq's `a-message-names-its-record-and-links-its-action` lets an inbox
collection name four fields on each notice: `senderRoleField` (who sent it, in
which role), `aboutField` and `aboutLinkField` (the record it is about, with a
link to it) and `actionField` (the one thing to do, a same-portal address).
Portaliq renders all four; its task 5 asks learniq to project them on its
notices, and was handed over here on 2 Dec 2026.

One notice already does it: the returned bpv week (`studentHourReturns`)
carries `senderLine` as `senderRoleField` and `returnAction` as `actionField`
(learniq#3000, board esdoornveen/Berichten). Two notices the boards draw do
not exist as inbox collections yet:

- **The mentor-talk invitation to a pupil** (board vaartveld/Berichten): "Kies
  een tijd" under the message, opening `studentPickATime`. Today the
  invitation reaches the pupil as an overview task and a Nextcloud
  notification (`pupil-books-support-lessons-and-mentor-talks` T4), not as an
  inbox notice.
- **The academy enrolment notices** (board warmtepompacademie/Berichten): the
  sender line "Rob Maas, administratie" and "bij inschrijving I-2026-0412" as
  the record it is about, linked to the enrolment.

## What changes

- An inbox collection over `conference-invitation` for the pupil, scoped to
  the invited learner, with `messageFields`, a sender line (the mentor and
  their role) as `senderRoleField`, and the booking page address as
  `actionField` ("Kies een tijd"). Only invitations of a round with
  `pupilMayBook` are listed.
- An inbox collection over the enrolment notices of a participant, with the
  sender line as `senderRoleField`, the enrolment number as `aboutField` and
  the participant's enrolment page as `aboutLinkField`. Where the notices are
  not records yet, they are written as records first (the notice text, sender,
  enrolment and time), generically, so any course provider uses the same shape.
- Each projected value is computed on save, so the portal reads fields and
  holds no learniq logic.

## Not in this change

- New notice kinds beyond the two the boards draw.
- The bpv week: done (learniq#3000).

## Note

learniq is wound down. This change records the work so the portaliq change
can close; it is built when learniq work resumes.
