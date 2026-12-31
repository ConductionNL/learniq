# Tasks

- [ ] `ExemptionCaseDetail`: declare as detail page (config.schema exemption-case) with sections as widgets; decision forms as widgets with visibleIf exam-board; server already withholds fields.
- [ ] `FraudCaseDetail`: declare as detail page (config.schema fraud-case) with sections as widgets; decision forms as widgets with visibleIf exam-board; server already withholds fields.
- [ ] `Dashboard`: declare as dashboard page with registered custom widgets; role as page config instead of component props.
- [ ] `Compliance`: declare as dashboard page (already CnDashboardPage) with registered widgets DepartmentCompliance, RegulationCoverage, KPI tiles; header action in manifest.
- [x] `RegulationDetail`: declare as detail page (already CnDetailPage+CnPageRenderer) with related-index widgets.
- [ ] `TimetableConflictQueue`: declare as index page on TimetableConflict with status filter and acknowledge/resolve row actions.
- [ ] `LearningDashboard`: declare as dashboard page with registered widgets (ManageList etc.).
- [ ] `LearnerHome`: declare as dashboard page (already CnDashboardPage) with registered widgets.
- [x] `PeopleDashboard`: declare as dashboard page (already CnDashboardPage) with GlobalSearch/ManageList widgets.
- [ ] Delete the components and CSS that are no longer used, and update or remove their specs.
- [ ] Spec delta and tests.
