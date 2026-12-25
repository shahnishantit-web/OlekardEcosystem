# OleKard tool verification report

Audit date: 2026-12-22 (local workspace). Scope: repository discovery and safe local tool verification. This is a source/configuration audit, not a production security certification.

## Executive summary

The repository contains a Laravel API, a Next.js Admin app, three Flutter apps, PostgreSQL/Redis Compose definitions, and one effective root GitHub Actions workflow. Quality tooling is present in several application dependency sets, but integration is incomplete. Admin ESLint ran and failed with 19 errors and 715 warnings. Playwright discovery passed (6 root examples and 175 Admin tests), but tests were not executed. Jest discovery failed because its configured setup file is missing. Docker Compose configuration validation passed. Backend feature/integration tests are blocked because host `.env.testing` points at `wallet_ecosystem` on port 5433, not the isolated `wallet_ecosystem_test`; PHPUnit does not override these DB values. No destructive database command was run.

No production exploitable vulnerability was confirmed in this audit. Security scanners were unavailable, so absence of findings is not evidence of absence of vulnerabilities. A hard-coded local Admin login exists in the Admin Playwright global setup and should be removed from source.

## Discovered applications and infrastructure

| Component | Discovered location | Stack / dependency evidence |
|---|---|---|
| Admin panel | `wallet-ecosystem/apps/admin` | Next.js 14.2.29, React 18, TypeScript 5.9.3; npm lockfile and local `node_modules` |
| API | `wallet-ecosystem/services/api` | Laravel 11.56.0, PHP project requires `^8.4`; Composer lock/vendor present; PostgreSQL module schemas |
| Customer mobile | `wallet-ecosystem/apps/customer` | Flutter 3.47.1, Dart 3.13.1; `pubspec.yaml`/lock and resolved `.dart_tool` |
| Consumer mobile | `wallet-ecosystem/apps/consumer` | Flutter/Dart; `pubspec.yaml`/lock and resolved packages |
| Agent mobile | `wallet-ecosystem/apps/agent` | Flutter/Dart; `pubspec.yaml`/lock and resolved packages |
| Shared packages | `wallet-ecosystem/packages/{design-system,shared-payment,shared-utils}` | Flutter/Dart; design-system also has a package manifest |
| Data/cache/queue | `wallet-ecosystem/docker-compose.yml` | PostgreSQL 15 Alpine, Redis 7 Alpine, Laravel API, Horizon, Admin |
| CI | root `.github/workflows/playwright.yml` | GitHub Actions: Node setup, root npm install, browser install, Playwright |

The Admin also has `apps/admin/.github/workflows/playwright.yml`, but GitHub only loads workflow files under repository-root `.github/workflows`; this nested workflow is not an effective GitHub Actions workflow.

## Tool inventory

“Installed” means declared or found in local dependencies/CLI as indicated. “Executed” records this audit session only.

