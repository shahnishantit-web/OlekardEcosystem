# Funeral Assistance end-to-end flow

**Example:** Gaborone Community Care Association supports household `HH-GAB-2026-014` after a bereavement. Its verified family representative pays the household contribution in the Customer or Consumer app.

This guide covers the standard separate-actor workflow for Community Support organisation setup, household eligibility, collection activation and customer payment. It does not use the Events organisation registry, event sales controls or the local single-Admin demo workflow.

## Current local setup

As of 24 December 2026, the local Funeral Assistance registry has been cleared for a fresh run: no Funeral Assistance organisations, communities, households or collections remain. The separate Identity organisation records were left alone. Four succeeded Funeral contribution payment intents and existing audit history were retained; those old financial records are not active collections in the Funeral Assistance screens.

Use the flow below from step 1. Do not expect an existing organisation, community or `HH-GAB-2026-014` household to appear. The registry reference in this example is available in the Funeral Assistance registry after the cleanup.

## Actors and permissions

The following are local demo Admin accounts. Passwords are intentionally not included in this shareable guide; obtain them through the approved local development credential channel. The Customer representative signs in with their own Customer account, not an Admin account.

| Actor | Local login | Required permission(s) | Scope |
|---|---|---|---|
| Organisation requester and membership manager | `funeral.org.creator@olekard.local` | `community.funeral.organisation.request`, `community.funeral.organisation.read`, `community.funeral.organisation.staff.manage` | Requests the Funeral Assistance organisation and memberships. |
| Organisation reviewer | `funeral.org.reviewer@olekard.local` | `community.funeral.organisation.review`, `community.funeral.organisation.read` | Independently reviews and forwards organisation and membership requests. |
| Organisation approver | `funeral.org.approver@olekard.local` | `community.funeral.organisation.approve`, `community.funeral.organisation.read` | Approves or rejects organisation onboarding. |
| Funeral Assistance manager | `funeral.manager@olekard.local` | `community.funeral.manage`, `community.funeral.household.read`, `community.funeral.report`, `payment.payout.view`, `payment.payout.manage_beneficiaries` | Sets up the community, assigns community staff, manages households and collections, and manages settlement-account records. |
| Funeral Assistance reviewer | `funeral.reviewer@olekard.local` | `community.funeral.review`, `community.funeral.household.read` | Independently reviews household eligibility, representative evidence and collections. |
| Family representative | Their active Customer account | `community.funeral.household.read` through the Customer role | Must be an active Customer, an active Community member of this organisation, and have a verified address in the community city. |

Organisation review and Funeral Assistance review are separate duties. The organisation reviewer login is not a substitute for the Funeral Assistance reviewer login. The manager must be an active staff member of the Funeral Support organisation before the community can be created.

## 1. Submit the Funeral Support organisation

**Login:** `funeral.org.creator@olekard.local`

1. Sign in to the Admin Portal at `http://localhost:3000/login`.
2. Open **Community & Events → Funeral Support Organisations**.
   - **Path:** `/community/funeral-organisations`
   - **Page heading:** `Funeral Support Organisation Onboarding`
   - **Section:** `Register a Community Support organisation`
3. Enter:
   - Organisation name: `Gaborone Community Care Association`
   - Registry reference: `GCCA-GAB-2026-001`
   - Evidence reference: `GCCA-REGISTRY-DOC-001`
4. Click **Submit organisation**.
5. In **Community Support organisation register**, confirm the new row is `pending review`.

If the row is not visible, check the Organisation status selector and click **Refresh**. These Funeral Support records are separate from Events organisations and the general Identity organisation registry.

## 2. Review and approve the organisation

### Forward the organisation

**Login:** `funeral.org.reviewer@olekard.local`

1. Open `/community/funeral-organisations`.
2. In **Community Support organisation register**, select `pending review` if needed.
3. Check the organisation name, registry reference and evidence reference.
4. Click **Forward**. The status becomes `pending approval`.

### Approve the organisation

**Login:** `funeral.org.approver@olekard.local`

1. Open the same path, `/community/funeral-organisations`.
2. In **Community Support organisation register**, select `pending approval`.
3. Click **Approve**.
4. Confirm the row status is `active`.

## 3. Add organisation staff and the Customer member

**Membership requester:** `funeral.org.creator@olekard.local`

1. In **Community Support organisation register**, find the active organisation and click **Manage memberships**.
2. Confirm the section heading is **Memberships for Gaborone Community Care Association**.
3. For each Admin below, select the account in **Choose active Admin or Customer**, select **Organisation staff**, enter the evidence reference, and click **Request membership**:
   - `funeral.manager@olekard.local` — `GCCA-MANAGER-STAFF-001`
   - `funeral.reviewer@olekard.local` — `GCCA-REVIEWER-STAFF-001`
4. Add the family representative’s active Customer account as a **Community member**, with an approved membership evidence reference. This is needed for the Customer to appear in the representative selector and receive eligible household obligations.

