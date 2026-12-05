# Customer App: Wallet, activity and receipts

**Status:** API-backed wallet summary, transaction history, detail and authorized receipt access. Multi-currency balances must remain separate unless an API supplies a converted total.

## User flow
```mermaid
flowchart TD
 A[Customer opens Wallet] --> B[Load own eligible wallet balances]
 B --> C{Load result}
 C -- Error --> D[Show retry/error state]
 C -- Success --> E[Show per-currency balances and supported actions]
 E --> F[Open Activity and filter/search history]
 F --> G[Open transaction detail]
 G --> H{Receipt permitted and available?}
 H -- Yes --> I[View/download/share authorized receipt]
 H -- No --> J[Show status/details without unavailable receipt action]
 E --> K[Refresh balance after financial action confirmation]
```

## Sequence diagram
```mermaid
sequenceDiagram
 autonumber
 actor Customer
 participant App as Customer App
 participant API as Laravel API
 participant Wallet as Wallet service
 participant Tx as Transaction/Payments
 participant Receipt as Receipt service
 Customer->>App: Open Wallet
 App->>API: Read own wallet summary
 API->>Wallet: Enforce ownership and load per-currency balances
 Wallet-->>App: Wallets and balances
 Customer->>App: Open Activity/filter transactions
 App->>API: Request paginated own transaction history
 API->>Tx: Apply owner scope, filters and pagination
 Tx-->>App: Transaction rows and statuses
 Customer->>App: Open transaction detail
 App->>API: Read authorized transaction
 API->>Tx: Verify owner and return detail
 opt Receipt available
  Customer->>App: View/download receipt
  App->>API: Request authorized receipt/token
  API->>Receipt: Verify transaction ownership and receipt status
  Receipt-->>App: Receipt content or short-lived download
 end
```
