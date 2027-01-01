# Design: accessibility statement as a declared page

## What the current page offers, and where it goes

| Function on `LearniqAccessibilityStatement` | Who | Where it lives on the declared page |
|---|---|---|
| Loading state, then the published statement (the newest with status published) | every signed-in user | detail page entity source `endpoint`, singleton |
| Empty state "No accessibility statement published yet" with the report button | every signed-in user | detail page empty state, header action |
| Mandatory fields: channel, conformance status, evaluation method and date, standard applied, feedback contact, escalation route, last reviewed | every signed-in user | the data widget over the statement |
| Known limitations table: WCAG criterion, severity, affected surface, status, planned fix date ("Not yet determined" when empty) | every signed-in user | related index over `AccessibilityLimitation`, filtered on the statement |
| Conformance per WCAG criterion: criterion, level, result, method, evidence reference (a link when it is a URL), tested on, known limitation | every signed-in user | conformance table widget |
| Download evidence as CSV and as JSON (`/api/accessibility/evidence?format=…&statement=…`) | every signed-in user | header actions with an external href |
| Public statement page (`/public/accessibility-statement?statement=…`) | every signed-in user | header action with an external href |
| Record a result per criterion (`CriterionResultDialog`) and reload on save | admin, compliance officer (`canEdit`) | row action on the conformance widget, `visibleIf` on `user.primaryRole` |
| "Report an accessibility problem", opens `AccessibilityFeedbackCreate` | every signed-in user | header action to the route |

## Decisions

- The route keeps `/accessibility` without `:id`: the statement is a singleton, so the source is the endpoint that answers the published one, not an object id.
- The rights stay where they are: reading is open to every signed-in user, recording a criterion result is limited to admin and compliance officer in the UI, and the register's authorization decides the save.
