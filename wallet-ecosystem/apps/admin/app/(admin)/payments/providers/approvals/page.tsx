'use client';

import { useState, useEffect, useCallback } from 'react';
import { useAuth } from '@/lib/auth/context';
import { PaymentApiClient } from '@/lib/api/payment';
import { ApprovalQueueTable } from '@/src/modules/payment/components/ApprovalQueueTable';
import type { ConfigDraft } from '@/lib/api/payment';

export default function ApprovalsPage() {
  const { authenticatedClient, hasPermission, user } = useAuth();
  const [drafts, setDrafts] = useState<ConfigDraft[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [refreshKey, setRefreshKey] = useState(0);

  const canApprove = hasPermission('payment.config.approve_high_risk');

  const loadDrafts = useCallback(async () => {
    if (!authenticatedClient) return;
    setLoading(true);
    setError(null);
    try {
      const client = new PaymentApiClient(authenticatedClient);
      const response = await client.getPendingPaymentApprovals();
      const records: unknown = response.data;
      setDrafts(Array.isArray(records) ? records as ConfigDraft[] : []);
      if (!Array.isArray(records)) setError('Approval queue returned an unexpected response. Refresh and try again.');
    } catch {
      setDrafts([]);
      setError('Failed to load payment configuration approvals.');
    } finally {
      setLoading(false);
    }
  }, [authenticatedClient]);

  useEffect(() => { void loadDrafts(); }, [loadDrafts, refreshKey]);

  if (!canApprove) {
    return <div className="p-6 text-destructive">Access denied.</div>;
  }

  const handleApprove = async (draftId: string) => {
    if (!authenticatedClient) return;
    await new PaymentApiClient(authenticatedClient).approvePaymentConfigDraft(draftId, crypto.randomUUID());
    await loadDrafts();
  };

  const handleDeny = async (draftId: string, _providerId: string, reason: string) => {
    if (!authenticatedClient) return;
    await new PaymentApiClient(authenticatedClient).rejectPaymentConfigDraft(draftId, reason);
    await loadDrafts();
  };

  return (
    <div className="p-6">
      <div className="mb-6 flex items-center justify-between gap-4">
        <div>
          <h1 className="text-2xl font-semibold">Payment Module Approval Queue</h1>
          <p className="mt-1 text-sm text-muted-foreground">Review payment module and provider account configuration changes. High-risk values are masked.</p>
        </div>
        <button type="button" onClick={() => setRefreshKey((key) => key + 1)} disabled={loading} className="rounded border px-3 py-2 text-sm disabled:opacity-50">
          {loading ? 'Refreshing…' : 'Refresh'}
        </button>
      </div>
      {error && <div role="alert" className="mb-4 rounded border border-destructive/30 p-3 text-sm text-destructive">{error} <button type="button" onClick={() => setRefreshKey((key) => key + 1)} className="ml-2 underline">Try again</button></div>}
      {loading ? <p aria-live="polite">Loading payment module requests…</p> : !error ? (
        <ApprovalQueueTable
          drafts={drafts}
          currentUserId={user?.id ?? ''}
          canApprove={canApprove}
          onApprove={(draftId) => handleApprove(draftId)}
          onDeny={handleDeny}
        />
      ) : null}
    </div>
  );
}
