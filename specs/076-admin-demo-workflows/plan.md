# Implementation Plan: Admin Demo Workflows

## Scope and boundary

Add an explicitly marked, local/testing-only path for an authorized Admin to create and advance Event and Funeral Assistance records without separate creator/reviewer/approver accounts. Do not bypass organization onboarding, current version/readiness checks, consent, verified-recipient controls, ordinary workflows, or payout/settlement controls. Use existing Events and CommunityFuneral modules and Admin screens; do not add a new service or dependency.

## Delivery sequence

1. Add dedicated permissions and additive demo markers in the owning module migrations. Existing rows default to ordinary mode.
2. Enforce local/testing environment plus current server-side permission on Event demo creation, editing, reading/listing and review/publication transitions. Preserve normal scoped authorization for ordinary events.
3. Enforce the same demo-only boundary for Funeral Assistance case creation and approval/publication; block case payout/settlement operations for demo cases. Preserve consent, community, recipient and publication prerequisites.
4. Expose explicit demo controls and labels in existing Admin authoring screens. Mark customer-visible demo records. Keep ordinary records and controls unchanged.
5. Add API/feature coverage for authorized, unauthorized, non-local, ordinary-flow, lifecycle, audit and financial-denial cases.
6. Run isolated targeted backend tests, static checks and Admin lint/type/build checks where safely available; review exact diff and document any blocked evidence.

## Security and data design

- A boolean immutable-at-creation marker is stored on each affected record, default false for existing data.
- One dedicated permission per domain is granted to the existing Admin role through idempotent permission migrations. Service/controller checks are authoritative; UI is only a affordance.
- Demo transitions use existing state/version/audit mechanisms and the real authenticated Admin actor ID.
- Demo mode is rejected outside `local` and `testing` environments.
- No demo Funeral Assistance payout/disbursement/settlement can be requested or approved. Event customer payments remain on existing local/test payment adapters; no production bypass is added.

## Verification checkpoints

- Migration test: old rows remain ordinary; new marker defaults false.
- Authorization test: permission and environment gates reject unauthorized paths.
- Lifecycle tests: same Admin can complete demo path; ordinary maker-checker remains intact.
- Financial tests: demo payout paths fail closed; event publication still requires existing readiness and price rules.
- UI checks: demo mode is explicit, record marker is visible, and non-demo controls are unchanged.
