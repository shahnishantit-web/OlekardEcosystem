# Tasks: Event Expiry and Multi-day Ticketing

- [X] T001 Trace current event draft, publication, customer discovery, free/paid order, ticket issuance, and admission contracts.
- [X] T002 Add expiry, event day, ticket day entitlement, day-scoped attendance, and legacy-review schema/backfill.
- [X] T003 Enforce timezone cutoff and required expiry in Laravel create/update/publish and every customer registration entry point.
- [X] T004 Add Admin form support for expiry, explicit scheduled days, mode, review flags and immutable-schedule explanation.
- [X] T005 Add Customer mode/day selection, schedule/mode display, and valid-day ticket presentation.
- [X] T006 Add Agent scan-result valid day and API scan-day/gate validation.
- [ ] T007 Verify atomic day capacity, idempotent ticket issuance, and safe behavior under concurrent requests against the feature schema.
- [ ] T008 Complete API/Admin/Flutter regression execution and end-to-end evidence for acceptance scenarios. Focused test cases are present, but the local DB does not yet have this feature migration.
- [X] T009 Update traceability, rollout documentation, and unresolved policy decisions.
