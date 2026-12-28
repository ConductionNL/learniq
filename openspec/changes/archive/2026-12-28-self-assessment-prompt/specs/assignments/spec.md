## ADDED Requirements

### Requirement: A learner is prompted for the self-assessment an assignment enables

When an Assignment has `selfAssessmentEnabled: true`, the hand-in MUST lead the learner to their SelfAssessment per `selfAssessmentTiming`, before the hand-in or after it, whether or not the Assignment has a peer review.

#### Scenario: An Assignment enables self-assessment without peer review
- **GIVEN** an Assignment with `selfAssessmentEnabled: true` and `peerReviewEnabled: false`
- **WHEN** a learner submits their work
- **THEN** they are prompted for a `SelfAssessment` per `selfAssessmentTiming`, and no `PeerReview` allocation occurs for this Assignment
