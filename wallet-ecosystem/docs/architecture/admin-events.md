# Admin Panel: Event governance and publication

**Status:** role-separated authoring/review/approval and publication operations are implemented; actual publication readiness depends on configured evidence, finance and release controls.

## User flow
```mermaid
flowchart TD
 A[Creator requests/selects organisation] --> B[Create event draft]
 B --> C[Set artwork, category, venue, date, capacity and ticket rules]
 C --> D[Add sponsor records/branding where enabled]
 D --> E[Configure ticket prices and currency]
 E --> F[Submit version for review]
 F --> G{Reviewer decision}
 G -- Return for changes --> B
 G -- Reject --> H[Record decision; event remains unpublished]
 G -- Accept --> I[Approver reviews price/currency/readiness]
 I --> J{Approval gates satisfied?}
 J -- No --> B
 J -- Yes --> K[Publish event]
 K --> L{Sales start/resume permitted?}
 L -- No --> M[Remain not bookable; show state]
 L -- Yes --> N[Open sales]
 N --> O[Later pause, resume or request cancellation under role/policy]
```

## Sequence diagram
```mermaid
sequenceDiagram
 autonumber
 actor Creator
 actor Reviewer
 actor Approver
 participant Admin as Admin Panel
 participant API as Laravel API
 participant Events as Events service
 participant Audit
 Creator->>Admin: Sign in and select permitted organisation
 Creator->>Admin: Create/update event and ticket categories
 Admin->>API: Authenticated write with expected version
 API->>Events: Enforce creator scope and persist draft
 Creator->>Admin: Submit event version
 Admin->>API: Submit for review
 API->>Events: Freeze submitted version/status
 Reviewer->>Admin: Review event and evidence
 Admin->>API: Approve review/request changes/reject
 API->>Events: Record reviewer decision
 Approver->>Admin: Review price, currency and publication checks
 Admin->>API: Approve price and publish when eligible
 API->>Events: Enforce independent role and lifecycle gates
 Events->>Audit: Record actor, version and transition
 API-->>Admin: Published, blocked or pending status
 Creator->>Admin: Resume/pause sales or request cancellation if allowed
 Admin->>API: Submit controlled lifecycle action
 API->>Events: Validate permission and state; apply/request transition
```

Creator visibility is scoped to verified creator ownership. Reviewers/platform admins keep their authorized access. BTC integration is not present; sponsor POC records are not a BTC connection.
