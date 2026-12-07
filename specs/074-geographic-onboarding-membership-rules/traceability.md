# Requirement-to-test traceability

| Requirement | Implementation | Verification and status |
|---|---|---|
| Admin manages stable Country → State/Province → District → City/locality records | Identity location API/service and Admin Location Catalogue; parent validation, source codes, status toggle, rename, scoped search; Botswana parent-level label is census/urban authority | Final Admin TypeScript check passed. Targeted ESLint: 0 errors, 34 warnings. API database tests cannot run against current 5432 schema because the feature migration is absent. |
| Reject invalid parent combinations and prevent scoped duplicate codes | `GeographicMembershipService` validates levels and ancestry; uniqueness is parent+level+code | Focused test was skipped against local 5432 because `identity.geographic_locations` is absent. Earlier isolated migrated-DB run passed hierarchy and duplicate-name cases. |
| Preserve references on rename/deactivation; no destructive delete/reparent | Stable IDs, reference-safe API update, parent/descendant deactivation audit | Code path present; not run against a migrated database. |
| Customer address capture and legacy address completion | Customer registration, profile address editor, authenticated own-address endpoints | Customer cascading address widget test passed (1 test); Customer analyzer reports existing unrelated errors listed below. |
| Agent-assisted Customer address capture and Agent applicant address contract | Agent registration widget/payload and existing applicant personal-info API | Agent cascading address widget test passed (1 test); Agent analyzer has 0 errors and 18 style/deprecation warnings/info. Applicant mobile screen does not currently exist. |
| KYC canonical address validation/read | KYC request/service and Admin KYC detail | PHP syntax checks passed. Database-backed flow was not run against the current local schema. |
| Organisation selects country and cascading geography, previews, confirms city rule | Admin membership page and permissioned API | Admin `tsc --noEmit` passed; targeted ESLint has 0 errors. Runtime UI verification pending. |
| Exact-city assignment enrolls eligible Customers only; excludes Agents/Admins | `GeographicMembershipService` actor and full-hierarchy checks | Earlier isolated migrated-DB focused suite passed (4 tests, 18 assertions). Latest local attempt skipped because the geography migration is not installed on 5432. |
| Existing and future Customers are matched idempotently; preserve prior memberships/history | Address upsert/activation listener, insert-or-ignore plus unique organisation/customer key, provenance | Earlier isolated migrated-DB suite passed address completion, future enrollment, retries, provenance preservation and review-case scenarios. Current local verification pending migration. |
| Botswana catalogue available immediately and can be seeded repeatedly | `BotswanaCensus2022LocationSeeder`, source JSON and extraction script | JSON consistency check passed: 8,005 records, all parent refs resolve, no duplicate source codes within parent/level; 1 country, 28 census district/urban-authority parents and 7,976 localities. DB seeding has not been run on 5432. |
| Same-name localities remain distinguishable; preserve source locality type | Source code and parent-scoped IDs, `location_type` metadata | Dataset retains source codes/types. API/database integration test is pending a migrated local schema. |
| Postal code follows country rules where available | Optional postal value with bounded validation | Country-specific postal rules are not available; field remains optional. |
| Moved customer / changed organisation city rule | Preserve membership and open review case | Earlier isolated migrated-DB test passed. Product decision to suspend/revoke after review is still needed. |

## Botswana source and mapping evidence

- Statistics Botswana, [PHC 2022: Population of Cities, Towns, Villages & Associated Localities](https://www.statsbots.org.bw/population-housing-census-2022-population-cities-towns-villages-associated-localities), released 22 December 2022. It is a census snapshot, not a live or legally authoritative address register.
- Cross-check: Government of Botswana, [Ministry of Local Government and Traditional Affairs](https://www.gov.bw/ministries/ministry-local-government-and-traditional-affairs) (currently states 31 local authorities) and [Local Authorities directory](https://gov.bw/local-authorities-view), checked 5 December 2026. This authority/council structure is not interchangeable with census districts.
- Country uses ISO alpha-2 `BW` and alpha-3 `BWA`.
- Statistics Botswana describes 28 census districts for census operations; some correspond to administrative districts, sub-districts or townships, and seven cities/towns are census districts in their own right. The publication has no state/province tier; the dataset therefore places census districts/urban authorities directly below Botswana and selectors call them “Census district / urban authority (2022).” The source's village-group code is retained as metadata, not invented as an administrative district.
- Final locality counts and source classifications: 258 urban localities, 495 villages, 5,861 associated localities, 806 farms/ranches, 105 cattle posts, 236 lands areas, and 215 camps. They use the final City / Town / Village / Locality selector while retaining the source `location_type`.
- No other-country datasets are bundled. Coverage requires importing that country's approved source through Admin.
- Botswana limitation: the bundled dataset is suitable as an initial POC selection catalogue, but cannot be called the complete current statutory district/council directory. Production use requiring legal/current boundaries needs a reconciled ministry source and import.

## Checks and blockers

- Passed: PHP syntax checks for the location seeder, Identity service, event expiry migration/services, and focused feature tests.
- Passed: Customer and Agent geography widget tests (one each), including the Botswana census-area label and no-state path; Agent gate screen tests (four).
- Passed: Admin TypeScript check; targeted ESLint (zero errors, 34 existing/style warnings).
- Local DB: port 5432 is reachable but its feature schema is not current. `php artisan migrate:status --database=identity` reports no migration table. The geography test is skipped because the new geography table is absent. No migrations or seed data were applied during this verification pass.
- Customer full `flutter analyze` is nonzero from existing errors in device notification, currency-wallet list, send-money and withdrawal screens; the new geography widget reports no analyzer error.
- Full Admin/Flutter runtime cross-app verification remains pending after feature migrations are applied to an isolated, fully migrated test database.

## Rollout blockers and policy decisions

- Apply the Identity, KYC and location metadata migrations before deploying the address UI/API; then run from `services/api`: `php artisan db:seed --class='Database\Seeders\BotswanaCensus2022LocationSeeder' --database=identity --force`.
- Apply event schema migration separately to the Community Services connection before deploying event API and clients (see Feature 075).
- Define a Botswana source refresh cadence and import approved datasets for other countries.
- Decide whether a membership is suspended/revoked when a person moves or an organisation changes the city. Until then, preserve status and queue review.
- Decide country-specific postal validation rules if postal codes are to become mandatory.
