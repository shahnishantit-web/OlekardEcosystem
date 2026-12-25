import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/intl.dart';
import '../transaction_providers.dart';
import '../../application/payment_detail_notifier.dart';
import '../widgets/payment_status_row.dart';
import '../../domain/entities/payment_status_rows.dart';
import '../../domain/entities/transaction.dart';
import '../widgets/domain_deep_link_tile.dart';
import '../../../../../core/security/screenshot_guard.dart';
import '../../../../../core/theme/design_tokens.dart';
import '../../../../../shared/widgets/amount_display.dart';
import '../../../../../shared/widgets/error_view.dart';
import '../../../../../shared/widgets/loading_shimmer.dart';
import '../../../../../core/router/payment_routes.dart';
import 'support_ticket_sheet.dart';

class TransactionDetailScreen extends ConsumerStatefulWidget {
  final String id;
  const TransactionDetailScreen({super.key, required this.id});

  @override
  ConsumerState<TransactionDetailScreen> createState() =>
      _TransactionDetailScreenState();
}

class _TransactionDetailScreenState
    extends ConsumerState<TransactionDetailScreen> {
  final _guard = ScreenshotGuard();

  @override
  void initState() {
    super.initState();
    _guard.enable();
  }

  @override
  void dispose() {
    _guard.disable();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final detailAsync = ref.watch(paymentDetailProvider(widget.id));

    return Scaffold(
      appBar: AppBar(title: const Text('Transaction Detail')),
      body: detailAsync.when(
        loading: () => Semantics(
          liveRegion: true,
          label: 'Loading...',
          child: const Padding(
            padding: EdgeInsets.all(AppSpacing.lg),
            child: ShimmerList(itemCount: 8),
          ),
        ),
        error: (e, _) => ErrorView(message: e.toString()),
        data: (state) => _buildBody(context, state),
      ),
    );
  }

  Widget _buildBody(BuildContext context, PaymentDetailState state) {
    if (state is PaymentDetailLoading) {
      return Semantics(
        liveRegion: true,
        label: 'Loading...',
        child: const Padding(
          padding: EdgeInsets.all(AppSpacing.lg),
          child: ShimmerList(itemCount: 8),
        ),
      );
    }
    if (state is PaymentDetailError) {
      return ErrorView(message: state.message);
    }
    if (state is PaymentDetailLoaded) {
      return _DetailContent(
        state: state,
        intentId: widget.id,
        onInitiateRefund: () => ref
            .read(paymentDetailProvider(widget.id).notifier)
            .initiateRefund(),
        onOpenSupport: () => ref
            .read(paymentDetailProvider(widget.id).notifier)
            .openSupportDraft(),
      );
    }
    if (state is PaymentDetailRefundConfirm) {
      return _RefundConfirmSheet(
        item: state.item,
        onSubmit: (reason) => ref
            .read(paymentDetailProvider(widget.id).notifier)
            .submitRefund(reason: reason),
        onCancel: () =>
            ref.read(paymentDetailProvider(widget.id).notifier).cancel(),
      );
    }
    if (state is PaymentDetailRefundSubmitting) {
      return const Center(child: CircularProgressIndicator());
    }
    if (state is PaymentDetailSupportDraft) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (!mounted) return;
        showModalBottomSheet<void>(
          context: context,
          isScrollControlled: true,
          builder: (_) => SupportTicketDraftSheet(
            paymentIntentId: state.item.id,
            prefilledSubject: state.item.displayTitle,
          ),
        ).then((_) {
          if (mounted) {
            ref.read(paymentDetailProvider(widget.id).notifier).cancel();
          }
        });
      });
      // Keep the detail content visible behind the sheet.
      return _DetailContent(
        state: PaymentDetailLoaded(
          item: state.item,
          statusRows: PaymentStatusRows.fromItem(state.item),
          deepLink: state.item.domainDeepLink,
        ),
        intentId: widget.id,
        onInitiateRefund: () => ref
            .read(paymentDetailProvider(widget.id).notifier)
            .initiateRefund(),
        onOpenSupport: () => ref
            .read(paymentDetailProvider(widget.id).notifier)
            .openSupportDraft(),
      );
    }
    if (state is PaymentDetailRefundSubmitted) {
      return Center(
        child: Column(
          mainAxisAlignment: MainAxisAlignment.center,
          children: [
            const Icon(Icons.check_circle, color: AppColors.success, size: 64),
            const SizedBox(height: AppSpacing.md),
            const Text('Refund requested', style: AppTypography.label),
            const SizedBox(height: AppSpacing.md),
            OutlinedButton(
              onPressed: () =>
                  ref.read(paymentDetailProvider(widget.id).notifier).cancel(),
              child: const Text('Done'),
            ),
          ],
        ),
      );
    }
    return const SizedBox.shrink();
  }
}

