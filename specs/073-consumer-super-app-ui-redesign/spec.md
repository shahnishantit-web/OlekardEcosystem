# Feature Specification: OleKard Consumer Super App UI/UX Redesign

**Feature Branch**: `073-consumer-super-app-ui-redesign`  
**Created**: 2026-12-03  
**Status**: In Progress  
**Input**: Modernize the existing isolated Consumer Flutter app against `wallet-ecosystem/design-references/consumer-app/consumer-ui-reference.png` while preserving all approved behavior.

## Summary

Modernize the presentation of the existing Flutter Consumer app in `wallet-ecosystem/apps/consumer`. Reuse its feature modules, API contracts, models, repositories, Riverpod providers, authentication, routes and authorization rules. Use the supplied 40-screen collage as visual direction and the existing Consumer blue/white tokens as the product palette. Do not modify Customer, Agent, Admin, backend, database or shared design-system packages.

## User Scenarios & Testing

### User Story 1 — Navigate the Consumer super app (Priority: P1)

An authenticated Consumer can move between Home, Wallet, Services, Activity and Profile with consistent navigation, clear selected state and intact route guards.

**Independent Test**: Open each primary tab, open a detail flow, return and confirm the selected destination and session state remain correct.

**Acceptance Scenarios**:
1. Given an authenticated user, when they select any primary tab, then the corresponding existing route opens without losing its business state.
2. Given a focused flow such as sign-in, PIN reset, checkout or device verification, when it opens, then primary navigation is hidden and its existing route guards still apply.
3. Given the user signs out, when they use back navigation, then protected content cannot be reopened.

### User Story 2 — Complete money, event and community journeys (Priority: P1)

A Consumer can complete existing wallet, event/ticket, Funeral Assistance and Community Support tasks through a coherent visual system.

**Independent Test**: Exercise approved test flows and confirm displayed amounts, statuses, ticket credentials and receipts continue to come from existing authoritative providers/API responses.

**Acceptance Scenarios**:
1. Given API-backed data, when a screen renders, then it formats and presents the response without substituting illustrative sample values.
2. Given a payment or registration is pending or fails, when the result is displayed, then the status is explicit and success is never shown without authoritative confirmation.
3. Given a ticket is eligible, when its detail opens, then the existing authorized admission credential is used and remains protected.

### User Story 3 — Use accessible, responsive Consumer screens (Priority: P2)

A Consumer can use the app at narrow phone widths, larger text sizes, keyboard and screen reader settings without clipped content or inaccessible controls.

**Independent Test**: Run representative route/widget checks at 320–430 logical pixels and increased text scaling; inspect focus, semantics, touch targets and keyboard behavior.

**Acceptance Scenarios**:
1. Given narrow widths and larger text, when cards or forms render, then labels wrap and primary actions remain reachable.
2. Given reduced motion is enabled, when navigation and state transitions occur, then nonessential animation is reduced.
3. Given an empty result, network error or loading request, when a screen renders, then the state is distinguishable and offers only supported recovery actions.

## Functional Requirements

- **FR-001**: The redesign MUST modify only `wallet-ecosystem/apps/consumer` and explicitly Consumer-specific design documentation/reference crops. Shared design-system changes are out of scope.
- **FR-002**: Existing API contracts, routes, deep links, authorization, providers, entities, validation and business workflows MUST remain compatible.
- **FR-003**: Consumer screens MUST use the existing blue/white brand tokens with consistent semantic status colors, type, spacing, borders and component states.
- **FR-004**: The authenticated shell MUST expose Home, Wallet, Services, Activity and Profile while preserving existing routes and guards.
- **FR-005**: Balances, transactions, event details, ticket status/QR, invitations, contribution amounts and receipt values MUST remain API-backed.
- **FR-006**: Loading, empty, unavailable, pending, error and success states MUST be visually distinguishable; success requires authoritative confirmation.
- **FR-007**: Screens MUST respect system text scale, safe areas, accessible labels/focus, reduced-motion settings and practical minimum touch targets.
- **FR-008**: Unsupported reference concepts MUST be documented as proposed/not applicable and MUST NOT appear as functional controls.
- **FR-009**: Existing user-facing Consumer routes and security flows MUST be inventoried and mapped to reference or additional-screen IDs.
- **FR-010**: Visual and functional verification evidence MUST be recorded without retaining credentials, tokens, personal identifiers or usable QR payloads.

## Non-functional Requirements

- No API request is added solely to satisfy a visual composition.
- Lists remain lazy and image loading uses existing caching/resolution behavior.
- Theme and reusable components stay Consumer-scoped unless a separately approved shared change is unavoidable.
- No business module or screen is declared complete without applicable visual and functional evidence.

## Edge Cases

- API unavailable vs a successful empty list.
- Long event, case, account and venue labels at narrow widths/increased text size.
- Missing or failed artwork.
- Hidden or multi-currency balances; do not sum unlike currencies.
- Pending/reconciling/failed payment and ticket-hold expiry.
- Closed funeral collection or ineligible contribution.
- Expired/used/cancelled ticket and QR credential replacement.
- Unauthenticated deep links and forced first-login PIN change.
- Missing Consumer-specific Firebase app configuration.

## Key Entities

No new domain entities. Existing Consumer domain objects remain authoritative: authentication/session, wallet/currency wallet, transaction/receipt, event/ticket/invitation, service provider, funeral collection/obligation/contribution and profile/device.

## Success Criteria

- **SC-001**: All 40 reference screens are individually analyzed and mapped to an existing route/widget/state or explicitly classified as proposed/not applicable.
- **SC-002**: Every current Consumer screen/route is recorded, including support/security/payment subflows absent from the collage.
- **SC-003**: Navigation and shared visual changes introduce no API/business contract changes and preserve all existing route guards.
- **SC-004**: Flutter analysis, relevant widget/unit tests and supported builds are executed and outcomes are recorded, including pre-existing failures.
- **SC-005**: Screenshots are reported as visually verified only when actual rendered app screens were inspected; sensitive values are masked or excluded.
- **SC-006**: Agent, Admin, Customer source, backend/database and shared design-system files are unchanged by this feature.

## Assumptions and constraints

- The current app-local Consumer blue/white token file is the design source for this initiative; the shared design-system package remains untouched.
- Existing code and approved `specs/031-customer-application`, `specs/035-unified-design-system`, and feature specifications for identity, wallet, transactions, events and Funeral Assistance remain authoritative.
- The `Consumer` app is an independent package/application ID fork, but backend actor semantics may continue to use “customer”.
- Reference text and values are illustrative; no business rule is inferred from unreadable collage details.
- Existing repository worktree contains unrelated uncommitted changes; do not revert or overwrite them.
