# Consumer Component Catalogue

## ConsumerBackButton

- Use on destinations that may be opened as a root location as well as from an in-app flow.
- Pops the nearest Navigator when it contains a previous route; otherwise navigates to the screen's declared safe parent route.
- Uses the platform-standard back icon and tooltip. Home, Splash, and Login remain entry roots and are not given a misleading back destination.
- Covered by `test/shared/widgets/consumer_back_button_test.dart` for both stacked navigation and direct-root fallback.

## Existing reusable components

| Component | Purpose | Source |
|---|---|---|
| `PrimaryButton` | Primary action with loading state | `shared/widgets/primary_button.dart` |
| `PinPadWidget` | PIN/OTP entry keypad | `shared/widgets/pin_pad_widget.dart` |
| `AmountDisplay` | Currency-aware minor-unit display | `shared/widgets/amount_display.dart` |
| `TransactionListTile` | Transaction row | `shared/widgets/transaction_list_tile.dart` |
| `LoadingShimmer` / `ShimmerList` | Loading placeholders | `shared/widgets/loading_shimmer.dart` |
| `ErrorView` | Recoverable error/retry presentation | `shared/widgets/error_view.dart` |
| `SuccessView` | Generic success presentation | `shared/widgets/success_view.dart` |
| `OfflineBanner` | Network status indication | `shared/widgets/offline_banner.dart` |
| `WalletSummaryCard` | Home balance card with visibility toggle | `modules/home/presentation/widgets/wallet_summary_card.dart` |
| `EventImage` | Event artwork resolution and fallback | `modules/events/presentation/widgets/event_image.dart` |

## Theme sources

`core/theme/design_tokens.dart` is the single Consumer-local semantic source for colors, typography, spacing and radii. `core/theme/app_theme.dart` maps those tokens into Material 3. Feature accents must remain local to this Consumer copy.

## New/updated composition

- `MainShell` uses five data-safe existing destinations.
- Home uses existing summary and event providers, plus route-only service shortcuts.
- Services cards use existing category content/provider counts and use deterministic semantic icons/colors based on category identity/name.
- Profile retains existing profile provider data and routes; sign-out asks for confirmation before calling the same notifier.

Avoid creating a new abstraction when an existing component can be themed or composed. Future reusable states should use semantic text, retry callbacks and API-driven status rather than embedding domain rules in presentation widgets.
