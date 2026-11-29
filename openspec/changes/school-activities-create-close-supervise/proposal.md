---
kind: spec
depends_on: [school-activities-staff-side]
---

# Proposal: school-activities-create-close-supervise

## Why

Decision 286 (3 November 2026) put the staff side of term-long activities in learniq, on board `learniq/LqActiviteiten`. `school-activities-staff-side` brought the board, opening, the roster and attendance across. Portaliq's admin still serves the rest of the staff side: creating an activity, closing it, and changing its supervisors. Two staff sides is one too many.

The coordinator decided on 29 November 2026 (option (b), delegated by Ruben): learniq first takes create, close and supervisors on `LqActiviteiten` as a follow-up change, then portaliq drops every staff activity route except contributions (shillinq raises those), so exactly one staff side remains. Nothing is deleted from data; the portaliq routes go only after learniq serves them.

## What changes

- `POST /api/school-activities`: a new activity as a draft, with the same rules portaliq's admin applies today (title, kind, a target, the first day of the term and a capacity of at least one; the optional fields are cleaned the same way).
- `PUT /api/school-activities/{id}/close`: the activity stays visible and takes no new sign-ups.
- `PUT /api/school-activities/{id}/supervisors`: replaces the supervisors. More places confirm children from the waiting list, longest waiting first; fewer supervisors never takes a place away.
- The `Activities` page gets a "Close for sign-up" action on an open activity.
- Every endpoint sits behind the action `activity.manage`, like the rest of the staff side.

## What this does not do

- No new form on the page for a new activity or for the supervisors. The page has no form for these yet, and `LqActiviteiten` does not draw one. The endpoints come first; a form is board work and a later change.
- No contribution: raising the contribution stays in portaliq through shillinq.
- Portaliq's routes are removed in portaliq (`school-activities-staff-side` T6), not here.

## Assumption

The records stay in portaliq's register (`activityOffer`, `activitySignup`), read and written through OpenRegister, as in `school-activities-staff-side`.
