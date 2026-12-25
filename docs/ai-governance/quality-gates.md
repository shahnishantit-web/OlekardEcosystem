# Quality Gates

Quality gates must be backed by installed, configured project tools and observable output. AI instructions are not test evidence.

Use `development-orchestrator` and `skill-routing.md` to choose checks from the change's task class and risk. A skill/tool being available does not mean it was executed; a skipped check must be reported as skipped or blocked with the reason.

## Gate selection

1. Read the feature's acceptance criteria and test plan.
2. Inspect the app's package/configuration files and CI workflow to choose actual commands.
3. Run the narrowest relevant checks, then required broader checks.
4. Record command, version, target environment, exit code and artifact path.
5. Report blocked, skipped, failed and unexecuted checks distinctly; never describe them as passed.

## App-specific sources

- Admin/Web: `wallet-ecosystem/apps/admin/package.json`, its test and Playwright configs, and CI workflows. Do not assume every declared runner has active tests/configuration.
- Laravel API: `wallet-ecosystem/services/api/composer.json`, `phpunit.xml`, `.env.testing`, API test conventions and CI scripts. Verify isolated database settings before database tests.
- Flutter: each app's `pubspec.yaml`, `analysis_options.yaml`, test directories and integration test setup. Verify the intended app/device target before execution.
- Infrastructure: use Docker/Compose config validation and the applicable deployment/runbook checks; do not start or mutate services as an implicit validation step.

## Required controls by change

- Any behavior change: acceptance criteria and focused regression evidence.
- Auth, financial, data or cross-module change: negative authorization, data integrity, idempotency/concurrency and migration evidence as applicable.
- UI change: responsive, theme, accessibility and relevant screenshot/browser or widget evidence.
- Release: accepted quality, security, migration, backup and rollback evidence per `docs/qa/E48-definition-of-done.md`.

No test command is run when the user prohibits it, the database target is uncertain, or the command would affect a shared/production system without approval.

At completion, state which selected skills were actually consulted, which commands/tools were actually executed, their exit status and scope, review/security findings, and remaining issues. Do not claim an unexecuted security scan, performance improvement, independent review or runtime skill-selection test.
