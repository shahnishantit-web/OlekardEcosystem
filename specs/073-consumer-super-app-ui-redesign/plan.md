# Implementation Plan: OleKard Consumer Super App UI/UX Redesign

**Branch**: `073-consumer-super-app-ui-redesign` | **Date**: 2026-12-03 | **Spec**: [spec.md](spec.md)

## Summary

Apply a Consumer-scoped visual system and screen improvements to the existing Flutter app. Preserve the current module boundaries, Riverpod state, API contracts and payment/security logic. The first concrete gap from the route audit is that the current shell has four destinations while the approved reference has five; Wallet is already a route and can become a primary destination without altering the router contract.

## Technical Context

**Language/Version**: Dart/Flutter (repository-pinned environment)  
**Primary dependencies**: Flutter, Riverpod, go_router, local `design_system` and `shared_payment` dependencies already used by Consumer  
**Storage/API**: Existing REST API and secure/local storage; no schema/API changes  
**Testing**: `flutter analyze`, `flutter test`, targeted widget tests and available builds  
**Target**: Android, iOS, Flutter Web  
**Project structure**: Existing feature modules under `wallet-ecosystem/apps/consumer/lib/modules`; app-local theme under `lib/core/theme`

## Constitution Check

- Functional/API and security preservation: PASS by scope; no domain/API changes planned.
- Token-driven UX: PASS using Consumer-local tokens. Shared design-system package is deliberately not changed.
- Accessibility: required at shared components and representative screens; evidence tracked separately.
- Test-first quality: baseline defects are recorded before redesign changes; new component/navigation behavior gets focused tests.
- Change isolation: PASS; only Consumer app, its feature docs, Spec Kit feature artifacts, and derived reference crops are in scope.

## Current implementation observations

- App entry: `apps/consumer/lib/main.dart`; root widget is `ConsumerApp`.
- Route guard and route registrations: `apps/consumer/lib/core/router/app_router.dart`.
- Primary shell: `apps/consumer/lib/core/shell/main_shell.dart`, currently Home/Services/Activity/Account. Wallet route `/wallet` already exists.
- Consumer visual tokens and theme: `apps/consumer/lib/core/theme/design_tokens.dart` and `app_theme.dart`; blue/white palette already present.
- Existing API-backed screen modules include authentication, home, wallet, multi-currency, transactions, events/tickets, services/Funeral Assistance, profile, security/devices, notifications, support/disputes, funding, transfer and withdrawal.
- Consumer Firebase configuration is not provisioned; Firebase initialization defaults off in this fork and must remain off until Consumer-specific config is supplied.
- Existing Consumer clone was generated from the current Customer tree. Customer has unrelated working-tree changes and must remain untouched.

## Design and implementation decisions

1. Treat the reference collage as composition guidance, not a source of data or functionality.
2. Keep existing app-local blue tokens, and extend only where a semantic token or component is missing.
3. Use existing domain widgets/providers before adding duplicates.
4. Place a fifth Wallet destination in the shell and rename Account navigation label to Profile while keeping `/profile` intact.
5. Keep event invitations distinct from public discovery and preserve QR credential flows.
6. Use existing service/event artwork and current API data; keep fallback artwork behavior.
7. Screenshot comparison is limited by available local test data, browser/device automation and data-safety constraints; every gap is documented.

## Phases

0. Audit/baseline: inspect repository/specs/routes; crop/analyze 40 reference cells; run baseline analysis/tests and try safe Flutter Web capture.
1. Design foundation: refine Consumer-only tokens/theme, reusable states/cards/controls, five-tab shell and accessibility.
2. Authentication: polish sign-in/PIN/OTP/reset/splash without changing auth state.
3. Home/navigation: reorganize dashboard using API-backed data and shortcuts.
4. Wallet/activity: align overview, histories and detail presentation.
5. Events/tickets: align discovery/detail/checkout/ticket/invitation states.
6. Services/community: align service catalogue and Funeral Assistance/contribution states.
7. Profile/account: organize profile, security, support and sign-out.
8. Common states: loading/empty/error/success/security/permission surfaces.
9. Visual/accessibility verification: compare available rendered evidence, widths and text scaling.
10. Regression/release readiness: tests and build matrix supported by this Windows environment.

## Verification approach

- Run baseline and post-change analysis with errors separated from infos/warnings.
- Run focused widget tests for shell navigation, design components and affected screens, then applicable full test suite.
- Build Web and Android debug where dependencies/toolchain permit. Release and iOS are attempted only when signing/platform prerequisites permit.
- Use Flutter Web preview only when native device capture is unavailable and label it accurately.
- Do not use live financial actions. Use read-only or approved test records and mask user-specific/sensitive values.
- Preserve a before/after screenshot and test report, with limitations clearly stated.

## Risks

- The current app contains many large screens with mixed legacy composition; redesign is incremental to avoid behavior regressions.
- Reference collage resolution is low for small text; only legible hierarchy is used.
- No Consumer-specific Firebase configuration is present; push/remote notification operation is blocked until configured.
- The current working tree has independent Customer/Admin/API edits. Do not stage, revert or alter them.
