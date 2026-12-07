import type { Metadata } from 'next';
import { TransactionManagementPage } from '@/src/modules/transactions/pages/transaction-management';

export const metadata: Metadata = {
  title: 'Transaction Management — OleKard Admin',
};

export default function AdminTransactionsRoute({ searchParams }: { searchParams?: { user_id?: string | string[] } }) {
  const rawUserId = searchParams?.user_id;
  const userId = Array.isArray(rawUserId) ? rawUserId[0] : rawUserId;
  return <TransactionManagementPage {...(userId ? { userId } : {})} />;
}
