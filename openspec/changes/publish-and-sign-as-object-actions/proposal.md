# Publish to the store and sign a credential as declared object actions

## Why

OpenRegister now runs object actions declared on a schema (openregister change
`object-actions-declared-and-run`): it lists the verbs a person may run on an object, checks the right and the
precondition, validates the inputs, runs the body as flow nodes and writes one audit entry. Its design (D-9) names
learniq's two hand-built verbs as the migration for this app:

| Today | As an object action |
|---|---|
| `POST /api/store/publish` (`StoreController::publish`) | action `publish` on `course`: `steps: learniq.store-package` (app node) |
| `POST /api/external-training/{recordId}/credential` (`ExternalTrainingController::issueCredential`) | action `sign` on `external-training-record`: `steps: learniq.issue-credential` (app node), then `openregister.set-fields credentialId` |

The action matrix keeps deciding who may run them: the authorization rule is `action:learniq.store.publish` and
`action:external-training.issue-credential`, as `ActionAuthService` checks today. Attestation, learning plan and BSA
warning signatures are already lifecycle transitions; OpenRegister lists them as actions without any change here.

## What changes

- Two app nodes registered on OpenRegister's catalogue through `RegisterFlowNodesEvent`: `learniq.store-package`
  (builds the course's store package behind the sharing gate and publishes it; the two confirmations
  `noPupilData` and `rightsCleared` are the action's inputs) and `learniq.issue-credential` (builds and signs the
  credential for a verified record; idempotent when the record already has one).
- The logic both controllers hold moves into services the nodes and the controllers share, so the two paths cannot
  drift while the old routes live.
- `x-openregister-action` entries on `course` and `external-training-record` in `lib/Settings/learniq_register.json`,
  with `when` for the preconditions the controllers check today (a verified record; a configured registry).
- The course page and the training record page offer the verbs as manifest `type: object-action` entries
  (`actionsFrom: "openregister"`), replacing the hand-built `api-call` buttons.
- The two old routes stay one release as thin deprecated aliases over the same services, then go (design D-9).

## Not in this change

The course store itself, the sharing gate and the credential format are unchanged.
