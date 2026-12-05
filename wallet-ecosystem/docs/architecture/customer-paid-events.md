# Customer App: Paid event ticket checkout

**Status:** checkout uses Payment and Events contracts; providers, price/fee terms and production sales readiness are deployment gates.

## User flow
```mermaid
flowchart TD
 A[Open eligible paid event] --> B[Select ticket categories and quantities]
 B --> C[Server rechecks price, limits and capacity; reserve hold if supported]
 C --> D[Review order and terms]
 D --> E[Select enabled wallet/bank/card method]
 E --> F[Authorize or follow provider redirect]
 F --> G{Payment state}
 G -- Confirmed --> H[Confirm order; issue one unique ticket per quantity]
 G -- Pending/reconciliation --> I[Show pending; prevent duplicate order/payment and poll/refresh]
 G -- Failed/cancelled --> J[Show failure; preserve/release hold by server policy]
 G -- Timeout/hold expiry --> K[Release inventory; let eligible customers retry]
 H --> L[Show paid confirmation and My Tickets]
```

## Sequence diagram
```mermaid
sequenceDiagram
 autonumber
 actor Customer
 participant App as Customer App
 participant API as Laravel API
 participant Events as Events/order service
 participant Payments as Payment intents
 participant Provider as Enabled provider
 participant Ledger
 participant Ticket as Ticket issuance
 Customer->>App: Select category/quantity and continue
 App->>API: Request fresh quote/order review
 API->>Events: Check event status, capacity, per-user limits and hold
 Events-->>API: Server-priced order and expiry
 API-->>App: Itemized price/terms and available methods
 Customer->>App: Select method and confirm payment
 App->>API: Create payment attempt with idempotency key
 API->>Payments: Revalidate amount, currency, provider account and order
 Payments->>Provider: Initiate authorization/payment
 Provider-->>Customer: Redirect/authorization where applicable
 Provider-->>API: Signed callback or status update
 API->>Payments: Verify signature, correlation, idempotency and amount
 alt Confirmed
  Payments->>Ledger: Post confirmed financial entries
  Payments->>Events: Confirm order
  Events->>Ticket: Issue one unique ticket for each purchased ticket
  API-->>App: Confirmed status and ticket list
 else Pending/reconciliation
  API-->>App: Pending state; ticket not marked confirmed yet
  App->>API: Refresh order/payment/obligation status
 else Failed/cancelled/expired
  Payments->>Events: Release hold when policy says eligible
  API-->>App: Failure/expiry state and retry eligibility
 end
```

An external redirect must return through the configured deep link/app link or web return route; if it does not, the app must refresh the server status. A successful provider landing page is not itself confirmation.
