# CI/CD quality gate assessment

## Current state

The repository has one effective root GitHub Actions workflow, `.github/workflows/playwright.yml`. It installs the root Node dependencies and browsers, then runs Playwright. Root Playwright discovery found six starter-example tests across Chromium, Firefox and WebKit. The workflow does not install/run the Laravel API, PostgreSQL, Redis, Admin-specific checks, Flutter checks, dependency scans, container scans, or coverage.

`apps/admin/.github/workflows/playwright.yml` is nested below the repository root and is not recognized by GitHub Actions as a workflow. Admin Playwright discovery found 175 tests in 20 files. That config has a global setup which makes a real local API login and writes storage state; the setup includes a hard-coded local admin credential. This workflow must not be enabled unchanged.

## Gate assessment

| Gate | Current status | Evidence / gap |
|---|---|---|
| Node install reproducibility | FAILED / unverified | Admin `package.json` fails JSON parsing; root `npm ci` not executed in this audit |
| Admin lint | Not in effective CI; local failed | 19 errors / 715 warnings |
| Admin typecheck | Not found in effective workflow | `typecheck` script declared in invalid manifest; not executed |
| Admin unit tests | Not in effective CI; discovery fails | Missing Jest setup file; Vitest script/dependency mismatch |
| Admin E2E | Not in effective CI | Nested workflow only; authenticated global setup and local credential |
| Accessibility | Not in effective CI | axe declared/partial tests; adapter local lookup failed; no executed report |
| Performance/Lighthouse | Not in effective CI | Lighthouse/LHCI installed, localhost unavailable; no thresholds verified |
| Laravel static/style/tests | Missing | No API workflow found; PHP version and DB isolation mismatch |
| Flutter analyze/test/integration | Missing | No effective mobile workflows found |
| Dependency / secret / SAST / image scans | Missing | Semgrep, Trivy, Gitleaks absent; no audit gate |
| Coverage | Missing | No uploaded coverage artifact or threshold gate |
| Docker Compose validation | Missing in CI; local passed | Compose config passed locally; no service/image runtime verification |

## Recommended gate sequence

1. Validate manifests and toolchain versions without installing/upgrading during this audit.
2. Add fast Admin lint/typecheck/unit gates after restoring valid package/setup configuration.
3. Add Laravel static/style and unit gates in PHP 8.4+ container; provision an isolated disposable PostgreSQL database before any feature test.
4. Add per-app Flutter analyze/test/format gates.
5. Add Admin Playwright, axe and visual checks using ephemeral services and dedicated test identities; upload redacted traces/reports; never auto-update screenshot baselines.
6. Add dependency, secret, SAST, IaC and image scanners with pinned versions and reviewed policy.
7. Publish coverage and security artifacts, then add thresholds after a baseline and ownership review.

No quality gate was weakened or altered.
