# Tasks: Unified Customer Onboarding

## Phase 1 — Audit/specification
- [x] T001 Trace existing Customer signup, Admin initiation, Agent-assisted Customer activation, Identity endpoints and geography services.
- [x] T002 Update feature spec, plan, task list and requirement traceability for unified three-screen Customer signup; exclude Agent account onboarding.

## Phase 2 — Identity API
- [x] T003 Normalize Customer registration phone values at the API boundary while retaining supported international prefixes.
- [x] T004 Make initiation non-enumerating for active accounts and resumable/idempotent for eligible pending Customer records.
- [x] T005 Return post-verification next action and Admin name prefill only after successful OTP; preserve Agent-assisted pending-KYC behavior.
- [x] T006 Accept Customer name, PIN/confirmation and terms in completion; persist profile, auditable terms acceptance, trusted device and permitted activation status; retain old-client completion compatibility.
- [x] T007 Add focused API tests for the three-screen flow, privacy, status, retry, duplicate, OTP and Agent-assisted compatibility.

## Phase 3 — Customer Flutter
- [x] T008 Replace registration form with mobile-number-only Get started screen and Botswana-default international phone entry.
- [x] T009 Add OTP resend/change-number/autofill behavior while preserving cooldown, challenge limits, and non-secret state.
- [x] T010 Replace profile continuation with name review/prefill, PIN/confirm and required terms; route verified existing accounts to sign-in/recovery.
- [x] T011 Keep legacy Agent-assisted Customer activation on its existing credential/KYC path.
- [x] T012 Add focused auth repository/provider tests; Android runtime and small-screen visual verification remain pending.

## Phase 4 — Admin
- [x] T013 Simplify Onboard Customer form to mobile number and name; remove mandatory location/email collection unless required by existing policy.
- [x] T014 Resume an eligible pending record without duplicating identity; display pending verification and exact Customer next action, then refresh status.
- [x] T015 Add API/UI checks for permission, audit provenance, retry behavior and no credential exposure.

## Phase 5 — Locality and end-to-end verification
- [x] T016 Confirm locality is deferred unless current activation policy requires it; use canonical IDs and existing membership service when captured.
- [x] T017 Run targeted Laravel, Admin, and Flutter checks; build Customer Android debug APK.
- [ ] T018 Execute the Admin-started and self-service flows in available isolated local environments; update traceability with evidence and blockers.

## Verification status note

Implementation and automated checks are complete for T003-T017. Agent-assisted Customer registration regression also passes. T018 remains open because the debug app was installed on the connected device and local API health was confirmed, but the native device UI was not available for reliable inspection and the Admin browser screenshot did not match the selected browser window. No account was created through the live UI. Flutter analysis completed with lint/info findings (no compile errors), so it exited non-zero; see `traceability.md`.

## Phase 6 — Consumer app parity
- [x] T019 Port the shared phone → OTP → finish-setup contract to the Consumer auth repository, provider, and screens without changing Customer, API, or shared packages.
- [x] T020 Defer locality collection until Funeral Assistance needs a canonical city; reuse existing location and profile-address APIs.
- [x] T021 Run Consumer auth tests, targeted analysis, and Android debug build. Native UI journey remains part of T018 and is not visually verified.