class _DetailContent extends StatelessWidget {
  final PaymentDetailLoaded state;
  final String intentId;
  final VoidCallback onInitiateRefund;
  final VoidCallback onOpenSupport;

  const _DetailContent({
    required this.state,
    required this.intentId,
    required this.onInitiateRefund,
    required this.onOpenSupport,
  });

  @override
  Widget build(BuildContext context) {
    final item = state.item;
    final rows = state.statusRows;

    return SingleChildScrollView(
      padding: const EdgeInsets.fromLTRB(16, 12, 16, 28),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Card(
            child: Padding(
              padding: const EdgeInsets.all(20),
              child: Column(
                children: [
                  CircleAvatar(
                    radius: 28,
                    backgroundColor:
                        AppColors.primaryLight,
                    child: Icon(_purposeIcon(item.purposeType),
                        color: AppColors.primary, size: 27),
                  ),
                  const SizedBox(height: 12),
                  Text(item.displayTitle,
                      textAlign: TextAlign.center,
                      style: Theme.of(context).textTheme.titleLarge),
                  const SizedBox(height: 4),
                  Text(DateFormat.yMMMMd().add_jm().format(item.createdAt),
                      textAlign: TextAlign.center,
                      style: Theme.of(context).textTheme.bodySmall),
                  const SizedBox(height: 14),
                  AmountDisplay(
                    amountMinorUnits: item.amountMinorUnits,
                    currencyCode: item.currencyCode,
                    style: AppTypography.amount.copyWith(
                      color: item.direction == PaymentDirection.credit
                          ? AppColors.success
                          : AppColors.onSurface,
                    ),
                  ),
                  const SizedBox(height: 10),
                  _PaymentStatusBadge(status: item.status),
                ],
              ),
            ),
          ),
          const SizedBox(height: 14),
          if (item.receiptAvailable || item.refundEligible) ...[
            Text('Available actions',
                style: Theme.of(context).textTheme.titleMedium),
            const SizedBox(height: 8),
            if (item.receiptAvailable)
              SizedBox(
                height: 48,
                child: OutlinedButton.icon(
                  icon: const Icon(Icons.receipt_outlined),
                  label: const Text('View Receipt'),
                  onPressed: () =>
                      context.push(PaymentRoutes.receiptRoute(intentId)),
                ),
              ),
            if (item.refundEligible) ...[
              const SizedBox(height: 8),
              SizedBox(
                height: 48,
                child: OutlinedButton.icon(
                  icon: const Icon(Icons.replay_outlined),
                  label: const Text('Request Refund'),
                  onPressed: onInitiateRefund,
                ),
              ),
            ],
            const SizedBox(height: 14),
          ],
          Card(
            child: Padding(
              padding: const EdgeInsets.fromLTRB(16, 12, 16, 12),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text('Transaction information',
                      style: Theme.of(context).textTheme.titleMedium),
                  const SizedBox(height: 6),
                  _Row('Reference', item.referenceNumber),
                  _Row('Type', _purposeLabel(item.purposeType)),
                  if (item.counterpartyName != null)
                    _Row('Counterparty', item.counterpartyName!),
                  if (item.description != null)
                    _Row('Description', item.description!),
                  if (item.maskedProviderReference != null)
                    _Row('Provider reference', item.maskedProviderReference!),
                  if (item.feeMinorUnits > 0)
                    _Row(
                      'Fee',
                      '${item.currencyCode} ${(item.feeMinorUnits / 100).toStringAsFixed(2)}',
                    ),
                ],
              ),
            ),
          ),
          const SizedBox(height: 14),
          Card(
            child: Padding(
              padding: const EdgeInsets.all(16),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text('Status details',
                      style: Theme.of(context).textTheme.titleMedium),
                  const SizedBox(height: 8),
                  PaymentStatusRow(label: 'Capture', value: rows.captureStatus),
                  PaymentStatusRow(
                      label: 'Accounting', value: rows.accountingStatus),
                  PaymentStatusRow(label: 'Service', value: rows.serviceStatus),
                  if (rows.refundStatus != null)
                    PaymentStatusRow(
                        label: 'Refund', value: rows.refundStatus!),
                ],
              ),
            ),
          ),
          if (state.deepLink != null) ...[
            const SizedBox(height: 14),
            DomainDeepLinkTile(deepLink: state.deepLink!),
          ],
          const SizedBox(height: AppSpacing.lg),
          SizedBox(
            height: 48,
            child: OutlinedButton.icon(
              icon: const Icon(Icons.support_agent_outlined),
              label: const Text('Get Support'),
              onPressed: onOpenSupport,
            ),
          ),
        ],
      ),
    );
  }
}

