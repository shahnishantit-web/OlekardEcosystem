# Admin demo workflows: Events and Funeral Assistance

This guide describes the local/testing-only workflow for creating and approving an event or Funeral Assistance case with one authorized Admin. It is intended for demonstrations and does not replace the normal separated creator, reviewer and approver workflow.

## Demo Admin

Use the existing active Admin account `admin@olekard.local`. It must have these permissions after the API migrations are applied:

- `events.demo.workflow.manage`
- `community.funeral.demo.workflow.manage`

The new demo permissions are attached to the existing `admin` role by the migrations. No new login is created. Sign out and sign back in after migrations so the Admin session receives the effective permissions. Do not use a Customer or Agent account.

The API additionally checks that the environment is `local` or `testing`. The Admin must still have the existing module permissions required to open and manage each screen.

## Before you start

- Select an already active, approved event organisation for an event. This flow does not create or approve an organisation.
- The local Funeral Assistance registry was cleared on 24 December 2026. No Funeral Assistance organisation or community is currently available. Complete [the standard Funeral Assistance onboarding flow](Funeral_Assistance_End_to_End_Flow.md) first, then return here if you need the single-Admin demo case workflow. This demo flow does not create or approve an organisation or community.
- Funeral Assistance still requires an eligible Customer applicant and explicit family consent. Use demo records and non-sensitive evidence references.
- Use future event dates and complete the usual event details. Event readiness and publication checks remain in force.

## Example 1: publish an event demo

Example event: **Gaborone Family Music Night**. Choose an existing active organisation, for example a demo music organisation already approved in this environment. Use a future date, `Africa/Gaborone`, a physical venue in Gaborone, and a clear entry, cancellation and transfer policy.

1. Sign in to the Admin Portal as `admin@olekard.local`.
2. Open **Community & Events > Events > Event Authoring & Review**.
3. Select the active approved organisation.
4. Under the event form, select **Single-admin local demo workflow**. This marks the record as demo data; the API enforces the permission and environment checks.
5. Enter the event title, category, venue, timezone, dates, expiry, ticketing mode, event capacity, policies and at least one ticket category. Save the draft.
6. In the event detail card, select **Submit demo for approval**.
7. If the event has paid ticket categories, select **Finance: approve prices**. The Admin demo permission authorizes this local demo action; the normal workflow still requires a separate Finance permission and actor.
8. Select **Approve publication**, then **Publish approved version**. The event must still pass existing version, organiser verification, schedule and publication-readiness checks.
9. Confirm the record is marked **DEMO** and its status is **published**.

Published demo events remain sales-paused. The API rejects resuming sales for a demo event. Customer checkout, ticket purchase, admission and settlement are not enabled by this workflow.

## Example 2: publish a Funeral Assistance demo

Example case: **Gaborone Family Support Demo**. Choose an existing active Gaborone community and an eligible Customer demo applicant. Do not enter real family information.

1. Sign in to the Admin Portal as `admin@olekard.local`.
2. Open **Community & Events > Funeral Assistance** and select the active community.
3. Enter an eligible Customer applicant who is an active member of the community organisation and has a verified address in that city. Add a short summary, public description, private demo contact value, non-sensitive evidence reference, and any target or deadline for the example.
4. Confirm the family consent checkbox.
5. Select **Single-admin local demo workflow**, then **Submit demo case for approval**.
6. In **Case review and reconciliation**, select **Approve**, then **Publish**.
7. Confirm the case is marked **DEMO** and its status is **open for contributions**.
8. A verified, eligible Customer in the community may see the demo case in the Customer or Consumer app. Opening it explains that it is demonstration data.

Demo cases reject contribution creation and all payout, disbursement and settlement operations. They do not need a payout recipient configured to publish because they cannot receive money. Normal cases retain independent recipient approval and the existing financial controls.

## Actor and permission summary

| Actor | Login | Demo permission | Actions |
|---|---|---|---|
| Local demo Admin | `admin@olekard.local` | `events.demo.workflow.manage` | Create, submit, approve prices/publication and publish a marked event demo |
| Local demo Admin | `admin@olekard.local` | `community.funeral.demo.workflow.manage` | Create, approve and publish a marked Funeral Assistance demo case |
| Customer applicant | Existing eligible Customer demo account | No Admin permission | Provides the Funeral Assistance applicant identity and consent; can view the published demo case if eligible |

The two demo permissions are added to the existing `admin` role by the migrations and are effective only when the API runs in `local` or `testing`. The Admin also needs the existing Events and Funeral Assistance screen/module permissions. For Funeral Assistance, the Admin must own or be assigned to the selected active community. Do not grant demo permissions to mobile identities or use these paths in production. Normal records continue through their existing assigned creator/reviewer/approver and financial controls.

## Expected limitations

- This flow is local/testing only and depends on migrations being applied to the intended local environment.
- It does not bypass organisation/community approval, customer eligibility, consent, organiser verification, event validation or publication readiness.
- Event demos publish with sales paused; Funeral Assistance demos are view-only and cannot receive contributions.
- No payment provider, ledger payout, bank transfer or customer funds are used by the demo workflow.


