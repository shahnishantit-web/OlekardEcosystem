# Tasks: Organisation Onboarding and Service Access

## Audit and specification
- [x] T001 Inspect working tree, requirements, existing feature package and current Identity, Events, Funeral Assistance, Admin and app contracts.
- [x] T002 Record verified requirements, retained policies, unresolved decisions and rollout constraints.

## Identity and onboarding
- [x] T003 Add organisation type to request/update/API and Admin review directory.
- [x] T004 Make identical pending organisation retries return the existing record.
- [x] T005 Add separate staff affiliation storage, request/review/revoke API, audit events, and legacy compatibility/backfill.
- [x] T006 Add Admin staff provisioning search and separate affiliation review queue.
- [x] T007 Add/execute focused Identity tests for duplicate retries, staff affiliation separation, scope, audit and migration compatibility.

## Service access
- [x] T008 Require reviewed staff affiliation as a separate boundary for Events authoring/assignment operations.
- [x] T009 Require staff affiliation for Funeral Assistance staff operations while preserving city membership for customers and existing permission/role controls.
- [x] T010 Verify city rule activation and later address capture remain canonical-ID based, customer-only and idempotent; preserve membership on city/rule changes.
- [x] T011 Verify Events customer APIs do not require city or organiser membership and keep Customer/Consumer backed by the same Events API.
- [x] T012 Add/execute targeted cross-city/no-membership, repeat-admission, exact gate-scope, free/paid ticket, and Funeral Assistance regression scenarios; remaining literal City A → City B UI coverage is tracked in traceability.

## Verification and completion
- [x] T013 Run focused Laravel API tests, Admin checks and relevant Flutter checks; record command output in traceability.
- [x] T014 Review final diff for unrelated changes and update criterion-by-criterion evidence/blockers.
- [x] T015 Align Consumer event loading, expiry handling, selected event-day registration and checkout with Customer; verify both app event test suites and matching selected-day tests.
- [x] T016 Correct Funeral Assistance regression fixtures to honor the enabled feature configuration and actual seeded notification channels/deliveries; verify city-based access and staff affiliation separately.
- [x] T017 Re-run the Events city-membership-only authoring and gate denial integration scenario against the explicitly named `wallet_ecosystem_test_run` database; passed with 9 assertions.
- [x] T018 Enforce exact event-scoped assignment for event access even when the staff member created the event; focused scope and currency-assignment checks pass.
- [x] T019 Search eligible active Identity accounts across Customer, Admin, and Agent types; show useful empty-result guidance and prevent duplicate affiliation requests.
- [x] T020 Invite unregistered staff through existing OTP onboarding and transition the pending affiliation to reviewer queue only after registration completes.
- [x] T021 Add active staff directory and audited revocation controls; document status, permission, and registration steps in Admin.
- [x] T022 Add permission-gated local POC first assignment-administrator setup with distinct operator, target, and two approvers; keep non-local environments fail-closed.
- [x] T023 Support Admin-assisted address review for locations without a State/Province tier; persist evidence and invalidate verification when the address changes.
- [x] T024 Verify Admin production build and Customer, Consumer, and Agent smoke-test entry points; record the isolated API test database limitation.
- [x] T025 Activate staff affiliations immediately when an authorised Admin assigns an eligible existing account to an active organisation; activate invited staff after verified account setup, preserve legacy pending-review compatibility, and update Admin feedback and API regression coverage per FR-003/FR-020.

## Organisation-level Events permission correction
- [x] T026 Allow Events assignment administrators to grant only event create/read/update and complimentary approval at organisation scope; keep finance, event-review, publish, and gate actions at their existing scopes.
- [x] T027 Expose organisation read/update assignment choices in Event Authoring so sponsor catalogue and report-viewer requests can satisfy their required organisation scope.
- [ ] T028 Verify the two failing sponsor viewer/catalogue requests and focused assignment regression coverage after granting global and scoped permissions.
