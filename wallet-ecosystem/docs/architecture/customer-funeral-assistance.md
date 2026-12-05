# Customer App: Funeral assistance contribution

**Status:** own household obligations, collection details, contribution payment/history and receipts are exposed only according to API scope and readiness gates.

## User flow
```mermaid
flowchart TD
 A[Customer opens Services → Funeral Assistance] --> B[Load own eligible obligations/collections]
 B --> C[Review organisation/community, purpose, amount and status]
 C --> D{Contribution available?}
 D -- No --> E[Show already paid, pending, closed or unavailable state]
 D -- Yes --> F[Select listed eligible Wallet or bank/provider method]
 F --> G[Review total and confirm]
 G --> H{Payment result}
 H -- Confirmed --> I[Refresh obligation/history/balance; show receipt]
 H -- Pending/reconciliation --> J[Keep pending; do not show confirmed until obligation update]
 H -- Failed --> K[Show failure and retry if allowed]
 I --> L[My Contributions and authorized receipt]
```

## Sequence diagram
```mermaid
sequenceDiagram
 autonumber
 actor Customer
 participant App as Customer App
 participant API as Laravel API
 participant Community as Funeral Assistance service
 participant Payments as Payment intent/provider
 participant Ledger
 participant Receipt
 Customer->>App: Open assistance/obligations
 App->>API: Read own household obligations
 API->>Community: Enforce household membership, tenant and readiness gate
 Community-->>App: Collection purpose, amount, status and eligible methods
 Customer->>App: Select wallet/bank option and confirm
 App->>API: Create idempotent funeral contribution intent
 API->>Community: Recheck obligation is open, unpaid and amount matches saved collection
 API->>Payments: Validate provider context/account and initiate attempt
 Payments-->>API: Pending, failed or confirmed provider result
 alt Confirmed and obligation update completed
  Payments->>Ledger: Post financial entries
  API->>Community: Mark contribution confirmed and link transaction
  Community->>Receipt: Make authorized receipt available
  API-->>App: Confirmed status/reference
 else Pending/reconciliation
  API-->>App: Pending status; refresh required
 else Failure
  API-->>App: Failure and server-defined retry eligibility
 end
 App->>API: Refresh obligation, contribution list and wallet balance
 API-->>App: Authoritative latest state
```
