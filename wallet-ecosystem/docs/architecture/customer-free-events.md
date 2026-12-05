# Customer App: Event discovery and free registration

**Status:** public event discovery and registration are server-gated by publication, capacity, invitation and eligibility rules.

## User flow
```mermaid
flowchart TD
 A[Open Events from Home/Services] --> B[Search/filter public catalogue]
 B --> C[Open event detail]
 C --> D[Review date, venue, status and free ticket options]
 D --> E{Published, registration open, capacity available and eligible?}
 E -- No --> F[Show sold out, closed, invitation-only or unavailable status]
 E -- Yes --> G[Select supported quantity and register]
 G --> H{Server confirms registration?}
 H -- Pending/error --> I[Show actual pending/error state; no false success]
 H -- Confirmed --> J[Show confirmation and issued ticket(s)]
 J --> K[Open My Tickets and authorized QR detail]
```

## Sequence diagram
```mermaid
sequenceDiagram
 autonumber
 actor Customer
 participant App as Customer App
 participant API as Laravel API
 participant Events as Events service
 participant Ticket as Ticket service
 participant Notify as Notifications
 Customer->>App: Search and open Events
 App->>API: Read catalogue with query/filter/page
 API->>Events: Apply public visibility and lifecycle filters
 Events-->>App: Eligible published event data
 Customer->>App: Open event details
 App->>API: Read event/ticket options
 API->>Events: Verify public access, status and availability
 Customer->>App: Register free ticket quantity
 App->>API: Submit idempotent registration
 API->>Events: Recheck capacity, limits and eligibility
 alt Confirmed
  Events->>Ticket: Allocate unique ticket credentials
  Events->>Notify: Queue configured confirmation
  API-->>App: Confirmed registration and ticket references
 else Rejected/pending
  API-->>App: Actual error or pending status
 end
 Customer->>App: Open My Tickets/ticket detail
 App->>API: Fetch own ticket and credential on demand
 API->>Ticket: Enforce owner/status and return allowed credential
 Ticket-->>App: Ticket status and QR credential if eligible
```
