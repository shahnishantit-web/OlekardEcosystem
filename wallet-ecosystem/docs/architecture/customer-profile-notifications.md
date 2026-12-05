# Customer App: Profile, security and notifications

**Status:** profile/security/notification capabilities depend on existing endpoint permissions and enabled preference channels.

## User flow
```mermaid
flowchart TD
 A[Customer opens Profile or notification inbox] --> B{Task}
 B -- Profile --> C[View own profile/status]
 C --> D[Edit only supported fields or request contact change]
 D --> E[Verify contact change using challenge]
 B -- Notifications --> F[Read own inbox and open message]
 F --> G[Mark/read state if supported]
 B -- Security --> H[Change PIN/manage supported devices/preferences]
 H --> I[Complete required reauthentication/OTP]
 B -- Sign out --> J[Confirm sign-out]
 J --> K[Revoke session and clear local credentials]
 K --> L[Return to sign-in; protected routes inaccessible]
```

## Sequence diagram
```mermaid
sequenceDiagram
 autonumber
 actor Customer
 participant App as Customer App
 participant API as Laravel API
 participant Profile as Profile/Identity service
 participant Notify as Notification service
 participant Secure as Local secure storage
 Customer->>App: Open profile/inbox
 App->>API: Read own profile and own notifications
 API->>Profile: Enforce subject ownership
 API->>Notify: Filter inbox by authenticated customer
 API-->>App: Authorized profile and inbox data
 opt Contact or security change
  Customer->>App: Request supported change
  App->>API: Initiate challenge-protected update
  API->>Profile: Verify policy and create challenge
  Customer->>App: Submit verification code
  App->>API: Verify and complete update
  API->>Profile: Persist verified change
 end
 Customer->>App: Sign out and confirm
 App->>API: Revoke session where supported
 API-->>App: Revocation result
 App->>Secure: Clear session tokens and local auth state
 App-->>Customer: Show sign-in screen
```
