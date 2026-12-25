# Test execution report

Audit date: 2026-12-22. Only non-destructive commands were considered. No source or database changes were made for this audit.

| Check | Command / evidence | Result | Exit / notes |
|---|---|---|---|
| Admin ESLint | local `eslint .` | EXECUTION FAILED | Exit 1: 734 findings (19 errors, 715 warnings) |
| Admin Jest discovery | local `jest --listTests --runInBand` | EXECUTION FAILED | Exit 1: configured `__tests__/support/setup.ts` does not exist |
| Admin Playwright discovery | `playwright test --list --config=playwright.config.ts` | EXECUTION PASSED | Exit 0; 175 tests, 20 files; test bodies not run |
| Root Playwright discovery | `playwright test --list --config=playwright.config.ts` | EXECUTION PASSED | Exit 0; 6 tests in one starter example file; test bodies not run |
| Lighthouse availability | GET `http://localhost:3000` | EXECUTION FAILED | Timed out; Lighthouse not run |
| Docker Compose validation | `docker compose -f docker-compose.yml -f docker-compose.local.yml config --quiet` | EXECUTION PASSED | Exit 0 |
| Docker runtime inspection | `docker ps` | BLOCKED | Docker engine access denied by host permissions |
| Pint check-only | `vendor/bin/pint --test` | BLOCKED | Started but did not finish in audit window; interrupted without result |
| PHPStan/Larastan | `vendor/bin/phpstan analyse --no-progress` | BLOCKED | Started; emitted PHPStan 1.x and deprecated-config warnings; interrupted without result |
| Pest architecture suite | `vendor/bin/pest tests/Architecture --no-progress` | EXECUTION FAILED | Exit 1. Five architecture tests passed before PHP class loading fatally failed in `GeneratePaymentExportJob`: duplicate `$queue` property from `Illuminate\Bus\Queueable` has incompatible definitions. |
| API/PHPUnit feature/integration suites | not run | BLOCKED | Effective `.env.testing` points to existing application database name `wallet_ecosystem` via port 5433; no proof that host target is the isolated test database |
| Customer Flutter Analyze | `flutter analyze --no-pub` | EXECUTION FAILED | Exit 1; 67 issues, including analyzer errors in device notification, transfer and withdrawal screens |
| Consumer Flutter Analyze | `flutter analyze --no-pub` | EXECUTION FAILED | Exit 1; 58 analyzer issues |
| Agent Flutter Analyze | `flutter analyze --no-pub` | EXECUTION FAILED | Exit 1; 22 analyzer issues |
| Customer Flutter unit/widget tests | `flutter test --no-pub` | EXECUTION FAILED | Exit 1; 184 passed / 17 failed. Failures include test endpoint expectations with unset defines (`test/core/di/api_endpoint_test.dart:13,21`), a const-expression compile error (`lib/modules/device/presentation/screens/new_device_notification_screen.dart:128`), stale-banner null check (`lib/modules/transactions/presentation/screens/transaction_list_screen.dart:196`), and Wallet semantics assertion (`test/widget/shell/main_shell_a11y_test.dart:104`). No golden baselines were updated. |
| Consumer Flutter unit/widget tests | `flutter test --no-pub --reporter compact` | EXECUTION PASSED | Exit 0; 203 tests passed |
| Agent Flutter unit/widget tests | `flutter test --no-pub --reporter compact` | CONFIGURED — NOT EXECUTED | Not started yet |
| Flutter Test / integration | not run | CONFIGURED — NOT EXECUTED | Test files exist; no app test result claimed |
| Semgrep / Trivy / Gitleaks | not run | NOT INSTALLED | No local CLI/config found |
| Dependency audits | no completed audit | CONFIGURED — NOT EXECUTED | Composer audit exceptions exist; no completed npm/Composer/Dart audit result |

## Database safety gate

`services/api/.env.testing` has `APP_ENV=testing`, `DB_CONNECTION=platform`, `DB_HOST=127.0.0.1`, `DB_PORT=5433`, and `DB_DATABASE=wallet_ecosystem`. The checked-in `phpunit.xml` sets `APP_ENV=testing` but leaves the database override commented out. The isolated `docker-compose.test.yml` does define `wallet_ecosystem_test`, but its API container environment overrides DB host/port/name; that does not make the host `.env.testing` target safe. Docker daemon access was unavailable, and the host port 5433 was not verified as a disposable test-only database. All DB-backed tests remain blocked until the effective runtime connection is guarded and verified.

## Safe scope and restrictions observed

- Playwright discovery was performed with `--list`; no authenticated browser suite was run. Admin global setup posts a login request and writes storage state.
- No screenshot baseline was updated.
- No migrations, database writes, application data changes, dependency installs/upgrades, or automated fixes were performed.
- No raw scan artifacts containing credentials or customer data were saved.
