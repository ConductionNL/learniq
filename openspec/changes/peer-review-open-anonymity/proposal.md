# Open peer review never names the reviewer in the feedback summary

## Why

The assignments spec said open anonymity fills `feedbackItems[].reviewerId` in the pupil's feedback summary. The
code has never done that: `PeerFeedbackAggregator` leaves reviewer identity out in every mode, and
`PeerFeedbackAggregatorTest::testTheSummaryCarriesNoReviewerIdentity` asserts it for blind, double-blind and open.
Ruben decided on 27 Dec 2026 (learniq#3744): fix the spec, not the code. Showing pupils' names to each other is the
privacy-sensitive choice, and the shipped behaviour is the safe default.

## What changes

- The requirement "Both sides of peer review anonymity are server-enforced projections" says the summary names no
  reviewer in any mode. `open` only means reviewers see whose work they review.
- The two scenarios about the summary become one, linked to the test that already runs for all three modes.

No code changes.