IconData _purposeIcon(PaymentPurposeType type) => switch (type) {
      PaymentPurposeType.fundingBankTransfer ||
      PaymentPurposeType.fundingAgentCashIn =>
        Icons.add_circle_outline,
      PaymentPurposeType.walletTransfer => Icons.send_outlined,
      PaymentPurposeType.withdrawal => Icons.account_balance_outlined,
      PaymentPurposeType.servicePayment ||
      PaymentPurposeType.billPayment =>
        Icons.receipt_long_outlined,
      PaymentPurposeType.merchantPayment => Icons.storefront_outlined,
      PaymentPurposeType.fxConversion => Icons.currency_exchange_rounded,
      PaymentPurposeType.refund => Icons.replay_outlined,
      PaymentPurposeType.reversal => Icons.undo_rounded,
      PaymentPurposeType.unknown => Icons.payments_outlined,
    };

String _purposeLabel(PaymentPurposeType type) => switch (type) {
      PaymentPurposeType.fundingBankTransfer => 'Bank deposit',
      PaymentPurposeType.fundingAgentCashIn => 'Agent cash-in',
      PaymentPurposeType.walletTransfer => 'Wallet transfer',
      PaymentPurposeType.withdrawal => 'Withdrawal',
      PaymentPurposeType.servicePayment => 'Service payment',
      PaymentPurposeType.billPayment => 'Bill payment',
      PaymentPurposeType.merchantPayment => 'Merchant payment',
      PaymentPurposeType.fxConversion => 'Currency conversion',
      PaymentPurposeType.refund => 'Refund',
      PaymentPurposeType.reversal => 'Reversal',
      PaymentPurposeType.unknown => 'Payment',
    };

class _PaymentStatusBadge extends StatelessWidget {
  const _PaymentStatusBadge({required this.status});
  final PaymentStatus status;

  @override
  Widget build(BuildContext context) {
    final (label, color, background) = switch (status) {
      PaymentStatus.pending => (
          'Pending',
          AppColors.warning,
          AppColors.warningBg
        ),
      PaymentStatus.processing => (
          'Processing',
          AppColors.info,
          AppColors.infoBg
        ),
      PaymentStatus.completed => (
          'Completed',
          AppColors.success,
          AppColors.successBg
        ),
      PaymentStatus.failed => ('Failed', AppColors.error, AppColors.errorBg),
      PaymentStatus.reversed => (
          'Reversed',
          AppColors.textSecondary,
          AppColors.alternateSurface
        ),
      PaymentStatus.cancelled => (
          'Cancelled',
          AppColors.textSecondary,
          AppColors.alternateSurface
        ),
    };
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
      decoration: BoxDecoration(
        color: background,
        borderRadius: BorderRadius.circular(24),
      ),
      child: Text(label,
          style: Theme.of(context)
              .textTheme
              .labelMedium
              ?.copyWith(color: color, fontWeight: FontWeight.w700)),
    );
  }
}

class _Row extends StatelessWidget {
  final String label;
  final String value;
  const _Row(this.label, this.value);

  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.symmetric(vertical: AppSpacing.sm),
        child: Row(
          mainAxisAlignment: MainAxisAlignment.spaceBetween,
          children: [
            Text(label, style: Theme.of(context).textTheme.bodySmall),
            Flexible(
              child: Text(value,
                  style: AppTypography.label, textAlign: TextAlign.end),
            ),
          ],
        ),
      );
}

class _RefundConfirmSheet extends StatefulWidget {
  final dynamic item;
  final void Function(String reason) onSubmit;
  final VoidCallback onCancel;

  const _RefundConfirmSheet({
    required this.item,
    required this.onSubmit,
    required this.onCancel,
  });

  @override
  State<_RefundConfirmSheet> createState() => _RefundConfirmSheetState();
}

class _RefundConfirmSheetState extends State<_RefundConfirmSheet> {
  final _reasonController = TextEditingController();

  @override
  void dispose() {
    _reasonController.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.all(AppSpacing.lg),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          const Text('Request Refund', style: AppTypography.label),
          const SizedBox(height: AppSpacing.md),
          TextField(
            controller: _reasonController,
            decoration: const InputDecoration(
              labelText: 'Reason for refund',
              border: OutlineInputBorder(),
            ),
            maxLines: 3,
          ),
          const SizedBox(height: AppSpacing.lg),
          SizedBox(
            height: 44,
            child: ElevatedButton(
              onPressed: () {
                if (_reasonController.text.isNotEmpty) {
                  widget.onSubmit(_reasonController.text);
                }
              },
              child: const Text('Submit Refund Request'),
            ),
          ),
          const SizedBox(height: AppSpacing.sm),
          TextButton(
            onPressed: widget.onCancel,
            child: const Text('Cancel'),
          ),
        ],
      ),
    );
  }
}
