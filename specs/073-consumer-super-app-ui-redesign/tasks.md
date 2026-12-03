# Consumer Super App UI Redesign Tasks

## Phase 0 — Audit and baseline
- [x] Read repository governance and relevant architecture specifications.
- [x] Inspect Consumer route tree, theme, provider architecture, reusable widgets, and feature screens.
- [x] Inspect and crop the 40-screen reference collage.
- [x] Record the pre-existing Flutter analysis baseline and test outcome.
- [ ] Save before screenshots (built Web sign-in was inspected, but screenshot capture could not be saved).

## Phase 1 — Consumer-only design foundation
- [x] Add Consumer-local semantic colors, accent colors, spacing and radius tokens.
- [x] Refine Consumer theme surfaces, fields, cards and navigation styling using local tokens.
- [x] Update the Consumer primary navigation to Home, Wallet, Services, Activity and Profile.
- [ ] Add or consolidate reusable Consumer screen-state and section components.
- [ ] Verify navigation behavior and accessibility in a running app.

## Phase 2 — Authentication
- [x] Use the approved OleKard logo asset consistently on phone and PIN sign-in states.
- [ ] Review and refine splash, phone/PIN, registration, OTP and PIN reset layouts.
- [ ] Check keyboard overlap, system scaling, and loading/error feedback.

## Phase 3 — Home and Services
- [x] Restyle the wallet summary card with the Consumer premium blue palette.
- [x] Add data-backed unread notification indicator and profile shortcut.
- [x] Add service shortcuts linked to existing Events, Funeral Assistance, Tickets and Wallet routes.
- [x] Refine the service catalogue search and feature tiles with Consumer-specific accents.
- [ ] Verify real-data loading, empty and error states visually.

## Phase 4 — Wallet and Activity
- [ ] Audit and refine wallet overview, transaction list, transaction details and receipt screens.
- [ ] Verify balances and transaction data remain server-sourced and currency-aware.

## Phase 5 — Events and ticketing
- [ ] Audit and refine discovery, filters, event details, ticket selection, checkout, confirmation, tickets and invitations.
- [ ] Verify registration, payment, QR authorization and ticket lifecycle are unchanged.

## Phase 6 — Services and community assistance
- [ ] Audit and refine service provider, Funeral Assistance, contributions and receipt screens.
- [ ] Verify household privacy, server-provided amounts and payment statuses.

## Phase 7 — Profile and common states
- [x] Add a confirmation dialog before sign-out and add a My Contributions entry.
- [ ] Audit profile/security/support and reusable loading, empty, error and success states.
- [ ] Document unsupported reference-only enhancements.

## Phase 8 — Verification and deliverables
- [x] Run initial `flutter analyze` and widget test baseline.
- [x] Run post-change `flutter analyze`, Consumer tests, Flutter Web build, and Android debug/release builds where possible.
- [ ] Capture and inspect before/after screenshots at phone viewport.
- [ ] Complete screen tracker and final reports with honest blockers.
