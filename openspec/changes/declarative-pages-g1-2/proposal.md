# Subgroup learner context as a declared page

## Why

The subgroup learner context on `/group-plans/subgroup-learner-context` is a routed `type: "custom"` page with a hand-rolled picker and list (learniq#4158). The manifest can declare it once the array-membership lookup sits behind an endpoint.

## What changes

- `GET /api/group-plan-subgroups/{id}/learner-context` (staff only) answers the subgroup with each member learner and their active learning plan, resolved live against `LearningPlan.learnerId`.
- `GroupPlanSubgroupLearnerContext` becomes a `type: "detail"` page over that endpoint with a record list of the learners. It replaces the id picker: the subgroup detail page opens it from a "Learner context" header action.
- `src/views/GroupPlanSubgroupLearnerContext.vue` is removed.

## Impact

- `lib/Controller/SubgroupLearnerContextController.php`, `lib/Service/SubgroupLearnerContextService.php`, `appinfo/routes.php`, `src/manifest.d/learning.json`, `src/registry.js`.
- Spec `learning-plan`: the frontend requirement names the endpoint instead of a custom view.
