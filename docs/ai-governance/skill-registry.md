# OleKard Product AI Skill Registry

The 17 canonical product-specific skills live in `.agents/skills`. `development-orchestrator` is the entry skill for every software request, including short business requests. Matching Claude Code copies live in `.claude/skills` and are maintained by `scripts/ai/sync-skills.ps1`; the mirror does not require Claude Code to be installed or used. Existing third-party and auxiliary skills are not part of that sync set and must be preserved.

| Skill | Activate when | Scope boundary |
|---|---|---|
| `development-orchestrator` | At the start of every software or product-development request, regardless of prompt length. | Classify scope/risk and route to the smallest relevant workflow; does not perform specialist implementation itself. |
| `product-architect` | A product, module, service, integration or boundary decision is needed. | Architecture recommendation and ADR; no silent boundary changes. |
| `business-analyst` | Requirements, workflow, lifecycle, policy or acceptance criteria need definition. | Spec Kit artifacts; no invented business rules. |
| `technical-lead` | A technical plan, task breakdown, dependency decision or delivery risk assessment is needed. | Plan and sequencing; no unrelated implementation. |
| `backend-engineer` | Laravel API, domain service, database interaction, queue or backend test work is needed. | Existing module contracts and server-side policy enforcement. |
| `web-engineer` | Next.js Admin/Enterprise behavior, forms, async state or web accessibility needs implementation. | Existing app routes, API clients, components and tokens. |
| `mobile-engineer` | Customer, Consumer or Agent Flutter behavior needs implementation. | App-specific architecture plus existing shared packages. |
| `ui-ux-designer` | A user journey or screen interaction needs design or redesign. | Design proposal grounded in actual workflows and brand. |
| `design-system-reviewer` | Implemented screens need token, component, theme, accessibility or visual review. | Review-only by default; baselines remain unchanged. |
| `database-architect` | PostgreSQL ownership, relationships, migrations, constraints or query design need review. | Safe, module-owned data changes; no destructive operations. |
| `security-auditor` | Auth, access control, isolation, API, secret or security-standard review is requested. | Review-only by default; no unapproved scans/remediation. |
| `qa-engineer` | Acceptance tests, regression, API, browser, mobile or isolated database validation is needed. | Evidence-based testing against non-production data only. |
| `performance-engineer` | A measured latency, throughput, rendering, query or resource issue is in scope. | No performance claims without comparable measurements. |
| `devops-engineer` | Docker, CI/CD, AWS, configuration, observability or recovery work is in scope. | No production actions without explicit authorization. |
| `code-reviewer` | An independent change review is requested. | Review-only; severity and exact evidence required. |
| `release-manager` | Release evidence, readiness, migration and go/no-go review is needed. | No deployment, publication or gate waiver. |
| `documentation-specialist` | Verified product or technical documentation needs creation or maintenance. | Documentation must match approved requirements and implementation. |

## Relevant existing capabilities

Use existing capabilities rather than copying generic instructions into these skills:

- Spec Kit skills in `.agents/skills/speckit-*` for specify, clarify, plan, tasks, checklist and implementation artifacts.
- Vercel React skills for React performance and composition; Flutter architecture/layout skills for their named UI topics.
- UI/UX Pro Max, Design, Brand, Design System, UI Styling and Web Design Guidelines for relevant visual guidance.
- Laravel, Pest/PHPUnit, Flutter, Playwright, accessibility and security tools only where installed and configured in the relevant app.

The product skills add OleKard architecture, evidence and safety constraints; they do not replace those tools or third-party skills.

## Runtime selection rule

Inspect the current Codex skill catalog and project files at task start. A repository skill is applicable when its activation boundary matches the request; a third-party skill or plugin is applicable only when available and useful for that task. Read applicable instructions before acting. Report a capability as used only when its instructions were actually consulted or its tool actually executed.

No development-orchestrator skill existed in the available catalog when this framework update began; the project skill was added at `.agents/skills/development-orchestrator/SKILL.md` and is now canonical. Do not assume a newly written skill is dynamically loaded into an already-running Codex session: verify in a fresh session or report that runtime activation remains unverified.
