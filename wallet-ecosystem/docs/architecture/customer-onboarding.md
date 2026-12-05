# Customer App: Registration and PIN lifecycle

**Status:** phone/PIN login, registration and reset paths exist; fixed POC verification values only apply when configured in non-production. Never rely on a POC value in production.

## User flow
```mermaid
flowchart TD
 A[Open app; restore session or show sign-in] --> B{New or existing account?}
 B -- New --> C[Enter registration details and phone]
 C --> D[Request verification challenge]
 D --> E[Read code from configured channel/test inbox]
 E --> F[Verify challenge before expiry/attempt limit]
 F --> G[Complete profile and required KYC]
 G --> H[Account status follows review policy]
 B -- Existing --> I[Enter phone and PIN]
 I --> J{Authenticate?}
 J -- No --> K[Show safe error/throttle state]
 J -- Yes --> L{Temporary PIN change required?}
 L -- Yes --> M[Set private PIN and confirm]
 M --> N[Home after successful update]
 L -- No --> N
 N --> O{Forgot PIN?}
 O -- Yes --> P[Request reset challenge; verify; set new PIN]
 P --> I
 O -- No --> Q[Use authenticated app]
```

## Sequence diagram
```mermaid
sequenceDiagram
 autonumber
 actor User as Customer
 participant App as Customer App
 participant API as Laravel API
 participant Identity as Identity service
 participant OTP as OTP/channel adapter
 participant Notify as Notification log
 User->>App: Register with phone and profile details
 App->>API: Registration initiation
 API->>Identity: Validate uniqueness and create challenge
 Identity->>OTP: Deliver challenge through configured adapter
 OTP->>Notify: Record safe delivery metadata
 API-->>App: Challenge reference and expiry state
 User->>App: Enter verification code
 App->>API: Verify challenge
 API->>Identity: Check expiry, attempts and single-use rule
 Identity-->>App: Verified or invalid/expired
 opt Registration completion required
  User->>App: Complete profile/KYC and submit
  App->>API: Submit onboarding data
  API->>Identity: Save and determine account state
 end
 User->>App: Login with phone/PIN
 App->>API: Authenticate
 API->>Identity: Validate credentials and session policy
 alt First login PIN change required
  API-->>App: must_change_pin state
  User->>App: Enter new PIN twice
  App->>API: Complete first-login PIN change
  API->>Identity: Retire temporary PIN and issue session state
 else Normal login
  API-->>App: Authenticated session
 end
 opt Forgot PIN
  User->>App: Request reset challenge
  App->>API: Initiate reset
  API->>Identity: Create reset challenge
  Identity->>OTP: Deliver through configured channel
  User->>App: Submit code and new PIN
  App->>API: Complete reset
  API->>Identity: Validate challenge and replace PIN
 end
```
