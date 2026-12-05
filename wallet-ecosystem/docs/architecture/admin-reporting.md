# Admin Panel: Reports and schedules

**Status:** report catalogue, jobs, details, exports and schedules exist; each report's completeness and scheduled-delivery provider must be verified in the target environment.

## User flow
```mermaid
flowchart TD
 A[Authorized user opens report catalogue] --> B[Choose report and permitted filters/date range]
 B --> C[Submit report job]
 C --> D[Validate scope, filters and export permission]
 D --> E{Valid?}
 E -- No --> F[Show actionable validation error]
 E -- Yes --> G[Queue report generation]
 G --> H{Job result}
 H -- Failed --> I[Show failure and allowed retry]
 H -- Completed --> J[Review metadata/data coverage]
 J --> K[Download export using authorized token]
 B --> L[Optionally create/edit a schedule]
 L --> M[Validate recurrence, output and recipient/channel]
 M --> N[Queue due run; log delivery outcome]
```

## Sequence diagram
```mermaid
sequenceDiagram
 autonumber
 actor User as Admin/report user
 participant UI as Admin Panel
 participant API as Laravel API
 participant Reports as Reporting service
 participant Queue as Queue/worker
 participant Storage as Export storage
 participant Notify as Notification/delivery
 User->>UI: Select report, scope and filters
 UI->>API: Request report job
 API->>Reports: Authorize scope and persist queued job
 Reports->>Queue: Dispatch generation
 Queue->>Reports: Execute query and format output
 Reports->>Storage: Store output and metadata
 Reports-->>API: Completed/failed state
 User->>UI: Refresh job detail
 UI->>API: Read status and allowed metadata
 API-->>UI: Job state, counts and download availability
 User->>UI: Request download
 UI->>API: Request short-lived authorized download
 API->>Storage: Fetch output
 Storage-->>User: Download
 opt Schedule configured
  Queue->>Reports: Run due schedule
  Reports->>Storage: Store scheduled output
  Reports->>Notify: Deliver only through configured channel
  Notify-->>Reports: Delivery status/reference
 end
```
