# Tasks: publish-and-sign-as-object-actions

From openregister `object-actions-declared-and-run` task 5.5 (design D-9). OpenRegister side is built: actions in
`configuration['x-openregister-action']`, app nodes through `RegisterFlowNodesEvent`, see OpenRegister
`docs/features/object-actions.md`.

## 1. Shared services

- [ ] 1.1 `CourseStorePublication`: the checks `StoreController::publishBlocked()` makes (registry configured, the plane supports and allows publishing) and `publishCourse()` (package behind the sharing gate, publish, outcome), returning the outcome and its status. `StoreController::publish` delegates to it. Verify: PHPUnit for not configured, not supported, forbidden, sharing blocked (422 with blockers), published.
- [ ] 1.2 `ExternalTrainingCredentialIssuer`: the verified-record check, the idempotent return of an existing credential, signing and the write-back of `credentialId` from `ExternalTrainingController::issueCredential` / `saveSignedCredential()`. The controller delegates to it. Verify: PHPUnit for not verified (409), already issued, no signing key (409), issued.

## 2. Nodes

- [ ] 2.1 `lib/Flow/StorePackageNode` (`learniq.store-package`, `ICallFlowNode`): per item, the course from `@self.id`, the confirmations from `context.inputs`, through `CourseStorePublication`; a refusal fails the step with its message. Verify: PHPUnit per outcome.
- [ ] 2.2 `lib/Flow/IssueCredentialNode` (`learniq.issue-credential`): per item, through `ExternalTrainingCredentialIssuer`; the item carries `credentialId`. Verify: PHPUnit, including the idempotent case.
- [ ] 2.3 `LearniqFlowNodeListener` on `RegisterFlowNodesEvent`, class-string list, a node that cannot be built is logged and skipped (as filinq's `FilinqFlowNodeListener`); learniq still boots without OpenRegister's flow classes. Verify: PHPUnit for the registration and for a failing node.

## 3. Declarations

- [ ] 3.1 `course`: `x-openregister-action.publish` with inputs `noPupilData` and `rightsCleared` (booleans, required true), `surfaces: ["header"]`, `steps: [learniq.store-package]`; authorization `publish` granted as `action:learniq.store.publish`. Verify: OpenRegister's schema save accepts it (`ObjectActionValidator`); `npm run check:register`.
- [ ] 3.2 `external-training-record`: `x-openregister-action.sign` with `when` lifecycle `verified` and an empty `credentialId`, `steps: [learniq.issue-credential]`; authorization `sign` as `action:external-training.issue-credential`. Verify: as 3.1.

## 4. Pages

- [ ] 4.1 The course detail and the external training record detail offer `publish` / `sign` as `type: object-action` (`actionsFrom: "openregister"`) in place of their `api-call` buttons. Verify: `npm run check:manifest`; the button lists disabled with its reason when `when` fails.

## 5. Tests and retirement

- [ ] 5.1 e2e: run `publish` on a course and `sign` on a verified record through `POST /api/objects/{register}/{schema}/{id}/actions/{key}`; the audit trail holds one `action.run` each; a person without the matrix right gets 403.
- [ ] 5.2 Mark `POST /api/store/publish` and `POST /api/external-training/{recordId}/credential` deprecated (a `Deprecation` header naming the action route); remove them one release later.