| Tool | Application | Version | Installed | Configured | Executed | Result | Findings | Recommended Action |
|---|---|---:|---|---|---|---|---|---|
| ESLint | Admin | 8.57.1 | Yes, local | Yes (`.eslintrc.json`) | Yes | EXECUTION FAILED | 19 errors, 715 warnings | Fix errors and reduce warnings through reviewed changes |
| Prettier | Admin | — | No local package/binary found | No effective config; script is commented in invalid manifest | No | NOT INSTALLED | No format check can run | Decide whether to adopt; add valid manifest/config and CI check with approval |
| Vitest | Admin | — | Not installed; script references it | No config found | No | NOT INSTALLED | `test:unit` is wired to absent Vitest while Jest is also present | Select one runner and align manifest/config/CI |
| Jest | Admin | 29.7.0 | Yes, local | Yes (`jest.config.js`) | Discovery attempted | EXECUTION FAILED | `__tests__/support/setup.ts` missing | Restore or remove the setup reference, then run suite |
| Playwright | Root/Admin | 1.66.1 | Yes, local | Yes (two configs) | Discovery only | CONFIGURED — NOT EXECUTED | Root: 6 examples; Admin: 175 tests. Admin setup authenticates and writes auth state. | Move Admin workflow to root `.github/workflows`, use CI secrets, provision isolated services |
| Playwright screenshots / visual regression | Admin | 1.66.1 | Playwright present | Screenshot-on-failure configured; one snapshot assertion reference found | No | CONFIGURED — NOT EXECUTED | No baseline execution or approved baseline check | Run screenshot checks in isolated CI; review diffs manually; never auto-update baselines |
| axe-core | Admin | Declared `@axe-core/playwright ^4.14.1`; local package lookup failed | Declared, not resolved | Six test files reference accessibility checks; `jest-axe` 9.0.0 found | Not executed | BLOCKED | Playwright axe adapter missing from installed tree; Admin app manifest invalid | Restore valid dependency install and run accessibility suite |
| Lighthouse / LHCI | Admin | Lighthouse 13.9.1; LHCI 0.18.0 | Yes, local | package dependencies/scripts; no verified CI gate/config | No | CONFIGURED — NOT EXECUTED | `localhost:3000` timed out during audit | Start a controlled local build and run Lighthouse/LHCI with thresholds |
| Larastan / PHPStan | API | Larastan 2.11.2; PHPStan 1.12.34 | Yes, Composer vendor | `phpstan.neon`, level 8 | Attempted, interrupted | BLOCKED | PHPStan printed deprecated option warning; completion/exit not obtained | Update config and run in supported PHP environment |
| Pest | API | 3.8.7 | Yes, Composer vendor | `phpunit.xml`, `tests/Pest.php` | Architecture suite | EXECUTION FAILED | Five checks passed, then PHP fatal in payment export job class composition due incompatible duplicate `$queue` property | Resolve class conflict; rerun architecture and DB suites after isolation guard |
| Laravel Pint | API | 1.30.5 | Yes, Composer vendor | No separate config found | Check-only attempt, interrupted | BLOCKED | `pint --test` did not finish in the audit window | Run in CI with a bounded job and retain check-only behavior |
| PHPUnit | API | 11.x declared/installed | Yes, Composer vendor | `phpunit.xml` | No DB suite executed | BLOCKED | Effective host test DB points at application DB | Fix `.env.testing`/connection guard and verify isolated database first |
| Database/API integration tests | API | Pest/PHPUnit | Yes | Suites exist | No | BLOCKED | Unsafe host DB target; test classes use database transactions | Route only to disposable `wallet_ecosystem_test`; assert target before suite bootstrap |
| Flutter Analyze / Dart analysis | Customer, Consumer, Agent | Flutter 3.47.1 / Dart 3.13.1 | Yes, machine CLI | Per-app `analysis_options.yaml` | All three completed | EXECUTION FAILED | Customer: 67 issues incl. compile errors; Consumer: 58; Agent: 22 | Fix compile errors, triage findings, and run per-app tests |
| Flutter Test (unit/widget) | Customer | Flutter 3.47.1 | Yes | Test directory (44 Dart files) | Yes | EXECUTION FAILED | 184 passed / 17 failed; failures include endpoint config, compile, golden/widget and semantics assertions | Fix failures; rerun without updating goldens |
| Flutter Test (unit/widget) | Consumer | Flutter 3.47.1 | Yes | Test directory (47 Dart files) | Yes | EXECUTION PASSED | 203 tests passed | Keep suite in CI |
| Flutter Test (unit/widget) | Agent | Flutter 3.47.1 | Yes | Test directory (24 Dart files) | In progress | CONFIGURED — NOT EXECUTED | No result captured yet | Complete suite and record exit status |
| Flutter Integration Test | Customer, Consumer, Agent | Flutter 3.47.1 | SDK present | Integration test directories exist | No | CONFIGURED — NOT EXECUTED | Integration Dart files: Customer 9, Consumer 9, Agent 7; requires device/emulator/backend | Use isolated test backend/emulator CI job |
| Dart formatting | Customer, Consumer, Agent | Dart 3.13.1 | Yes | `dart format` available | No | CONFIGURED — NOT EXECUTED | No format verification captured | Add `dart format --output=none --set-exit-if-changed` to CI |
| Semgrep | All | — | No local CLI found | No rules/config found | No | NOT INSTALLED | No SAST results | Add approved ruleset and CI gate after review |
| Trivy | Containers/dependencies | — | No local CLI found | No config found | No | NOT INSTALLED | No image/filesystem/IaC scan results | Add pinned Trivy CI job and severity policy |
| Gitleaks | Repository | — | No local CLI found | No config found | No | NOT INSTALLED | No secret-history scan results | Add pinned Gitleaks CI job; keep reports redacted |
| Dependency vulnerability scan | Node/PHP/Dart | npm/Composer/Flutter tooling present | Partially | Composer `audit` script has 20 ignored advisory IDs | No completed audit | CONFIGURED — NOT EXECUTED | Exceptions need owner/expiry review; no Dart/npm/Composer audit result captured | Run lockfile audits and review every exception |
| OWASP ASVS | API/Admin | ASVS 5.0 CSV/PDF present | Reference docs | No status/evidence mapping found | Not executable | CONFIGURED — NO TESTS | Catalog exists, no control disposition/evidence matrix | Create owner-approved applicability/evidence matrix |
| OWASP MASVS | Mobile | MASVS v2.1 YAML/CycloneDX/PDF present | Reference docs | No implementation status/evidence matrix found | Not executable | CONFIGURED — NO TESTS | Standard catalog exists, no control dispositions or MASTG evidence | Map applicable controls and attach test evidence per app |
| Docker / Compose | Infrastructure | Compose v2.40.3; PostgreSQL 15, Redis 7 in YAML | CLI/config found | Compose files present | Config validation executed | EXECUTION PASSED | `docker compose config --quiet` passed; daemon/API unavailable due access denied | Re-run service health and image verification with authorized daemon access |
| OpenTelemetry / tracing | API/Admin/Mobile | — | No API SDK/exporter dependency found | No `OTEL_*` exporter configuration found | No | NOT APPLICABLE (not implemented) | Custom metrics interfaces and structured logs exist, but no OTel trace exporter/delivery evidence | Decide telemetry requirements, then instrument/export and verify delivery |
| Application metrics / structured logging | API | Laravel config and custom metric services | Yes, app code | `config/logging.php`, Horizon metrics; domain metric services | Source inspected | CONFIGURED — NOT EXECUTED | No runtime telemetry delivery check possible | Verify production collector/log sink and alert coverage |

## Version and compatibility notes

- The local PHP CLI is 8.3.28 while `services/api/composer.json` requires PHP `^8.4`; backend checks here do not represent the declared runtime.
- Installed PHPStan 1.12.34 is old and emits an upgrade notice. Installed `nunomaduro/larastan` 2.11.2 is reported abandoned; Composer identifies `larastan/larastan` as the maintained successor. Do not upgrade without compatibility review.
- Admin declares Vitest and Jest-oriented dependencies/scripts together. The checked-in Admin `package.json` contains JavaScript-style comments and fails standard JSON parsing; this breaks normal npm package-script/install workflows.
- Admin package declares `@axe-core/playwright`, but local resolution failed. `jest-axe` is present. The dependency state is not consistent with the manifest.

## Severity summary

Findings are classified individually in the static-analysis and security reports. No scanner-derived vulnerability severity can be assigned because Semgrep, Trivy, Gitleaks, and dependency audit were not executed.
