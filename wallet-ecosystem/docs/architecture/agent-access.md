# Agent App: Sign-in, session and sign-out

**Status:** phone/PIN agent authentication and session lifecycle exist; enabled services and event assignments are authorization scoped.

## User flow
```mermaid
flowchart TD
 A[Open Agent App] --> B[Enter phone and PIN]
 B --> C[Normalize phone using configured country code]
 C --> D{Credentials, account and device valid?}
 D -- No --> E[Show safe error and preserve retry limits]
 D -- Yes --> F[Load agent profile, permissions, assignments and dashboard]
 F --> G[Open only allowed operation]
 G --> H[Sign out]
 H --> I[Revoke server session and clear local secure state]
 I --> J[Replace navigation stack with login]
```

## Sequence diagram
```mermaid
sequenceDiagram
 autonumber
 actor Agent
 participant App as Agent App
 participant API as Laravel API
 participant Identity
 participant Secure as Secure storage
 Agent->>App: Enter phone and PIN
 App->>App: Normalize phone to canonical E.164 format
 App->>API: Agent login
 API->>Identity: Check agent actor, PIN, status, device/session policy
 alt Rejected
  API-->>App: Safe login error/lockout state
 else Accepted
  Identity-->>App: Session, permissions and actor context
  App->>Secure: Store credential securely
  App->>API: Load profile/assignments as required
  API-->>App: Authorized dashboard data
 end
 Agent->>App: Sign out
 App->>API: Revoke session if supported
 App->>Secure: Delete token, PIN-related local auth and caches
 App->>App: Clear route stack and navigate to login
```
