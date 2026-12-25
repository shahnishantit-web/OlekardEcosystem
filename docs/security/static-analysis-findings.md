# Static analysis findings

Audit date: 2026-12-22. Static analysis is limited to executed tools and repository evidence. Scanner results are not inferred for tools that were unavailable.

## Findings

| Severity | Application / location | Evidence | Business impact | Recommended remediation |
|---|---|---|---|---|
| High | API, `wallet-ecosystem/services/api/app/Modules/Payment/Application/Jobs/GeneratePaymentExportJob.php:20` | Pest architecture execution triggered a PHP fatal: the job and `Illuminate\Bus\Queueable` define incompatible `$queue` properties. | Class composition fails when loaded; the payment export job and any path reflecting/loading it can fail at runtime. | Resolve the conflicting property/trait declaration using the existing queue configuration pattern, then verify class loading and the affected job tests. |
| High | Admin, `wallet-ecosystem/apps/admin/package.json:55` | Standard Node JSON parsing fails at a comment in the scripts object. | Reproducible installs and declared test/quality scripts cannot be reliably consumed by npm/CI. | Convert manifest to valid JSON, remove commented entries, reconcile script names with installed tools, then validate `npm ci` in CI. |
| High | Customer app, `wallet-ecosystem/apps/customer/lib/modules/device/presentation/screens/new_device_notification_screen.dart:128` | Flutter analyzer reported a constant-expression method invocation error. It also reported missing `OfflineBanner` class references in transfer and withdrawal screens (around lines 58 and 56). | Compile-time errors can block a customer app build and prevent affected flows from shipping. | Fix the const expression and widget references, then rerun analyzer and affected widget tests. |
| Medium | Admin, repository-wide ESLint | ESLint 8.57.1 exited 1 with 19 errors and 715 warnings across 517 files. Rule totals include 702 `strict-boolean-expressions`, 16 `no-unused-vars`, 8 `no-console`, and 5 `react-hooks/exhaustive-deps` findings. | Lint gate cannot pass; errors may conceal defects and warnings create review noise. | Triage by rule/file, fix in small reviewed batches, and retain current rules. Do not suppress rules to pass. |
| Medium | Admin, `apps/admin/jest.config.js` | Jest discovery reports missing `__tests__/support/setup.ts`. | Jest tests cannot start, so frontend unit verification is unavailable. | Restore the intended setup module or remove the stale reference after reviewing test assumptions. |
| Medium | API, `services/api/phpstan.neon` | PHPStan emits a deprecation warning for `checkMissingIterableValueType`; analysis did not complete in this session. | The static-analysis configuration will need maintenance and no current pass/fail result is available. | Replace deprecated option with supported identifiers/type fixes; rerun on supported PHP and record output. |
| Medium | API, `services/api/composer.json` | `nunomaduro/larastan` 2.11.2 is installed and Composer marks it abandoned; PHPStan 1.12.34 is old. | Tool maintenance and compatibility uncertainty may reduce future analysis reliability. | Plan a reviewed move to maintained Larastan and compatible PHPStan after checking PHP/Laravel support. |
| Medium | Consumer app | Flutter analyzer exited 1 with 58 issues. | Static-analysis gate fails and the current issue set may mask regressions. | Triage findings by rule and rerun analysis. |
| Medium | Agent app | Flutter analyzer exited 1 with 22 issues, including uncancelled stream subscriptions and deprecated form-field APIs. | Static-analysis gate fails and resource/deprecation issues can persist unnoticed. | Triage subscription ownership and deprecation warnings; rerun analysis. |
| Low | API, PHP runtime | Host PHP is 8.3.28; Composer project constraint is PHP `^8.4`. | Local analysis/test behavior can differ from the declared production runtime. | Run tools in a PHP 8.4+ container matching the app image. |
| Informational | API, `services/api/phpunit.xml` | Coverage report output is configured, but Xdebug coverage was unavailable in the local test process and tests were not completed. | No coverage evidence exists for this run. | Enable coverage in the isolated CI runtime and publish results. |

## Execution detail

- Admin ESLint: **failed**, 734 total findings (19 errors / 715 warnings).
- Pest architecture suite: **failed**, with five passing checks before a PHP fatal in payment export job class composition.
- Customer Flutter Analyze: **failed**, 67 issues including compile-time errors.
- Consumer Flutter Analyze: **failed**, 58 issues.
- Agent Flutter Analyze: **failed**, 22 issues.
- PHPStan: **blocked/incomplete**; no finding count is reported because the process was interrupted before completion.
- Pint: **blocked/incomplete**; no style result is reported.
- Semgrep: **not installed**, so no SAST result is claimed.

No application source was changed to address these findings.
