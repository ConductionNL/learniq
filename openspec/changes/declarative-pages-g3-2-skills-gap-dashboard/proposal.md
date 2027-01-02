# Skills gap dashboard as a declared page

## Why

The skills gap dashboard on `/competencies/skills-gap` is a routed `type: "custom"` page (learniq#4626). It reads six collections from the browser (learner profile, attainments, enrolments, competencies, courses, programmes, and for the cohort view the cohort, its learners and the frameworks) and joins them in the component. Its header, cards and lists are hand-rolled instead of the shared chrome.

## What changes

- `GET /api/skills-gap` answers the comparison for one learner (`?learnerId=`, default the current user) or one cohort (`?cohortId=`): the competencies required by the learner's programmes, the competencies required by the learner's roles, the attained ones, and for a cohort the count of learners below the target level per required competency. The join moves server-side into one service, reusing the rules the component has today (`cohortSkillsGap.js`).
- `SkillsGapDashboard` becomes a `type: "dashboard"` page over that endpoint: gauge widgets for the counts, table widgets for "Required by programme", "Required by role" and "Attained", and one cohort table when `?cohortId=` is present. The deep link `?learnerId=` and `?cohortId=` keep working.
- `src/views/SkillsGapDashboard.vue` and its `type: "custom"` manifest entry are removed, with the registry line and the CSS only it used.

## Impact

- `lib/Controller/SkillsGapController.php`, `lib/Service/SkillsGapService.php`, `appinfo/routes.php`, `src/manifest.d/progress.json`, `src/registry.js`, `src/views/SkillsGapDashboard.vue`, `src/utils/cohortSkillsGap.js` (moved to PHP).
- Spec `competency`: the skills gap requirement names the endpoint and the declared page.
- The rights check stays what it is: the endpoint reads through the same property-level rights on `CompetencyAttainment` and `LearnerProfile`, so a manager sees another learner only when those rights allow it.
