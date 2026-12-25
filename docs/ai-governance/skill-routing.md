# Task Classification and Skill Routing

Apply this matrix to every development request, including one-line business requests and bug reports. A short request can still imply high-risk financial, identity or data changes. Classify consequences and affected modules, not prompt length.

For each task, identify **task type**, **complexity** (`small`, `medium`, `high`), **affected apps/modules**, and **risk** (`low`, `medium`, `high`). Then read the selected skill instructions before acting.

## Task routing matrix

| Task type | Entry skill and primary specialist | Supporting skills and workflow |
|---|---|---|
| New business module | Entry: `development-orchestrator`; primary specialists: `business-analyst`, `product-architect`, `technical-lead` | Before implementation apply Spec Kit specify/clarify/plan/tasks as warranted; select owning engineers, database, security and QA skills from the real scope. |
| New feature | Entry: `development-orchestrator`; primary specialist: owning engineer | Add `business-analyst` for new or unclear business behavior; `product-architect` and `technical-lead` for cross-module work; use Spec Kit when requirements/design artifacts are needed. |
| Existing feature enhancement | Entry: `development-orchestrator`; primary specialist: owning engineer (`backend-engineer`, `web-engineer`, or `mobile-engineer`) | Add `business-analyst` if workflow or policy changes; add `ui-ux-designer` for journey changes and `design-system-reviewer` for requested independent UI conformance. |
| Bug fix | Entry: `development-orchestrator`; primary specialist: owning engineer | Use `superpowers:systematic-debugging` when the cause is unclear or spans layers; use `qa-engineer` for focused regression evidence. Add `security-auditor` when auth, privacy, financial or other security behavior is affected. |
| Architecture improvement | Entry: `development-orchestrator`; primary specialist: `product-architect` | Add `technical-lead`; add `business-analyst` if intent is unclear. Use Spec Kit or an ADR for approved, material decisions. Do not silently change boundaries. |
| UI/UX improvement | Entry: `development-orchestrator`; primary specialist: `ui-ux-designer` | Read `ui-ux-pro-max` where available; add the relevant `web-engineer` or `mobile-engineer`; use `design-system-reviewer` for independent review. Preserve brand and test responsive/accessibility states. |
| Backend improvement | Entry: `development-orchestrator`; primary specialist: `backend-engineer` | Add `database-architect` for persistence, `security-auditor` for security-sensitive paths, `qa-engineer` for acceptance/regression tests, and `performance-engineer` for measured performance work. |
| Web application improvement | Entry: `development-orchestrator`; primary specialist: `web-engineer` | Use relevant Vercel React/Next.js skills when available; add `ui-ux-designer` for journey/design work and `design-system-reviewer` for independent UI review. |
| Mobile application improvement | Entry: `development-orchestrator`; primary specialist: `mobile-engineer` | Use applicable Flutter architecture/responsive/layout skills when available; add `ui-ux-designer` for design and `design-system-reviewer` for independent review. |
| Database optimization | Entry: `development-orchestrator`; primary specialist: `database-architect` | Add `performance-engineer` for a measured bottleneck and `backend-engineer` for implementation. Verify data safety; use an isolated test database for write tests. |
| Security assessment | Entry: `development-orchestrator`; primary specialist: `security-auditor` | Review-only by default. Use applicable OWASP and installed security tools only when configured and authorized; add the owning engineer only for explicitly authorized remediation. |
| Code review | Entry: `development-orchestrator`; primary specialist: `code-reviewer` | Review-only by default. Add `security-auditor` or `qa-engineer` only for explicit security/test review scope. Report severity and file/line evidence. |
| Performance optimization | Entry: `development-orchestrator`; primary specialist: `performance-engineer` | Require a baseline and comparable measurement; add the owning engineer for an evidenced fix. Do not infer improvement from code inspection alone. |
| DevOps and infrastructure | Entry: `development-orchestrator`; primary specialist: `devops-engineer` | Add `release-manager` for readiness/rollback review. Do not perform production actions without explicit authorization. |
| Documentation | Entry: `development-orchestrator`; primary specialist: `documentation-specialist` | Add `business-analyst` only when approved requirements/workflow must first be clarified. Verify paths, labels and behavior against implementation. |
| Release preparation | Entry: `development-orchestrator`; primary specialist: `release-manager` | Gather actual QA, security, operations, migration and rollback evidence. Do not deploy, publish, waive a gate or call missing evidence a pass. |

## Risk and workflow tiers

| Tier | Indicators | Workflow |
|---|---|---|
| Small | One bounded surface, understood behavior, no financial/auth/data contract or infrastructure impact | Read local guidance and owning skill; make the surgical change; run the narrowest configured relevant check; report evidence. |
| Medium | Several files, nontrivial UX/API behavior, multiple states, or a change within one module that needs coordinated acceptance criteria | Use the owning engineer plus only needed supporting skills; define observable acceptance criteria; plan tasks when sequencing matters; run focused tests and relevant UI/accessibility checks. |
| High | Cross-domain/new module, identity/auth, financial mutation, sensitive data, schema migration, availability, production or deployment impact | Use `business-analyst`, `product-architect`, and `technical-lead` before implementation when behavior/architecture is new or cross-domain; use relevant Spec Kit artifacts; require applicable security, database and QA verification; use independent code review for high-impact code. Production/destructive actions still require explicit authorization. |

Risk overlays apply regardless of task size:

- **Financial:** preserve double-entry integrity, transaction boundaries, idempotency, authorization and concurrency behavior; add backend/database/security/QA skills as relevant.
- **Authentication, authorization, privacy or security:** include `security-auditor` for assessment or verification. Keep it review-only unless remediation is authorized.
- **Data/schema:** include `database-architect`; verify migration/backfill safety and database isolation before tests.
- **UI:** consider text scaling, keyboard/focus, semantics, contrast, motion, loading/empty/error/success states and screenshot evidence as appropriate.
- **Release/production:** follow authorization and release gates; skill routing does not grant operational permission.

## Short-request rule

Do not skip classification, skill selection or verification because the prompt is short. Infer a safe task type and relevant risks from the requested outcome. If a material business rule, access boundary, data target or irreversible decision remains unknown, proceed only on independent work and ask a focused question before dependent changes. Otherwise use a reasonable bounded assumption and state it.

## Third-party capabilities

Inspect the active Codex skill/tool catalog before selecting third-party capabilities; repository presence alone does not prove runtime availability. Relevant installed categories include Spec Kit, Superpowers, Flutter layout/architecture, UI/UX Pro Max/Design/Brand, and Vercel React skills. Read the actual `SKILL.md` for each capability used. Never claim a plugin, scan, test or skill was used merely because it is installed.

The canonical product skills are listed in `skill-registry.md`; `development-orchestrator` coordinates routing. Third-party skills remain separately maintained and are never included in the product-skill sync set.
