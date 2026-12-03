import '../../../wallet/domain/entities/wallet.dart';
import '../../../transactions/domain/entities/transaction.dart';

class HomeSummary {
  final Wallet? primaryWallet;
  final bool walletPending;
  final List<Transaction> recentTransactions;
  final int unreadNotificationCount;

  const HomeSummary({
    required this.primaryWallet,
    this.walletPending = false,
    required this.recentTransactions,
    required this.unreadNotificationCount,
  });
}
