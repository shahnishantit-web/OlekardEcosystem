# Agent App: Assisted customer onboarding

**Status:** POC agent-created customer flow and temporary PIN behavior are environment controlled; customer phone verification/KYC and Admin decision remain separate. Duplicate phone is rejected.

## User flow
```mermaid
flowchart TD
 A[Agent opens Register Customer] --> B[Capture name, normalized phone and allowed contact/ID fields]
 B --> C{Phone already registered?}
 C -- Yes --> D[Display PHONE_ALREADY_REGISTERED; do not create another account]
 C -- No --> E[Submit registration with idempotency]
 E --> F{API accepts?}
 F -- No --> G[Show validation or service error inline]
 F -- Yes --> H[Show safe success/onboarding reference]
 H --> I[Show temporary PIN only if POC policy explicitly enables it]
 I --> J[Customer signs in to Customer App]
 J --> K[Require new private PIN if temporary PIN used]
 K --> L[Customer verifies phone and submits KYC]
 L --> M[Admin review/approval determines activation]
```

## Sequence diagram
```mermaid
sequenceDiagram
 autonumber
 actor Agent
 actor Customer
 actor Reviewer as Admin reviewer
 participant AgentApp as Agent App
 participant API as Laravel API
 participant Identity
 participant Notify as Notification service
 participant CustomerApp as Customer App
 participant KYC
 participant Admin as Admin Panel
 Agent->>AgentApp: Enter customer information
 AgentApp->>API: Normalize phone and create customer
 API->>Identity: Check uniqueness and agent permission
 alt Duplicate
  Identity-->>AgentApp: PHONE_ALREADY_REGISTERED
 else Created
  Identity-->>API: Onboarding reference and policy status
  API->>Notify: Queue configured onboarding delivery
  API-->>AgentApp: Safe success result; temporary PIN only under POC setting
  Customer->>CustomerApp: Sign in and set own PIN if prompted
  CustomerApp->>API: Verify phone, complete profile and submit KYC
  API->>KYC: Persist customer case
  Reviewer->>Admin: Review case/evidence and demo result if enabled
  Admin->>API: Approve, reject or request information
  API->>KYC: Update account/case status
  CustomerApp->>API: Refresh onboarding status
  API-->>CustomerApp: Pending/needs-info/rejected/active state
 end
```
