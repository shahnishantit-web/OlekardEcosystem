# Tasks: Geographic Onboarding and Membership Rules

## Phase 1 — Specification and additive schema

- [X] T001 Document requirements, policy assumptions, and acceptance scenarios in `specs/074-geographic-onboarding-membership-rules/spec.md`.
- [X] T002 Define API, data, and deployment contracts in `specs/074-geographic-onboarding-membership-rules/contracts/api.md` and `plan.md`.
- [X] T003 Add canonical geography, address, membership rule, provenance, and review-case migration in `wallet-ecosystem/services/api/app/Modules/Identity/Infrastructure/Migrations/2026_12_05_100000_add_geographic_membership_rules_and_addresses.php`.

## Phase 2 — Canonical geography and membership domain

- [X] T004 Implement hierarchy lookup/import/validation, address persistence, audit, enrollment, and review-case creation in `wallet-ecosystem/services/api/app/Modules/Identity/Application/Services/GeographicMembershipService.php`.
- [X] T005 Add authenticated own-address read/write and permissioned geography import endpoints in `wallet-ecosystem/services/api/app/Modules/Identity/Infrastructure/Http/Controllers/IdentityLocationController.php`.
- [X] T006 Replace email-based membership request UI entry with location preview, confirmation, directory provenance, and changed-city review queue in `wallet-ecosystem/apps/admin/src/modules/identity/pages/organisation-memberships.tsx`.
- [X] T007 Deprecate individual email-based membership request while preserving old membership records and lifecycle operations in `wallet-ecosystem/services/api/app/Modules/Identity/Infrastructure/Http/Controllers/OrganisationRegistryController.php`.

## Phase 3 — Onboarding address capture

- [X] T008 Add cascading address fields to Customer registration and authenticated profile completion in `wallet-ecosystem/apps/customer/lib/shared/widgets/geographic_address_fields.dart` and `wallet-ecosystem/apps/customer/lib/modules/auth/presentation/screens/register_screen.dart`.
- [X] T009 Add the address payload to Customer auth repository/provider and Profile repository contracts in `wallet-ecosystem/apps/customer/lib/modules/auth` and `wallet-ecosystem/apps/customer/lib/modules/profile`.
- [X] T010 Add cascading canonical address fields to Agent-assisted Customer registration in `wallet-ecosystem/apps/agent/lib/modules/customer_onboarding/presentation/widgets/geographic_address_fields.dart` and `wallet-ecosystem/apps/agent/lib/modules/customer_onboarding/presentation/screens/customer_registration_form_screen.dart`.
- [X] T011 Validate and persist optional canonical address on Customer self-registration, Agent-assisted Customer registration, Agent applicant personal-info update, and KYC capture in `wallet-ecosystem/services/api/app/Modules/Identity`, `Modules/Agent`, and `Modules/Kyc`.
- [X] T012 Display available address fields in the existing Admin KYC read view in `wallet-ecosystem/apps/admin/src/modules/kyc/pages/kyc-detail.tsx`.

## Phase 4 — Lifecycle enrollment and verification

- [X] T013 Apply active city rules after Agent-assisted Customer KYC activation in `wallet-ecosystem/services/api/app/Modules/Agent/Infrastructure/Listeners/ActivateAgentCustomerAfterKycApprovalListener.php`.
- [X] T014 Add and run focused API tests for hierarchy, same-name city IDs, customer-only matching, permissions, idempotent retries, legacy address completion, and preserved membership provenance in `wallet-ecosystem/services/api/tests/Feature/Modules/Identity/GeographicMembershipRulesTest.php`.
- [X] T015 Add and run Customer and Agent widget tests for cascading locations, descendant reset, address validation, and canonical payload IDs in each app's `test/` tree.
- [X] T016 Run PHP syntax checks, focused Laravel tests, Flutter analysis and targeted widget tests, plus Admin type/lint checks; record existing baseline failures separately in `traceability.md`.
- [ ] T017 Complete cross-app end-to-end verification with an approved real geography dataset. Focused verification used synthetic hierarchy rows in an isolated DB; the full migration run remains blocked by a pre-existing duplicate `withdrawal_transactions` migration.

## Phase 5 — Documentation and rollout

- [X] T018 Record source-to-requirement-to-code mapping and unresolved data/policy decisions in `specs/074-geographic-onboarding-membership-rules/traceability.md`.
- [X] T019 Document deployment order and prohibit guessed/imported sample geography in `specs/074-geographic-onboarding-membership-rules/plan.md`.
- [X] T020 Bundle and register the idempotent Statistics Botswana PHC 2022 country/district/locality seeder, retaining source identifiers, locality classification, and source metadata.
- [X] T021 Add permissioned Admin catalogue management for search, parent-scoped add/rename, activation/deactivation, hierarchy validation, and reference-safe history preservation.
