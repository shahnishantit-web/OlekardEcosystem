# Organisation and customer location evidence review

## Scope

This procedure applies to Admin review of organisation onboarding evidence and a customer's City/Town used for Community Funeral Assistance eligibility. POC workflows record evidence references and a reviewer decision; they do not connect to an external registry or address-verification provider.

## Customer City/Town verification

1. Confirm the customer's identity through the existing Admin account and customer record. Match the Country → State/Province when configured → District → City/Town IDs on the address form. Never verify by matching a city display name alone.
2. Inspect one appropriate source that links the customer to the selected City/Town: a recent utility or tenancy document, government correspondence, or an in-person check recorded by an authorized OleKard/organisation representative. For an in-person check, record who performed it, when it occurred, and the basis of the confirmation.
3. Record an opaque evidence reference (document/case number or internal review reference), not the document contents, account credentials, national ID number, or payment details. Do not put evidence contents in the reference field, API logs, notification text, or customer-visible responses.
4. Complete the Admin address verification action using the evidence reference. The API records the Admin actor, method, time, and reference. If any address field changes, verification is cleared; verify the new canonical City/Town before automatic city membership is restored.
5. If the source is unclear, contradictory, expired, or cannot establish residence in the selected City/Town, leave the address unverified and refer it for follow-up. Unverified or missing locations do not receive automatic city-based Funeral Assistance access.

## Organisation evidence

Use an official registry record, governing-body resolution, current licence/registration record where applicable, or a documented confirmation from an accountable organisation representative. Record its opaque reference and the organisation type. A requester cannot review their own submission; the existing separate reviewer and approver controls still apply. A reference means a human reviewed the source; it does not imply an automated registry check.

## Privacy and retention

The Admin workflow stores the evidence reference and review metadata only. Store source documents in an approved restricted system if retention is required; do not attach them to public case summaries or mobile responses. Apply the organisation's approved retention schedule and restrict access to authorized Admin reviewers.

## POC and production boundary

Manual review is the POC verification mechanism. Before production, the Identity/Community Services owner must approve evidence acceptance and retention, and the platform owner must decide whether an external registry/address verification provider is required. Until then, do not describe the process as automated or provider-verified.
