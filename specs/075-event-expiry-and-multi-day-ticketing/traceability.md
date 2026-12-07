# Requirement-to-test traceability

| Requirement | Implementation | Verification and status |
|---|---|---|
| Required expiry date for new/edit events, event-local midnight cutoff | Admin `event-authoring` local-date and timezone fields; `EventDraftService` validates final scheduled day and persists exclusive UTC cutoff | Admin TypeScript check passed; targeted ESLint has 0 errors (warnings remain). API boundary test exists but cannot execute on current DB because `ticketing_mode` / expiry migration is not applied. |
| Expired events removed from discovery, search, featured, invitations; old clients cannot register | API catalogue filtering, no-store response headers, expiry checks on invitation/hold/quote/order/free registration; Customer resume/timer cache invalidation | Customer event catalogue/free registration/ticket tests passed (15 tests). Runtime API test blocked by missing event feature schema. |
| Expired event history and issued tickets remain accessible; expiry does not affect admission | Ticket lookup/admission path remains ticket-validity based, not event discovery expiry | Implementation reviewed; database-backed regression not run. |
| Explicit non-consecutive event days and one-day compatibility | `event_days`, mode, date selector, legacy single-day backfill | Schema/API/UI implemented. Migration/backfill not applied to current local database. |
| Full-event mode issues one attendee ticket with access on each scheduled date | Paid confirmation/free/complimentary issuance maps one ticket credential to all event days; per-day attendance records | Tests are present for hold quantity, two-day admission, and same-day repeat. They cannot pass until the feature migration exists in the test schema. |
| Separate-day mode issues a unique ticket per selected date | Customer selection and paid/free registration send day IDs; issuance writes separate day-bound credentials | Tests and UI exist; database acceptance test blocked by schema not applied. |
| Wrong day, wrong gate, duplicate scan outcomes | Admission service resolves local day, validates ticket-day relation and assigned gate, and records unique ticket/day attendance | Agent gate UI test passed (4 tests); API scan-day tests are present but not run successfully against an updated schema. |
| Capacity, retries, idempotent issuance and schedule change protection | Event row/category/day inventory locks, selected-day holds, payment idempotency, schedule/mode mutation guard after durable purchases/registrations/tickets/active holds | Category/day hold arithmetic and change guard implemented. Concurrent DB verification remains pending. |
| Existing legacy event expiry/schedule backfill | Migration backfills final local expiry; single-day events get an explicit day; multi-day legacy schedule is flagged for Admin review | Migration created but not run. Backfill record counts are unavailable until applied to the target environment. |
| Preserve single-day, free, invitation-only, complimentary, enabled paid flows | Existing gates remain; single-day defaults; free/invitation, complimentary and payment-confirmation issuance use existing services | Regression coverage exists; current DB test run was blocked by schema drift, so full backward-compatibility is not claimed. |

## Checks run

- Passed: PHP syntax checks for the event migration, draft, workflow, inventory, payment confirmation, free registration and admission code, plus the focused event test file.
- Passed: Customer location and event catalogue/free registration/ticket Flutter tests (15 tests).
- Passed: Agent location and gate-screen Flutter tests (5 tests).
- Passed: Admin TypeScript check and targeted ESLint (0 errors, 34 warnings).
- Customer and Agent Flutter analysis ran. Customer exits nonzero on unrelated existing errors in device notification, currency-wallet list, send-money and withdrawal screens; the edited event catalogue reports warnings/infos but no new compile error. Agent exits nonzero on style/deprecation warnings/info, no analyzer errors.
- Local DB port 5432 is reachable but schema is not at the new feature version. `php artisan migrate:status --database=identity` says the migration table is absent. The targeted expiry API test fails before assertions because `community_services.event_drafts.ticketing_mode` is missing. The geography test is skipped because its location table is missing. No migration or backfill was applied in this verification pass.
- The combined existing event suite against this partially migrated local DB produced 73 failures, 15 passes and 1 pending; the focused failure confirms schema drift. This is not an acceptance pass and must be rerun against an isolated, fully migrated test DB.
- Full Admin/API/Customer/Agent runtime cross-app verification and concurrent capacity test remain pending.

## Deployment/backfill notes

1. Back up the target database and apply the Identity/KYC geography migrations and the Community Services event-expiry/day-ticket migration through the repository's migration runner. Do not run `migrate:fresh` against a shared/local database.
2. Review migration output. Same-day event legacy records are given one explicit local event day and a next-local-midnight expiry. Multi-day intervals receive expiry from the final local day but are flagged for schedule review because old interval data cannot tell whether the event skipped days. Invalid timezone/schedule records remain flagged and blocked from publication.
3. Run the Botswana PHC 2022 location seeder (Feature 074) after Identity schema migration.
4. Deploy Laravel API, Admin, Customer and Agent clients in that order. Refresh/clear any reverse-proxy or CDN discovery cache; event discovery responses are also sent with no-store cache headers.
5. Before marking rollout complete, inspect the Admin expired/schedule-review list, resolve flagged events, then run isolated DB-backed expiry, inventory concurrency, repeat scan, wrong-day/gate and existing ticket-flow tests.

## Policy decision

No re-entry policy exists in the current event rules. The implemented default is one successful admission per ticket per scheduled local day; repeat scan on that same day returns `already_admitted`, while a full-event ticket can be admitted on another assigned day. A product owner must approve or replace this default before production use.
