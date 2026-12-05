# Admin Panel: Gate assignments, attendance and event settlement

**Status:** gate assignment and attendance reporting exist. Event-end, refund and payout actions may use local POC simulations; distinguish simulated records from real disbursement.

## User flow
```mermaid
flowchart TD
 A[Authorized creator assigns agent to event and gate] --> B[Agent assignment becomes active]
 B --> C[Gate agent validates ticket online]
 C --> D[Admission/denial is recorded]
 D --> E[Organizer opens attendance and ticket reports]
 E --> F{Event lifecycle action?}
 F -- Cancellation --> G[Creator requests cancellation]
 G --> H[Independent authorized reviewer approves/declines]
 H --> I[Notify affected ticket holders if channel configured]
 I --> J[Refund/disposition follows enabled payment policy]
 F -- End/settlement --> K[Resolve active holds and pending payments]
 K --> L[Close/simulate event end per environment]
 L --> M[Creator requests settlement/payout]
 M --> N[Independent approver reviews]
 N --> O[Execute configured payout or record explicit POC simulation]
```

## Sequence diagram
```mermaid
sequenceDiagram
 autonumber
 actor Creator
 actor Agent
 actor Reviewer
 actor PayoutApprover
 participant Admin as Admin Panel
 participant API as Laravel API
 participant Events as Events/admission
 participant Payments
 participant Notify as Notifications
 participant Ledger
 Creator->>Admin: Assign agent to event gate
 Admin->>API: Grant scoped assignment
 API->>Events: Persist active event/gate permission
 Agent->>Events: Validate ticket at assigned gate
 Events-->>API: Accepted/denied result and attendance record
 Creator->>Admin: Read attendance/ticket report
 Admin->>API: Fetch scoped aggregate/report
 opt Cancellation
  Creator->>Admin: Request cancellation
  Admin->>API: Submit cancellation request
  Reviewer->>Admin: Approve/decline independently
  Admin->>API: Record cancellation decision
  API->>Notify: Queue configured notices
  API->>Payments: Request eligible refund/disposition
 end
 opt Settlement
  Creator->>Admin: Request settlement after event close/reconciliation
  Admin->>API: Create payout request
  PayoutApprover->>Admin: Review request
  Admin->>API: Approve then execute if configured
  API->>Payments: Execute provider payout or POC simulation
  Payments-->>API: Confirmed/simulated status and reference
  API->>Ledger: Post only authoritative real settlement entries
 end
```
