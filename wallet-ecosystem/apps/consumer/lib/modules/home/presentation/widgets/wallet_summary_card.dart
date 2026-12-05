import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import '../../../../core/theme/design_tokens.dart';
import '../../../../shared/widgets/amount_display.dart';
import '../home_providers.dart';
import '../../../wallet/domain/entities/wallet.dart';

class WalletSummaryCard extends ConsumerWidget {
  final Wallet wallet;

  const WalletSummaryCard({super.key, required this.wallet});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final visible = ref.watch(balanceVisibleProvider);

    return Container(
      padding: const EdgeInsets.all(AppSpacing.lg),
      decoration: BoxDecoration(
        color: const Color(0xFF123E83),
        borderRadius: BorderRadius.circular(22),
        gradient: const LinearGradient(
          colors: [Color(0xFF1D4ED8), Color(0xFF123E83), Color(0xFF0B347C)],
          begin: Alignment.topLeft,
          end: Alignment.bottomRight,
        ),
      ),
      child: Padding(
        padding: EdgeInsets.zero,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                Text(
                  'Available balance',
                  style: AppTypography.label.copyWith(color: Colors.white70),
                ),
                // 44dp minimum touch target
                SizedBox(
                  width: 44,
                  height: 44,
                  child: IconButton(
                    padding: EdgeInsets.zero,
                    icon: Icon(
                      visible
                          ? Icons.visibility_outlined
                          : Icons.visibility_off_outlined,
                      color: Colors.white,
                    ),
                    tooltip: visible ? 'Hide balance' : 'Show balance',
                    onPressed: () => ref
                        .read(balanceVisibleProvider.notifier)
                        .state = !visible,
                  ),
                ),
              ],
            ),
            const SizedBox(height: AppSpacing.xs),
            if (visible)
              AmountDisplay(
                amountMinorUnits: wallet.balanceMinorUnits,
                currencyCode: wallet.currencyCode,
                style: AppTypography.amount.copyWith(color: Colors.white),
              )
            else
              Text(
                '••••••',
                style: AppTypography.amount.copyWith(color: Colors.white),
              ),
            const SizedBox(height: AppSpacing.xs),
            Row(
              children: [
                Expanded(
                  child: Text(
                    '${wallet.currencyCode} wallet',
                    style: AppTypography.caption.copyWith(
                      color: Colors.white70,
                    ),
                  ),
                ),
                TextButton(
                  onPressed: () => context.push('/wallet/currencies'),
                  style: TextButton.styleFrom(
                    foregroundColor: Colors.white,
                    padding: const EdgeInsets.symmetric(horizontal: 8),
                    minimumSize: const Size(48, 40),
                  ),
                  child: const Text('View wallets'),
                ),
              ],
            ),
            const SizedBox(height: AppSpacing.xs),
            Container(height: 1, color: Colors.white.withValues(alpha: .2)),
            const SizedBox(height: AppSpacing.sm),
            Row(
              children: [
                _WalletQuickAction(
                  icon: Icons.add_rounded,
                  label: 'Add money',
                  onTap: () => context.push('/add-money'),
                ),
                _WalletQuickAction(
                  icon: Icons.north_east_rounded,
                  label: 'Send',
                  onTap: () => context.push('/send'),
                ),
                _WalletQuickAction(
                  icon: Icons.qr_code_2_rounded,
                  label: 'Pay',
                  onTap: () => context.push('/services'),
                ),
                _WalletQuickAction(
                  icon: Icons.south_west_rounded,
                  label: 'Receive',
                  onTap: () => context.push('/receive'),
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }
}

class _WalletQuickAction extends StatelessWidget {
  const _WalletQuickAction({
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
            borderRadius: BorderRadius.circular(AppRadii.tile),
            child: Padding(
              padding: const EdgeInsets.symmetric(vertical: AppSpacing.xs),
              child: Column(
                children: [
                  Container(
                    width: 38,
                    height: 38,
                    decoration: BoxDecoration(
                      color: Colors.white.withValues(alpha: .14),
                      shape: BoxShape.circle,
                    ),
                    child: Icon(icon, size: 20, color: Colors.white),
                  ),
                  const SizedBox(height: AppSpacing.xs),
                  Text(
                    label,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    textAlign: TextAlign.center,
                    style: AppTypography.caption.copyWith(
                      color: Colors.white,
                      fontWeight: FontWeight.w600,
                    ),
                  ),
                ],
              ),
            ),
          ),
        ),
      );
}
