# OleKard Mobile UI/UX Modernization Assessment

## Scope and evidence

This assessment covers the separate Flutter Customer, Consumer, and Agent apps under `wallet-ecosystem/apps/` and the existing `wallet-ecosystem/packages/design-system` package. It follows the existing Riverpod feature structure and preserves the Customer/Consumer blue and white branding, Agent gold and black branding, existing route names, API calls, and security controls.

The current screen map was derived from the app routers and feature presentation directories. It includes authentication and setup, home/dashboard, wallet and transactions, event discovery and tickets, funeral/community support, profile/security, notifications, and the Agent customer onboarding, cash-in/cash-out, float, commission, transaction, and event gate workflows. The exact modules differ by app; this assessment does not propose merging the apps or adding a workflow that is absent from a given app.

## Representative screen design direction

The current palette is already the approved direction, so the representative designs refine hierarchy, spacing, responsiveness, and feedback inside that identity.

| Screen | Existing task | Refinement | States and accessibility |
|---|---|---|---|
| Login | Enter phone, verify challenge/PIN, continue authentication | Retain the branded mark and scroll-safe single-column form; keep one clearly primary action and place recovery beside the relevant credential step | Loading, invalid credentials, locked account, OTP/device challenge; labels remain announced and form remains scrollable with keyboard and enlarged text |
| Home | See wallet, services, events and recent activity | Keep wallet summary first, group service entry points, use readable 2-column shortcuts on phones and 4 on wide layouts | Loading, retry, wallet unavailable, no events and no activity; status uses labels and icons in addition to color |
| Wallet | Check balance, choose an action and inspect currency wallets | Keep balance and money actions at the top; adapt the action row to 2x2 on narrow or enlarged-text layouts | Loading, stale/error recovery, empty additional wallets, refresh; avoid clipping currency and balances |
| Event details | Decide whether to register/buy and continue to checkout | Keep date, venue, ticket availability and primary action above secondary information; preserve registration and purchase rules | Loading, expired/unavailable, price/inventory, checkout failure and confirmation; announce ticket action and price in reading order |
| Agent dashboard | Check connectivity/float and start frequent operations | Keep online state and float visible, retain gate scan and onboarding shortcuts, use adaptive 2/3-column layout | Offline, dashboard failure, low float, loading and refresh; never rely on color alone for operational status |

## Prioritized findings

### P0 — Release blocker

- **Theme coverage:** The shared design system now exposes Material 3 light and dark theme recipes for blue Customer/Consumer and gold/black Agent branding. The apps select the operating-system theme. Feature screens still contain many fixed `AppColors` values, so complete light/dark consistency has not been verified and remains a release gate.
- **Analyzer health:** `flutter analyze --no-pub` exits nonzero in all three apps because of remaining warnings and infos. The Customer pass resolved the theme-dependent constant expressions and missing `OfflineBanner` references reported earlier in this turn.

### P1 — High

- Consumer Home displayed four service shortcuts in one phone row, reducing label width and touch clarity. It now uses two columns below 600 logical pixels.
- Customer Home and Consumer Wallet placed four money shortcuts in one row. They now reflow to two rows on narrow screens or when text is enlarged.
- Agent Dashboard's shortcut grid always used two columns. It now uses three columns on wide layouts and retains two on phones.
- The Agent dashboard omitted its existing Cash In and Cash Out routes even though its dashboard widget test expected both actions. The dashboard now links to `/cash-in/search` and `/cash-out/scan`.
- Existing mobile screenshot coverage is incomplete: Consumer `design_review/after` images include synthetic previews and one device sign-in capture, not a matched before/after device journey. Agent golden images are not suitable as production visual references. Existing golden/failure files were preserved.

### P2 — Medium

- Shared design-system package and app-local design-token files both exist. Some local compatibility extensions remain. This makes semantic color ownership unclear and encourages hard-coded colors in feature widgets.
- Theme/golden test labels and palettes are inconsistent (for example, old “green” and “blue” names alongside actual blue/white Customer/Consumer branding and gold/black Agent branding).
- Large-screen and enlarged-text behavior is not systematically covered for event details, long forms, and operational lists.

## Screen inventory

The existing app routers and presentation directories expose these groups:

| App | Existing screen groups and feature modules |
|---|---|
| Customer | Splash/login, registration, OTP, profile setup, PIN recovery/reset; home, notifications; wallet, send/receive/withdraw and activity/transaction details; event catalogue, event details, ticket registration/confirmation/tickets; funeral/community assistance; profile, edit profile and security/device/support flows. Modules: `auth`, `community_receipt`, `device`, `events`, `event_operations`, `funding`, `home`, `multi_currency`, `notifications`, `payment`, `profile`, `security_settings`, `services`, `support`, `transactions`, `transfer`, `wallet`, `withdrawal`. 54 screen-named Dart files under modules. |
| Consumer | Customer-compatible authentication and profile setup; home, notifications, activity and receipts; wallet and multi-currency; event catalogue/details, checkout, ticket registration, tickets and event-operation routes; funeral/community support and receipts; payment, funding, transfer, withdrawal, support/disputes, security and profile. Modules: `auth`, `community_receipt`, `device`, `events`, `event_operations`, `funding`, `home`, `multi_currency`, `notifications`, `payment`, `profile`, `security_settings`, `services`, `support`, `transactions`, `transfer`, `wallet`, `withdrawal`. 56 screen-named Dart files under modules. |
| Agent | Login/OTP/PIN reset and onboarding; agent dashboard; customer registration, lookup and status; cash-in/cash-out and receipts; float and top-up; event gate scanning; transactions, commissions, notifications, profile and security. Modules: `auth`, `cash_in`, `cash_out`, `commissions`, `community_funeral`, `customer_onboarding`, `dashboard`, `events`, `float`, `notifications`, `payment`, `profile`, `transactions`. 36 screen-named Dart files under modules. |

