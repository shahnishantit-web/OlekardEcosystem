# Implementation Progress

**Status: PARTIAL.** The requested gaps for screens 09, 18, 22, 23, 24, and 32 have been implemented within existing Consumer routes and API contracts. The app builds and installs on the connected Android phone. Native visual verification remains incomplete because this session has no phone-mirroring window for screenshot capture.

## Completed in the Consumer app

- Consumer-local blue/white theme tokens, typography, spacing, radii, buttons, input decoration, cards, and navigation styling.
- Five destination shell: Home, Wallet, Services, Activity, and Profile.
- Branded Splash and phone/PIN sign-in layouts; constrained onboarding, OTP verification/resend, Forgot PIN, and first-login PIN reset layouts.
- Home balance card with existing wallet quick actions, reference-aligned Events / Funeral Assistance / Community Support / More shortcuts, and image-led upcoming event cards.
- Wallet overview with server-backed currency wallet rows, wallet actions, and wallet details.
- Home keeps compact service shortcuts; the Services destination is a searchable vertical catalogue backed by existing categories, descriptions, navigation and feature gates.
- Events discovery card/list modes, category filters, event detail hero and ticket availability, existing checkout/payment sheet, ticket list/QR-first detail, and invitation tab.
- Community Support case list/detail, payment sheet, contribution history, and existing receipt flow.
- Profile grouping and a dedicated Account Details screen wired to the existing profile provider and edit route.
- Activity rows, transaction detail and receipt hierarchy; variable-height activity rows and prominent receipt action.
- Dedicated sign-out confirmation screen and existing route/session behavior.
- Home upcoming-event cards now open the selected event detail directly using the already-loaded event data, avoiding a duplicate catalogue request.
- Registration confirmation carries only available event/registration data, displays pending or failed outcomes without false success, and links to My Tickets only on confirmed success.
- Funeral Assistance now starts with an overview and existing Open Cases, My Contributions and guidance entry points. Case detail deliberately omits beneficiary/progress values absent from the existing response and explains the limitation.
- Added a branded, accessible full-page loading widget while retaining skeletons and inline action progress.
- Added `ConsumerBackButton` to top-level/tab and `go()`-opened destinations. It pops the nearest route when possible and uses a safe parent fallback when opened directly; Home, Splash, and Login remain roots.
- Event checkout now reads and retains the hold `expires_at` returned by the existing API, explains when inventory is released, and permits a fresh server-validated checkout after an expired unpaid/failed hold with new idempotency keys. An unresolved/under-review payment remains status-only to avoid duplicate charging.
- Event payment methods remain API-provided radio rows and identify OleKard Wallet separately from bank/card options using existing provider metadata. Funeral Assistance already lists API-provided payment methods and retains its server-supplied balance/eligibility handling.

### Event hold release dependency

The existing API sets hold expiry per event, excludes elapsed holds from available inventory immediately, and schedules `events:expire-inventory-holds` every minute to mark them expired. The production scheduler process (`schedule:run`) was not checked from this Consumer workspace; deployment operations must keep the Laravel scheduler active. Successful payment consumes a valid hold; late capture after expiry is routed to reconciliation by the API.

No backend endpoints, API contracts, database schema, Admin app, Agent app, Customer app, or shared design-system package were changed. OTP resend reuses the existing registration initiation operation.

## Verification

- `flutter test --no-pub`: **185 passed** (including 5 ticket-list tests after aligning stale assertions with the current screen and Past-ticket status behavior).
- Back navigation widget tests: **2 passed** (stack pop and direct-root fallback).
- `flutter test --no-pub --concurrency=1 test/modules/events/customer_event_catalogue_screen_test.dart`: **7 passed**, including payment-sheet bank/Wallet options and server-provided hold expiry display.
- `flutter build apk --debug --no-pub --dart-define-from-file=config/local.android-device.json`: **passed** after the expiry and payment-method updates.
- `flutter analyze --no-pub`: completed with **35 lint/info findings** across Consumer; no compile errors. It exits non-zero because analyzer treats the project findings as failure.
- `flutter build apk --debug --no-pub --dart-define-from-file=config/local.android-device.json`: **passed**.
- Installed the new debug APK on connected Samsung SM M325F (`com.olekard.consumer`).
- No new screenshot was captured or visually reviewed in this pass. The available `screenshots/after/02-sign-in-phone.png` is stale and must not be used as evidence for current visuals.
- Android release build remains a separately known blocker: generated plugin registration references the dev-only `integration_test` plugin in the release classpath. This redesign did not change plugin boundaries.
- Authenticated native screens beyond sign-in have not yet been captured. The device is unlocked, but the app is currently at sign-in and no account data was entered during visual capture.

