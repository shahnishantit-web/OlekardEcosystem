# Repository Assessment for the Product AI Skills

## Repository shape and stack

The repository root contains the shared architecture, requirements, governance, CI and scripts. The active ecosystem is under `wallet-ecosystem/`:

| Area | Observed location | Evidence |
|---|---|---|
| Admin web | `wallet-ecosystem/apps/admin` | Next.js 14, TypeScript, React, Tailwind, Jest/Playwright dependencies and feature modules under `src/modules`. |
| Customer mobile | `wallet-ecosystem/apps/customer` | Flutter/Dart; Riverpod; shared design/payment packages; unit/widget and integration test dependencies declared. |
| Consumer mobile | `wallet-ecosystem/apps/consumer` | Separate Flutter app directory and package manifest, with shared design/payment packages. |
| Agent mobile | `wallet-ecosystem/apps/agent` | Separate Flutter app with its own dependency set and shared packages. |
| Laravel API | `wallet-ecosystem/services/api` | Laravel 11, PHP 8.4, module app code and versioned routes; Pest/PHPUnit, Larastan and Pint dependencies. |
| Shared Flutter packages | `wallet-ecosystem/packages` | `design-system`, `shared-payment` and `shared-utils`. |
| Local infrastructure | `wallet-ecosystem/docker-compose*.yml` | Compose services include PostgreSQL, Redis, API, Horizon and Admin in the base file. |
| GitHub workflow | `.github/workflows/playwright.yml` | Root Playwright workflow for push and pull request events. |
| Architecture | `docs/architecture` and `wallet-ecosystem/docs/architecture` | C4 views, target architecture, dependency matrix, ADRs and app/module guides. |
| Requirements | `specs/`, `.specify/` | Master roadmap, feature specs/plans/tasks, constitution and Spec Kit templates. |

## Product and module evidence

The root constitution and `docs/architecture/target-architecture.md` describe the current backend as a modular Laravel monolith with PostgreSQL and Redis/Horizon, with bounded-context services as a target architecture. `docs/architecture/dependency-matrix.md` defines module contracts, schema ownership and prohibits cross-schema SQL joins. The roadmap maps the ecosystem into feature epics and requires story-to-code-to-test traceability.

Laravel modules observed under `services/api/app/Modules` include Identity, Wallet, Ledger, Transaction, Payment, Agent, Kyc, Events, CommunityFuneral, Notification, Risk, Audit, Reporting, Integration and Platform, among others. Admin feature modules are under `apps/admin/src/modules`. Do not assume every listed module is complete or use a roadmap label as implementation evidence.

Customer, Consumer and Agent are separate Flutter apps. Their manifests are not identical; in particular, Agent uses different dependency ranges from Customer and Consumer. The skills therefore direct agents to inspect the selected app and avoid unapproved consolidation or dependency normalization.

## Existing guidance and AI capabilities

- Root `AGENTS.md` contains the repository working principles and product engineering constitution.
- Root `CLAUDE.md` contains Spec Kit workflow, stack and financial/security rules; it now explicitly names the Consumer app variant.
- `.agents/skills` and `.claude/skills` already contain third-party Spec Kit, Vercel React, Flutter architecture/layout, UI/UX Pro Max, Design, Brand, Design System, UI Styling and Web Design Guidelines skills.
- `docs/ai-governance/skill-routing.md` existed before this framework; its original routing rows were retained and the canonical product skill IDs were added.
- None of the 16 requested product skill names existed in either skill directory before creation. Third-party folders are not synchronized or overwritten.

## Quality, security and operations evidence

The repository has a layered test strategy in `docs/testing/test-strategy.md`, app-specific test configuration/dependencies, a QA definition of done, security baseline and ASVS/MASVS gap-analysis documents. Existing tools include ESLint, Playwright, Lighthouse, Larastan, PHPStan, Pest, Pint, Flutter and the newly verified Prettier, Vitest, axe-core, Semgrep, Trivy and Gitleaks. Tool presence does not establish configured suites or passing tests.

`wallet-ecosystem/services/api/config/logging.php` documents structured JSON logs, and the API contains metrics/operations components. No deployed OpenTelemetry integration was found in the prior inventory; the skills describe observability as an architecture review area, not an installed system.

The root CI inventory includes a Playwright workflow. It should not be treated as proof that Laravel, Flutter, accessibility, visual baselines or all security gates run in CI. Quality governance therefore points agents to the exact per-app manifests and workflow files.

## Conflicts and gaps addressed

1. `CLAUDE.md` previously listed only Customer and Agent Flutter applications even though `apps/consumer` exists. The stack line now names all three and preserves distinct targets unless consolidation is approved.
2. Generic third-party Flutter guidance recommends MVVM in places, while the app manifests and local code use Riverpod. The mobile skill says to follow the actual feature and preserve Riverpod rather than impose MVVM.
3. Existing UI/UX and web skills provide generic design rules. The new product skills defer to them for general guidance but keep OleKard tokens, brand and platform behavior authoritative.
4. The existing skill-routing document uses some capitalized role labels; the appended matrix maps tasks to the exact lowercase skill directory IDs.
5. Test runners are declared but not all are necessarily configured or populated. The QA and quality-gate instructions require inspection and prohibit unverified pass claims.

## Limits of this assessment

This is a repository-based assessment, not a full runtime/database audit. No application tests, security scans, database queries or production checks were run for this skill-framework task. Claude CLI is available, but this change did not execute the 16 prompts through the external Claude model; use `skill-validation-prompts.md` for that isolated manual validation. The static validator confirms all canonical files, references and synchronized copies, not semantic model routing.
