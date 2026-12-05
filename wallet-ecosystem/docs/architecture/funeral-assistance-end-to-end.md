# Cross-app: Funeral assistance collection to support payout

**Actors/apps:** Community manager/creator and reviewer/approver in Admin; participating household representatives in Customer App; authorized finance/operations actors in Admin; community, payment, ledger, notification and payout services. **State:** collection, contribution history/report and payment paths are implemented to configured capability; real bank rails, operating approvals and disbursement evidence depend on environment/provider setup. Do not treat a simulated payout as a transfer.

## User flow

```mermaid
flowchart TD
  A[Authorized manager signs in] --> B[Select organisation/community; maintain households and representatives]
  B --> C[Submit household or community changes for review if required]
  C --> D{Eligibility and scope approved?}
  D -- No --> B
  D -- Yes --> E[Create collection: purpose, bereaved household where authorized, date and saved contribution amount]
  E --> F[Review/activate collection]
  F --> G[Create household-scoped obligations and actionable notices]
  G --> H[Customer opens Community/Funeral Assistance]
  H --> I[Review community, purpose, amount and status]
  I --> J{Eligible and unpaid?}
  J -- No --> K[Show paid, pending, closed or unavailable state]
  J -- Yes --> L[Choose available OleKard Wallet or enabled bank/provider option]
  L --> M{Payment result}
  M -- Pending --> N[Keep contribution pending; refresh authoritative status]
  M -- Failed/cancelled --> O[Show failure; allow retry only when server permits]
  M -- Confirmed --> P[Link receipt/intent to obligation; update collection totals]
  G --> Q[Manager reviews collection dashboard and transaction-level history]
  P --> Q
  Q --> R[Record offline contribution with source/reference and authorized review]
  R --> Q
  Q --> S[Close and reconcile collection]
  S --> T[Request beneficiary payout to configured bank or wallet beneficiary]
  T --> U{Independent approval and controls pass?}
  U -- No --> V[Reject/return request with audit trail]
  U -- Yes --> W[Execute enabled payout; update ledger and payout status]
  W --> X[Store transfer reference/receipt and notify authorized parties]
```

## Sequence diagram

```mermaid
sequenceDiagram
  autonumber
  actor Manager as Community manager
  actor Reviewer
  actor Household as Household representative
  actor Finance as Independent payout approver
  participant Admin as Admin Panel
  participant API as Laravel API
  participant Community as Community Funeral service
  participant Notify as Notification service
  participant Customer as Customer App
  participant Payments as Payments/Ledger
  participant Payout as Payout provider

  Manager->>Admin: Create community/household/collection
  Admin->>API: Authenticated scoped request
  API->>Community: Validate organisation, membership and saved collection terms
  opt Required review
    Reviewer->>Admin: Review household/collection
    Admin->>API: Approve, reject or request information
    API->>Community: Record decision
  end
  Manager->>Admin: Activate approved collection
  Admin->>API: Activate collection
  API->>Community: Snapshot contribution amount; create eligible obligations
  Community->>Notify: Queue purpose/amount-specific notice for eligible households
  Household->>Customer: Open notice or assistance screen
  Customer->>API: Read own household obligations and collection context
  API->>Community: Enforce household visibility and eligibility
  Community-->>Customer: Obligation, amount, collection status and available methods
  Household->>Customer: Select wallet/bank method and confirm
  Customer->>API: Create idempotent contribution payment intent
  API->>Payments: Validate method/account and bind intent to obligation
  Payments-->>API: Pending, failed or confirmed callback/status
  API->>Community: Mark obligation only from authoritative confirmed result
  API-->>Customer: Current status and receipt/history reference
  Manager->>Admin: Review aggregate and transaction detail; record offline receipt if permitted
  Admin->>API: Close/reconcile and request beneficiary payout
  API->>Community: Validate closed/reconciled amount and beneficiary scope
  Finance->>Admin: Review payout request independently
  Admin->>API: Approve payout
  API->>Payout: Execute bank/wallet transfer when configured
  Payout-->>API: Provider result/reference
  API->>Payments: Post ledger settlement and audit record on confirmed result
  API-->>Admin: Payout status, reference and receipt
```

**Privacy and financial controls:** Keep bereaved household identity private and separate from the organisation payout beneficiary. Exclude pending/failed receipts from confirmed totals. Record offline collections as a distinct source/status. Payout behavior must reflect actual provider confirmation; POC simulated statuses are not proof of funds movement.
