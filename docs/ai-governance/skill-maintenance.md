# Product Skill Maintenance

## Ownership and source

`.agents/skills/<name>/SKILL.md` is canonical for the 17 OleKard product skills, including `development-orchestrator`. `.claude/skills/<name>/SKILL.md` is a synchronized compatibility copy. Claude Code execution is not required. Third-party and auxiliary skill folders/files are outside this ownership boundary.

## Change process

1. Check repository evidence and update the canonical skill only when a durable product rule or workflow has changed.
2. Keep skill descriptions specific enough to activate only for relevant work.
3. Keep instructions concise; link to actual source documents instead of copying long generic guides.
4. Run `scripts/ai/sync-skills.ps1 -Preview`, review the planned actions, then run `scripts/ai/sync-skills.ps1`.
5. Run `scripts/ai/validate-skills.ps1` and review the complete diff.
6. Update registry, routing or prompts when a skill's activation boundary changes.

## Collision behavior

The sync script owns only its 17 named product-skill directories and a private manifest at `.claude/skills/.olekard-product-skills.json`. An existing destination without a manifest is adopted only when it already exactly matches canonical content. Differing, independently edited or unexpectedly removed destination content stops the sync before any write. The script never deletes unrelated skill files.

## Review cadence

Review skills when the constitution, approved stack, architecture decisions, security baseline, test strategy or design system changes. Remove stale references only after checking dependent skills and both agent directories.

## Version and evidence

Do not infer runtime skill selection from a valid Markdown file or prompt table. Keep static validation, expected short-prompt routes and actual runtime evidence together in `docs/ai-governance/skill-validation-prompts.md`; clearly label manual route simulation separately from dynamic Codex discovery. Update when routing changes.
