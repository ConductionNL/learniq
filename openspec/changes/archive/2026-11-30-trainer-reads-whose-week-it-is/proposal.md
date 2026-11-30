---
kind: spec
depends_on: [internship-hours, bpv-hours-per-day, site-workplace-trainer-portal-design]
---

# Proposal: trainer-reads-whose-week-it-is

## Why

Proof run 3 (esdoornveen and wilgenboom) found three things, first written up in learniq#1884 (trainer-returns-hours-with-a-question, October 2026). That branch is rebuilt here on development, per the coordinator's decision of 29 Nov 2026 (FINISH-ORDER.md DECISIONS, learniq#1884 excuse-request model, option (a)):

- **Petra's weeks to approve** read "2026-W40": no student name and no days.
- **A student's pages read "u"** in six Dutch strings, where the esdoornveen boards address the student with "je".

What #1884 also carried is already on development or is decided against:
- **"Terugsturen met een vraag"** shipped as `approveHourWeek` with `outcome: returned`, a day and a question (bpv-hours-per-day T3).
- **The absence form's required fields** stay as development has them (absence-reports-seen-and-ended): `reason` is required, and `dateTo` is required for every kind except illness. The decision keeps the reason field.

## What changes

- **`bpv-hour-week`** 0.6.0 gains two readable copies: `learnerName` (from the week's student, else its placement's) and `weekLabel` ("28 september tot en met 2 oktober", from `isoWeek`). `ReadableCopies` stamps them on every write, and `BackfillReadableCopies` writes them on existing weeks. Register 0.86.0 goes to 0.87.0.
- **The trainer's overview and list:** the "Hours to approve" task is titled with the student's name and the week's days, and the list reads Student, Week, Hours.
- **Pupil wording:** six pupil-only Dutch strings now read "je". `PupilWordingTest` fails on any "u" or "uw" in the pupil's manifest.

## Also in this change

- **One "Wanneer?" question that fills `dateFrom` and `dateTo`** on the guardian's absence form (board wilgenboom/MobielDetail). OpenRegister validates `required` before any listener runs, so the end day cannot be stamped for a one-day absence; the form sends it. portaliq#3075 adds the date-range answer (REQ-SDR-001) and the guardian's `dateFrom` names `dateTo` as its `rangeEnd`, with an illness left open (task T3).
