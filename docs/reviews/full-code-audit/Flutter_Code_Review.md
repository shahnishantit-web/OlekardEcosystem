# Flutter Code Review

Inventory: Customer 18 modules/177 lib Dart files; Consumer 18/181; Agent 13/138. Shared design-system/payment packages and integration-test directories exist.

- **MOB-01 Medium:** Customer and Consumer force `ThemeMode.light` in app entrypoints though dark themes are built and repository UX rules require both themes. Agent uses system theme. Align with approved system/user preference and verify both themes.
- **MOB-02 Low:** Customer/Consumer local palette definitions coexist with shared tokens; Agent aliases shared tokens. This risks semantic drift.
- **SEC-03 Medium, target-dependent:** Flutter web secure-storage services fall back to browser SharedPreferences (`Customer` and `Consumer` `secure_storage_service.dart:23-26`, analogous Agent path). Confirm web support and threat model before severity; browser storage is script-readable.
- Current `flutter analyze` exit 1 in all apps: Customer 72, Consumer 68, Agent 21 issues. Formatter check (no writes) differs in 83/87/34 files. Analyzer reports include uncancelled StreamSubscriptions in Agent `core/api/feature_read_cache.dart:41-43` and unused helpers in Customer/Consumer.
- No integration/device, iOS, lifecycle, memory, startup or network-request baseline was completed. Dependency version divergence exists; no compatibility defect asserted without a matrix.

