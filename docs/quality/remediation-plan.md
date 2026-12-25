# Prioritized remediation plan

This plan is advisory. No remediation was applied during the audit.

## P0 — prevent unsafe or credential-bearing test execution

1. **Secure the Admin E2E identity** — remove source-embedded credentials from `wallet-ecosystem/apps/admin/playwright/global-setup.ts`; use a disposable, least-privileged identity from CI secrets; prevent storage-state files/traces from being committed or uploaded with tokens. Rotate the credential if it was valid beyond a disposable local setup.
2. **Protect the local database** — change the effective Laravel test DB target to a dedicated disposable database, add a pre-bootstrap allowlist/guard for its name/host, and ensure PHPUnit/Pest cannot fall through to `wallet_ecosystem` on port 5433. Verify with a harmless connection identity query before running DB suites.

## P1 — restore executable quality gates

3. Make Admin `package.json` valid JSON and reconcile scripts/dependencies: Jest versus Vitest, Prettier absence, and missing `@axe-core/playwright` resolution.
4. Repair the missing Jest setup path and run the Admin unit suite; then publish coverage.
5. Move the Admin GitHub workflow under root `.github/workflows`; provision isolated API/PostgreSQL/Redis/Admin services and remove embedded credentials before running it.
6. Address 19 ESLint errors and triage the 715 warnings by rule and ownership. Preserve lint rules and avoid broad suppressions.
7. Add API and mobile CI workflows. Use PHP 8.4+ and Flutter 3.47.1/Dart 3.13.1-compatible environments.

## P2 — security and standards evidence

8. Add pinned Semgrep, Trivy, Gitleaks, npm/Composer/Flutter lockfile audit jobs; establish severity gates and time-bound advisory exceptions.
9. Review all ignored Composer advisory IDs, document package/version/impact/owner/expiry, and remove exceptions where safe.
10. Produce owner-reviewed ASVS 5.0 and MASVS 2.1 applicability/evidence matrices; map controls to implementation and repeatable verification.
11. Decide and implement OpenTelemetry tracing/export requirements; verify traces reach a controlled collector. Verify existing structured logs and metrics are delivered and monitored.

## P3 — reporting and reliability

12. Establish baseline coverage for Admin, API, and each mobile app; publish coverage without setting arbitrary thresholds first.
13. Add a controlled Lighthouse run and reviewed visual regression baseline checks; do not auto-update snapshots.
14. Validate Compose runtime health and scan the exact release image digest in CI.

## Acceptance evidence

- CI runs all intended application suites from supported toolchains.
- Laravel tests prove the effective DB is isolated before they execute.
- No live or reusable credentials appear in source, logs, reports, or artifacts.
- Static analysis, dependency/secret/image scans and OWASP evidence have recorded versions, exit codes, findings and owners.
- Coverage and visual baselines have reviewable artifacts and documented thresholds.
