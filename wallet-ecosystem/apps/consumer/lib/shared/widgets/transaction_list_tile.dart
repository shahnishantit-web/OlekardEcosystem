import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import '../../modules/transactions/domain/entities/transaction.dart';
import '../../core/theme/design_tokens.dart';
import 'amount_display.dart';

class TransactionListTile extends StatelessWidget {
  final PaymentHistoryItem tx;

  const TransactionListTile({super.key, required this.tx});

  @override
  Widget build(BuildContext context) {
    final isCredit = tx.direction == PaymentDirection.credit;
    return Semantics(
      label: '${tx.displayTitle}, '
          '${tx.amountMinorUnits} ${tx.currencyCode}, '
          '${tx.status.name}',
      child: ListTile(
        minVerticalPadding: 0,
        minTileHeight: 76,
        contentPadding: const EdgeInsets.symmetric(
          horizontal: AppSpacing.md,
          vertical: AppSpacing.sm,
        ),
        leading: CircleAvatar(
          radius: 23,
          backgroundColor: AppColors.primaryLight,
          child: Icon(_typeIcon(tx.purposeType),
              color: AppColors.primary, size: 20),
        ),
        title: Text(
          tx.displayTitle,
          style: AppTypography.label,
          maxLines: 2,
          overflow: TextOverflow.ellipsis,
        ),
        subtitle: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          mainAxisSize: MainAxisSize.min,
          children: [
            Text(
              DateFormat.yMMMd().format(tx.createdAt),
              style: Theme.of(context).textTheme.bodySmall,
            ),
            const SizedBox(height: 3),
            _StatusChip(status: tx.status),
          ],
        ),
        trailing: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 112),
          child: FittedBox(
            fit: BoxFit.scaleDown,
            alignment: Alignment.centerRight,
            child: AmountDisplay(
              amountMinorUnits: tx.amountMinorUnits,
              currencyCode: tx.currencyCode,
              style: AppTypography.label.copyWith(
                color: isCredit
                    ? AppColors.success
                    : AppColors.onSurface,
              ),
            ),
          ),
        ),
      ),
    );
  }

  static IconData _typeIcon(PaymentPurposeType type) => switch (type) {
        PaymentPurposeType.fundingBankTransfer ||
        PaymentPurposeType.fundingAgentCashIn =>
          Icons.add_circle_outline,
        PaymentPurposeType.walletTransfer => Icons.send_outlined,
        PaymentPurposeType.withdrawal => Icons.money_off,
        PaymentPurposeType.servicePayment ||
        PaymentPurposeType.billPayment =>
          Icons.receipt_outlined,
        PaymentPurposeType.merchantPayment => Icons.storefront_outlined,
        PaymentPurposeType.fxConversion => Icons.currency_exchange,
        PaymentPurposeType.refund => Icons.replay_outlined,
        PaymentPurposeType.reversal => Icons.undo_outlined,
        PaymentPurposeType.unknown => Icons.help_outline,
      };
}

class _StatusChip extends StatelessWidget {
  final PaymentStatus status;

  const _StatusChip({required this.status});

  @override
  Widget build(BuildContext context) {
    final (label, color) = switch (status) {
      PaymentStatus.pending => ('Pending', AppColors.warning),
      PaymentStatus.processing => ('Processing', AppColors.info),
      PaymentStatus.completed => ('Completed', AppColors.success),
      PaymentStatus.failed => ('Failed', AppColors.error),
      PaymentStatus.reversed => (
          'Reversed',
          AppColors.textSecondary
        ),
      PaymentStatus.cancelled => (
          'Cancelled',
          AppColors.textSecondary
        ),
    };

    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 2),
      decoration: BoxDecoration(
        color: color.withValues(alpha: 0.1),
        borderRadius: BorderRadius.circular(20),
      ),
      child: Text(label,
          style: TextStyle(
              fontSize: 11, fontWeight: FontWeight.w600, color: color)),
    );
  }
}
