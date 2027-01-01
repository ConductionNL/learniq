## MODIFIED Requirements

### Requirement: GroupPlan frontend is declarative, with the cross-schema learner lookup behind a staff-only endpoint

Frontend MUST be declarative: `src/manifest.json` index+detail pages for `GroupPlan`/`GroupPlanSubgroup`/
`GroupPlanEvaluation`, following the same page-and-sub-object-list-widget convention already used by
`LearningPlan`/`LearningPlanEvaluation`/`Signature`. The learner context of a subgroup MUST be a declared
`type: "detail"` page (`GroupPlanSubgroupLearnerContext`, route `/group-plans/subgroups/:id/learner-context`) that reads one
record from `GET /api/group-plan-subgroups/{id}/learner-context` (`entitySource: "endpoint"`) and lists each
member learner with their active `LearningPlan` (if any), the one lookup the manifest's equality-only
`object-list` filter DSL cannot express, since `learnerIds` is a multi-value array. The endpoint MUST be
readable by staff only (admin and teacher views) and MUST answer 404 for an unknown subgroup. The `GroupPlanSubgroup`
detail page MUST open it from a "Learner context" header action. There MUST be no PHP CRUD controller for the schemas.

#### Scenario: Pages are manifest-declared; the one array-membership lookup uses a staff-only endpoint

<!-- @e2e tests/e2e/spec-coverage/groepsplan.spec.ts -->

- **GIVEN** the `learning-plan` frontend is configured
- **WHEN** the app renders `GroupPlan`/`GroupPlanSubgroup`/`GroupPlanEvaluation` index and detail screens
- **THEN** index/detail pages come from `src/manifest.json`
- **AND** the `GroupPlanSubgroup` learner context is a declared detail page over the learner-context endpoint, with no page component of its own
- **AND** there is no PHP CRUD controller for any of the three new schemas

#### Scenario: A reader who is not staff is refused
<!-- @e2e exclude covered by tests/Unit/Controller/SubgroupLearnerContextControllerTest.php (composer test:unit) -->

- **GIVEN** a signed-in user whose learniq views hold neither `admin` nor `teacher`
- **WHEN** they request the learner context of a subgroup
- **THEN** the answer is 403, and 404 when the subgroup does not exist

