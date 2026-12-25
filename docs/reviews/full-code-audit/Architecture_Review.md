# Architecture Review

Approved baseline is Laravel modular monolith, PostgreSQL schema-per-module, Redis/Horizon, Next.js Admin, separate Customer/Consumer/Agent Flutter apps and shared packages. 32 API modules and 49 Flutter feature modules are present. Architecture/Spec Kit documentation is extensive (82 feature spec directories), with varying implementation/evidence maturity.

**ARC-01 Medium:** `services/api/app/Modules/Ledger/Infrastructure/Migrations/2026_09_17_001200_create_ledger_journals_table.php:12-16` creates the table on `ledger`, while `JournalModel.php:24-26` and `EloquentJournalRepository.php:32-43` use `platform`. Repository lines 45-46 refetch each listed journal. This conflicts with `docs/architecture/dependency-matrix.md` schema ownership, creates possible search-path/grant divergence, extraction friction and N+1 query growth. Trace Ledger accesses, align connection and use batch hydration/pagination. Effort M; requires schema/grant review.

Modules/contracts express boundaries, but documentation does not prove runtime scope enforcement. Cross-module dependencies, outbox reliability, idempotency, financial concurrency and all schema grants were not exhaustively checked. No circular dependency/dead-code claim. Architecture compliance is partial/unverified.

## Inventory appendix
Laravel module directories: Admin, AdminApp, Agent, AgentFloat, Audit, Commission, CommunityFuneral, Events, Fees, Funding, Identity, Integration, Kyc, Ledger, MultiCurrency, Notification, Ops, Payment, Platform, Profile, Qa, Qr, Reconciliation, Reporting, Risk, Security, Service, Support, Transaction, Transfer, Wallet, Withdrawal. Admin modules include auth, community, configuration, dashboard, devices, fees, float, identity, integrations, KYC, multi-currency, notifications, operations, payment, profile, QA, reconciliation, reports, roles, security, support, transactions, users, wallets and agents. Flutter domain inventory is summarized in Flutter Code Review.

Application/dependency/testing map: Admin is Next.js 14/React 18/TypeScript with React Query, Jest, Vitest, Playwright, axe and Lighthouse declared. API is Laravel 11/PHP 8.4+ with PostgreSQL/Redis and Pest/PHPUnit/Larastan/Pint declared. Three Flutter apps use Riverpod and shared `design-system`, `shared-payment`, `shared-utils`; Flutter unit/widget/integration tests are present. Root plus `wallet-ecosystem` Compose configurations, AWS/deploy files and GitHub workflows exist. Current configured commands/results are in Test Execution Report; dependency vulnerability audit did not complete.

