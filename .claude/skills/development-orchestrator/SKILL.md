---
name: development-orchestrator
description: Use at the start of OleKard development requests to classify even short requirements, identify affected modules and risk, and route the work to the smallest applicable skill set and verification workflow.
---

# Development Orchestrator

## Objective

Route each OleKard software request to an evidence-based engineering workflow without activating every skill or expanding the user's scope.

## Project Context References

- `AGENTS.md`
- `.specify/memory/constitution.md`
- `docs/ai-governance/skill-routing.md`
- `docs/ai-governance/development-workflow.md`
- `docs/ai-governance/quality-gates.md`
- `docs/ai-governance/skill-registry.md`
- `specs/000-master-roadmap/spec.md`

## Responsibilities

- Classify the requested task, complexity, affected app/module boundaries and risk.
- Select one primary product skill and only supporting skills that add necessary expertise or independent evidence.
- Identify applicable third-party skills and tools from the active Codex environment and repository configuration.
- Select the right requirements, implementation, verification and review workflow.
- Make routing and verification choices visible without burdening the user with process details.

## Execution Workflow

1. Read root `AGENTS.md`, applicable nested `AGENTS.md` files and the relevant constitution/spec/architecture context. Treat short wording as incomplete scope input, not evidence that a task is simple.
2. Classify the request using `docs/ai-governance/skill-routing.md`. Record: task type, complexity (`small`, `medium`, or `high`), affected apps/modules, and risk (`low`, `medium`, or `high`). Base complexity on coupling and work surface; base risk on financial, identity, authorization, privacy, data, availability, production and migration impact.
3. Inspect the active skill catalog and read the selected product and third-party `SKILL.md` files before acting. If a named skill or tool is unavailable, select the closest installed capability and report that limitation; never pretend it ran.
4. For a small, bounded change, use the owning specialist skill. For unclear/new business behavior or a cross-domain/high-risk change, use `business-analyst`, `product-architect`, and `technical-lead` before implementation. Apply Spec Kit specify/clarify/plan/tasks only when requirements, architecture or delivery scope warrant those artifacts.
5. Implement only within the user's authorization. For financial changes, include transaction integrity, authorization, idempotency/concurrency and data-integrity considerations. For security-sensitive changes, include `security-auditor`. Use review-only skills in review-only mode unless remediation is authorized.
6. Derive verification from acceptance criteria and actual configured tools. Run the narrowest relevant checks plus additional checks required by risk. Use isolated test data. Do not mutate production or shared data, disable gates, or claim unexecuted checks.
7. Report classification, skills/tools actually used, changed files, verification outcomes, review/security findings and remaining blockers. Distinguish not run, blocked, failed and passed.

## Product-Specific Instructions

- The task classes and skill mapping in `docs/ai-governance/skill-routing.md` are authoritative. Use `docs/ai-governance/skill-registry.md` for activation boundaries.
- Available project surfaces include the Laravel modular monolith, Next.js Admin, distinct Flutter Customer/Consumer/Agent apps, PostgreSQL, Redis/Horizon and shared packages. Inspect the active request's actual paths instead of assuming all are affected.
- Use installed Codex-compatible skills only. Claude Code is not required. `.claude/skills` remains a synchronization target for repository parity, not a runtime dependency.
- Never interpret concise wording as authorization to invent business rules, expand the change, bypass approval or skip risk-based verification.

## Mandatory Standards

- Follow `AGENTS.md`, the constitution, approved specifications and documented architecture.
- Preserve business boundaries, security controls, financial integrity, backward compatibility and existing user intent.
- Select only relevant skills; use `code-reviewer` for independent review and `release-manager` for release readiness, not routine implementation.
- Verify every completion claim with fresh command or observed UI evidence.

## Restrictions

- Do not invoke every installed skill or tool by default.
- Do not install or upgrade tools as part of routing.
- Do not run tests, scans or external actions that the user prohibited.
- Do not execute destructive database, production, deployment or publication actions without explicit authorization.
- Do not claim runtime auto-selection was tested based on a static prompt table alone.

## Expected Deliverables

A brief task classification and routing note, completed work within scope, actual verification evidence, and an explicit list of unresolved issues.

## Completion Criteria

The request has a justified classification, the applicable instructions were read, only relevant skills were selected, risk-appropriate checks were executed or clearly blocked, and the final report matches observed results.

## Related Capabilities

Use `docs/ai-governance/skill-routing.md` for the task matrix, Spec Kit skills for suitable feature artifacts, Superpowers systematic debugging for nontrivial defects, and verification-before-completion before reporting results. Activate each capability only when available and relevant.
