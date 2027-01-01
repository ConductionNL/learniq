## ADDED Requirements

### Requirement: The accessibility statement page is a declared detail page
The system MUST declare the `AccessibilityStatement` page (route `/accessibility`) in the manifest as a `type: "detail"` page whose record is the one published accessibility statement, read from an endpoint, with its known limitations as a related index, so it renders on the shared detail page and no routed `type: "custom"` page remains. Every function the page offered before MUST stay reachable from it, with the same rights check.

#### Scenario: The statement page is a detail page
- **GIVEN** the page `AccessibilityStatement` on `/accessibility`
- **WHEN** it loads
- **THEN** the manifest declares it as a detail page with a singleton endpoint source and a limitations related index, and `LearniqAccessibilityStatement` is no longer a routed `type: "custom"` page

#### Scenario: Every function stays reachable with the same rights
- **GIVEN** any function the accessibility statement page offers today (the mandatory fields, the limitations, the conformance per criterion, the evidence downloads, the public page link, recording a criterion result and reporting a problem)
- **WHEN** the declared page is live
- **THEN** it is still reachable from the page, and recording a criterion result is offered to admin and compliance officer only
