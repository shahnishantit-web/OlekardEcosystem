import type { Metadata } from 'next';
import { KycReviewPage } from '@/src/modules/kyc/pages/kyc-review';

export const metadata: Metadata = {
  title: 'KYC Review Queue — OleKard Admin',
};

export default function KycQueueRoute({ searchParams }: { searchParams?: { user_id?: string | string[] } }) {
  const rawUserId = searchParams?.user_id;
  const userId = Array.isArray(rawUserId) ? rawUserId[0] : rawUserId;
  return <KycReviewPage {...(userId ? { userId } : {})} />;
}
