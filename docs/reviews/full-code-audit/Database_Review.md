# Database Review

Read-only review; no live database or records accessed.

- **QA-01 Medium:** `.env.testing` targets `wallet_ecosystem`; PHPUnit DB overrides are commented. Separate Compose test DB does not protect host runs. DB tests blocked until target and role are explicitly disposable.
- **ARC-01 Medium:** Ledger migration uses `ledger` while model/repository uses `platform`; see Architecture Review.

PostgreSQL backup/schema files exist, but table-by-table FK/unique/index/precision/retention/audit/migration consistency review is incomplete. No EXPLAIN, lock/concurrency, restore test or table-unused assertion was made.

