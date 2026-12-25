# AI-Assisted Development Workflow

## 1. Classify and select skills

Use `development-orchestrator` for every request. Read root `AGENTS.md`, applicable nested `AGENTS.md`, the constitution and relevant architecture/product spec. Classify task type, complexity, affected apps/modules and risk. A short request still receives full classification. Confirm actual installed skill/tool availability in the active Codex catalog, read applicable `SKILL.md` instructions, then select one primary skill and only necessary supporting skills from `skill-routing.md`.

At task start, briefly state the classification, selected skills/tools and planned approach. Do not activate every skill.

## 2. Establish requirements and plan

- For a new module or unclear/new business behavior, use `business-analyst` with Spec Kit specify/clarify as warranted.
- For architecture boundaries or technology, use `product-architect`; record an ADR when approval is required.
- For implementation planning, use `technical-lead` and the existing Spec Kit plan/tasks workflow.
- For a scoped bug or small change, use the owning engineering skill after inspecting existing behavior; use systematic debugging when the cause is uncertain.

## 3. Implement within boundaries

Use the relevant `backend-engineer`, `web-engineer` or `mobile-engineer` skill. Apply `database-architect` for schema/data effects and `security-auditor` for access/security-sensitive work. Financial work requires explicit transaction-integrity, authorization, idempotency/concurrency and data-integrity analysis. Use `ui-ux-designer` for journey or screen design and `design-system-reviewer` for independent visual review. Preserve review-only boundaries unless remediation is authorized.

## 4. Verify

Map acceptance criteria to existing configured tests and quality commands. Confirm the effective database target before database tests. Preserve screenshot baselines. Run the narrowest applicable checks and add security/performance/review checks based on task risk. Use `qa-engineer`, `performance-engineer` or `security-auditor` only for relevant evidence; do not claim checks that were not executed.

## 5. Review and release

Use `code-reviewer` for an independent review (review-only by default). Use `documentation-specialist` for verified docs. Use `release-manager` to prepare evidence and a go/no-go recommendation. `devops-engineer` may prepare operational changes; production execution requires explicit authorization.

At completion, report skills/tools actually used, changed files, commands and results, independent review/security findings, and remaining blockers. Keep `not run`, `blocked`, `failed` and `passed` distinct.

## Safety rules

- Make the smallest change that fully meets approved scope.
- No production action, destructive database action, secret exposure, unapproved upgrade, architecture change or unrelated cleanup.
- Do not suppress failing tests or weaken a quality gate.
- When data, requirement or environment ambiguity affects safety, stop the dependent action and state the exact ambiguity.
