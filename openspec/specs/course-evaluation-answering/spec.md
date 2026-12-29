# course-evaluation-answering Specification

## Purpose
A learner answers the course evaluations they are invited to, once, and staff read a campaign's results only where enough people answered to keep them anonymous.

## Requirements

### Requirement: Learner answers an evaluation

The system MUST list the caller's open evaluation invitations and MUST let the caller answer each once through a form built from the campaign questions. Submitting MUST create a `CourseEvaluationResponse` through the guarded `submit` transition and mark the invitation `hasResponded`. When the campaign anonymity policy is anonymous, the stored response MUST NOT contain the learner's identity and staff MUST NOT be able to link a response to a learner.

#### Scenario: A learner answers an invitation

<!-- @e2e exclude covered by CourseEvaluationAnswerServiceTest::testALearnerAnswersAnInvitation (phpunit: the open invitation is listed, the answer is stored submitted with its score and the invitation drops off the list) -->

- **GIVEN** a learner with one open invitation on My evaluations
- **WHEN** the learner answers every question and submits
- **THEN** a response is stored, the invitation shows as responded and the page no longer lists it

#### Scenario: A learner cannot answer twice

<!-- @e2e exclude covered by CourseEvaluationAnswerServiceTest::testALearnerCannotAnswerTwice (phpunit: the second answer is refused with 409 and only one response is stored) -->

- **GIVEN** a learner who already responded
- **WHEN** the learner posts a second response
- **THEN** the guard denies it

#### Scenario: An uninvited user is refused

<!-- @e2e exclude covered by CourseEvaluationAnswerServiceTest::testAnUninvitedUserIsRefused (phpunit) -->

- **GIVEN** a learner with no invitation for the campaign
- **WHEN** the learner posts a response
- **THEN** the guard denies it

#### Scenario: Anonymous answers cannot be linked

<!-- @e2e exclude covered by CourseEvaluationAnswerServiceTest::testAnonymousAnswersCannotBeLinked (phpunit) -->

- **GIVEN** an anonymous campaign with three responses
- **WHEN** a staff member reads the response objects
- **THEN** no field identifies a learner

### Requirement: Campaign results for staff

The system MUST show staff the number of invitations, the number of responses and the mean overall score of a campaign, and MUST hide a mean when fewer than five responses exist.

#### Scenario: Small groups are protected

<!-- @e2e exclude covered by CourseEvaluationAnswerServiceTest::testSmallGroupsAreProtected (phpunit) -->

- **GIVEN** a campaign with three responses
- **WHEN** staff open the results
- **THEN** the response count shows 3 and the mean is hidden
