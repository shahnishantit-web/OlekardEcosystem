# Admin Panel: Organisation and membership governance

**Status:** requests, reviews and membership management are permission-gated; exact approval roles depend on configured grants.

## User flow
```mermaid
flowchart TD
 A[Creator/organisation user submits organisation request] --> B[Admin reviewer opens pending registry]
 B --> C{Evidence and details sufficient?}
 C -- No --> D[Request information or reject with reason]
 D --> A
 C -- Yes --> E[Approve organisation and set active status]
 E --> F[Authorized manager adds members by email or CSV]
 F --> G[Deduplicate/validate entries and create individual membership requests]
 G --> H[Show each request in pending review list]
 H --> I{Reviewer decision per selected rows}
 I -- Reject --> J[Record rejection and notify if configured]
 I -- Activate --> K[Create active organisation-scoped membership]
 K --> L[User's scoped permissions become effective according to policy]
```

## Sequence diagram
```mermaid
sequenceDiagram
 autonumber
 actor Requester
 actor Reviewer
 participant Admin as Admin Panel
 participant API as Laravel API
 participant Registry as Organisation registry
 participant Notify as Notification service
 Requester->>Admin: Submit organisation request/evidence
 Admin->>API: Create request
 API->>Registry: Store pending organisation
 Reviewer->>Admin: Open pending request
 Admin->>API: Read scoped request
 Reviewer->>Admin: Approve, reject or request information
 Admin->>API: Record review decision
 API->>Registry: Update status and audit actor
 API->>Notify: Queue lifecycle notice when configured
 Requester->>Admin: Submit unique member emails or CSV
 Admin->>API: Create membership requests
 API->>Registry: Validate duplicates and create individual pending rows
 Reviewer->>Admin: Select one/multiple pending members and activate/reject
 Admin->>API: Submit selected decisions
 API->>Registry: Apply membership status and organisation scope
 API-->>Admin: Per-record results/counts
```
