# Agent App: Customer services and float operations

**Status:** customer lookup/registration, agent float and cash operations are permission/limit scoped. Exact actions depend on agent role, active float, limits and environment configuration.

## User flow
```mermaid
flowchart TD
 A[Agent signs in] --> B[Select authorized customer service or Float/Activity]
 B --> C[Search/identify customer and confirm permitted details]
 C --> D{Operation allowed for agent and customer?}
 D -- No --> E[Show permission, status, limit or KYC reason]
 D -- Yes --> F[Enter amount and required reference]
 F --> G[Server validates balance, float, limits, fees and risk]
 G --> H{Validation passes?}
 H -- No --> E
 H -- Yes --> I[Confirm operation once]
 I --> J[API records operation and ledger/float movement]
 J --> K{Result}
 K -- Pending/failure --> L[Show actual status; refresh history]
 K -- Confirmed --> M[Show receipt/reference and updated balances]
 M --> N[View Agent transaction/float history]
```

## Sequence diagram
```mermaid
sequenceDiagram
 autonumber
 actor Agent
 actor Customer
 participant App as Agent App
 participant API as Laravel API
 participant Identity
 participant Limits as Risk/limits/fees
 participant Float as Agent Float
 participant Wallet
 participant Ledger
 Agent->>App: Choose operation and identify customer
 App->>API: Read authorized customer/float context
 API->>Identity: Enforce agent/customer scope
 API-->>App: Permitted context and limits
 Agent->>App: Enter amount and confirm
 App->>API: Submit idempotent cash/service operation
 API->>Limits: Validate permission, KYC, limits, risk and fees
 alt Denied
  Limits-->>App: Safe denial reason
 else Allowed
  API->>Float: Reserve/debit/credit agent float as operation requires
  API->>Wallet: Apply customer-side movement as operation requires
  API->>Ledger: Record confirmed financial postings
  API-->>App: Result/status/reference
 end
 Agent->>App: Open transactions/activity
 App->>API: Read permitted agent history
 API->>Float: Apply agent scope and pagination
 Float-->>App: History rows/statuses
```
