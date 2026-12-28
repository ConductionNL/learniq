## MODIFIED Requirements

### Requirement: Both sides of peer review anonymity are server-enforced projections
The author reads peer feedback through `PeerFeedbackSummary`, computed by `PeerFeedbackAggregator` from `released`
`PeerReview`s. Whatever `peerReviewAnonymity` is (`open`, `blind` or `double-blind`), the summary MUST NOT name the
reviewer: its `feedbackItems` carry the comments and rubric scores only. `open` means only that reviewers see whose
work they review.

#### Scenario: The feedback summary never names a reviewer, whatever the anonymity
- **GIVEN** an Assignment with `peerReviewAnonymity` `blind`, `double-blind` or `open`, and a `released` `PeerReview`
- **WHEN** `PeerFeedbackAggregator` computes the Submission's `PeerFeedbackSummary`
- **THEN** the summary's `feedbackItems` carry the comments and rubric scores, with no reviewer id and no PeerReview id

## REMOVED Requirements

(none; the scenario "Open anonymity reveals reviewer identity in the feedback summary" is merged into the one above)
