# Cross-app: Event creation to gate admission

**Actors/apps:** Event creator, reviewer and approver in Admin; customer in Customer App; assigned gate attendant in Agent App; Events, Payments, Ledger and notification services. **State:** implemented POC path; paid-provider integrations, production governance and sponsor/BTC connection remain configuration or integration dependent. Local mock/simulated outcomes are not live settlement evidence.

## User flow

```mermaid
flowchart TD
  A[Creator signs in to Admin] --> B[Select approved organisation and create event]
  B --> C[Set schedule, venue, capacity, categories, artwork and sponsors]
  C --> D[Submit event version]
  D --> E{Reviewer decision}
  E -- Changes requested or rejected --> C
  E -- Review accepted --> F[Approver reviews prices, currency and publication readiness]
  F --> G{Approved and ready?}
  G -- No --> C
  G -- Yes --> H[Publish event; sales may require explicit resume]
  H --> I[Customer discovers eligible published event]
  I --> J{Free, invitation or paid?}
  J -- Free --> K[Register and issue ticket after server confirmation]
  J -- Invitation --> L[Accept eligible invitation and complete eligible registration]
  J -- Paid --> M[Select ticket quantity and review server price]
  M --> N[Choose enabled payment method and authorize]
  N --> O{Payment confirmed?}
  O -- Pending or reconciliation --> P[Show pending status; do not issue confirmed ticket yet]
  O -- Failed or expired --> Q[Release hold after server expiry; retry if allowed]
  O -- Success --> R[Confirm order and issue one unique ticket credential per ticket]
  K --> S[Customer opens My Tickets]
  L --> S
  R --> S
  S --> T[Agent selects assigned event and gate]
  T --> U[Agent scans or enters credential online]
  U --> V{Ticket valid for event/gate and unused?}
  V -- Yes --> W[Record admission; show accepted]
  V -- Wrong gate, invalid, used or revoked --> X[Reject with specific result; retain audit record]
```

## Sequence diagram

```mermaid
sequenceDiagram
  autonumber
  actor Creator as Event creator
  actor Reviewer
  actor Approver
  actor Customer
  actor Agent as Gate agent
  participant Admin as Admin Panel
  participant API as Laravel API
  participant Events as Events service
  participant Pay as Payments/Ledger
  participant Notify as Notifications
  participant Gate as Gate admission

  Creator->>Admin: Sign in; create event and categories
  Admin->>API: Authenticated create/update/submit requests
  API->>Events: Persist creator-owned draft/version
  Events-->>Notify: Queue configured workflow notice (if enabled)
  Reviewer->>Admin: Review submitted version
  Admin->>API: Approve review or request changes
  API->>Events: Record reviewer decision
  Approver->>Admin: Approve price/currency/publication readiness
  Admin->>API: Submit independent approval/publication action
  API->>Events: Publish or retain blocked status
  Customer->>API: Discover public eligible event
  API->>Events: Apply visibility, lifecycle and invitation rules
  Events-->>Customer: Event data and ticket options
  alt Free registration
    Customer->>API: Register for free
    API->>Events: Check capacity/idempotency and allocate ticket(s)
  else Paid checkout
    Customer->>API: Create/refresh order and payment intent
    API->>Pay: Validate price, hold and enabled provider account
    Customer->>Pay: Authorize via wallet/provider redirect
    Pay-->>API: Signed callback/status result
    API->>Pay: Verify callback and post financial outcome
    API->>Events: Confirm order and issue ticket(s) only on confirmed success
  end
  API-->>Customer: Registration/payment status and ticket detail link
  Agent->>API: Sign in; list assigned event/gate
  Agent->>API: Submit scanned/manual credential for selected gate
  API->>Gate: Verify ownership, assignment, event, gate and redemption state
  Gate-->>API: Accept and record once, or deny with reason
  API-->>Agent: Admission result; duplicate scans remain denied
```

**Important states:** Only published public events appear in discovery; invitation-only events remain scoped. Hold expiry/release and ticket issuance are server-controlled. Offline admission is not implied. A local simulated payment/refund/settlement must be labelled POC.
