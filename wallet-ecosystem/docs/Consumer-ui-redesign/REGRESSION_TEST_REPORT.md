# Regression Test Report

## Latest verification

- `flutter test --no-pub`: **185 passed**. The ticket-screen suite passed all 5 tests after stale title/tab assertions were corrected.
- `flutter test --no-pub test/shared/widgets/consumer_back_button_test.dart`: **2 passed**, covering pop-to-previous and safe fallback behavior.
- `flutter test --no-pub --concurrency=1 test/modules/events/customer_event_catalogue_screen_test.dart`: **7 passed**, covering the payment sheet's bank and OleKard Wallet entries plus the server-provided hold-expiry message.
- `flutter build apk --debug --no-pub --dart-define-from-file=config/local.android-device.json`: **passed** after these changes.
- `flutter analyze --no-pub`: completed and reported **35 lint/info findings** across Consumer; no compile errors. Command exits non-zero due findings.
- `flutter build apk --debug --no-pub --dart-define-from-file=config/local.android-device.json`: **passed** (Gradle `assembleDebug`).
- Installed the resulting APK on Samsung SM M325F (`com.olekard.consumer`).
- No current screenshot was captured or inspected in this pass; no visual verification is claimed. The previously stored sign-in image is stale.
- `config/local.android-device.json` supplies the API endpoint at build time; no URL was hardcoded in source.

## Existing known limitation

- Android release build previously failed at `:app:compileReleaseJavaWithJavac`: generated plugin registration references the dev-only `integration_test` plugin in the release classpath. This redesign did not change that dependency boundary.
- iOS build is unavailable on the Windows host.

## Funeral Assistance payment flow check (2026-12-04)

- `flutter test --no-pub test/modules/services/funeral_obligation_test.dart`: **3 passed**.
- `flutter build apk --debug --no-pub --dart-define-from-file=config/local.android-device.json`: **passed** after the Consumer payment-state change.
- A fresh `flutter analyze --no-pub` and a targeted `dart analyze` were attempted but stalled at analyzer startup in this environment and were interrupted; no new analyzer result is claimed for this change. The last completed project-wide analysis remains the previously recorded 35 lint/info findings with no compile errors.
- Payment methods are loaded from the existing server payment-options response for the specific contribution, organisation, amount and currency. The Consumer renders the returned bank/card/Wallet choices and blocks options with server restrictions or insufficient Wallet balance.
- The payment sheet now disables provider changes and duplicate submission while payment status is unresolved. It supports a new intent after the API reports a terminal failed, cancelled or expired intent, and continues polling/refreshing until the obligation itself is confirmed.
- A full payment-sheet widget test and an authenticated bank/Wallet payment were not run; no real payment was made.
- API deployment dependency: the API defines a 30-minute default payment-intent TTL and a `PaymentIntentExpiredJob`, but repository search found no scheduler/dispatch registration for that job. The active-purpose lookup can return an overdue intent until the API expires it; consequently, Consumer-only code cannot guarantee a fresh retry after TTL. API operations must schedule/dispatch expiration. No API change was made.
- Funeral obligations are not inventory holds. Failed/expired payment leaves the obligation unpaid; ticket-style availability release does not apply.

## Startup splash handoff (2026-12-04)

- Android native launch/system splash uses OleKard premium blue. For the ordinary root launch, the first Flutter frame is held until session restoration routes directly to login, required PIN setup, or Home. A non-root deep link bypasses frame deferral; other platforms retain the Flutter splash.
- `flutter build apk --debug --no-pub --dart-define-from-file=config/local.android-device.json`: **passed**. APK was installed and launched on Samsung SM M325F (`RZ8R902KNDR`).
- A screenshot attempt showed the locked/charging screen, so the visible startup transition is not screenshot-verified; unlock the device and relaunch to confirm visually.

## Coverage limits

Automated UI and API contract tests pass, but they are not a complete authenticated end-to-end run. The phone is at the sign-in screen after installing the clean debug build. Home and authenticated feature flows have not yet been captured or navigated on the device. No real payment or registration was performed.
