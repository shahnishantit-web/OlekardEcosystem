# Test Execution Report

Results distinguish current attempts from prior repository evidence.

| Check | Result |
|---|---|
| Admin ESLint | Invoked via `npm.cmd`; emitted extensive warnings; previous report records 19 errors/715 warnings |
| Admin TypeScript | `tsc --noEmit` completed with no reported type errors before subsequent checks |
| Admin Prettier | Failed check mode; many files were reported as needing formatting. No files were formatted |
| Admin Vitest | Failed: 90 test files failed to load; no tests ran. Output showed Jest-style globals such as `describe` undefined |
| Admin Playwright discovery | Passed discovery: 175 tests in 20 files; no test bodies run |
| Admin Jest | Prior 2026-12-22 report: discovery failed due missing configured setup file |
| Larastan/Pint | Started, no result within review window |
| Laravel DB suites | Blocked: unsafe effective host DB target |
| Flutter analyze | Current exit 1: Customer 72, Consumer 68, Agent 21 issues |
| Dart format check | Non-writing check differs: Customer 83, Consumer 87, Agent 34 files |
| Customer tests | Prior report: 184 passed/17 failed; not rerun in this assessment |
| Consumer tests | Current run interrupted after 10+ minutes: progress showed 88 passed / 8 failed; totals are incomplete and failures require triage. Prior report: 203 passed |
| Agent tests | Prior report not run; no fresh result |
| Playwright | Prior discovery 175 tests only; bodies not run |
| Gitleaks | Redacted run was interrupted; prior output showed permission denied on private-key-named file; no completed report |
| Trivy/Semgrep | Blocked: no local DB; wrapper path error |
| npm dependency audit | Offline audit command returned `found 0 vulnerabilities`; offline/cache-only result, not current registry validation |
| Composer dependency audit | Failed to reach Packagist (network blocked); no advisory result. Composer manifest has 20 ignored advisory IDs |

No current coverage percentage. No formatting writes, baseline updates or DB tests were performed.

