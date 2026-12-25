# Security scan findings

Audit date: 2026-12-22. This report records verified security-tool availability and repository evidence. It is not a penetration test or a clean vulnerability attestation.

## Findings

| Severity | Application / location | Evidence | Business impact | Recommended remediation |
|---|---|---|---|---|
| High | Admin, `wallet-ecosystem/apps/admin/playwright/global-setup.ts:12-13` | The E2E global setup includes a literal local Admin username/password in source (value intentionally redacted here). It posts that credential to the local API and writes a storage-state file. | If reused or committed with valid credentials, repository readers may gain administrative access; test artifacts can also retain bearer/session material. | Replace with CI-provided short-lived test secrets or a dedicated disposable fixture identity; never commit auth state; use `.gitignore`, artifact scrubbing and rotation if the credential was ever valid outside a disposable local environment. |
| Medium | API test configuration, `wallet-ecosystem/services/api/.env.testing:12-15` and `phpunit.xml:53-54` | `.env.testing` points to database name `wallet_ecosystem` on host port 5433; PHPUnit DB overrides are commented. | A test run could write to a non-disposable local application database. | Guard the effective DB name/host before test bootstrap and route suites only to a dedicated disposable database. |
| Medium | CI, root `.github/workflows/playwright.yml` vs nested `apps/admin/.github/workflows/playwright.yml` | Root workflow runs only 6 root starter tests. The nested Admin workflow is outside GitHub’s recognized workflow directory; Admin’s 175 discovered tests do not have an effective repo-level CI workflow. | Core Admin regressions and security-sensitive workflows can merge without their test suite running. | Move or duplicate the Admin workflow under root `.github/workflows` and validate it against isolated test services. |
| Medium | Supply-chain controls | Semgrep, Trivy and Gitleaks are not installed/configured. Composer `audit` config contains 20 ignored advisory IDs; no completed dependency audit was captured. | Vulnerable dependencies, IaC/container weaknesses, and committed secrets may go undetected; advisory suppressions may hide actionable items. | Add pinned scanners and lockfile audits to CI; review each Composer exception with owner, rationale and expiry. |
| Informational | Docker runtime | Compose config validation passed, but Docker engine access was denied. | Service health, running versions and image vulnerabilities could not be verified. | Re-run in an authorized CI/host context and scan the exact built image digest. |

## Tool status

| Tool | Status | Evidence |
|---|---|---|
| Semgrep SAST | NOT INSTALLED | No local CLI or rules config found |
| Trivy filesystem/config/image | NOT INSTALLED | No local CLI/config; Docker daemon unavailable |
| Gitleaks | NOT INSTALLED | No local CLI/config found |
| Dependency vulnerability scanning | CONFIGURED — NOT EXECUTED | Composer audit script exists with exceptions; no complete audit output |
| Docker image scan | BLOCKED | Trivy absent and Docker daemon access denied |

No scan finding is reported as zero. No raw scan output was saved; no credentials or customer data were copied into this report.
