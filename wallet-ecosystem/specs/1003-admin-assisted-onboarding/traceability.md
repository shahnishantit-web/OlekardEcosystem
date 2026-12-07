# Requirement-to-Test Traceability: Unified Customer Onboarding

| Requirement | Implementation path | Verification target | Status |
|---|---|---|---|
| FR-001/002 three-screen, shared Get started flow | `apps/customer/lib/modules/auth/presentation/screens/`, `auth_providers.dart`, `core/router/app_router.dart` | Auth provider/repository tests passed; Android debug APK built; runtime screenshot/journey pending | Implemented; runtime pending |
| FR-003 phone normalization and +267 default | `CustomerAuthController`, `PhoneNumberNormalizer`, Customer phone input | Normalization exercised in API registration/location tests; app defaults to +267 while permitting international prefix | Verified by focused API tests |
| FR-004 no account disclosure before OTP; verified prefill | `CustomerAuthController::initiateRegistration/verifyRegistration` | API test verifies active-account opacity and pending Admin name appears after OTP only | Verified by focused API tests |
| FR-005 OTP expiry, single-use, resend and attempt controls | Existing `RegistrationService` / `OtpService`, OTP screen | Existing challenge mechanisms reused; resend/change-number UI and repository behavior covered; full expiry/cooldown device journey not run | Implemented; full runtime pending |
| FR-006 name/PIN/terms setup | `CustomerAuthController::completeRegistration`, `CredentialService`, profile/audit | API journey test verifies completion and PIN sign-in; Customer auth repository/provider tests passed | Verified by focused tests |
| FR-007 Admin resume, same identity, verified prefill | `AdminUserController`, `RegistrationService`, Customer OTP response | PostgreSQL integration test verified Admin initiation → mobile challenge → verified name prefill → completion on same user | Verified by focused API test |
| FR-008 Admin initiation/resume, provenance | Admin onboarding panel + API controller | Admin typecheck and 38 user-management tests passed; API test asserts existing user resume/provenance | Verified by focused tests |
| FR-009 Admin status without credential exposure | Admin user management + API payload | Admin response omits secrets; verification flow tested; Refresh action covered by UI test | Verified by focused tests |
| FR-010 active-account post-proof routing | Customer registration verify response + OTP screen | API test verifies generic initiate response and sign-in next action after valid verification | Verified by focused API test |
| FR-011 locality and idempotent membership | `IdentityLocationController`, `GeographicMembershipService`, Funeral Assistance entry | Existing canonical location/membership feature tests passed; locality prompt uses existing location and address APIs. No physical-device enrollment journey run | Verified by focused API tests; runtime pending |
| FR-012 old client and Agent-assisted compatibility | Legacy completion branch + `pending_kyc` activation branch; `AgentCustomerService` provenance | Agent-assisted registration regression passed — 5 tests, 14 assertions; legacy completion branch retained | Verified by focused tests |
| FR-013 retries/concurrency | registration unique index, completion idempotence guard, membership uniqueness | Focused API suite passed (8 tests, 70 assertions); simultaneous device submission not exercised | Retry covered; concurrency runtime pending |
| FR-014 no secrets in logs/Admin | OTP delivery/audit, Admin response | Admin initiation test verifies credentials are not returned; test OTP transport is stubbed. No shared evidence contains OTP/PIN/token | Verified for Admin response; log review limited to test transport |
| FR-015 Consumer parity | `apps/consumer/lib/modules/auth/`, existing `/register`, `/register/otp`, `/register/profile` routes | Consumer provider/repository tests; debug APK build; native UI runtime remains pending | Implemented; automated checks passed |
| FR-016 Consumer locality on demand | `apps/consumer/lib/modules/services/presentation/screens/funeral_assistance_screen.dart`, `funeral_locality_prompt.dart` | Existing `/v1/identity/locations` and `/v1/identity/profile/address` contracts; obligations wait for canonical city | Implemented; API-backed UI runtime pending |

## Existing baseline evidence

