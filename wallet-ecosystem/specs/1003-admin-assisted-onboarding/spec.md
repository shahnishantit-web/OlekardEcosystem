# Feature Specification: Unified Customer Onboarding

**Feature Branch**: `1003-admin-assisted-onboarding`  
**Updated**: 2026-12-07  
**Status**: Implementation in progress  
**Input**: Unify Customer self-registration and Admin-assisted registration through the existing Identity workflow.

## Scope

This feature covers Customer onboarding initiated in the Customer or Consumer app or Admin and completed by the Customer in either mobile app. Both mobile entry points and Admin initiation use one phone verification and account-setup journey. Existing Agent-assisted Customer activation remains compatible. Agent account onboarding and approval are outside this feature.

## User journeys

### Customer and Consumer app signup

1. **Mobile number**: Customer enters a number. Botswana `+267` is the default, while supported international numbers remain usable. The API normalises the value and applies existing duplicate, OTP expiry, rate-limit and resend controls.
2. **Verify number**: Customer enters the SMS code, can resend after the configured cooldown, or change the number. Only after OTP verification may the API return name details already saved for an Admin-started application. An existing account is directed to sign-in or recovery only after successful proof of phone ownership.
3. **Finish setup**: Customer reviews or enters their name, creates their private PIN, and accepts the applicable terms. Existing activation/KYC requirements determine the resulting status and next action.

### Admin-assisted signup

An authorised Admin initiates or resumes a pending Customer application with phone and name. The API records the initiating staff member/channel and does not return or expose OTP/PIN. Admin shows a pending-verification status and instructs the Customer to use **Get started** in the Customer app with the same number. After OTP, the Customer sees the prefilled name, reviews it, sets their PIN and accepts terms. Admin status reflects the same Identity record.

### Locality and Funeral Assistance

Signup does not require a full address unless an existing activation rule requires it. When locality is needed for Funeral Assistance, the Customer confirms a canonical locality through the existing location catalogue. The API validates its parent hierarchy and applies the existing organisation-membership rules idempotently. Remaining address fields are collected only when an existing flow requires them.

### Compatibility

Existing Customers continue to sign in. Existing Agent-assisted Customer activation and KYC review remain unchanged, including its current temporary-credential policy where required. OTP expiry, single use, attempt limits, PIN security, session handling, duplicate prevention and audit rules remain authoritative.

## Functional requirements

- **FR-001**: Customer and Consumer signup each have exactly three focused screens: phone, OTP verification, and finish setup.
- **FR-002**: One **Get started** entry serves both self-registered and Admin-initiated pending Customers.
- **FR-003**: Server normalises phone numbers and preserves supported country calling codes; `+267` is the mobile POC default.
- **FR-004**: OTP verification is required before revealing any existing profile prefill or whether a phone is associated with an active account.
- **FR-005**: OTP challenge expiry, single use, resend cooldown, send limits and attempt limits use current Identity controls.
- **FR-006**: The finish step accepts the Customer’s name, private PIN and required terms acceptance. The API validates and records terms acceptance and creates an active PIN; it never accepts a PIN from Admin.
- **FR-007**: Existing Admin-started pending records are resumed, not duplicated. Name prefill is returned only after successful phone verification.
- **FR-008**: Admin onboarding asks for phone and name; optional fields are collected only when an existing workflow requires them. It is idempotent for eligible pending applications and records initiating actor and channel.
- **FR-009**: Admin can see current status and the next Customer action but cannot access OTP, PIN, registration token or session credentials.
- **FR-010**: Existing active accounts receive a generic initiation response. After verified ownership, the app guides the Customer to sign-in/recovery without creating a second account or changing credentials.
- **FR-011**: Canonical locality is requested only where an existing service/activation rule requires it. Parent relationships are API-validated; geographic membership matching is idempotent and Customer-only.
- **FR-012**: Existing Agent-assisted Customer onboarding, existing Customers, older supported clients and historical address records remain compatible.
- **FR-013**: Duplicate, concurrent and retried submissions cannot create duplicate Identity users or geographic memberships.
- **FR-014**: OTPs, PINs and bearer/setup tokens are never included in logs, Admin output or evidence.

## Acceptance criteria

1. New self-service signup completes phone → OTP → name/PIN/terms and reaches the current permitted destination without an extra forced PIN screen.
2. Admin starts a pending record; Customer verifies that same number, sees the prefilled name only after verification, completes setup, and Admin sees the same record’s updated status.
3. An interrupted setup can request a new OTP and resume without duplicate records; change-number returns to the phone step while retaining non-secret input.
4. Active account state is not disclosed before OTP verification; after valid OTP, the Customer is directed to sign in/recover.
5. Existing Agent-assisted activation remains on its established KYC/credential path.
6. Invalid/expired OTP, resend cooldown, common/invalid PIN, terms rejection, duplicate phone, and API retry outcomes are actionable and do not bypass controls.
7. When a Customer confirms a canonical Botswana locality, the existing membership rule enrolls that eligible Customer once; non-Customer actor types are excluded.

## Data and security

Reuse Identity users, OTP challenges, credentials, profile, onboarding provenance, geographic addresses and audit records. No new API route is required. Terms acceptance must be durably auditable without recording secrets. Admin must never handle a customer PIN or OTP. Registration tokens remain short-lived, single-use and private to the Customer app.

## Out of scope

- Agent account onboarding lifecycle.
- New SMS, identity verification or KYC providers.
- Changes to existing KYC approval policy.
- Requiring a full postal address when only locality is needed.
