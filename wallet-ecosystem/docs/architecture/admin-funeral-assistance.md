# Admin Panel: Funeral assistance community and collection management

**Status:** community, household, collection, review, reporting and contribution/payout paths are capability- and permission-gated. Bank/wallet payout depends on configured beneficiaries and provider readiness.

## User flow
```mermaid
flowchart TD
 A[Authorized manager creates/selects community and organisation] --> B[Register household with consent and private reference]
 B --> C[Submit household eligibility review]
 C --> D{Reviewer decision}
 D -- Needs information or reject --> B
 D -- Eligible --> E[Create funeral collection with purpose and saved amount]
 E --> F[Review/activate collection]
 F --> G[Notify eligible households and create obligations]
 G --> H[Track digital and separately recorded offline contributions]
 H --> I[Review transaction-level list and aggregate report]
 I --> J[Close/reconcile collection]
 J --> K[Request beneficiary payout by configured wallet or bank route]
 K --> L[Independent approver reviews and authorizes]
 L --> M[Execute only through configured provider; store receipt/audit outcome]
```

## Sequence diagram
```mermaid
sequenceDiagram
 autonumber
 actor Manager
 actor Reviewer
 actor Finance
 participant Admin as Admin Panel
 participant API as Laravel API
 participant Community as Community Funeral service
 participant Notify as Notification service
 participant Payments as Payments/Ledger
 participant Beneficiary as Bank or OleKard wallet
 Manager->>Admin: Create community, household and collection
 Admin->>API: Submit consented/private household reference and collection data
 API->>Community: Validate tenant scope, membership, amount and state
 Reviewer->>Admin: Review eligibility/collection when required
 Admin->>API: Approve/reject/request information
 API->>Community: Record review and audit
 Manager->>Admin: Activate collection
 Admin->>API: Activate
 API->>Community: Create obligations using saved collection amount
 Community->>Notify: Queue notice with community, purpose, amount and request link
 Manager->>Admin: Add permitted offline contribution or inspect digital receipts
 Admin->>API: Create distinct offline record / read transaction history
 API->>Community: Maintain status, reference, totals and source
 Finance->>Admin: Close/reconcile and request payout
 Admin->>API: Submit beneficiary method, destination reference and amount
 API->>Community: Validate collection funds, beneficiary and permissions
 Finance->>Admin: Independent approval
 Admin->>API: Approve/execute
 API->>Payments: Execute configured bank/wallet disbursement
 Payments->>Beneficiary: Transfer when real route configured
 Beneficiary-->>Payments: Provider status/reference
 Payments->>API: Confirmed, pending or failed result
 API->>Community: Record payout state, receipt and audit trail
```
