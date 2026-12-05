# Admin Panel: Platform configuration and independent approval

**Status:** configuration proposals and approval patterns exist for governed settings; exact domains and activation requirements depend on the permission and approval policy.

## User flow
```mermaid
flowchart TD
 A[Authorized maker opens configuration domain] --> B[Read current value and status]
 B --> C[Change setting and provide rationale]
 C --> D[Submit proposed configuration]
 D --> E[Validate schema, bounds and policy]
 E --> F{Valid and no duplicate pending change?}
 F -- No --> G[Show validation or existing pending item]
 F -- Yes --> H[Create pending approval request]
 H --> I[Display pending item/status]
 I --> J[Different authorized approver reviews]
 J --> K{Decision}
 K -- Reject --> L[Keep active value; record reason]
 K -- Approve --> M[Apply new version and audit]
 M --> N[Refresh effective configuration]
```

## Sequence diagram
```mermaid
sequenceDiagram
 autonumber
 actor Maker
 actor Approver
 participant Admin as Admin Panel
 participant API as Laravel API
 participant Config as Configuration service
 participant Draft as Approval store
 participant Audit
 Maker->>Admin: Read configuration and pending list
 Admin->>API: Fetch effective value and drafts
 API->>Config: Load active setting
 API->>Draft: Load pending requests
 API-->>Admin: Values and status
 Maker->>Admin: Edit and submit with rationale
 Admin->>API: Submit proposal
 API->>Config: Validate schema and policy
 Config->>Draft: Reject duplicate or create pending draft
 Draft->>Audit: Record maker and payload metadata
 API-->>Admin: Pending status/reference
 Approver->>Admin: Review proposal
 Admin->>API: Approve/reject (independent actor)
 API->>Config: Apply only approved version
 Config->>Audit: Record decision and active version
 API-->>Admin: Final status
```