**Membership reviewer:** `funeral.org.reviewer@olekard.local`

5. In **Memberships for Gaborone Community Care Association**, click **Approve** for each pending membership.
6. Confirm the manager and Funeral Assistance reviewer show `active` with membership type `staff`; confirm the Customer shows `active` with membership type `member`.

The Customer account must also have a verified address whose city is the city selected for the community. If the Customer is absent from **Choose active Admin or Customer**, confirm that the Customer account is active. If the Customer is absent later from **Choose an active member**, confirm the Customer membership is active and its type is `member`.

## 4. Create the Gaborone community

**Login:** `funeral.manager@olekard.local`

1. Open **Community & Events → Funeral Assistance**.
   - **Path:** `/community/funeral-assistance`
   - **Page heading:** `Funeral Assistance`
   - **Tab:** `Community setup`
   - **Section:** `Initialize a community`
2. Enter:
   - Organisation: `Gaborone Community Care Association`
   - Community name: `Gaborone Community Care`
   - Country: Botswana
   - District and City/Town: select the active location-catalogue entries that resolve to Gaborone
3. Click **Create community**.
4. Confirm it appears in **Your communities** and is available in the **Community** selector.

The logged-in manager must have an active organisation staff membership. If the organisation is missing, confirm the organisation is active and the manager membership is approved. If the form is disabled, read the readiness message; the Funeral Assistance API must be enabled under **Configuration → Operational Policy → `community_funeral.http_enabled`**.

## 5. Assign the community reviewer

Remain signed in as `funeral.manager@olekard.local`.

1. Select `Gaborone Community Care` in the **Community** selector.
2. Open **Households & representatives**.
3. In **Community staff**, select `funeral.reviewer@olekard.local` from **Select active organisation staff**.
4. Set the role to **Reviewer** and click **Assign**.
5. Confirm the reviewer appears in the Community staff list.

The reviewer needs both the global `community.funeral.review` permission and the active organisation staff membership requested in step 3. The manager’s `community.funeral.manage` permission does not replace the reviewer’s permission.

## 6. Add the household and review eligibility

### Add the household

**Login:** `funeral.manager@olekard.local`

1. In **Households & representatives**, use **Add household**.
2. Enter private household reference `HH-GAB-2026-014`.
3. If the representative does not yet have an OleKard account, enter their phone in international format and check the consent box. If the representative already has an account, the phone field can remain empty.
4. Click **Add household**.

The current form has no eligibility-evidence field. It stores the private reference and optional consented phone contact.

### Review household eligibility

**Login:** `funeral.reviewer@olekard.local`

5. Open `/community/funeral-assistance`, select `Gaborone Community Care`, then open **Households & representatives**.
6. In **Review eligibility**, select `HH-GAB-2026-014`, choose **Eligible**, and click **Save review**.
7. For an approved exemption, choose **Exempt**, enter the required exemption reference, and click **Save review**.

The reviewer must be different from the actor who created the household. An exempt household is included in the collection snapshot but does not receive a payment obligation.

## 7. Link and verify the family representative

The representative must first be an active **Community member** of this organisation, have an active Customer account, and have a verified address in Gaborone.

### Submit the representative link

**Login:** `funeral.manager@olekard.local`

1. In **Households & representatives**, use **Link an existing customer**.
2. Choose `HH-GAB-2026-014`.
3. Choose the representative under **Choose an active member**.
4. Enter a relationship-evidence reference, such as `FAMILY-LINK-2026-014`.
5. Click **Add / update representative evidence**.

### Verify the representative

**Login:** `funeral.reviewer@olekard.local`

6. In **Household directory**, locate the household and inspect the representative and evidence reference.
7. Click **Verify representative**.

A matching phone number alone is not proof of the family relationship. If no Customer is selectable, verify the organisation membership type/status, Customer account status and verified city address.

If the family does not yet have an OleKard account, use the consented-phone option in **Add household** instead. Activation can send an invitation to join and claim the household; do not manually claim the link based only on a phone match.

## 8. Register and verify the organisation settlement account

**Login:** `funeral.manager@olekard.local`

1. In `/community/funeral-assistance`, select `Gaborone Community Care` and open **Collections**.
2. At the top of the Collections tab, open **Organisation settlement accounts**.
3. With `payment.payout.view` and `payment.payout.manage_beneficiaries`, register the organisation’s approved account:
   - Account type: **Bank account**
   - Account holder name: approved legal account holder
   - Account number / destination: approved organisation account number
   - Currency: `BWP`
   - Bank name and bank code: verified values, if applicable
4. Click **Register settlement account**. It appears as `pending verification`.
5. After checking the account through the approved process, enter the verification reference and click **Verify account**.
6. Confirm its status is `verified`.

Only an organisation-owned, verified destination should be used. Do not enter a household member’s personal account. Once verified, the account appears under **Choose organisation settlement account** in the collection form.

