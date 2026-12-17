# Feature Specification: Organisation Onboarding and Service Access

**Feature Branch**: `1004-organisation-service-access`  
**Updated**: 2026-12-11  
**Status**: POC implementation complete; integration verification remains database-dependent

## Purpose

Make an approved organisation the shared tenant for separate, server-authorized service workflows. Organisation affiliation, customer community membership, and permission to perform service actions are distinct relationships.

## User journeys

### Organisation onboarding

1. An authorised Admin records an organisation name, registry reference, type, country (when known), and evidence reference.
2. A separate reviewer checks the evidence and submits the organisation to the approval queue or rejects it with comments.
3. A different approver activates or rejects it. The existing approval and audit lifecycle remains authoritative.
4. Repeated identical submissions by the same requester for a pending registry reference return the existing request. Conflicting registry references remain errors.
5. Admin sees the current status, organisation type, evidence reference and reviewer/approver actions available to their permissions.

### Staff affiliation and permissions

1. After an organisation is approved and active, an authorised Admin searches active Customer, Admin, and Agent accounts by name, phone, or email and assigns the person to the organisation. The affiliation becomes active immediately and is audited; no second creator/reviewer/approver cycle is required for staff assignment.
2. If the person has no account, an Admin starts the existing phone-verified Customer onboarding flow and records the affiliation as pending registration. After the person verifies their phone and completes account setup, the affiliation automatically becomes active.
3. Existing legacy affiliations already in `pending_review` remain reviewable for compatibility. A customer’s city membership remains a separate record.
4. After affiliation is active, the organisation’s authorised administrators grant narrowly scoped service capabilities. Events assignments remain organisation/event/gate scoped; Funeral Assistance keeps its community manager/reviewer roles and existing service permissions.
5. Authorised admins can view active staff affiliations and revoke them. Revocation is audited and blocks subsequent protected staff operations. Affiliation itself grants no service capability.

### Community Funeral Assistance

1. An active city-based rule matches a Customer’s canonical `city_id` in the verified address, never a display name.
2. Rule activation reconciles existing active customers; later address capture applies active rules idempotently. Only matching active Customers are included.
3. Membership is one eligibility input. The existing household/case review, contribution, payout, payment, privacy and reporting controls continue to apply.
4. A customer without a city or with a different canonical city is not automatically included. A city-derived membership does not authorize staff management.

### Events

Customers can discover, register for, purchase and use tickets for eligible events in any city without membership in the organiser’s organisation. Existing publication, invitation, sales-window, capacity, quote, payment-confirmation, ticket-validity and exact gate-assignment checks remain in force. Customer access does not confer staff authority.

## Functional requirements

- **FR-001**: Organisation onboarding requires a supported organisation type and preserves distinct reviewer/approver separation.
- **FR-002**: Identical retries for a pending organisation submission resolve to one record; conflicting submissions fail clearly.
- **FR-003**: Once an organisation is active, an authorised Admin can assign an eligible existing account directly to it; the staff affiliation becomes active immediately. An invited person’s affiliation becomes active only after account verification and setup. Existing legacy pending-review affiliations remain resolvable.
- **FR-004**: Staff affiliation alone does not grant Events or Funeral Assistance permissions.
- **FR-005**: Events authoring and management require active staff affiliation plus the existing global permission and exact active organisation/event/gate assignment as applicable.
- **FR-006**: Funeral Assistance staff operations require active staff affiliation and existing community role/permission checks; customer eligibility continues to use active membership.
- **FR-007**: City membership rules use canonical hierarchy IDs and enroll matching existing and future active Customers idempotently.
- **FR-008**: Missing/unmatched city and non-Customer actors do not receive automatic city membership.
- **FR-009**: Customer event discovery, registration, checkout, ticket access and gate validation impose no organiser-membership or customer-city condition.
- **FR-010**: Existing ticket, payment, invitation, inventory, QR credential, duplicate-admission, assistance, contribution and payment controls remain intact.
- **FR-011**: Staff affiliation requests, review, approval and revocation use the existing organisation audit/event mechanism.
- **FR-012**: Customer and Consumer app event flows remain aligned through the shared Events API.
- **FR-013**: Staff candidate search includes active Customer, Admin, and Agent Identity accounts, excludes service identities and accounts already affiliated or pending for that organisation, and is permission-gated.
- **FR-014**: Admin can invite a person without an account through the existing phone verification onboarding path; the affiliation remains pending registration until account setup succeeds, then becomes active automatically.
- **FR-015**: Admin can list active staff affiliations and revoke them; lifecycle changes remain auditable and service access is revoked immediately.

## Decisions retained / unresolved

- Multiple organisations can each independently have an active rule for the same canonical city; a matching Customer can therefore belong to each. No cross-organisation exclusion is introduced.
- Existing memberships and historical service records are preserved when a customer changes city or a rule is replaced. Existing code creates review cases and does not silently revoke membership.
- Rule deactivation is not currently exposed. The policy owner must decide whether deactivation stops future enrollment only, removes current city-derived eligibility, or requires case-by-case review. Until decided, preserve existing memberships and assistance/contribution/payment history.
- The application records opaque organisation/staff evidence references; evidence verification is performed by the configured human review process. A production registry or document verification provider remains a deployment dependency.
- Production event publication and sales remain gated by existing fail-closed readiness, organiser verification, pricing and payment configuration. This feature does not enable them.

## Out of scope

Raffle draws, prize management, licensing/regulatory workflows, offline gate validation, SMS/email ticket delivery, exit scanning, and deployment/activation of production sales.

## POC acceptance additions

- **FR-016**: Local POC operators with explicit bootstrap authority can establish the first Events assignment administrator through a visible Admin workflow. Bootstrap remains disabled unless both `APP_ENV=local` and `EVENTS_POC_ENABLED=true`; it requires active organisation affiliation, target assignment grant/revoke permissions, two distinct affiliated approvers, a synthetic `POC-LOCAL-` reference, and server-side validation. Production environments fail closed.
- **FR-017**: Admin-assisted customer address review accepts Country → District → City when the catalogue has no State/Province rows, while retaining the state selector when state rows exist. City identity remains canonical-ID based.
- **FR-018**: Address verification records the reviewing Admin, method and evidence reference. Updating an address clears its prior verification so a changed location cannot inherit stale membership eligibility.
- **FR-019**: POC onboarding, Events access, Funeral Assistance and Agent workflows are reachable through their application entry points and retain the production service permissions, identity context and scope checks. Fake/test settlement is never presented as live payout.
- **FR-020**: Organisation activation is the approval gate for subsequent staff assignments. Adding staff to an active organisation must not require another reviewer/approver workflow; assignment is audited, and affiliation alone does not grant service permissions.
- **FR-021**: An Events assignment administrator may grant `events.event.create`, `events.event.read`, and `events.event.update` at organisation scope to an actively affiliated staff account. Effective actions still require the matching global permission. These assignments authorize organisation-level event workflows such as the sponsor directory and report-viewer selector; other actions retain their event or gate scope, and finance permissions remain finance-admin-only.
