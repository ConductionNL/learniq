---
status: done
---

# scholiq-notifications Specification

**Status**: in-progress
**OpenSpec changes**:
- fix-dashboards-settings-notifications

## Purpose
Declares Scholiq's learner-facing notifications as `x-openregister-notifications` rules in the register, using only OpenRegister's verified engine dialect so the platform delivers them. Covers the four core learner events — grade availability, credential issuance, attendance flags, and course/lesson completion — each routed to the affected user, with delivery honouring the per-user override preference set through the Scholiq settings panel. Notification rendering and dispatch are performed by OpenRegister; Scholiq declares rules only and issues no imperative Nextcloud notifications.

## Requirements

### Requirement: Annotated schemas MUST declare notifications in the verified engine dialect

Every `x-openregister-notifications` block in `scholiq_register.json` MUST use only verified keys: `trigger.type` (one of created|updated|transition|scheduled|threshold|calculatedChange), `channels[]`, `recipients[]` with `kind` of field|groups|object-acl, and inline `subject` with `nl` and `en` strings. Legacy keys (`channel`, `recipient`/`recipientField`/`recipientFromTenantRole`, `@self.`, `lifecycleEnter`, boolean `calculated`, `userPreferenceKey`, `idempotencyKey`, `alsoDispatchLifecycle`, `event`, `template`) MUST NOT remain.

#### Scenario: Legacy lifecycle-enter rule migrated to a transition trigger
<!-- @e2e exclude Register-JSON migration mechanics (verified-dialect rewrite); asserted by the register-validation suite and tests/validate-register.js, no scholiq DOM surface to drive -->

- **GIVEN** the legacy `Credential.issuedToLearner` rule used `trigger.lifecycleEnter: "issued"` and `recipient: "@self.learnerId"`
- **WHEN** the rule is migrated
- **THEN** it uses `trigger.type: "transition"` with `action: "issue"`
- **AND** `recipients` is `[{"kind": "field", "field": "learnerId"}]`
- **AND** `subject` carries both `nl` and `en` strings

#### Scenario: Legacy boolean-expiry flag reworked into a numeric calculatedChange
<!-- @e2e exclude Register-JSON migration mechanics; asserted by the register-validation suite, no scholiq DOM surface -->

- **GIVEN** the legacy `Credential.expiringSoonAlert` rule used `trigger.calculated: "isExpiringIn30Days", eq: true`
- **WHEN** the rule is migrated
- **THEN** it uses a numeric `trigger.type: "calculatedChange"` on a days-to-expiry field crossing a threshold
- **AND** no boolean `calculated` flag remains

### Requirement: Field recipients MUST resolve to Nextcloud user IDs and tenant roles MUST map to groups

Every `kind:field` recipient MUST reference a schema property holding a Nextcloud user ID (`learnerId`, `managerId`, `requestedBy`, `submittedBy`). Legacy `recipientFromTenantRole` values MUST become `kind:groups`.

#### Scenario: Tenant-role recipient becomes a groups recipient
<!-- @e2e exclude Register-JSON recipient-mapping mechanics; asserted by the register-validation suite, no scholiq DOM surface -->

- **GIVEN** the legacy `Regulation.onPublished` rule used `recipientFromTenantRole: "compliance-officer"`
- **WHEN** the rule is migrated
- **THEN** `recipients` is `[{"kind": "groups", "groups": ["compliance-officer"]}]`

### Requirement: Rules with no verified-dialect equivalent MUST be deferred, not left in the legacy dialect

Rules depending on engine features with no verified equivalent (non-numeric field change, expression conditions, per-role fan-out, `idempotencyKey`/`alsoDispatchLifecycle`) MUST be removed from the register and documented as deferred, because the engine silently ignores legacy-dialect blocks.

#### Scenario: Non-numeric field-change rule is held pending the engine change
<!-- @e2e exclude Deferred-rule bookkeeping (rule removed from register + recorded in proposal Caveats); no scholiq DOM surface -->

- **GIVEN** the legacy `Regulation.officerAlertOnCoverageDrop` rule changed `ragStatus` to `red` (a string)
- **WHEN** the migration runs
- **THEN** the rule is removed from `scholiq_register.json`
- **AND** the proposal's Caveats record it as held pending `notification-updated-field-change-condition`

### Requirement: Core learner events MUST emit declarative nc-notification rules

The four core learner-facing events MUST be declared as `x-openregister-notifications` rules in
`lib/Settings/scholiq_register.json` using only the verified engine dialect, each on the `nc-notification`
channel with a `recipients[]` entry of `kind: field` resolving to the affected user, and an inline
`subject` with `nl` and `en` strings: (1) a grade/final-grade becoming available to the learner, (2) a
credential being issued to the learner, (3) an attendance flag being raised for the learner (and/or their
mentor), and (4) a course/lesson completion. For (1), "becoming available" means the `GradeEntry` has both
transitioned to `published` AND reached its resolved `visibleFrom` timestamp (per the `grading` spec's
scheduled-visibility-window requirement) — `lifecycle: published` alone is no longer sufficient to
determine learner-visible status. No scholiq PHP code MUST imperatively create Nextcloud notifications;
delivery and rendering MUST be performed by OpenRegister's `AnnotationNotificationDispatcher` +
`AnnotationNotifier` under app id `openregister`.