Refer to the route definitions in `wallet-ecosystem/apps/customer/lib/core/router/app_router.dart`, `wallet-ecosystem/apps/consumer/lib/core/router/app_router.dart`, and `wallet-ecosystem/apps/agent/lib/core/router/app_router.dart` for the exact route-to-screen mapping. Feature-specific routes remain distinct between apps.

## Verification baseline and limits

- Flutter device discovery found physical Android device `SM M325F` (Android 13, API 33).
- A physical screenshot command succeeded, but captured the device launcher, not an OleKard app. It is not counted as app visual evidence.
- An Agent debug launch was attempted on `SM M325F`; Gradle did not reach install/launch or emit a build result after more than six minutes. The command was stopped. No APK/device screenshot is claimed from that attempt.
- Existing Consumer synthetic previews were inspected. They are not a substitute for a live API/device session.
- Baseline analyzers were run before the edits. Customer: exit 1 with 67 issues, including 3 errors. Consumer: exit 1 with 58 issues. Agent: exit 1 with 22 issues. These counts are the captured baseline; later verification must distinguish existing findings from new ones.
- Final analyzer results: Customer exits 1 with 74 warnings/infos; Consumer exits 1 with 68 warnings/infos; Agent exits 1 with 21 warnings/infos. No analyzer `error` entries remain in these final runs. Consumer's debug APK built in 357.4 seconds and Agent's in 717.5 seconds; both were installed on the connected SM M325F (Android 13 / API 33) as `com.olekard.consumer` and `com.olekard.agent`. Focused widget tests passed: Customer event catalogue (7), Consumer shell (6), Agent dashboard (1). Customer was not built or installed in this pass.
- Focused checks: Customer auth widget tests passed (3); Consumer shell navigation/compact viewport tests passed (6); Agent dashboard test passed (1) after surfacing the already-expected Cash In/Out routes. `dart format --output=none --set-exit-if-changed` passed for the four edited Dart files.
- No golden baseline was updated.

## Remaining implementation and release work

1. Migrate each feature screen to the shared app-scoped semantic palette and verify contrast in both appearances.
2. Preserve brand accents (blue/white and gold/black) while validating foreground contrast for text, chips, banners, charts and controls in both modes.
3. Expose theme preference only through an existing approved preference flow or a separately approved product decision; otherwise follow the operating-system setting.
4. Add paired widget/golden coverage for representative layouts at compact phone, standard phone, tablet, and enlarged text. Keep current baselines unchanged until reviewed.
5. Resolve analyzer errors, then run formatting, full unit/widget/integration suites, accessibility checks and connected-device inspection.
6. Capture genuine before/after app screenshots in a clean non-production demo session and inspect them at normal and enlarged text sizes.

The current theme foundation, targeted layout work and Consumer/Agent dashboard checks are not a claim that the full modernization or both-theme release gate is complete.

## Independent review and release recommendation

- The focused changes retain existing navigation targets and add no dependency or API changes. The Agent links were confirmed in the existing router; the Agent dashboard test passed after the missing entries were added.
- No payment/authentication behavior or security boundary was changed.
- **Go/no-go: No-go for a full mobile UI modernization release.** The broad screen modernization, coherent light/dark migration, successful full analyzers, device-run visual evidence, accessibility review, performance measurements and full regression coverage are still outstanding.
- This no-go is for the requested comprehensive modernization acceptance criteria. It does not imply that these four small presentation changes are unsafe to retain in the working tree.

## Post-approval verification addendum — 2026-12-23

The product owner approved **Editorial Fintech**, with compact controls. The following incremental changes were made and checked:

- Customer bottom navigation now includes its Wallet destination and maps the five visible labels to the matching routes. Customer theme and shell accessibility tests passed: 16 tests at 360, 390, and 430 dp.
- Consumer Home keeps the wallet summary first, then the curated event feature, followed by services and recent activity. The Consumer startup no longer holds the Android launch surface while restoring a saved session; a Flutter frame renders immediately. Consumer theme and shell accessibility tests passed: 16 tests.
- Consumer debug APK rebuilt successfully in 160 seconds with `API_BASE_URL=http://127.0.0.1:8100` and installed on `SM M325F`. The actual device showed the white login screen, then a white registration screen; the latter is saved as `device-captures/consumer-after-startup-fix.png` with the phone field cleared. The earlier blank blue capture remains as pre-fix evidence.
- Agent's focused dashboard test passed: 1 test. The Agent live capture remains `device-captures/agent-after.png` and shows the gold-on-black sign-in screen at the device's current enlarged text scale.
- Consumer analyzer completed with 68 pre-existing warning/info findings and no analyzer errors. The earlier full-suite results remain recorded above; analyzer and full-suite release gates remain failed. No performance benchmark, MASVS assessment, or comprehensive screen-by-screen device validation is claimed.

The approved direction has therefore been applied to the affected home/navigation/startup behavior and the apps were rebuilt/installed as noted. The **complete multi-screen modernization remains no-go for release** until the remaining design-system consistency work, full analyzer/test cleanup, accessibility/security/performance checks, and actual device review of the principal authenticated screens are complete.
