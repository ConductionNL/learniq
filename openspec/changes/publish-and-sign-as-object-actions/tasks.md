# Tasks: publish-and-sign-as-object-actions

From openregister `object-actions-declared-and-run` task 5.5 (design D-9). OpenRegister side is built: actions in
`configuration['x-openregister-action']`, app nodes through `RegisterFlowNodesEvent`, see OpenRegister
`docs/features/object-actions.md`.

## 1. Shared services

- [x] 1.1 `CourseStorePublication`: the checks `StoreController::publishBlocked()` makes (registry configured, the plane supports and allows publishing) and `publishCourse()` (package behind the sharing gate, publish, outcome), returning the outcome and its status. `StoreController::publish` delegates to it. Verify: PHPUnit for not configured, not supported, forbidden, sharing blocked (422 with blockers), published.
- [x] 1.2 `ExternalTrainingCredentialIssuer`: the verified-record check, the idempotent return of an existing credential, signing and the write-back of `credentialId` from `ExternalTrainingController::issueCredential` / `saveSignedCredential()`. The controller delegates to it. Verify: PHPUnit for not verified (409), already issued, no signing key (409), issued.

## 2. Nodes

- [x] 2.1 `lib/Flow/StorePackageNode` (`learniq.store-package`, `ICallFlowNode`): per item, the course from `@self.id`, the confirmations from `context.inputs`, through `CourseStorePublication`; a refusal fails the step with its message. Verify: PHPUnit per outcome.
  - 5 Dec 2026 (or-x2): `lib/Flow/StorePackageNode.php`; the person is the session's user (an action's steps run in the person's request), anything but `ok` fails the step with its reason. `tests/Unit/Flow/PublishAndSignNodesTest.php`: inputs reach the gate, not configured, forbidden, sharing blocked (names the blockers), rate limited, nobody signed in.
- [x] 2.2 `lib/Flow/IssueCredentialNode` (`learniq.issue-credential`): per item, through `ExternalTrainingCredentialIssuer`; the item carries `credentialId`. Verify: PHPUnit, including the idempotent case.
  - 5 Dec 2026 (or-x2): `lib/Flow/IssueCredentialNode.php`; the record is read again for the person's tenant (`findOwned`), so another tenant's record fails as not found. Test: issued, idempotent, not verified, other tenant.
- [x] 2.3 `LearniqFlowNodeListener` on `RegisterFlowNodesEvent`, class-string list, a node that cannot be built is logged and skipped (as filinq's `FilinqFlowNodeListener`); learniq still boots without OpenRegister's flow classes. Verify: PHPUnit for the registration and for a failing node.
  - 5 Dec 2026 (or-x2): `lib/Listener/LearniqFlowNodeListener.php`, the event named by string in `QueryListenerRegistrar`; test: both registered, a node whose build throws is logged and skipped. Live: OpenRegister ran `learniq.store-package` from the course's `publish` action (below).

## 3. Declarations

- [x] 3.1 `course`: `x-openregister-action.publish` with inputs `noPupilData` and `rightsCleared` (booleans, required true), `surfaces: ["header"]`, `steps: [learniq.store-package]`; authorization `publish` granted as `action:learniq.store.publish`. Verify: OpenRegister's schema save accepts it (`ObjectActionValidator`); `npm run check:register`.
  - 5 Dec 2026 (or-x2): register 0.106.0, Course 0.6.3. Granted to `admin` and `team-leads`, the groups `course-package.share` (the store's publish right, `StoreActionsInterface::ACTION_PUBLISH`) holds in `lib/actions.seed.json`; the inputs are `const: true`. Live (NC 34 + PG 16, OR main): the import accepted it, `GET .../course/{id}/actions` lists `publish` with its inputs. `npm run check:register` PASS. DECISION (or-x2): the authorization block names the matrix right's seed groups; an admin who changes the matrix for `course-package.share` also changes this grant by hand.
- [x] 3.2 `external-training-record`: `x-openregister-action.sign` with `when` lifecycle `verified` and an empty `credentialId`, `steps: [learniq.issue-credential]`; authorization `sign` as `action:external-training.issue-credential`. Verify: as 3.1.
  - 5 Dec 2026 (or-x2): ExternalTrainingRecord 0.2.4, granted to `admin`, `compliance-officers`, `hr` (the seed groups of `external-training.issue-credential`). Live: imported; on a submitted record `sign` is listed `available: false` with the reason, and a run answers 409 `action-precondition-unmet`.

## 4. Pages

- [x] 4.1 The course detail and the external training record detail offer `publish` / `sign` as `type: object-action` (`actionsFrom: "openregister"`) in place of their `api-call` buttons. Verify: `npm run check:manifest`; the button lists disabled with its reason when `when` fails.
  - 5 Dec 2026 (or-x2): `CourseDetail` and `ExternalTrainingRecordDetail` carry `actionsFrom: "openregister"` with `actionsInclude: ["publish"]` / `["sign"]` (nextcloud-vue 2.312.0-dev.7, which learniq locks, has both). Neither page had an `api-call` button; the old calls live in `ExportRequestView` and `ExternalTrainingBulkRecordView`, which keep the deprecated routes for one release. `npm run check:manifest` reports the same pre-existing page-type findings before and after.

## 5. Tests and retirement

- [x] 5.1 e2e: run `publish` on a course and `sign` on a verified record through `POST /api/objects/{register}/{schema}/{id}/actions/{key}`; the audit trail holds one `action.run` each; a person without the matrix right gets 403.
  - 5 Dec 2026 (or-x2), live on NC 34 + PG 16, OR main, this branch: `POST .../objects/learniq/course/{id}/actions/publish` ran the node and failed it with "No course store is configured." (422, run `failed`), the audit trail holds one `action.run` for it, inputs that are not `true` answer 422 per field, and a person without read on the draft course gets 404. Still open: a published run needs a course registry (external); `sign` needs a verified record, and verifying needs an evidence upload, which OpenRegister refuses in this sandbox without a files_antivirus scanner.
  - 5 Dec 2026: the scenarios are written as `tests/e2e/publish-and-sign-object-actions.spec.ts` (publish audited once, inputs refused per field, sign once then `action-precondition-unmet`, 403 for a learner on both). Not run yet; tick when it runs green on a live instance.
  - 5 Dec 2026 (b-learniq), live on NC 34.0.6 + PG 16, OpenRegister main 664c8559, files_antivirus 6.5.1 over a sandbox clamd stand-in: the spec ran 5 passed. Fixed on the way: the history filter reads `auditAction: "action.run"` (`action` holds the declared key); OpenRegister reports the first refused input, so each confirmation is refused on its own; a verified record is made as a user would (learner profile, learner-submitted record, evidence file, admin verifies); signing wrote `kind: external-training`, which the Credential schema refuses, so the manual credential is now `kind: certificate` (no Credential schema change, as the external-training-recording spec says). The publish run fails with "No course store is configured." here (no course registry in the sandbox) and is audited once, which the scenario allows.
- [ ] 5.2 Mark `POST /api/store/publish` and `POST /api/external-training/{recordId}/credential` deprecated (a `Deprecation` header naming the action route); remove them one release later.
  - 5 Dec 2026 (or-x2): both routes answer `Deprecation: @1796428800` and a `Link` to the action route (`rel="successor-version"`), seen live on `/api/v1/store/publish`; on an unversioned path the API-contract middleware's own deprecation headers win. Removal waits for the next release.
