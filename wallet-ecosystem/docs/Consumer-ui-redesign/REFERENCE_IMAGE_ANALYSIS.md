# Reference Image Analysis

## Source and method

Primary source: `design-references/consumer-app/consumer-ui-reference.png` (1536 × 1024 px). It is a 10-column by 4-row contact sheet, numbered 1–40. Derived per-panel crops are stored under `design-references/Consumer-app/screens/` for easier side-by-side inspection. The collage includes reduced-size text; small copy and numeric values are not treated as product requirements.

## Shared visual patterns

- White/light blue-grey canvases with OleKard blue as the primary action color.
- Brand logo or compact page title in a simple app bar.
- Premium blue wallet/balance surfaces and white transaction/content panels.
- Rounded cards, soft dividers, contained icons and compact status labels.
- Clear section headers and disclosure actions rather than deep nested panels.
- Bottom navigation for primary application destinations; focused auth/checkout uses dedicated screens.
- Event content uses artwork and readable metadata; ticket QR is high contrast on a plain light panel.
- Funeral/contribution content is more restrained and case-centered, with amount/progress/status grouped together.
- Common states include loading, empty, recoverable error, success and confirmation.

## Screen-by-screen structure notes

| # | Purpose | Visual/layout cues | Important interaction or caveat |
|---:|---|---|---|
| 01 | Splash | Blue field, centered logo/tagline | Existing session restore controls destination; no artificial delay |
| 02 | Phone sign-in | Logo, welcome copy, phone field, primary continue | Existing international number validation remains |
| 03 | PIN sign-in | Back control, PIN dots, keypad, forgot PIN | Existing PIN length and retry rules remain |
| 04 | First-login PIN | Security icon, new/confirm PIN, rules checklist | Existing policy is authoritative |
| 05 | Forgot PIN | Security header, phone field, send code | Keep server rate-limit and eligibility |
| 06 | OTP | Code entry, masked destination, resend timer | OTP expiration and attempts remain server-controlled |
| 07 | Reset PIN | New/confirm PIN and policy feedback | Must retain challenge/OTP verification |
| 08 | Dashboard | Compact identity header, wallet card, service tiles, event/activity sections | Use actual API state only |
| 09 | Upcoming events | Artwork cards with title/date/place/availability | Hide non-public/unauthorized events |
| 10 | Service shortcuts | Grid of icon tiles and labels | Only enabled existing modules |
| 11 | Wallet | Aggregate/individual currency balances, actions, wallet list | Never add unrelated currencies together |
| 12 | Activity | Filters, grouped transaction rows, amounts/status | Preserve pagination and permissions |
| 13 | Transaction detail | Type icon, amount/status, metadata, receipt actions | Sensitive metadata stays authorized |
| 14 | Event cards | Editorial discovery cards with artwork | Data and availability from catalogue |
| 15 | Event list/filter | Search, filters and compact rows | No duplicate API request on display-only toggle |
| 16 | Event detail | Image, metadata, ticket categories, anchored action | Existing event lifecycle chooses action |
| 17 | Checkout | Order summary, price, payment methods, confirm | Only configured eligible providers appear |
| 18 | Registration result | Confirmation, event/ticket path | Success requires authoritative API result |
| 19 | Ticket list | Upcoming/past ticket rows | Preserve ordering and actual status |
| 20 | Admission credential | Large clean QR and event metadata | Never use sample code; preserve credential rules |
| 21 | Invitations | Tabs/list rows/status/action | Private events remain private |
| 22 | Services catalogue | Search, grouped service tiles | Unsupported categories must not look active |
| 23 | Funeral overview | Quiet contextual service introduction | Respectful language; no new capability inference |
| 24 | Case detail | Beneficiary/case context, status, progress | Display only authorized fields |
| 25 | Contribution payment | Amount and eligible payment option | Keep configured amount/fees/backend validation |
| 26 | Contribution result | Dignified confirmation/reference | Only after server confirmation |
| 27 | Contributions | History, filter/status/amount | Household access and pagination stay intact |
| 28 | Receipt | OleKard receipt with actual reference and method | No fabricated receipt values |
| 29 | Profile | User identity and grouped destinations | Apply privacy masking/policies |
| 30 | Account details | Label-value account/KYC data | Editable fields remain permission-controlled |
| 31 | Sign out | Confirmation dialog and cancel | Existing token/session cleanup remains |
| 32 | Loading | Blue indicator/skeleton | Use full-screen blockers sparingly |
| 33 | No transactions | Neutral icon and explanation | Distinguish empty from request error |
| 34 | No events | Search/calendar empty explanation | Offer clear filters only when applicable |
| 35 | Error | Clear message and retry | Never expose stack traces/raw exceptions |
| 36 | Success | Green indication and contextual done action | Financial success is authoritative |
| 37 | Confirmation | Consequence copy, confirm/cancel | Only existing operations |
| 38 | Permission request | Rationale with allow/later | Contextual and least privilege |
| 39 | Security warning | Concise security message and recovery | Display only when backend/security logic triggers |
| 40 | Biometric auth | Biometric symbol and PIN fallback | Enhancement only absent approved existing login flow |

## Visual limitations

Small copy, sample amounts, names, QR payloads and proposed providers in the collage are illustrative. The approved OleKard logo/assets, APIs, models, lifecycle states and permissions take precedence. Crops are an analysis aid and should not be mistaken for source assets.