## 9. Submit and approve the collection

### Submit for review

**Login:** `funeral.manager@olekard.local`

1. In **Collections**, use **Create a funeral collection**.
2. Choose the verified organisation settlement account.
3. Choose `HH-GAB-2026-014` under **Choose bereaved household**.
4. Enter:
   - Purpose: `Funeral assistance contribution for HH-GAB-2026-014`
   - Collection and beneficiary evidence reference: `COLLECTION-EVIDENCE-2026-014`
5. Click **Submit for review**.
6. Confirm the collection appears in **Collection register** with status `under review`.

The current form has no amount input. The current API default is BWP 20.00 per eligible household obligation. Do not describe BWP 5,000 as a configured collection target; that value is not entered on this screen.

**Important household scope:** when the manager activates a collection, the system snapshots all eligible or exempt households in the selected community, not just the household selected in the create form. Every eligible household in that community must therefore have a verified representative or a consented phone contact before activation. For a one-household demonstration, use a community with only this eligible household.

### Approve the collection

**Login:** `funeral.reviewer@olekard.local`

7. In **Collection register**, inspect the household, settlement account, purpose and evidence reference.
8. Click **Approve collection**. Confirm status `approved`.

## 10. Activate contributions

**Login:** `funeral.manager@olekard.local`

1. Return to **Collections → Collection register**.
2. Find the approved collection and click **Activate and notify households**.
3. Confirm status `active` and that the household obligation has been created.

This opens contributions. Funeral Assistance has no **Resume sales** action. Activation also freezes the household snapshot and sends an in-app notice to verified representatives or an invitation to a household with a consented phone contact.

## 11. Customer contribution and confirmation

The family representative uses their own active Customer account. The Customer must have an active Community member membership and a verified address in Gaborone.

1. In the Customer app, open **Services → Funeral Assistance**. The screen heading is **Community Support**.
2. In the due household contribution list, open the due item for `HH-GAB-2026-014`.
3. Review the purpose and amount, then tap **Pay Now** and complete the displayed wallet payment confirmation.
4. Confirm the payment result in the app.
5. Open **My Contributions** using the receipt icon in the Community Support app bar to check the contribution history.

The Consumer app offers the same Funeral Assistance service from **Home → Funeral Assistance**; its service screen is also headed **Community Support**. The contribution history screen is **My Contributions**.

If the payment result says succeeded but the contribution record is still pending, do not pay again. Refresh **My Contributions** and ask the manager to check **Collections → Reconciliation & payout**. Payment settlement and Funeral Assistance fulfilment can update at different times.

## 12. Close and reconcile the collection

When the contribution period ends, the manager can close the active collection and review it under **Reconciliation & payout**. Check paid and outstanding obligations before any payout request. Payout request and approval use separate permissions and remain subject to the existing independent controls; they are not required to activate or pay a household contribution.

## Quick troubleshooting

| Symptom | Check |
|---|---|
| Organisation is not in **Initialize a community** | Organisation status is `active`; manager’s organisation staff membership is `active`; manager has `community.funeral.manage`; service readiness is enabled. |
| Reviewer is not in **Select active organisation staff** | Reviewer’s organisation staff membership is approved and active; reviewer account is active. |
| Household is missing from **Review eligibility** | Correct community is selected; household was created in that community and is still `pending review`. |
| Customer is missing from **Choose an active member** | Active Customer account; active organisation membership of type `member`; verified address city matches the community. |
| **Choose organisation settlement account** is empty | Register the organisation account in **Collections → Organisation settlement accounts**, then complete verification. |
| Activation fails with a household/representative validation | Review all eligible households in this community; each needs a verified representative or a consented phone contact. |
| Customer cannot see a due contribution | Collection status is `active`; Customer location is verified for the community city; Customer organisation membership is active; reload the Community Support screen. |
| Payment succeeds but contribution remains pending | Do not retry payment. Check **My Contributions** and Admin **Reconciliation & payout** for delayed fulfilment/reconciliation. |

## Implementation references

- Admin organisation screen: `wallet-ecosystem/apps/admin/src/modules/community/funeral/funeral-organisations-page.tsx`
- Admin Funeral Assistance screen: `wallet-ecosystem/apps/admin/src/modules/community/funeral/funeral-assistance-page.tsx`
- Organisation and collection API routes: `wallet-ecosystem/services/api/routes/modules/community-funeral.php`
- Customer app service routes: `wallet-ecosystem/apps/customer/lib/core/router/app_router.dart`
- Customer app Community Support screen: `wallet-ecosystem/apps/customer/lib/modules/services/presentation/screens/funeral_assistance_screen.dart`
- Local demo account permissions: `wallet-ecosystem/services/api/database/seeders/DevFuneralOrganisationUsersSeeder.php` and `DevFuneralAssistanceUsersSeeder.php`
