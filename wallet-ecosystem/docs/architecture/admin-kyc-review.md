# Admin Panel: Customer and Agent identity review

**Status:** manual review plus configurable demo verification is available in POC; external identity-provider verification is deployment dependent.

## User flow
```mermaid
flowchart TD
 A[Customer or Agent submits KYC case and evidence] --> B[Admin reviewer opens KYC queue]
 B --> C[Inspect case, documents and validation status]
 C --> D{Demo verifier enabled and reviewer authorized?}
 D -- Yes --> E[Run demo identity checks and attach result]
 D -- No --> F[Continue manual review; no automated-check claim]
 E --> G[Review result with source clearly identified]
 F --> G
 G --> H{Decision}
 H -- Request info --> I[Notify applicant and await resubmission]
 I --> A
 H -- Reject --> J[Record reason; applicant remains restricted per policy]
 H -- Approve --> K[Record approval; activation follows account policy]
```

## Sequence diagram
```mermaid
sequenceDiagram
 autonumber
 actor Applicant as Customer/Agent
 actor Reviewer
 participant App as Customer or Agent App
 participant API as Laravel API
 participant KYC as KYC service
 participant Demo as Demo verification provider
 participant Admin as Admin Panel
 participant Notify as Notification service
 Applicant->>App: Capture personal details/documents
 App->>API: Submit KYC case
 API->>KYC: Validate, store case and evidence references
 Reviewer->>Admin: Open case and inspect evidence
 opt Demo check enabled
  Reviewer->>Admin: Run demo verification
  Admin->>API: Authorized demo-verification request
  API->>Demo: Evaluate configured synthetic controls
  Demo-->>API: Demo outcome and checks
  API->>KYC: Attach result with demo provenance
 end
 Reviewer->>Admin: Approve, reject or request information
 Admin->>API: Submit review decision
 API->>KYC: Update case/account state and audit trail
 KYC->>Notify: Queue configured status notification
 Applicant->>App: Refresh status
 App->>API: Read own case status
 API-->>App: Pending/needs-info/rejected/approved state
```

Demo checks are not proof of a real external identity-provider decision. Approval remains an authorized human workflow unless a separately configured policy says otherwise.
