# content-adaptive-path Specification

## Purpose
Let a course author set rules that choose a learner's next lesson from that learner's own result. Without a matching rule the learner goes to the lesson's default next lesson.

## Requirements

### Requirement: Next step rules

The system MUST let a course author define ordered next step rules on a lesson and MUST resolve the next lesson for a learner from the first rule that matches the learner's result, else the lesson's default next lesson. A rule MUST only target a lesson of the same course. The resolver MUST use only results of the requesting learner.

#### Scenario: A learner who fails is sent to a refresher

<!-- @e2e exclude covered by NextStepResolverTest::testALearnerWhoFailsIsSentToTheRefresher, LessonNextStepControllerTest::testAnEnrolledLearnerGetsTheirNextStep (phpunit) -->

- **GIVEN** a lesson with the rule score below 60 goes to Refresher and the default next is Module 2
- **WHEN** a learner completes the quiz with 45
- **THEN** the player offers Refresher as the next lesson

#### Scenario: A learner who passes continues

<!-- @e2e exclude covered by NextStepResolverTest::testALearnerWhoPassesContinues (phpunit) -->

- **GIVEN** the same lesson
- **WHEN** a learner completes the quiz with 80
- **THEN** the player offers Module 2

#### Scenario: A rule cannot leave the course

<!-- @e2e exclude covered by LessonNextStepGuardTest::testATargetOutsideTheCourseIsRefused (phpunit) -->

- **GIVEN** an author saving a rule that targets a lesson of another course
- **WHEN** the author saves
- **THEN** the save is refused with the reason