#### Scenario: Credential issuance notifies the learner

<!-- @e2e exclude Notification delivery is OpenRegister's AnnotationNotificationDispatcher (app id openregister); scholiq only declares the rule (verified by the register-validation suite). No scholiq DOM surface drives NC notification fan-out. -->
- **GIVEN** a `Credential` with an `issuedToLearner`-style rule on the `issue` transition
- **WHEN** the credential transitions to issued
- **THEN** OpenRegister delivers an `nc-notification` to the learner resolved from the `learnerId` field
- **AND** no scholiq class calls `INotificationManager::createNotification()`

#### Scenario: Grade availability notifies the learner only once visible

<!-- @e2e exclude Notification delivery is OpenRegister-side; scholiq declares the verified-dialect rule only. No scholiq DOM surface. -->
- **GIVEN** a `GradeEntry` transitions to `published` with a `visibleFrom` timestamp in the future
- **WHEN** the transition completes
- **THEN** no `nc-notification` is delivered yet
- **AND** once the current time reaches `visibleFrom`, the declared `scheduled`-trigger rule delivers an
  `nc-notification` to the affected learner

### Requirement: Notification delivery MUST honor the per-user override preference

Each declared rule MUST be subject to OpenRegister's override-only per-`(schema, notification)` user
preference. When a user has set a preference of disabled for a rule, OpenRegister MUST NOT deliver that
notification to that user (dispatcher `preference-off` gate). Delivery additionally MUST honour the
per-user quiet-hours / delivery-window preference exposed by OpenRegister's notification-engine dispatcher
(the `openregister` project's `notification-delivery-windows` change) once available — scholiq declares
rules only and performs no local quiet-hours suppression logic, per ADR-031. The scholiq per-user settings
panel (`src/views/ScholiqNotificationSettings.vue`) MUST be the surface through which a user sets both
kinds of override: the existing per-`(schema, notification)` enable/disable toggle, and the new quiet-hours
/ delivery-window preference, both persisted through OpenRegister's preference API — no scholiq-local
preference store. Any `scheduled`-trigger reminder rule tied to a deadline field (e.g.
`Enrolment.dueReminder` / `Enrolment.overdue`) MUST declare enough lead time that its first firing still
lands before the deadline even after a quiet-hours deferral, so a suppressed reminder can never silently
collapse into "delivered after the deadline has passed".

#### Scenario: Opted-out user receives nothing

<!-- @e2e exclude The preference-off delivery gate is OpenRegister's dispatcher behaviour (app id openregister); the per-user toggle UI that writes the override is covered by nextcloud-app#user-disables-a-notification-type. The skip itself has no scholiq DOM surface. -->
- **GIVEN** a user who disabled the credential-issued notification via the per-user settings panel
- **WHEN** a credential is issued to that user
- **THEN** OpenRegister records a `preference-off` skip and the user receives no notification

#### Scenario: Default-on delivery

<!-- @e2e exclude Default-on delivery is OpenRegister dispatcher behaviour; no scholiq DOM surface. -->
- **GIVEN** a user who has set no override for the attendance-flag notification
- **WHEN** an attendance flag is raised for them
- **THEN** the notification is delivered (default on)

#### Scenario: Quiet hours suppress a rule without a scholiq-side rewrite

<!-- @e2e exclude Quiet-hours suppression is OpenRegister dispatcher behaviour (openregister notification-delivery-windows); no scholiq DOM surface drives the suppression itself. -->
- **GIVEN** a user has set quiet hours 22:00–07:00 via the scholiq settings panel
- **AND** a scholiq notification rule becomes eligible to fire at 23:00
- **WHEN** OpenRegister's dispatcher evaluates delivery
- **THEN** delivery is deferred until quiet hours end, with no change required to the scholiq-declared rule

#### Scenario: Settings panel surfaces the quiet-hours control

<!-- @e2e exclude covered by tests/unit-js/quietHoursInSettings.test.mjs 'the app shell turns the quiet-hours block on' (node unit test, npm run test:js-unit) -->

- **GIVEN** a user opens the scholiq notification settings panel
- **WHEN** the panel loads
- **THEN** it shows both the existing per-notification enable/disable toggles and a quiet-hours /
  delivery-window control
- **AND** saving either writes through OpenRegister's preference API, with no scholiq-local persistence

#### Scenario: Deadline reminder lead time survives quiet-hours deferral

<!-- @e2e exclude covered by tests/Unit/Register/MandatoryTrainingNotificationsTest.php 'testTheLearnerIsRemindedThreeDaysBeforeTheDueDate' (phpunit) -->

- **GIVEN** `Enrolment.dueReminder` is declared with a lead time sized so its first firing precedes the
  enrolment deadline by at least the configured minimum margin
- **WHEN** a recipient's quiet hours defer that firing
- **THEN** the deferred delivery still lands before the deadline has passed

### Requirement: Group recipients MUST be groups an install provisions and that can read the object

Every `kind: groups` recipient of an `x-openregister-notifications` rule MUST name only groups the register declares as oauth2 scopes in `components.securitySchemes.oauth2.flows.authorizationCode.scopes`, or `admin`. Where the schema declares `authorization.read` without `authenticated`, every recipient group other than `admin` MUST be on that list. Role words such as `coordinator`, `mentor`, `examboard`, `exam-board`, `study-advisor` and `compliance-officer` MUST NOT be used as group names.

#### Scenario: A timetable conflict reaches the coordinators
@e2e exclude Register-JSON recipient mapping with no DOM surface; pinned by tests/Unit/Register/NotificationRecipientGroupsAreDeclaredTest.php::testEveryGroupRecipientIsADeclaredGroup.
- **GIVEN** the `TimetableConflict.conflictDetected` rule
- **WHEN** a conflict is created
- **THEN** the rule's group recipient is `coordinators`, a declared group

#### Scenario: A fraud report reaches a group that can open it
@e2e exclude Register-JSON recipient mapping with no DOM surface; pinned by tests/Unit/Register/NotificationRecipientGroupsAreDeclaredTest.php::testEveryGroupRecipientCanReadTheObject.
- **GIVEN** `FraudCase` is read by `instructors` and `compliance-officers`
- **WHEN** the `reported` rule fires
- **THEN** it notifies `compliance-officers`, not the undeclared `examboard`

### Requirement: Quiet hours are read and saved through OpenRegister's delivery window

The notification settings panel MUST read a user's quiet hours from `GET /apps/openregister/api/notification-delivery-window` and MUST save them with `PUT` on the same path, sending `enabled`, `start`, `end` and the browser's IANA `timezone`. Turning quiet hours off MUST send `enabled: false`. The panel MUST NOT write quiet hours to the notification-preferences endpoint or keep them anywhere else. It MUST state that the window applies to every app that notifies through Open Register.

#### Scenario: A teacher sets quiet hours

<!-- @e2e exclude The panel is nextcloud-vue's CnQuietHours; the PUT with enabled, start, end and the browser time zone, and the stored window filling the fields on reopen, are asserted in nextcloud-vue tests/components/CnQuietHours.spec.js ('saves the window with the browser time zone', 'fills the fields from the stored window'); learniq only switches the block on, pinned by tests/unit-js/quietHoursInSettings.test.mjs 'the app shell turns the quiet-hours block on'. -->

- **GIVEN** a teacher with no delivery window
- **WHEN** she turns on quiet hours from 22:00 to 07:00 in the settings panel
- **THEN** `PUT /apps/openregister/api/notification-delivery-window` receives `enabled: true`, `start: "22:00"`, `end: "07:00"` and her time zone
- **AND** reopening the panel shows 22:00 to 07:00 switched on

#### Scenario: Turning quiet hours off clears the window

<!-- @e2e exclude The panel is nextcloud-vue's CnQuietHours; switching off sends enabled: false, asserted in nextcloud-vue tests/components/CnQuietHours.spec.js ('sends enabled false when quiet hours are switched off'); that a later GET answers enabled: false is OpenRegister's delivery-window endpoint and is not asserted here; learniq only switches the block on, pinned by tests/unit-js/quietHoursInSettings.test.mjs 'the app shell turns the quiet-hours block on'. -->

- **GIVEN** a teacher with quiet hours on
- **WHEN** she turns them off
- **THEN** the endpoint receives `enabled: false` and a later `GET` answers `enabled: false`

#### Scenario: A refused value is explained

<!-- @e2e exclude The panel is nextcloud-vue's CnQuietHours; OpenRegister's 422 message next to the fields with the typed values kept is asserted in nextcloud-vue tests/components/CnQuietHours.spec.js ('shows OpenRegister's message on a 422 and keeps what was typed'); learniq only switches the block on, pinned by tests/unit-js/quietHoursInSettings.test.mjs 'the app shell turns the quiet-hours block on'. -->

- **GIVEN** an end time OpenRegister refuses
- **WHEN** the teacher saves
- **THEN** the panel shows OpenRegister's message next to the fields and keeps what she typed

#### Scenario: An OpenRegister without the endpoint

<!-- @e2e exclude The panel is nextcloud-vue's CnQuietHours; the not-enforced-yet notice on a 404 with the values kept is asserted in nextcloud-vue tests/components/CnQuietHours.spec.js ('says quiet hours are not enforced yet on a 404, values kept'); learniq only switches the block on, pinned by tests/unit-js/quietHoursInSettings.test.mjs 'the app shell turns the quiet-hours block on'. -->

- **GIVEN** an OpenRegister that answers 404 on the delivery-window path
- **WHEN** the teacher saves quiet hours
- **THEN** the panel shows that her Nextcloud does not enforce quiet hours yet and the notification switches keep working