## Remaining work

1. Capture and inspect native screens, including the six requested references, using an available phone mirror or emulator UI.
2. Compare captures to reference crops and adjust any remaining visible mismatches.
3. Run authenticated device journeys with approved demo data; sanitize sensitive values and ticket QR credentials before retaining captures.
4. Review the 35 analyzer lint/info findings and resolve applicable Consumer findings without unrelated cleanup.
5. Revisit the separately known release-only `integration_test` registration mismatch if a release APK is required.

## Latest files changed

### Startup splash handoff (2026-12-04)

- Android native launch and API 31+ system splash now use OleKard premium blue. On ordinary Android launches, the first Flutter frame is deferred until saved-session restoration routes to sign-in, first-login PIN setup, or Home, removing the second visible Flutter splash. Non-root deep links bypass the deferral, and other platforms retain the Flutter splash screen.
- The updated Android debug APK built and installed on the connected Samsung SM M325F. Flutter attached and launched the app. A device screenshot was attempted but showed the phone lock/charging screen; the visual startup transition is not verified because the device was locked.

### Funeral Assistance payment check (2026-12-04)

- The contribution sheet loads eligible bank/card/Wallet instruments from the existing payment-options API, scoped to the funeral obligation, organisation, amount and currency. It renders only returned options; unavailable instruments and an insufficient Wallet balance are disabled. No payment option is fabricated in the Consumer UI.
- The sheet now prevents switching providers or submitting a second attempt while an attempt outcome is unresolved. It keeps status refresh available. Failed attempts can retry under the current intent with a fresh attempt idempotency key. When the API reports a terminal failed, cancelled or expired intent, the next retry creates a fresh intent and fresh idempotency keys.
- A successful payment intent does not immediately close the sheet as “recorded”; the app refreshes the household obligation and waits for the server to report it fulfilled/confirmed.
- Funeral contributions are obligations, not capacity reservations. An unsuccessful attempt leaves the contribution due; there is no event-style ticket hold to release. The existing API records payment confirmation against the obligation and routes ineligible/late confirmation to review.
- API inspection found a 30-minute default intent TTL and a `PaymentIntentExpiredJob`, but no scheduler registration for that job in the inspected API `routes/console.php` or other application references. Until API operations schedule/dispatch expiry, an overdue pending intent may remain active and be returned by the active-purpose guard, preventing a truly new retry. This is an API/runtime deployment blocker; no backend change was made under the Consumer-only scope.
- Validation: `flutter test --no-pub test/modules/services/funeral_obligation_test.dart` passed (3 tests). Payment-sheet interaction has no dedicated existing widget test; build/analyzer verification is recorded in the latest regression report.

- `apps/consumer/lib/core/router/app_router.dart`
- `apps/consumer/lib/modules/auth/presentation/screens/login_screen.dart`
- `apps/consumer/lib/modules/auth/presentation/screens/register_screen.dart`
- `apps/consumer/lib/modules/auth/presentation/screens/forgot_pin_screen.dart`
- `apps/consumer/lib/modules/auth/presentation/screens/otp_verification_screen.dart`
- `apps/consumer/lib/modules/auth/presentation/screens/splash_screen.dart`
- `apps/consumer/lib/modules/home/presentation/screens/home_screen.dart`
- `apps/consumer/lib/modules/home/presentation/widgets/wallet_summary_card.dart`
- `apps/consumer/lib/modules/wallet/presentation/screens/wallet_detail_screen.dart`
- `apps/consumer/lib/modules/transactions/presentation/screens/transaction_list_screen.dart`
- `apps/consumer/lib/modules/transactions/presentation/screens/transaction_detail_screen.dart`
- `apps/consumer/lib/modules/transactions/presentation/screens/receipt_screen.dart`
- `apps/consumer/lib/shared/widgets/transaction_list_tile.dart`
- `apps/consumer/lib/modules/services/presentation/screens/services_home_screen.dart`
- `apps/consumer/lib/modules/profile/presentation/screens/profile_screen.dart`
- `apps/consumer/lib/modules/profile/presentation/screens/account_details_screen.dart`
- `apps/consumer/lib/modules/security_settings/presentation/screens/change_pin_screen.dart`
- `apps/consumer/lib/modules/profile/presentation/screens/sign_out_screen.dart`