- Existing mobile routes use `/v1/customer/auth/register/initiate`, `/verify`, and `/complete`.
- Current signup UI collects name and a full address before OTP; OTP page lacks change-number; setup screen does not ask for PIN and instead triggers a server temporary PIN plus forced PIN-change screen.
- Current Admin panel requires full address and its API rejects all existing phone records, so it cannot resume a pending record.
- API already has canonical geography validation and membership enrollment services; no new endpoint is needed for the proposed flow.
- Existing Agent-assisted Customer activation uses the `pending_kyc` identity and a separate lifecycle. It is preserved as a compatibility branch.
- No `AGENTS.md` or `.specify/memory/constitution.md` is present in this repository checkout. Feature spec and plan above are the available Spec Kit artifacts.

## Verification log

| Check | Result | Evidence |
|---|---|---|
| Repository instruction/spec audit | Complete | `README.md`, feature artifacts, source routes/controllers/screens inspected |
| Laravel focused tests | Passed | `DB_PORT=5432 vendor/bin/pest tests/Feature/Modules/Identity/CustomerOnboardingFlowTest.php tests/Feature/Modules/Identity/CustomerRegistrationLocationValidationTest.php tests/Feature/Modules/Identity/GeographicMembershipRulesTest.php --compact --no-coverage` — 8 tests, 70 assertions. Test-only SMS stub used. |
| Agent-assisted Customer regression | Passed | `DB_PORT=5432 vendor/bin/pest tests/Feature/Modules/Agent/RegisterCustomerTest.php --compact --no-coverage` — 5 tests, 14 assertions. Fixed the test's outbox lookup to scope to the created Customer; it previously selected stale records from the shared test DB. |
| Admin typecheck/tests | Passed | `tsc --noEmit --incremental false`; targeted Jest user-management suite — 38 tests passed. Jest emitted existing React `act(...)` warnings. |
| Customer focused tests | Passed | `flutter test test/modules/auth/auth_notifier_test.dart test/modules/auth/auth_repository_impl_test.dart` — 21 tests passed. |
| Customer static analysis | Warnings | Targeted `flutter analyze` exited 1 for 22 lint/info findings (including existing deprecated Flutter controls/style suggestions); no compile errors reported. |
| Customer Android debug build | Passed | `flutter build apk --debug --dart-define=API_BASE_URL=http://127.0.0.1:8100`; artifact at `apps/customer/build/app/outputs/flutter-apk/app-debug.apk`. Build emitted Gradle/Firebase Kotlin migration advisories. |
| Consumer focused tests | Passed | `flutter test test/modules/auth/auth_notifier_test.dart test/modules/auth/auth_repository_impl_test.dart` in `apps/consumer` — 21 tests passed. |
| Consumer static analysis | Warnings | Targeted `flutter analyze` exited 1 for 20 lint/info findings in the changed auth and Funeral Assistance files; no compile errors reported. |
| Consumer Android debug build | Passed | `flutter build apk --debug --dart-define=API_BASE_URL=http://127.0.0.1:8100`; artifact at `apps/consumer/build/app/outputs/flutter-apk/app-debug.apk`. Gradle/Firebase Kotlin advisories were emitted. |
| Android/Admin end-to-end | Partially run | Local API health returned `ok`; debug APK installed and launched on connected device with `adb reverse` to local API port 8000. No UI journey or account creation was performed: Android screen access was unavailable for reliable visual inspection, and the selected Admin browser screenshot mismatched the browser window. No OTP was sent. |

## Deployment notes

- No new database migration was added for this change. The existing `2026_12_06_100000_add_onboarding_provenance_to_users.php` migration must be applied before deploying API code that writes onboarding channel/initiator fields.
- Recommended order: apply the existing provenance migration; deploy Laravel API; deploy Admin panel; publish Customer and Consumer app builds. Older clients retain their existing completion request shape.
- Android physical-device verification requires a local/sandbox API base URL and OTP transport. Do not use the external POC endpoint for synthetic onboarding without an approved test account/process.
