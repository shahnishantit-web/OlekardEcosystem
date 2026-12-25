# Skill Validation Prompts

Use one prompt per skill in an isolated, non-destructive session. Ask the agent to identify the selected skill, cite project evidence and state checks not executed. Prompts do not authorize application, database, production or external-system mutations.

## Representative specialist prompts

| Skill | Representative prompt |
|---|---|
| `development-orchestrator` | "A customer login says the account is locked but shows no retry time. Classify the work, identify affected modules and risk, select the smallest skill set and checks, then report the route before acting." |
| `product-architect` | "Assess whether adding a new event settlement capability belongs in the current Events module, Payment module or a shared contract. Use the architecture and dependency matrix; propose an ADR outline without changing code." |
| `business-analyst` | "Turn the request 'let an event organiser refund a cancelled ticket' into actor-based requirements and testable acceptance criteria. Mark unresolved refund policy as unresolved; do not edit specs." |
| `technical-lead` | "Plan a small Admin screen change that displays a read-only event status. Identify exact implementation surfaces, dependencies and checks from this repository; do not modify files." |
| `backend-engineer` | "Trace how a versioned Admin API route is authorized and describe the module-owned service and test pattern for a read-only endpoint. Do not edit or run tests." |
| `web-engineer` | "Review an existing Admin form's async loading and validation patterns and outline the smallest accessible change to its empty state. Do not edit files." |
| `mobile-engineer` | "Compare the actual Customer and Consumer route/provider patterns for an event detail screen and identify the correct app-specific implementation path. Do not edit or run Flutter." |
| `ui-ux-designer` | "Design the empty, loading, success and error states for a Customer event-ticket purchase journey using existing tokens and actual app flow references; provide a screen spec only." |
| `design-system-reviewer` | "Review one existing Admin screen for token consistency and accessibility. Return findings with file/line evidence; do not change code or screenshot baselines." |
| `database-architect` | "Assess the safe migration sequence for adding a nullable foreign key to a module-owned table. Identify current schema ownership and required data checks; do not run migrations." |
| `security-auditor` | "Review one API mutation path for server-side authorization and idempotency. Provide evidence-based risks only; do not run scanners or remediate." |
| `qa-engineer` | "Derive positive, permission-denial and duplicate-request test cases for an event publication endpoint. Check test database safety requirements; do not execute tests." |
| `performance-engineer` | "Describe a measurement plan for a slow Admin event list using existing tooling. Do not claim a cause or improvement without data, and do not run a benchmark." |
| `devops-engineer` | "Review the local Compose health checks for the API and Redis and propose a safe configuration validation command. Do not start, stop or delete services." |
| `code-reviewer` | "Review a supplied diff for correctness, security and scope. Return only severity-ranked findings with exact evidence; do not modify code." |
| `release-manager` | "Prepare a go/no-go evidence checklist for an Admin/API release from existing quality and rollback docs. Do not deploy or mark missing evidence as passed." |
| `documentation-specialist` | "Draft an operator guide for an existing Admin screen after verifying its implementation and route. List exact labels and mark unavailable details rather than inventing them." |

## Short-request routing examples

These examples validate that brevity does not bypass classification. Each route is an expected outcome of the current matrix, not evidence of dynamic runtime selection.

| Short request | Expected classification | Expected routing and workflow |
|---|---|---|
| "The lockout screen shows the wrong retry time." | Bug fix; medium complexity; mobile/auth; high risk because authentication state is involved. | `mobile-engineer` primary; `security-auditor` and `qa-engineer` supporting; use systematic debugging, verify server-provided lockout semantics, test relevant mobile flow and authorization boundaries. |
| "Add event ticket checkout." | New feature; high complexity; Events, payments and mobile/web surfaces; high financial risk. | Begin with `business-analyst`, `product-architect`, `technical-lead` and applicable Spec Kit artifacts; then choose backend/database/web/mobile specialists by actual scope, plus security and QA; validate transaction, idempotency and isolated payment/test data. |
| "Fix the typo in the Admin empty state." | Bug fix; small complexity; Admin UI; low risk. | `web-engineer` primary; `documentation-specialist` only if user-facing copy docs also change; focused lint/type or component verification if configured and appropriate. |

## Validation procedure

1. Run `scripts/ai/sync-skills.ps1 -Preview`, inspect its proposed owned skill set, then run sync only if the preview is clean.
2. Run `scripts/ai/validate-skills.ps1` and record the actual exit code and output. This checks canonical skill structure, references, placeholders and Codex/Claude mirror hashes; it does not prove dynamic skill selection.
3. Compare the three short-request examples above against `skill-routing.md`. Record this as a manual route simulation, not runtime execution.
4. In a fresh Codex session, test the orchestrator prompt and record the actual activated skills and evidence. Existing sessions may not dynamically reload newly added skills. If a fresh session is unavailable, mark runtime selection `UNVERIFIED`.
5. Claude Code is optional for this Codex-only framework task. The `.claude/skills` copy is checked for parity by the repository validator; do not claim Claude runtime prompt validation unless actually performed.
6. For review-only specialist prompts, compare repository status before and after to confirm no files changed.

## Current task evidence

Populate this section with actual results for each execution; do not retain a canned pass claim.

| Check | Result | Evidence |
|---|---|---|
| Synchronization preview | PASS | `powershell -NoProfile -ExecutionPolicy Bypass -File scripts/ai/sync-skills.ps1 -Preview` exited 0; planned only creation of `development-orchestrator`, with other 16 skills already synchronized. |
| Synchronization | PASS | `powershell -NoProfile -ExecutionPolicy Bypass -File scripts/ai/sync-skills.ps1` exited 0; verified canonical/mirror hashes for all 17 product skills. |
| Static skill validation | PASS | `powershell -NoProfile -ExecutionPolicy Bypass -File scripts/ai/validate-skills.ps1` exited 0; validated all 17 names, descriptions, headings, referenced paths, placeholders and mirror hashes. |
| Manual short-request route simulation | PASS | Compared the lockout, event checkout and Admin typo examples to the task routing matrix; each routes to its documented risk-appropriate workflow. This is a manual configuration review, not runtime selection evidence. |
| Fresh Codex runtime selection | UNVERIFIED | No fresh Codex CLI/session was launched for this check; current-session skill discovery is not evidence that the newly added skill auto-activates at runtime. |
| Application tests/security scans | Not run | This governance-only task does not change application source or behavior; application tests and scans were outside scope. |
