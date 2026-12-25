# Tasks: Admin Demo Workflows

## Phase 1: Shared permissions and persistence

- [x] T001 Add Events demo permission and assign it idempotently to the existing Admin role in `wallet-ecosystem/services/api/app/Modules/Events/Infrastructure/Migrations/2026_12_23_100001_add_admin_demo_event_workflow.php`.
- [x] T002 Add a default-false `is_demo` marker to Event drafts in the same Events migration.
- [x] T003 Add Funeral Assistance demo permission and default-false case marker in `wallet-ecosystem/services/api/app/Modules/CommunityFuneral/Infrastructure/Migrations/2026_12_23_100002_add_admin_demo_funeral_workflow.php`.

## Phase 2: Event demo workflow (US1)

- [x] T004 [US1] Allow demo-authorized Admins to list active event organizations without ordinary staff assignment in `wallet-ecosystem/services/api/app/Modules/Events/Application/EventDraftService.php`.
- [x] T005 [US1] Add local/testing-only demo creation and same-admin edit/read authorization in `wallet-ecosystem/services/api/app/Modules/Events/Application/EventDraftService.php`.
- [x] T006 [US1] Add demo-only same-admin review, price approval, publication and audit handling in `wallet-ecosystem/services/api/app/Modules/Events/Application/EventWorkflowService.php`.
- [x] T007 [US1] Expose the immutable demo flag and guard request fields in `wallet-ecosystem/services/api/app/Modules/Events/Infrastructure/Http/Controllers/EventAuthoringController.php`.
- [x] T008 [US1] Add explicit demo-create toggle, status marker and demo workflow affordance in `wallet-ecosystem/apps/admin/src/modules/community/pages/event-authoring.tsx`.
- [ ] T009 [US1] Add Event demo authorization, readiness, price, version and ordinary-workflow regression tests in `wallet-ecosystem/services/api/tests/Feature/Modules/Events/AdminDemoEventWorkflowTest.php`.

## Phase 3: Funeral Assistance demo workflow (US2)

- [x] T010 [US2] Add local/testing-only Admin demo creation and same-admin case approval/publication while preserving case prerequisites in `wallet-ecosystem/services/api/app/Modules/CommunityFuneral/Application/FuneralCaseService.php`.
- [x] T011 [US2] Validate the demo flag only for authorized Admin requests in `wallet-ecosystem/services/api/app/Modules/CommunityFuneral/Http/Controllers/FuneralAssistanceController.php`.
- [x] T012 [US2] Deny demo-case payout, hold-resolution and settlement paths in `wallet-ecosystem/services/api/app/Modules/CommunityFuneral/Application/FuneralCaseService.php`.
- [x] T013 [US2] Add demo case selector, status marker and local demo warnings in `wallet-ecosystem/apps/admin/src/modules/community/funeral/funeral-assistance-page.tsx`.
- [x] T014 [US2] Expose a demo label on customer-visible Funeral Assistance records in `wallet-ecosystem/services/api/app/Modules/CommunityFuneral/Application/FuneralCaseService.php` and the existing Customer/Consumer screens.
- [ ] T015 [US2] Add Funeral Assistance demo authorization, lifecycle, ordinary-workflow and payout-denial tests in `wallet-ecosystem/services/api/tests/Feature/Modules/CommunityFuneral/AdminDemoFuneralWorkflowTest.php`.

## Phase 4: Verification and documentation

- [ ] T016 Verify migration compatibility and confirm existing records retain `is_demo=false` using an isolated database. Blocked: current `.env.testing` points to `wallet_ecosystem` on port 5433, not a confirmed disposable test database.
- [ ] T017 Run focused API, Admin and applicable mobile checks; record exact commands and results in `specs/076-admin-demo-workflows/verification.md`. API integration tests remain blocked by T016.
- [x] T018 Review the changed workflow paths for server-side authorization, financial denial, migration defaults and preservation of ordinary record guards.
