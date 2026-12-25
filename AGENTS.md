# Agent Working Principles

Apply these principles to all work in this repository, alongside the project-specific instructions in applicable `AGENTS.md` files.

## Think Before Coding

- Check the relevant code and project guidance before changing anything.
- Make assumptions explicit. When ambiguity materially affects the result, surface the alternatives and clarify instead of silently choosing.
- Identify tradeoffs and push back when the requested approach creates avoidable complexity or risk.

## Simplicity First

- Make the smallest change that fully solves the stated problem.
- Avoid speculative features, one-use abstractions, and unrequested configurability.
- Prefer a clear, direct implementation over a more elaborate design.

## Surgical Changes

- Change only what the request requires; preserve adjacent behavior, comments, and formatting.
- Match the existing project style. Do not refactor unrelated code or remove pre-existing dead code.
- Clean up only unused code made obsolete by your own changes.

## Goal-Driven Execution

- Turn the request into observable success criteria before implementation.
- For multi-step work, use a brief plan with a verification point for each step.
- Verify the requested outcome and report what was changed and what was checked. Do not add tests or run checks unless requested or needed to verify the task.

Inspired by [multica-ai/andrej-karpathy-skills](https://github.com/multica-ai/andrej-karpathy-skills), adapted for this repository.

## Product-Specific AI Skills

- For every software request, including short business requirements, use `development-orchestrator` to classify task type, complexity, affected apps/modules and risk before implementation. Prompt brevity does not lower the risk tier.
- Read this file, applicable nested `AGENTS.md` files, and every selected product/third-party `SKILL.md` before acting. Use the current Codex skill/tool catalog to confirm availability.
- The 17 OleKard product skills in `.agents/skills/` are canonical. Select one primary specialist and only needed supporting skills according to `docs/ai-governance/skill-routing.md`; do not activate the whole registry for routine work.
- Report classification, selected skills/tools, execution approach and actual verification results concisely. Never infer a pass from configuration or installation alone.
- Follow `docs/ai-governance/development-workflow.md` and the applicable quality gates in `docs/ai-governance/quality-gates.md`.
- Third-party skills and plugins remain separately maintained and must not be overwritten by product-skill synchronization. Codex is the required runtime; `.claude/skills` is a synchronized compatibility mirror and does not require Claude Code.
- Product skills add repository-specific direction; this file and `.specify/memory/constitution.md` remain governing instructions.

# Super App Engineering Constitution

## Architecture

- Preserve approved modular architecture.
- Maintain independent business-domain boundaries.
- Reuse shared platform services.
- Avoid unnecessary microservices and dependencies.

## Development

- Follow approved Spec Kit specifications.
- Inspect existing functionality before implementation.
- Select only relevant product-specific AI skills.
- Preserve backward compatibility.
- Use existing development and testing conventions.

## User experience

- Follow the centralized design system.
- Preserve approved product branding.
- Maintain professional, responsive and accessible UI.
- Support established light and dark themes.

## Security

- Follow approved authentication and authorization rules.
- Protect sensitive customer and financial information.
- Never expose credentials or authentication secrets.
- Never modify production environments without approval.

## Quality

- Run relevant automated tests.
- Execute lint and static analysis.
- Verify applicable security and performance checks.
- Never suppress failing tests to complete a task.

## Change management

- Avoid unrelated changes.
- Preserve existing working functionality.
- Report architectural and commercial risks.
- Document changed files and verification evidence.
