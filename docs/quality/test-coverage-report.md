# Test coverage report

## Summary

No current coverage percentage is available. Coverage suites were not run, and no fresh coverage artifact was generated. Do not interpret test inventory or configured reporters as coverage evidence.

| Application | Existing test inventory | Coverage configuration | Actual coverage result | Gap |
|---|---|---|---|---|
| Admin | 64 Jest test files; 20 Playwright specs / 175 discovered tests | Jest `collectCoverageFrom` covers `src`, `components`, and `lib`; script mentions Jest coverage; Admin manifest invalid | NOT EXECUTED | Jest cannot discover tests because `__tests__/support/setup.ts` is missing; Vitest script has no Vitest dependency; coverage thresholds absent |
| API | PHP feature, API, security, concurrency, integration, performance, architecture and unit suites; `phpunit.xml` configures Clover and HTML reporters | PHPUnit coverage reporters target `build/logs`; Xdebug coverage setting not enabled in this host process | BLOCKED | Database suites cannot safely run against current `.env.testing` effective target; architecture suite result not captured |
| Customer | 44 Dart test files, 9 integration test files | Flutter test framework declared in app manifest | NOT EXECUTED | No coverage output captured |
| Consumer | 47 Dart test files, 9 integration test files | Flutter test framework declared in app manifest | NOT EXECUTED | No coverage output captured |
| Agent | 24 Dart test files, 7 integration test files | Flutter test framework declared in app manifest | NOT EXECUTED | No coverage output captured |

## Recommended measurement

1. Fix the Admin package manifest/setup mismatch, then run unit coverage and set reviewed per-app thresholds.
2. Establish an explicit disposable PostgreSQL target for all Laravel tests and verify it before bootstrapping tests; then produce Clover/HTML coverage.
3. Run `flutter test --coverage` separately in each mobile app and publish LCOV artifacts.
4. Merge coverage only when source inclusion/exclusion rules are documented; don’t combine incompatible denominators.
5. Make coverage reporting a CI artifact first. Add a blocking threshold only after a stable baseline is measured and approved.
