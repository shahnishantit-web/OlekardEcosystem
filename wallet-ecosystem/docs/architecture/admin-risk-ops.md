# Admin Panel: Risk, support, compliance and operations

**Status:** modules and controls are permission-scoped; automated detection, provider health and operational actions depend on configured rules and infrastructure.

## User flow
```mermaid
flowchart TD
 A[Risk/operational signal or customer support request] --> B[Create alert, dispute or support case]
 B --> C[Authorized team reviews context and audit history]
 C --> D{Needs containment?}
 D -- Yes --> E[Apply permitted hold/freeze/escalation with reason]
 D -- No --> F[Continue investigation]
 E --> F
 F --> G{Resolution}
 G -- More information --> H[Request details and keep case open]
 H --> C
 G -- Resolve --> I[Record decision, evidence and any approved transaction action]
 G -- Escalate --> J[Route to specialist/compliance queue]
 I --> K[Notify customer if configured and appropriate]
 J --> K
 K --> L[Monitor metrics, logs, alerts and provider health]
```

## Sequence diagram
```mermaid
sequenceDiagram
 autonumber
 actor Operator as Risk/support operator
 actor Approver as Authorized approver
 participant Admin as Admin Panel
 participant API as Laravel API
 participant Risk as Risk/support modules
 participant Ledger as Wallet/Payments/Ledger
 participant Audit
 participant Notify as Notifications
 Risk->>API: Signal or case event
 API->>Risk: Persist alert/case and scope
 Operator->>Admin: Review case, history and evidence
 Admin->>API: Read authorized details
 API->>Audit: Retrieve actor/audit history
 opt Containment or financial action
  Operator->>Admin: Request hold/freeze/refund/escalation
  Admin->>API: Submit reasoned action
  API->>Risk: Validate policy and permission
  Approver->>Admin: Independently approve if required
  Admin->>API: Submit approval
  API->>Ledger: Apply only approved action
 end
 Operator->>Admin: Resolve or escalate case
 Admin->>API: Record final outcome/evidence
 API->>Risk: Update case/alert
 Risk->>Notify: Queue configured notice where appropriate
```
