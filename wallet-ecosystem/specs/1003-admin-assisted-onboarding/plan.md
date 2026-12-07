# Plan: Unified Customer Onboarding

## Architecture

- **Customer Flutter**: Keep `/register` as the Get started phone step, `/register/otp` as verification, and `/register/profile` as name/PIN/terms setup. Keep registration state in the existing Riverpod auth provider so back navigation and API retries retain non-secret fields. Clear OTP and PIN controllers when changing steps.
- **Consumer Flutter**: Mirror the same routes, Identity contract, Riverpod registration state, verified-only prefill, active-account sign-in routing, and direct PIN/terms setup. Keep Consumer theme and navigation local to `apps/consumer`; do not alter Customer or shared packages.
- **Laravel Identity**: Keep existing `/v1/customer/auth/register/{initiate,verify,complete}` routes. Normalize phone values at the boundary. Initiation creates a Customer identity only for a new number, resumes eligible `pending_verification` Customer identities, and sends a non-enumerating challenge for already-registered numbers. Verification consumes the existing OTP and only then returns a registration token, authorized Admin name prefill, or sign-in next action. Completion creates the Customer-selected PIN, stores name/terms acceptance, trusts the verified device under existing rules, and returns current status.
- **Admin**: Simplify current Customer onboarding panel to phone and name. Initiate/resume through existing `POST /v1/admin/customers/onboarding`, record provenance and audit, and refresh the customer list. Admin never handles credentials.
- **Geography**: Keep initial signup address-free when policy allows. Reuse canonical location APIs and existing address/membership service at the point locality becomes necessary. Avoid inventing a new endpoint.
- **Compatibility**: Continue the legacy no-PIN completion response for older clients and the existing Agent-assisted `pending_kyc` path. Do not alter Agent account onboarding.

## Decisions and safeguards

- Existing account status is only disclosed after the same phone proves possession through OTP.
- Normal E.164 values pass through canonicalization; local digits use the POC country default `+267`; `00` international prefixes are converted to `+`.
- A registration token is issued only for an eligible Customer that still needs setup. It remains single-use and short-lived.
- New completion requires a six-digit PIN and confirmation, name, and accepted terms. CredentialService remains the PIN policy authority.
- Terms acceptance is recorded as a secret-free audit event/version. If a canonical customer-consent table is introduced later, it must be a separate data-contract decision.
- Geographic membership remains tied to a canonical city ID and the existing eligibility rules. Retries use existing uniqueness/idempotency behavior.

## Rollout

1. Deploy API changes first; no new route is required. Apply an additive Identity migration only if implementation discovers an existing durable consent column is unavailable and an audit record is insufficient.
2. Deploy Admin panel.
3. Publish Customer and Consumer app builds.
4. Verify Admin-started completion and self-registration against an isolated development database and approved OTP transport.

## Verification

- Laravel Feature tests: new self signup; Admin initiation and resume; verified-only prefill; active-account opacity; wrong/expired OTP and resend controls; terms/PIN validation; idempotency; legacy Agent-assisted compatibility; canonical locality and membership behavior.
- Admin: typecheck, focused component tests and browser flow for permission, initiation, pending status and refresh.
- Flutter: analyze and auth/register widget/repository tests; Android debug build; UI flow on emulator/device if available.
- End to end: Admin starts -> same mobile verifies -> name prefilled -> Customer creates PIN/accepts terms -> same Admin identity shows status.

## Risks

- The repository does not contain an `AGENTS.md` or `.specify/memory/constitution.md`; no higher-level coding constitution was available in this checkout. `specs/1003-admin-assisted-onboarding` is the applicable existing feature artifact.
- Current KYC/activation rules distinguish Agent-assisted `pending_kyc` Customers. This plan preserves that flow and only activates ordinary pending Customer registrations after OTP, PIN and terms completion; verify any deployment-specific policy before changing that status transition.
- SMS transport availability is environment-specific; tests must use the configured fake/POC transport and never expose OTP values in captured evidence.
