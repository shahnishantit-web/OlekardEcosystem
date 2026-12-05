# Cross-app: Customer and Agent onboarding to active account

**Actors/apps:** Agent App, Customer App, Admin Panel, Identity/OTP, KYC and notification services. **State:** POC agent-assisted creation and fixed temporary PIN behavior may be enabled by environment; identity checks can use a demo provider. Production OTP delivery and external identity verification require configured providers. Current policy values must be read from deployment configuration, not assumed from this diagram.

## User flow

```mermaid
flowchart TD
  A[Agent signs in with active account] --> B[Register customer: legal name, phone and permitted fields]
  B --> C{Phone already exists?}
  C -- Yes --> D[Show PHONE_ALREADY_REGISTERED; stop duplicate creation]
  C -- No --> E[API normalizes phone and creates onboarding/account state]
  E --> F[Return safe onboarding reference and temporary PIN only under POC policy]
  F --> G[Customer installs/opens Customer App and signs in]
  G --> H{First login requires PIN change?}
  H -- Yes --> I[Customer sets private PIN; temporary credential is retired]
  H -- No --> J[Continue authentication]
  I --> K[Complete required phone verification and profile/KYC]
  J --> K
  K --> L[Upload required documents and submit KYC]
  L --> M{Identity check outcome}
  M -- Demo/manual review --> N[Admin reviews evidence and demo-provider result]
  M -- External provider configured --> O[Provider response is attached to case]
  N --> P{Admin decision}
  O --> P
  P -- More information --> Q[Customer corrects/resubmits]
  Q --> L
  P -- Rejected --> R[Customer sees rejected status and permitted next step]
  P -- Approved --> S[Account becomes active according to policy]
  S --> T[Customer receives configured status notice and can use permitted services]
```

## Sequence diagram

```mermaid
sequenceDiagram
  autonumber
  actor Agent
  actor Customer
  actor Reviewer as KYC reviewer
  participant AgentApp as Agent App
  participant API as Laravel API
  participant Identity as Identity/OTP
  participant Notify as Notification service
  participant CustomerApp as Customer App
  participant KYC as KYC service
  participant Provider as Demo or external identity provider
  participant Admin as Admin Panel

  Agent->>AgentApp: Enter new customer details
  AgentApp->>API: Submit registration with normalized phone
  API->>Identity: Check uniqueness and create onboarding identity
  alt Phone already registered
    Identity-->>API: Duplicate
    API-->>AgentApp: PHONE_ALREADY_REGISTERED with user-safe message
  else New phone
    Identity-->>API: Create account/onboarding result
    API->>Notify: Queue configured onboarding instructions
    API-->>AgentApp: Safe status/reference and temporary PIN only if POC policy permits
    Customer->>CustomerApp: Sign in using issued onboarding credential
    CustomerApp->>API: Authenticate
    API-->>CustomerApp: Session plus must_change_pin/KYC state
    opt First-login PIN reset required
      Customer->>CustomerApp: Set and confirm private PIN
      CustomerApp->>API: Complete PIN change
      API->>Identity: Replace temporary PIN and clear requirement
    end
    Customer->>CustomerApp: Verify phone, complete profile, capture/upload KYC and submit
    CustomerApp->>API: Submit KYC case
    API->>KYC: Persist case and evidence metadata
    opt Demo identity verification enabled
      Admin->>API: Run authorized demo verification
      API->>Provider: Evaluate using configured demo controls
      Provider-->>API: Demo result (not production identity proof)
    end
    Reviewer->>Admin: Review case and evidence
    Admin->>API: Approve, reject or request information
    API->>KYC: Record decision and account eligibility
    KYC->>Notify: Queue configured lifecycle notification
    CustomerApp->>API: Refresh own onboarding/KYC status
    API-->>CustomerApp: Pending, needs-info, rejected or active state
  end
```

**Security:** Never place PINs, OTPs, tokens, or identity document contents in diagrams, logs, screenshots or user-facing error messages. A notification queue record is not evidence that a real SMS/email was delivered.
