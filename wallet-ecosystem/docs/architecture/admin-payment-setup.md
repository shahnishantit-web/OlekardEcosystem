# Admin Panel: Payment modules and provider setup

**Status:** provider/account/module configuration and maker-checker drafts exist; operational readiness requires valid provider configuration, eligible accounts, policy and environment gates.

## User flow
```mermaid
flowchart TD
 A[Authorized admin opens Payment Setup] --> B[Review providers, bank/provider accounts and modules]
 B --> C{Module/request already pending?}
 C -- Yes --> D[Show pending row/status; disable duplicate submission]
 C -- No --> E[Create or edit configuration draft]
 E --> F[Validate key, account, context and configuration]
 F --> G[Submit for independent approval]
 G --> H[Draft appears in approval list as Pending]
 H --> I{Different approver reviews}
 I -- Reject --> J[Keep prior configuration; record reason]
 I -- Approve --> K[Apply new configuration and audit version]
 K --> L[Payment option becomes available only when all eligibility gates pass]
```

## Sequence diagram
```mermaid
sequenceDiagram
 autonumber
 actor Maker as Configuration maker
 actor Approver
 participant Admin as Admin Panel
 participant API as Laravel API
 participant Config as Payment configuration service
 participant Draft as Maker-checker draft store
 Maker->>Admin: Read providers, accounts and module states
 Admin->>API: Fetch configuration and pending drafts
 API->>Config: Load active setup
 API->>Draft: Load pending requests
 API-->>Admin: Current values plus per-request status
 Maker->>Admin: Add/enable/edit a module or provider setting
 Admin->>API: Submit validated draft
 API->>Draft: Reject duplicate pending key or create draft
 Draft-->>Admin: Pending approval + draft reference
 Approver->>Admin: Review requested change
 Admin->>API: Approve/reject with separate actor
 API->>Config: Apply approved configuration only
 API->>Draft: Persist decision/version/audit record
 Admin->>API: Refresh setup and pending list
 API-->>Admin: Active or still-pending status
```

Enabling a module alone does not create provider credentials, bank accounts, eligible payment contexts, or production readiness. Payment option discovery remains subject to all API-side gates.
