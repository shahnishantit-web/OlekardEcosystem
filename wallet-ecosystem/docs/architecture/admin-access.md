# Admin Panel: Sign-in and permission-scoped access

**Status:** implemented session and permission-gated navigation; MFA/account lock behavior depends on configuration.

## User flow
```mermaid
flowchart TD
 A[Open Admin Panel] --> B[Enter email/password]
 B --> C{Credentials and account valid?}
 C -- No --> D[Show safe error, rate limit or locked state]
 C -- Yes --> E{MFA/enrollment required?}
 E -- Yes --> F[Complete configured MFA]
 F --> G[Create authenticated session]
 E -- No --> G
 G --> H[Load permissions and scoped assignments]
 H --> I[Render only authorized menu/actions]
 I --> J{Session active?}
 J -- No --> K[Clear local session and redirect to login]
 J -- Yes --> L[Continue authorized task]
 L --> M[Sign out/revoke session]
 M --> K
```

## Sequence diagram
```mermaid
sequenceDiagram
 autonumber
 actor Admin
 participant Browser as Admin Panel
 participant API as Identity/API
 participant MFA as MFA provider (if configured)
 participant Audit as Audit/session store
 Admin->>Browser: Submit credentials
 Browser->>API: Authenticate
 API->>Audit: Validate status, throttles and authentication event
 alt Invalid, disabled or locked
  API-->>Browser: Safe failure/lockout response
 else Valid
  opt MFA required
   API-->>Browser: MFA challenge/enrollment state
   Browser->>MFA: Complete configured factor
   MFA-->>API: Verified result
  end
  API-->>Browser: Session/token and permission claims
  Browser->>API: Load profile/permissions as needed
  API-->>Browser: Authorized grants
  Browser-->>Admin: Permission-scoped dashboard/navigation
 end
 Admin->>Browser: Sign out
 Browser->>API: Revoke session where supported
 API->>Audit: Record revocation
 Browser-->>Admin: Return to login; clear protected state
```
