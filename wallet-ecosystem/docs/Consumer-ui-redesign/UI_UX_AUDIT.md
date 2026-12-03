# Consumer UI/UX Audit

## Scope and controls

The redesign scope is the isolated Flutter app at `apps/consumer`. The Customer, Agent, Admin, API, database and shared design-system packages are out of scope. Existing APIs, models, repositories, Riverpod providers, routes, session/security logic and payment/event/contribution rules remain authoritative. The supplied collage is a visual reference, not a source of business requirements.

## Repository and architecture findings

- Consumer is a renamed, isolated Flutter application with `ConsumerApp`, `wallet_consumer`, and app/bundle identity `com.olekard.consumer`.
- Startup and provider composition are in `lib/main.dart` and `lib/core/di/providers.dart`.
- Routing and auth redirects are centralized in `lib/core/router/app_router.dart`; primary app destinations are rendered by `lib/core/shell/main_shell.dart`.
- The app uses Riverpod, GoRouter, Dio repositories/services, and feature-oriented modules.
- Consumer-local theme tokens live in `lib/core/theme/design_tokens.dart`; `app_theme.dart` builds the Material 3 theme.
- Existing reusable widgets include primary buttons, PIN pad, amount display, transaction tile, shimmer, offline banner, errors, and success views.
- Existing application modules cover auth/onboarding, home, wallet, transfers/funding/withdrawal, multi-currency, services, events/tickets, event operations, activity/receipts, profile/security/devices, notifications, support/disputes, and Funeral Assistance/community receipts.

## Baseline evidence

- Initial `flutter analyze` completed with 43 findings, including four compile errors inherited in the Consumer copy. Those four Consumer-only errors were repaired before the second pass.
- Follow-up `flutter analyze --no-pub` completed with zero errors and 38 remaining non-error lint/info/warning findings.
- `flutter test test/widget_test.dart --no-pub` passed; the existing test is a small app/widget smoke test and is not broad journey coverage.
- A Flutter Web server attempt on port 50418 did not become reachable during baseline capture. No baseline screenshot is claimed.
- Existing working-tree modifications in sibling apps and services predate this task and were left untouched.

## Main UX gaps observed

1. The primary shell had four destinations and omitted a direct Wallet tab despite an existing `/wallet` route.
2. Home exposed wallet/quick actions, events and activity, but did not provide a compact service discovery grid or a profile shortcut.
3. Services used repeated generic blue icons/cards and a search that considered only category names.
4. Login phone step rendered a custom wordmark instead of the approved logo asset used elsewhere.
5. Profile grouped most destinations as separate controls, lacked a contributions shortcut, and signed out without a confirmation step.

## Changes made so far

- Added five-item Home/Wallet/Services/Activity/Profile navigation, mapping existing wallet and receive routes to Wallet.
- Added Consumer-only palette accents, spacing and radius tokens and applied local radius tokens to the shared theme.
- Changed the dashboard wallet card to the premium blue gradient and added notification count/profile shortcuts and a compact service grid.
- Refined Services search and service tiles; existing event and funeral links and category/provider data remain in use.
- Added a My Contributions profile entry and sign-out confirmation.
- Used the original OleKard logo asset on the login phone-number step.

## Constraints and risk notes

- The 40-screen reference is a raster collage; text details are not readable at full collage scale. Crops aid visual review but cannot establish hidden functionality.
- Some reference-only concepts (for example biometrics, event favorites, arbitrary donation amounts, permission screens, or additional payment options) are not to be added without existing approved functionality.
- No API requests, DTOs, models, database schema, or payment logic were intentionally changed.
- This work remains partial until the remaining feature screens and visual regression checks are completed.
