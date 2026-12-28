# A learner is asked for the self-assessment their assignment enables

`selfAssessmentEnabled` and `selfAssessmentTiming` were stored but nothing led the learner to the self-assessment, so with no peer review it was easy to miss. The hand-in screen now sends the learner to their self-assessment per the timing: before the hand-in (`before-submission`, and `both`, asked once because a learner has one self-assessment per submission), or right after it (`after-submission`, the default). Asked first, the work is handed in when the self-assessment is submitted. No peer review allocation is involved.

Story: ConductionNL/learniq#3830.
