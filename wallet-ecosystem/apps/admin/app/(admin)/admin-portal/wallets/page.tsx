import type { Metadata } from 'next';
import { WalletManagementPage } from '@/src/modules/wallets/pages/wallet-management';

export const metadata: Metadata = {
  title: 'Wallet Management — OleKard Admin',
};

export default function AdminWalletsRoute({ searchParams }: { searchParams?: { user_id?: string | string[] } }) {
  const rawUserId = searchParams?.user_id;
  const userId = Array.isArray(rawUserId) ? rawUserId[0] : rawUserId;
  return <WalletManagementPage {...(userId ? { userId } : {})} />;
}
