# Feature Specification: Admin Demo Workflows

**Feature Branch**: `076-admin-demo-workflows`
**Created**: 2026-12-23
**Status**: Implemented; integration verification pending
**Input**: User authorized a single Admin account to demonstrate complete Event and Funeral Assistance setup without provisioning separate creator, reviewer, and approver accounts.

## User Scenarios & Testing

### User Story 1 - Admin demonstrates an event (Priority: P1)

An authorized Admin creates and advances a clearly marked demo event through the Admin portal using one login. The event remains subject to normal completeness, publication readiness, pricing, ticketing, and admission rules. Demo publication leaves sales paused, so it is not offered for customer purchase.

**Why this priority**: Events are the primary requested demonstration and have ticket/payment consequences.

**Independent Test**: In an isolated local test environment, an authorized Admin creates a demo event for an already approved organization, publishes it through the demo path, and confirms it is discoverable with a demo marker. A normal event continues to require its normal workflow.

**Acceptance Scenarios**:

1. **Given** a local environment, an active Admin with the dedicated demo-workflow permission, and an active approved event organization, **when** the Admin creates a demo event, **then** the record is marked as demo and records the Admin as creator.
2. **Given** that demo event, **when** the same authorized Admin advances review and publication, **then** the record reaches published only after all normal data/readiness and any applicable price controls pass, and each transition is audited with the Admin actor.
3. **Given** an ordinary event or an Admin without demo permission, **when** the Admin attempts to use the shortcut, **then** the normal workflow remains enforced or the request is denied.
4. **Given** a published demo event, **when** a customer views the event catalogue, **then** the demo is not offered for purchase because sales remain paused; no checkout, payment, admission or settlement is available.

### User Story 2 - Admin demonstrates Funeral Assistance (Priority: P1)

An authorized Admin creates and advances a clearly marked demo Funeral Assistance case using one login. Existing community access, consent and case-readiness requirements continue to apply. The payout-recipient approval requirement is omitted only for the non-financial demo path; contribution and payout operations are blocked.

**Why this priority**: The user requested the same single-login demonstration for Funeral Assistance.

**Independent Test**: In an isolated local test environment, an authorized Admin creates a demo case for an existing active community and advances it to customer-visible contributions; an ordinary case retains independent review and approval.

**Acceptance Scenarios**:

1. **Given** a local environment, an active Admin with demo-workflow permission, an active community and valid case inputs/consent, **when** the Admin creates a demo case, **then** it is marked as demo and records the Admin as creator.
2. **Given** that demo case, **when** the same Admin advances review and publication, **then** consent and case completeness remain required and each transition is audited.
3. **Given** a demo case, **when** a contribution, payout or disbursement is requested, **then** the API denies the operation.
4. **Given** an ordinary case or an Admin without demo permission, **when** the shortcut is attempted, **then** the ordinary review/payout workflow remains enforced or the request is denied.

## Edge Cases

- Demo workflow is disabled outside local/testing environments.
- Existing records are ordinary by default; migrations must not mark or alter historical records.
- Demo records cannot be converted to ordinary records after creation.
- A stale event version, failed readiness check, unverified Funeral Assistance recipient, missing consent, or inactive organization/community prevents the transition.
- Repeated transition requests remain idempotent and version checked.
- Demo flag and actor/action history are visible in Admin and never alter or delete financial/audit history.
- Customer-facing discovery distinguishes demo content; no live funds can be settled for demo records.

## Requirements

### Functional Requirements

- **FR-001**: System MUST provide a distinct, explicit Admin demo workflow for Event and Funeral Assistance records.
- **FR-002**: System MUST allow only an active Admin holding a dedicated demo-workflow permission to create or advance demo records.
- **FR-003**: System MUST deny demo workflow operations outside local/testing environments.
- **FR-004**: System MUST require an already active approved organization and, for Funeral Assistance, an active community; demo mode MUST NOT bypass organization onboarding.
- **FR-005**: System MUST persist an immutable demo marker and the actual actor ID on created records and audit each lifecycle transition.
- **FR-006**: System MUST allow the same authorized Admin to perform demo review/approval/publication transitions without weakening ordinary records' separation-of-duties controls.
- **FR-007**: System MUST preserve event versioning, event publication readiness, applicable price approval evidence and admission safeguards for demo events; demo sales remain paused.
- **FR-008**: System MUST preserve Funeral Assistance consent, case completeness and customer visibility rules. A demo case may omit payout-recipient approval only because all contributions and payout operations are blocked; ordinary cases retain the independent recipient-verification requirement.
- **FR-009**: System MUST prevent live payout, disbursement or settlement for demo Funeral Assistance records and prevent live payment-provider settlement for demo events.
- **FR-010**: System MUST label demo records in Admin and customer discovery, and MUST NOT expose internal Admin/security details to customers.
- **FR-011**: System MUST preserve existing routes/contracts for ordinary workflows and default all pre-existing records to ordinary mode.
- **FR-012**: System MUST enforce demo authorization server-side; UI visibility alone is not authorization.

### Key Entities

- **Demo Event**: An ordinary event draft with an immutable demo marker, owning organization, current version and actor-attributed audit history.
- **Demo Funeral Assistance Case**: An ordinary Funeral Assistance case with an immutable demo marker, community, verified recipient and actor-attributed audit history.
- **Admin Demo Workflow Permission**: A distinct authorization allowing an eligible Admin to use the demo-only creation and lifecycle transitions in local/testing environments.

## Success Criteria

### Measurable Outcomes

- **SC-001**: One authorized Admin can complete each demo setup and lifecycle path without separate creator, reviewer or approver accounts.
- **SC-002**: All attempted unauthorized or non-local demo operations are denied by the API.
- **SC-003**: Normal Event and Funeral Assistance flows retain their current approval, payout and audit behavior.
- **SC-004**: No demo record can settle a live payment, payout or disbursement.
- **SC-005**: All demo lifecycle actions identify the acting Admin in existing audit history.

## Assumptions

- Demo records are for local/testing demonstrations only; production demo bypass is out of scope.
- Demo event ticketing and Funeral Assistance contributions are disabled; no payment adapter is used.
- Approved organizations and active communities are provisioned through their existing workflows.
- Existing Admin accounts with the base `admin` role receive the new demo permission only in local/testing environments via the existing permission catalogue conventions.
- The demo path is optional per record and cannot be switched on for historical or ordinary records.
