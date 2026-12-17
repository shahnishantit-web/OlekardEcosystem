# Plan: Organisation Onboarding and Service Access

## Architecture

- Identity owns organisations, customer membership, canonical addresses, city rules, and a separate staff-affiliation record.
- Organisation approval is the governance gate. Admin staff provisioning requires an active organisation and the existing registry request permission; assigning an eligible existing identity activates affiliation immediately and records an audit event. Invited staff remain pending registration until phone verification and account setup, then activate automatically. Legacy pending-review rows retain their review endpoint for compatibility.
- Events requires staff affiliation as an affiliation boundary, global permission as the role ceiling, and exact Events assignment as the action boundary. Customer ticket routes continue through the customer-only catalogue/order/admission APIs without location membership checks.
- Organisation-scoped assignment management supports event create/read/update and complimentary approval. Read/update are needed by organisation-level authoring and sponsor catalogue endpoints; event actions remain event-scoped and finance actions remain under finance assignment authority.
- Funeral Assistance distinguishes customer membership checks from staff operations. Staff still need service-specific permissions and community manager/reviewer assignment.
- Geographic membership remains stored and reconciled using canonical city IDs; retries rely on existing unique constraints and `insertOrIgnore` behavior.

## Data and compatibility

- Add organisation type with a legacy-safe `other` default.
- Add a dedicated `identity.organisation_staff_affiliations` table with review state, evidence reference, reviewer, timestamps and a unique organisation/user relationship.
- Backfill previously active non-geographic reviewed memberships into the staff-affiliation table while preserving all original membership rows and service history. Runtime staff authorization reads only the dedicated affiliation table; new customer memberships cannot become staff authority.
- Do not delete memberships on city changes, rule replacement or deactivation; document the unresolved retention/eligibility decision.

## Rollout

1. Apply additive Identity migrations.
2. Deploy the API and Admin workspace together so new affiliation routes and fields are available.
3. Do not enable production sales or payment configuration. Customer/Consumer/Agent event interfaces continue on the existing API contract.

## Verification

- Focused Identity feature tests for organisation type, idempotent onboarding, immediate staff affiliation, invited staff activation, legacy review/revocation, city matching/reconciliation and staff/customer separation.
- Events tests for scoped authoring and gate assignment with staff affiliation, with existing cross-city catalogue and paid/free journey tests.
- Funeral Assistance tests for city membership eligibility, staff affiliation and preserved case/contribution/payment controls.
- Admin typecheck and focused UI tests; Customer, Consumer and Agent Flutter analysis/tests for unchanged event entry points.

## Workflow note

This checkout has no `AGENTS.md`, `.specify/` directory, Spec Kit scripts, or repository constitution. The existing `specs/1003-admin-assisted-onboarding` package is the only installed feature artifact. This package follows its specification/plan/tasks/traceability structure manually; no unavailable command workflow was assumed.

## POC completion notes (2026-12-11)

- Added a permission-gated, local-only first assignment-administrator setup to the Events Admin workspace. It uses the existing assignment bootstrap service and explicit two-person evidence rules; no production bootstrap path is enabled.
- Admin user detail now supports hierarchies without State/Province rows and can verify the canonical address with an evidence reference. A changed address loses its verification and requires review again.
- Case-based Funeral Assistance payouts remain on the internal fake/test adapter for POC. Live transfers require an approved provider/settlement integration and are not enabled here.
- Full integration tests require the configured isolated PostgreSQL test database. The checked-in `.env.testing` points to port 5433, which is unavailable in this environment; tests were not redirected to the application database.
