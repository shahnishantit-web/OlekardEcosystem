# Customer App: Event invitations

**Status:** invitation visibility and actions are limited to the authenticated invitee and invitation lifecycle.

## User flow
```mermaid
flowchart TD
 A[Customer opens Invitations] --> B[Load own received invitations]
 B --> C{Invitation pending and unexpired?}
 C -- No --> D[Show accepted/declined/expired status; disable action]
 C -- Yes --> E[Open invitation details and event information]
 E --> F{Customer decision}
 F -- Decline --> G[Confirm decline; persist decision]
 F -- Accept --> H[Accept invitation]
 H --> I{Registration/ticket step required?}
 I -- Yes --> J[Continue eligible registration or checkout]
 I -- No --> K[Show accepted confirmation]
 J --> L[Show authoritative ticket/status]
```

## Sequence diagram
```mermaid
sequenceDiagram
 autonumber
 actor Customer
 participant App as Customer App
 participant API as Laravel API
 participant Invitations as Invitation service
 participant Events as Events/ticket service
 Customer->>App: Open Invitations
 App->>API: Request own invitation list
 API->>Invitations: Enforce invitee ownership and status
 Invitations-->>App: Pending and historical rows
 Customer->>App: Open invitation detail
 App->>API: Read own invitation and permitted event details
 API->>Invitations: Revalidate ownership, expiry and eligibility
 alt Accept
  Customer->>App: Accept
  App->>API: Submit acceptance idempotently
  API->>Invitations: Record acceptance
  opt Registration/payment required
   API->>Events: Continue event's existing registration path
  end
 else Decline
  Customer->>App: Decline
  App->>API: Submit decline
  API->>Invitations: Record decline
 end
 API-->>App: Current status and next allowed action
```
