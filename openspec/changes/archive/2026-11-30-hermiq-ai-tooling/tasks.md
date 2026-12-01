# Tasks: hermiq-ai-tooling

> Depends on `scholiq-mcp-adoption` being merged first (modifies its REQ-006; continues its REQ numbering).

> **Round 5 (2026-09-28): built in part, the rest superseded.** Stacked on `scholiq-mcp-adoption` (PR #1252).
> Built: `learniq.enrolLearner`, `learniq.recordAttendance`, `learniq.gradeSubmission` and
> `learniq.listExpiringCredentials` on `lib/Service/LearniqAgentTools.php`, opted in by
> `lib/Mcp/LearniqScannableServices.php`, gated by `mcp.*` rows in `lib/actions.seed.json`, tested in
> `tests/Unit/Service/LearniqAgentToolsTest.php`.
> Superseded, not built:
> - **`issueCredential`**: a credential is signed and leaves the instance when it exists, the schema has no draft
>   state, and the round rule "every AI-assisted action is a draft the teacher accepts" rules out an agent issuing
>   one. It needs a draft state on the credential first (own change).
> - **Learniq-side two-phase staging with approval tokens (Task 3 as written)**: hermiq's agent-guardrails already
>   gate a confirm-classified tool call on an approved, unconsumed Approval (`ApprovalService::
>   findApprovedUnconsumedToolCallApproval`), and the tool never receives an approval id to verify. The server-side
>   gate in learniq is the grade's own lifecycle: the tool writes a `concept`, and only a teacher's `publish`
>   (guarded by `ReportPeriodLockGuard`) makes it count, the same step the marking screen uses.
> - **Agent identity on the record (Task 4 as written)**: learniq does not receive the agent id. OpenRegister's
>   attribute tool provider writes one audit entry per call (tool id + calling user) and hermiq's run log names
>   the agent; learniq stamps the calling user and a note naming the tool on the record.
> - **`reach` metadata**: OpenRegister's `#[McpTool]` has no `reach` parameter; hermiq's `ToolReachResolver`
>   derives it.
> Paths: `Scholiq*` names became `Learniq*`; there is no `CHANGELOG.md` (the docs page is the record).

## Implementation Tasks

### Task 1: `ScholiqAgentTools` with five `#[McpTool]` methods + scannable-services registration (must / MVP)
- **spec_ref**: `openspec/specs/mcp-tool-surface/spec.md#requirement-write-actions-are-curated-tools-with-declared-scope-and-reach-req-007`
- **files**: `lib/Mcp/ScholiqAgentTools.php` (new), `lib/Mcp/ScholiqScannableServices.php` (new), `lib/Mcp/McpArgumentValidator.php` (new, decidesk pattern), `lib/AppInfo/Application.php`
- **acceptance_criteria**:
  - GIVEN the app boots WHEN the container resolves `OCA\OpenRegister\Mcp\IMcpScannableServices::scholiq` THEN it returns `[ScholiqAgentTools::class]`, and no `IMcpToolProvider` alias exists
  - GIVEN the tool catalogue WHEN enumerated THEN it contains exactly 17 scholiq tools: the 12 derived reads plus `enrolLearner`, `recordAttendance`, `gradeSubmission`, `issueCredential`, `listExpiringCredentials`, all 2-segment ids
  - GIVEN each curated tool WHEN its metadata is read THEN scope/reach/hints match the REQ-007 table (`issueCredential` = reach `external`), and the descriptions of the two gated tools name the approval gate
  - GIVEN the new PHP WHEN scoped PHPCS/`composer check:strict` runs THEN it is clean
- [x] Implement
- [x] Test

### Task 2: ADR-023 action rows + delegation to the guarded service paths (must / MVP) — BLOCKS Task 3
- **spec_ref**: `openspec/specs/mcp-tool-surface/spec.md#requirement-every-write-tool-delegates-to-the-existing-guarded-path-and-cannot-bypass-a-gate-req-008`
- **files**: `lib/actions.seed.json`, `lib/Mcp/ScholiqAgentTools.php`
- **acceptance_criteria**:
  - GIVEN `lib/actions.seed.json` WHEN read THEN it contains `mcp.enrol-learner`, `mcp.record-attendance`, `mcp.grade-submission`, `mcp.issue-credential`, each seeded `["admin"]`
  - GIVEN a caller not granted the action WHEN any write tool is invoked THEN `ActionAuthService::requireAction()` denies before any domain logic runs
  - GIVEN a fixture where `AssessmentGradeGuard` rejects the grade WHEN `gradeSubmission` is invoked THEN the MCP error equals the UI-path error and no object is written (gate-parity test)
  - GIVEN any write tool WHEN its implementation is reviewed THEN it contains no direct ObjectService write — only delegation to the existing enrolment/attendance/grading/issuance services
- [x] Implement
- [x] Test

### Task 3: Two-phase approval for `gradeSubmission` and `issueCredential` (must / MVP)
- **spec_ref**: `openspec/specs/mcp-tool-surface/spec.md#requirement-grading-and-credential-issuance-are-two-phase-with-a-server-verified-human-approval-req-009`
- **files**: `lib/Mcp/ScholiqAgentTools.php`, `lib/Service/` (staged-proposal handling), `tests/Unit/Mcp/`
- **acceptance_criteria**:
  - GIVEN phase 1 of either gated tool WHEN it completes THEN a staged proposal exists, no domain object was written, and the response carries the proposal reference
  - GIVEN phase 2 WHEN invoked without a valid approval token, with an expired token, or with a token minted for the acting agent itself THEN it is refused and no domain write occurs
  - GIVEN phase 2 WHEN invoked with a valid human-approver token THEN the domain write executes through the guarded path of Task 2
  - GIVEN `enrolLearner` and `recordAttendance` WHEN invoked THEN they are single-phase (no token required)
- [x] Superseded: learniq-side two-phase staging with approval tokens is not built. Per the Round 5 note at the top, hermiq's agent-guardrails gate a confirm-classified tool call on an approved, unconsumed Approval and the tool never receives an approval id to verify; the server-side gate is the grade's own `concept` lifecycle, published only by a teacher (REQ-009).
- [x] Superseded: no two-phase state machine exists to test (see the Implement line above); the concept-grade gate is tested in `tests/Unit/Service/LearniqAgentToolsTest.php::testGradeIsAConceptAndGuardRefusalsPassThrough`. The `issueCredential` half of this task is superseded too: per the note at the top, a credential has no draft state a teacher could accept.

### Task 4: Agent-principal attribution in the audit trail (must / MVP)
- **spec_ref**: `openspec/specs/mcp-tool-surface/spec.md#requirement-every-agent-write-is-attributed-to-the-agent-principal-in-the-audit-trail-req-010`
- **files**: `lib/Mcp/ScholiqAgentTools.php`, `tests/Unit/Mcp/`
- **acceptance_criteria**:
  - GIVEN any tool-path write WHEN the object's audit trail is read THEN it carries agent identity, granting user, tool id, and (for gated writes) proposal reference + approval token id
  - GIVEN the same write performed through the UI WHEN audited THEN it carries no agent fields (control: attribution is tool-path-specific, not global noise)
- [x] Superseded: agent identity on the record is not built. Per the Round 5 note at the top, learniq does not receive the agent id; OpenRegister's attribute tool provider writes one audit entry per call (tool id and calling user) and hermiq's run log names the agent. Learniq stamps the calling user and a note naming the tool (REQ-010).
- [x] Superseded: the agent-field audit test has nothing to test (see the Implement line above); the REQ-010 record content (calling user plus tool note) is tested in `tests/Unit/Service/LearniqAgentToolsTest.php`.

### Task 5: `listExpiringCredentials` minimised projection (must / MVP)
- **spec_ref**: `openspec/specs/mcp-tool-surface/spec.md#requirement-the-expiring-credentials-read-is-a-closed-minimised-projection-req-011`
- **files**: `lib/Mcp/ScholiqAgentTools.php`, `tests/Unit/Mcp/`
- **acceptance_criteria**:
  - GIVEN seeded credentials WHEN the tool runs with `before` THEN each row contains exactly the six REQ-011 fields and nothing else (assert key set equality, not just presence)
  - GIVEN a credential the granting user may not read (RBAC) WHEN the tool runs THEN that credential is absent
  - GIVEN the catalogue WHEN enumerated THEN no `scholiq.credential.*` derived tool exists
- [x] Implement
- [x] Test

### Task 6: Chat-scenario verification + docs (must / MVP)
- **spec_ref**: `openspec/specs/mcp-tool-surface/spec.md#requirement-grading-and-credential-issuance-are-two-phase-with-a-server-verified-human-approval-req-009`
- **files**: `tests/e2e/spec-coverage/hermiq-ai-tooling.spec.ts` (new), `docs/`, `CHANGELOG.md`
- **acceptance_criteria**:
  - GIVEN the e2e suite WHEN it runs THEN the renewal-sweep flow (list → enrol) and the gated-grading flow (stage → approve → grade visible in UI) pass against seeded data
  - GIVEN `docs/` WHEN read THEN it records the tool table (scope × reach × gate), the three chat scenarios, and the refusal of destructive scopes
  - GIVEN `CHANGELOG.md` WHEN read THEN it records the new write surface and its governance
- [x] Implement (docs/Technical/agent-tools.md records the tools, the gates and the chat scenarios; no CHANGELOG.md exists)
- [x] Test
  - Live 30 Nov 2026 (helper-learniq-2): sandbox Nextcloud 34.0.6 on MariaDB with Redis as distributed cache (php -S), OpenRegister main, learniq development 446eaadb. No sandbox has a chat model, so, as integriq's hermiq-ai-tooling did, the suite gained a second opt-in mode `LEARNIQ_E2E_MCP_LIVE=1` that makes the agent's tool calls directly with `tools/call` on OpenRegister's MCP endpoint as the persona (same tool, gate and write; only the model choosing the call is left out; the chat mode `LEARNIQ_E2E_HERMIQ_LIVE=1` is unchanged). `tests/e2e/spec-coverage/hermiq-ai-tooling.spec.ts` 4/4 twice in a row: the coordinator without `mcp.enrol-learner` is refused and nothing is written; the renewal sweep lists exactly the expiring certificate with the seven REQ-011 fields (key set equality) and enrols that learner as pending with the tool note; attendance is recorded with markedBy the teacher; two agent grades land as concepts the learner cannot see, the teacher publishes one and rejects the other. The fixtures now start in their initial lifecycle state and are moved by the declared transitions (OpenRegister refuses another state on create; a course is published after one published lesson, CoursePublishGuard). Sandbox notes, not app reds: OpenRegister main cannot save numbers on SQLite (`information_schema.columns`), and MCP sessions need a distributed cache.
  - 2026-09-29: the suite exists, `tests/e2e/spec-coverage/hermiq-ai-tooling.spec.ts` (opt-in, `LEARNIQ_E2E_HERMIQ_LIVE=1`). Its first live run on :8080 got as far as the chat, which hermiq's governed egress refused (brute-force throttle on the per-run token; hermiq fix pending). Not ticked until a run passes. The same first probe found that `gradeSubmission` and the marking screen read the curriculum plan off the Assignment, which cannot hold it; both now take it from the course (`lib/Service/AssignmentGradePlan.php`, `src/utils/assignmentGradePlan.js`).
  - r5-live, 2026-09-29, shared dev instance, still open: hermiq is installed, but nothing drives an agent on the shared instance.

## Verification
- [x] All tasks checked off
- [x] `openspec validate hermiq-ai-tooling --type change --strict` passes
- [x] Manual testing against acceptance criteria (a denied grant, a rejected proposal, an approved batch)
  - 30 Nov 2026 on the sandbox above, over OpenRegister's MCP endpoint: the denied grant is the coordinator's refused enrolLearner (`Sign in, have the mcp.enrol-learner right, ...`, nothing written); the approved and the rejected proposal are the two concept grades of the grading test, one published by the teacher, one removed before it was ever visible to the learner.
  - r5-live, 2026-09-29, shared dev instance, still open: needs hermiq driving an agent, not available here.
- [x] Code review against spec requirements
  - Review: openspec/changes/hermiq-ai-tooling/review.md, 6 requirements, 9 scenarios; all 15 rows MET. REQ-011 was PARTIAL (the expiring read dropped every certificate past the first page of 200 issued credentials) and is fixed in this PR with paging and a `truncated` flag, red-then-green tested; this PR also closes three test gaps (REQ-006 registration, REQ-008 zero reads, REQ-010 grade attribution).

## Tests (company-wide ADR-009)
- [x] PHPUnit: tool metadata, gate parity, attribution note, projection key-set in `tests/Unit/Service/LearniqAgentToolsTest.php` (the two-phase state machine is superseded); zero failures in the full suite
- [x] Browser tests (Playwright): `tests/e2e/spec-coverage/hermiq-ai-tooling.spec.ts` (Task 6), 4/4 live, see Task 6
- [x] All tests pass
- Newman/Postman: N/A — no Scholiq HTTP endpoint is added; the MCP surface is served by OpenRegister's `/api/mcp`.

## Documentation (company-wide ADR-010)
- [x] `docs/` records the governed write surface, gates, and chat scenarios (Task 6): `docs/Technical/agent-tools.md`
- Screenshots: N/A for Scholiq UI (no new Scholiq surface); the approval flow lives in Hermiq.

## i18n (company-wide ADR-005)
- N/A — tool descriptions and staged-proposal fields are agent-facing/backend; no new Scholiq UI copy. Approval-flow copy is Hermiq's.
