# Admin Panel: Notification templates, delivery log and retry

**Status:** templates/rules, delivery auditing and local Mailpit inspection are available; a queued/delivered record does not prove external recipient delivery. OTP/PIN content visibility is restricted and environment-dependent.

## User flow
```mermaid
flowchart TD
 A[Admin manages channel template and trigger rule] --> B[Preview/test only with authorized access]
 B --> C[Business event occurs: onboarding, KYC, payment, ticket or collection]
 C --> D[Notification rule and recipient/channel policy evaluated]
 D --> E{Configured and eligible?}
 E -- No --> F[Record unavailable/skipped or no delivery as supported]
 E -- Yes --> G[Queue notification]
 G --> H[Provider/channel attempts delivery]
 H --> I[Write status, safe metadata and provider reference]
 I --> J[Admin views delivery details under permission/privacy rules]
 J --> K{Retry allowed?}
 K -- Yes --> L[Retry with idempotency/rate limits and new attempt history]
 K -- No --> M[Keep terminal status and audit]
```

## Sequence diagram
```mermaid
sequenceDiagram
 autonumber
 actor Admin
 participant UI as Admin Panel
 participant API as Laravel API
 participant Rule as Notification rules/templates
 participant Event as Business module/outbox
 participant Queue as Queue/worker
 participant Provider as Email/SMS/Push/In-app provider
 participant Log as Delivery audit log
 Event->>Rule: Emit lifecycle event
 Rule->>Rule: Resolve enabled channel, recipient, consent and template
 alt Rule/provider unavailable
  Rule->>Log: Record safe skipped/failed status where supported
 else Eligible
  Rule->>Queue: Enqueue delivery attempt
  Queue->>Provider: Send rendered notification
  Provider-->>Queue: Accepted/failure/provider reference
  Queue->>Log: Persist attempt and safe metadata
 end
 Admin->>UI: Open delivery log/detail
 UI->>API: Request authorized record/body view
 API->>Log: Apply actor and sensitivity policy
 Log-->>API: Status, metadata, permitted content
 API-->>UI: Redacted or permitted detail
 opt Retry permitted
  Admin->>UI: Request retry
  UI->>API: Retry with authorization/throttle
  API->>Queue: Enqueue a new attempt
 end
```

POC OTP delivery can be routed to a tester-specific Mailpit inbox only when allowlisted and configured. Do not include OTP, PIN, tokens or private inbox credentials in shared documentation.
