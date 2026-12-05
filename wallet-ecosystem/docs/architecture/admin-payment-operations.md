# Admin Panel: Payment operations, refunds and reconciliation

**Status:** operational screens and API flows exist; provider evidence, final settlement and refund behavior vary by environment and must be verified from their authoritative state.

## User flow
```mermaid
flowchart TD
 A[Finance admin opens payment intent/history] --> B[Inspect timeline, provider result and ledger references]
 B --> C{Needs reconciliation?}
 C -- Yes --> D[Match provider statement/clearing record]
 D --> E{Match and controls pass?}
 E -- No --> F[Create exception/correction request for review]
 F --> G[Independent approval where required]
 E -- Yes --> H[Record reconciled state]
 C -- No --> I[Continue operational review]
 H --> J{Refund requested?}
 I --> J
 J -- Yes --> K[Submit refund request]
 K --> L[Independent approval if policy requires]
 L --> M[Execute through enabled provider and update ledger]
 J -- No --> N[Close investigation or report]
 M --> O[Record outcome, reference and audit trail]
```

## Sequence diagram
```mermaid
sequenceDiagram
 autonumber
 actor Finance
 actor Approver
 participant Admin as Admin Panel
 participant API as Laravel API
 participant Payments as Payments service
 participant Provider as Payment provider
 participant Ledger
 participant Recon as Reconciliation service
 Finance->>Admin: Search payment intent/history
 Admin->>API: Read authorized timeline and transaction
 API->>Payments: Load intent/attempt/callback state
 Payments->>Ledger: Read linked entries
 API-->>Admin: Timeline and current status
 opt Reconciliation
  Finance->>Admin: Match/submit correction or exception
  Admin->>API: Submit reviewable reconciliation action
  API->>Recon: Validate statement and create action/audit
  Approver->>Admin: Approve/reject where required
  Admin->>API: Record independent decision
  API->>Recon: Apply approved correction
 end
 opt Refund
  Finance->>Admin: Request refund
  Admin->>API: Create refund request
  API->>Payments: Validate refundable amount and policy
  Approver->>Admin: Approve if policy requires
  Admin->>API: Execute approved refund
  API->>Provider: Issue provider refund where configured
  Provider-->>API: Result/reference
  API->>Ledger: Post/refelect confirmed refund
  API-->>Admin: Current refund status and audit reference
 end
```

Pending, simulated and confirmed states must remain distinct. A UI status alone is not proof of provider settlement.
