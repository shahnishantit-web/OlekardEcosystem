import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import '../../../../core/api/feature_read_cache.dart';
import 'package:share_plus/share_plus.dart';

import '../wallet_providers.dart';
import '../../../multi_currency/presentation/multi_currency_providers.dart';
import '../../../../core/security/screenshot_guard.dart';
import '../../../../core/theme/design_tokens.dart';
import '../../../../shared/widgets/error_view.dart';
import '../../../../shared/widgets/loading_shimmer.dart';
import '../../../../shared/widgets/consumer_back_button.dart';
import '../widgets/wallet_components.dart';

class WalletDetailScreen extends ConsumerStatefulWidget {
  const WalletDetailScreen({super.key});

  @override
  ConsumerState<WalletDetailScreen> createState() => _WalletDetailScreenState();
}

class _WalletDetailScreenState extends ConsumerState<WalletDetailScreen>
    with WidgetsBindingObserver {
  final _guard = ScreenshotGuard();

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    _guard.enable();
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    _guard.disable();
    super.dispose();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed) {
      ref.invalidate(walletProvider);
      ref.invalidate(currencyWalletsProvider);
    }
  }

  @override
  Widget build(BuildContext context) {
    final walletAsync = ref.watch(walletProvider);
    final currencyWalletsAsync = ref.watch(currencyWalletsProvider);

    return Scaffold(
      appBar: AppBar(
        leading: const ConsumerBackButton(fallbackLocation: '/home'),
        title: const Text('Wallet'),
        actions: [
          IconButton(
            tooltip: 'Refresh wallet',
            onPressed: () {
              FeatureReadCache.instance.invalidateTag('wallet');
              ref.invalidate(walletProvider);
            },
            icon: const Icon(Icons.refresh_rounded),
          ),
          const SizedBox(width: 4),
        ],
      ),
      body: walletAsync.when(
        loading: () => const Padding(
          padding: EdgeInsets.all(AppSpacing.lg),
          child: ShimmerList(itemCount: 4),
        ),
        error: (error, _) => ErrorView(
          message: error.toString(),
          onRetry: () {
            FeatureReadCache.instance.invalidateTag('wallet');
            ref.invalidate(walletProvider);
          },
        ),
        data: (wallet) => RefreshIndicator(
          onRefresh: () async {
            FeatureReadCache.instance.invalidateTag('wallet');
            ref.invalidate(walletProvider);
            try {
              await ref.read(walletProvider.future);
            } catch (_) {
              // The provider's error state is displayed in the page.
            }
          },
          child: ListView(
            physics: const AlwaysScrollableScrollPhysics(),
            padding: const EdgeInsets.fromLTRB(20, 8, 20, 28),
            children: [
              WalletBalanceCard(wallet: wallet),
              const SizedBox(height: 12),
              _WalletQuickActions(
                compact: MediaQuery.sizeOf(context).width < 420 ||
                    MediaQuery.textScalerOf(context).scale(14) > 16,
                actions: [
                  _WalletShortcut(
                    icon: Icons.add_rounded,
                    label: 'Add Money',
                    onTap: () => context.push('/add-money'),
                  ),
                  _WalletShortcut(
                    icon: Icons.north_east_rounded,
                    label: 'Send',
                    onTap: () => context.push('/send'),
                  ),
                  _WalletShortcut(
                    icon: Icons.qr_code_2_rounded,
                    label: 'Pay',
                    onTap: () => context.go('/services'),
                  ),
                  _WalletShortcut(
                    icon: Icons.south_west_rounded,
                    label: 'Receive',
                    onTap: () => context.push('/receive'),
                  ),
                ],
              ),
              const SizedBox(height: 20),
              Row(
                children: [
                  Expanded(
                    child: Text('My wallets',
                        style: Theme.of(context).textTheme.titleLarge),
                  ),
                  TextButton(
                    onPressed: () => context.push('/wallet/currencies'),
                    child: const Text('Manage'),
                  ),
                ],
              ),
              const SizedBox(height: 8),
              currencyWalletsAsync.when(
                loading: () => const Padding(
                  padding: EdgeInsets.symmetric(vertical: 12),
                  child: LinearProgressIndicator(),
                ),
                error: (_, __) => Card(
                  child: ListTile(
                    leading: const Icon(Icons.account_balance_wallet_outlined,
                        color: AppColors.primary),
                    title: const Text('Wallet balances unavailable'),
                    subtitle: const Text('Pull down to refresh your wallets.'),
                    trailing: IconButton(
                      tooltip: 'Retry wallet list',
                      onPressed: () => ref.invalidate(currencyWalletsProvider),
                      icon: const Icon(Icons.refresh_rounded),
                    ),
                  ),
                ),
                data: (wallets) => wallets.isEmpty
                    ? const Card(
                        child: ListTile(
                          leading: Icon(Icons.account_balance_wallet_outlined,
                              color: AppColors.primary),
                          title: Text('No additional wallets'),
                          subtitle: Text(
                              'Available currency wallets will appear here.'),
                        ),
                      )
                    : Column(
                        children: [
                          for (final currencyWallet in wallets)
                            Padding(
                              padding: const EdgeInsets.only(bottom: 8),
                              child: Card(
                                child: ListTile(
                                  contentPadding: const EdgeInsets.symmetric(
                                      horizontal: 14, vertical: 2),
                                  leading: CircleAvatar(
                                    backgroundColor: Theme.of(context)
                                        .colorScheme
                                        .primaryContainer,
                                    foregroundColor:
                                        AppColors.primary,
                                    child: Text(
                                      currencyWallet.symbol.isNotEmpty
                                          ? currencyWallet.symbol
                                          : currencyWallet.currencyCode,
                                      maxLines: 1,
                                      overflow: TextOverflow.ellipsis,
                                      style: Theme.of(context)
                                          .textTheme
                                          .labelSmall
                                          ?.copyWith(
                                              fontWeight: FontWeight.w700),
                                    ),
                                  ),
                                  title: Text(currencyWallet.currencyCode),
                                  subtitle: Text(currencyWallet.isActive
                                      ? 'Available balance'
                                      : 'Inactive wallet'),
                                  trailing: Text(
                                    '${currencyWallet.symbol}${currencyWallet.balance}',
                                    maxLines: 1,
                                    overflow: TextOverflow.ellipsis,
                                    style:
                                        Theme.of(context).textTheme.titleSmall,
                                  ),
                                ),
                              ),
                            ),
                        ],
                      ),
              ),
              const SizedBox(height: 24),
              const WalletSectionHeader(title: 'Wallet details'),
              const SizedBox(height: 12),
              _WalletNumberCard(
                walletNumber: wallet.walletNumber,
                onCopy: () => _copyWalletNumber(wallet.walletNumber),
                onShare: () => _shareWalletNumber(wallet.walletNumber),
              ),
              const SizedBox(height: 14),
              Card(
                child: ListTile(
                  contentPadding:
                      const EdgeInsets.symmetric(horizontal: 16, vertical: 5),
                  leading: Container(
                    width: 42,
                    height: 42,
                    decoration: BoxDecoration(
                      color: AppColors.primaryLight,
                      borderRadius: BorderRadius.circular(13),
                    ),
                    child: const Icon(Icons.receipt_long_outlined,
                        color: AppColors.primary),
                  ),
                  title: const Text('Pay bills and services'),
                  subtitle: const Text('Airtime, utilities and more'),
                  trailing: const Icon(Icons.chevron_right_rounded),
                  onTap: () => context.go('/services'),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Future<void> _copyWalletNumber(String walletNumber) async {
    await Clipboard.setData(ClipboardData(text: walletNumber));
    if (!mounted) return;
    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(
        const SnackBar(content: Text('Wallet number copied')),
      );
  }

  Future<void> _shareWalletNumber(String walletNumber) async {
    await SharePlus.instance.share(ShareParams(text: walletNumber));
  }
}

class _WalletShortcut extends StatelessWidget {
  const _WalletShortcut({
    required this.icon,
    required this.label,
    required this.onTap,
  });

  final IconData icon;
  final String label;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => Expanded(
        child: Semantics(
          button: true,
          label: label,
          child: InkWell(
            onTap: onTap,
            borderRadius: BorderRadius.circular(12),
            child: Padding(
              padding: const EdgeInsets.symmetric(vertical: 5),
              child: Column(
                children: [
                  Container(
                    width: 42,
                    height: 42,
                    decoration: const BoxDecoration(
                      color: AppColors.primaryLight,
                      shape: BoxShape.circle,
                    ),
                    child: Icon(icon,
                        color: AppColors.primary, size: 21),
                  ),
                  const SizedBox(height: 5),
                  Text(
                    label,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    textAlign: TextAlign.center,
                    style: Theme.of(context).textTheme.labelSmall,
                  ),
                ],
              ),
            ),
          ),
        ),
      );
}

class _WalletQuickActions extends StatelessWidget {
  const _WalletQuickActions({required this.compact, required this.actions});

  final bool compact;
  final List<Widget> actions;

  @override
  Widget build(BuildContext context) {
    if (!compact) return Row(children: actions);

    return Column(
      children: [
        Row(children: actions.take(2).toList()),
        const SizedBox(height: 8),
        Row(children: actions.skip(2).toList()),
      ],
    );
  }
}

class _WalletNumberCard extends StatelessWidget {
  const _WalletNumberCard({
    required this.walletNumber,
    required this.onCopy,
    required this.onShare,
  });

  final String walletNumber;
  final VoidCallback onCopy;
  final VoidCallback onShare;

  @override
  Widget build(BuildContext context) => Container(
        padding: const EdgeInsets.fromLTRB(16, 15, 10, 12),
        decoration: BoxDecoration(
          color: AppColors.surface,
          borderRadius: BorderRadius.circular(18),
          border:
              Border.all(color: AppColors.outline),
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text('Wallet number', style: Theme.of(context).textTheme.bodySmall),
            const SizedBox(height: 5),
            Row(
              children: [
                Expanded(
                  child: SelectableText(
                    walletNumber,
                    style: Theme.of(context).textTheme.titleMedium,
                  ),
                ),
                IconButton(
                  tooltip: 'Copy wallet number',
                  onPressed: onCopy,
                  icon: const Icon(Icons.copy_rounded),
                  color: AppColors.primary,
                ),
                IconButton(
                  tooltip: 'Share wallet number',
                  onPressed: onShare,
                  icon: const Icon(Icons.ios_share_rounded),
                  color: AppColors.primary,
                ),
              ],
            ),
          ],
        ),
      );
}
