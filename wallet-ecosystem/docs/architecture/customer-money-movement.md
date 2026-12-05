# Customer App: Funding, transfers and withdrawals

**Status:** separate flows use existing wallet/payment contracts. Actual provider availability, KYC/limits, bank links and settlement timings are configuration dependent.

## User flow
```mermaid
flowchart TD
 A[Customer selects money action] --> B{Action}
 B -- Add money --> C[Select eligible wallet and enabled provider]
 B -- Send --> D[Select recipient, amount and source wallet]
 B -- Receive --> E[Display permitted receiving details/QR]
 B -- Withdraw --> F[Select eligible destination and amount]
 C --> G[Review amount, fees and terms from server]
 D --> G
 F --> G
 G --> H{Limits, balance, KYC and risk checks pass?}
 H -- No --> I[Show actionable blocked/validation state]
 H -- Yes --> J[Confirm with idempotency and required step-up]
 J --> K[Create transaction/payment request]
 K --> L{Authoritative result}
 L -- Pending --> M[Show pending and refresh status]
 L -- Failed --> N[Show failure; retry only if permitted]
 L -- Confirmed --> O[Update wallet/history and provide receipt]
```

## Sequence diagram
```mermaid
sequenceDiagram
 autonumber
 actor Customer
 participant App as Customer App
 participant API as Laravel API
 participant Limits as Identity/Risk/Fee services
 participant Wallet
 participant Payments as Payments/Transfer/Withdrawal
 participant Provider as Configured provider
 participant Ledger
 Customer->>App: Choose funding/send/withdraw and enter details
 App->>API: Request quote/options or submit intent
 API->>Limits: Check permissions, KYC, limits, fees and risk
 Limits-->>API: Eligible or blocked with reason
 alt Eligible
  API->>Wallet: Validate source wallet and available balance
  API->>Payments: Create idempotent operation
  opt External authorization/provider needed
   Payments->>Provider: Initiate provider operation
   Provider-->>Payments: Redirect/authorization/reference
  end
  Payments->>Ledger: Post only at the operation's authoritative settlement stage
  Payments-->>API: Pending/failed/confirmed state
  API-->>App: Current status/reference
  App->>API: Refresh own balance and transaction
 else Blocked
  API-->>App: Validation/eligibility reason
 end
```
