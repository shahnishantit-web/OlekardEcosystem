# Consumer Design System

## Direction

Use OleKard Consumer's blue-and-white identity with quiet light blue-grey backgrounds, white content surfaces, restrained borders, generous hierarchy, and service-specific icon accents. Visual changes are local to `apps/consumer`; Agent gold/black and shared design-system packages are unaffected.

## Tokens

Tokens are maintained in `apps/consumer/lib/core/theme/design_tokens.dart`.

- Primary/action: `#1D4ED8`; dark primary: `#1E40AF`; pale blue: `#DBEAFE`.
- Premium wallet blues: `#123E83` and `#0B347C`.
- Background: `#F4F7FC`; white surface: `#FFFFFF`; alternate surface: `#F8FAFC`.
- Text: navy `#0F172A`, secondary slate `#475569`, outline `#E2E8F0`.
- Semantic success, warning, error and info colors retain existing meanings.
- Feature accents: wallet blue, event purple, funeral muted green, community rose, bills orange, airtime indigo, shopping teal and invitation amber.
- Spacing scale includes 4, 8, 12, 16, 20, 24, 32, 40 and 48 logical pixels.
- Radius roles are input 12, tile 14, card 18, premium card 22 and sheet 24.

## Typography and behavior

Existing app typography is retained and centralized through `AppTypography` and `ThemeData`. Dynamic text must wrap or ellipsize intentionally; fixed-height text containers should not be added. Primary controls use the existing 52dp minimum height. Navigation animation respects system reduced-motion settings.

## Component rules

Reuse existing `PrimaryButton`, `PinPadWidget`, `AmountDisplay`, `TransactionListTile`, `LoadingShimmer`, `ErrorView`, `SuccessView`, `WalletSummaryCard`, and `EventImage` where appropriate. Prefer Material 3 cards, list tiles, badges, filters and navigation components styled by the Consumer theme over duplicate one-off widgets.

## Accessibility

Maintain 48dp practical touch areas, tooltips/semantic labels for icon-only actions, visible focus/selection states, status text in addition to color, safe-area/keyboard behavior and system text scaling. Verify layouts at small widths and larger system font sizes before claiming completion.

## Data integrity

All balances, event records, ticket credentials, contribution totals and statuses must continue to come from existing providers/APIs. A visual reference is not a source of test data. Success is displayed only after existing authoritative confirmation.
