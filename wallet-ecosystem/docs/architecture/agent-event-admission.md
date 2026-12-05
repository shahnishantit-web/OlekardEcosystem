# Agent App: Event gate admission

**Status:** assigned event/gate selection and online admission validation exist. Camera permission/device support affects scan capture; manual credential entry is a controlled fallback, not a bypass.

## User flow
```mermaid
flowchart TD
 A[Agent signs in] --> B[Open Event Gate]
 B --> C[Load active assigned events and gates]
 C --> D[Select event and assigned gate]
 D --> E[Open scanner or manual credential entry]
 E --> F[Submit credential online]
 F --> G{Server validation}
 G -- Valid, correct event/gate, unused --> H[Accept admission and record attendance]
 G -- Already redeemed --> I[Show duplicate/repeat denial]
 G -- Wrong gate/event --> J[Show mismatch denial]
 G -- Expired/revoked/invalid --> K[Show not-admitted reason]
 G -- Offline/service error --> L[Do not grant admission; retry when online]
 H --> M[Return to scan-ready state]
```

## Sequence diagram
```mermaid
sequenceDiagram
 autonumber
 actor Agent
 actor Attendee
 participant App as Agent App
 participant API as Laravel API
 participant Assignment as Event/gate assignments
 participant Admission as Admission service
 participant Ticket as Ticket/credential store
 participant Audit as Attendance/audit store
 Agent->>App: Open gate module
 App->>API: Fetch active assignments
 API->>Assignment: Enforce agent assignment and event lifecycle
 Assignment-->>App: Assigned events/gates
 Agent->>App: Select event and gate; scan or enter credential
 App->>API: Submit credential and selected gate online
 API->>Assignment: Recheck agent can validate at this gate
 API->>Admission: Validate event, ticket status and gate
 Admission->>Ticket: Verify server-issued credential, owner/order and state
 alt Valid and unused
  Admission->>Audit: Atomically redeem and record admission
  API-->>App: Accepted
 else Duplicate, wrong gate or invalid
  Admission->>Audit: Record denial/result as policy allows
  API-->>App: Specific denied status
 else Offline/unavailable
  API-->>App: No validation; admission is not granted
 end
 App-->>Agent: Show outcome and remain ready for next scan
```

Credential data must not be copied into shared screenshots or logs. Repeat scans must not create a second admission.
