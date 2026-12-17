'use client';

import { useCallback, useEffect, useState } from 'react';
import Link from 'next/link';
import { PageContainer } from '@/components/layout/PageContainer';
import { PageHeader } from '@/components/layout/PageHeader';
import { Card } from '@/components/ui/Card';
import { Button } from '@/components/ui/Button';
import { useAuth } from '@/lib/auth/context';

type Approval = {
  approval_id: string;
  application_id: string;
  maker_id: string;
  applicant_name: string;
  phone_masked: string;
  agent_type: string;
  application_status: string;
  kyc_result: string | null;
  requested_at: string;
  expires_at: string | null;
};

export function AgentApprovalQueuePage() {
  const { authenticatedClient, hasPermission = () => false, user } = useAuth();
  const [items, setItems] = useState<Approval[]>([]);
  const [busy, setBusy] = useState<string | null>(null);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');

  const load = useCallback(async () => {
    if (!authenticatedClient || !hasPermission('adminapp.agents.approve')) return;
    setError('');
    try {
      const response = await authenticatedClient.get<{ data: Approval[] }>('/v1/admin-app/agent-approval-requests?per_page=100');
      setItems(response.data.data ?? []);
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'Could not load pending Agent approvals.');
    }
  }, [authenticatedClient, hasPermission]);

  useEffect(() => { void load(); }, [load]);

  async function resolve(item: Approval, decision: 'approve' | 'reject') {
    if (!authenticatedClient) return;
    if (item.maker_id === user?.id) { setError('The person who requested approval cannot act as its checker.'); return; }
    const reason = decision === 'reject' ? window.prompt('Reason for rejecting this Agent application:')?.trim() : undefined;
    if (decision === 'reject' && !reason) return;
    setBusy(item.approval_id); setError(''); setNotice('');
    try {
      await authenticatedClient.post(`/v1/admin-app/approvals/${encodeURIComponent(item.approval_id)}/${decision}`, decision === 'reject' ? { reason } : {}, { idempotencyKey: crypto.randomUUID() });
      setNotice(decision === 'approve' ? `${item.applicant_name} was approved. They can sign in to Agent services.` : `${item.applicant_name}'s application was rejected.`);
      await load();
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'The approval decision could not be completed. Refresh and check its status.');
    } finally { setBusy(null); }
  }

  return <PageContainer>
    <PageHeader title="Agent Approval Queue" />
    <p className="mb-4 text-sm text-text-secondary">A second authorized Admin must approve or reject each application. Open Agent Management to review application status and identity checks.</p>
    <div className="mb-4 flex gap-2"><Link href="/agents" className="rounded border border-border px-3 py-2 text-sm">Agent Management</Link><Button variant="secondary" disabled={busy !== null} onClick={() => void load()}>Refresh queue</Button></div>
    {notice && <p role="status" className="mb-4 rounded border border-green-200 bg-green-50 p-3 text-sm text-green-900">{notice}</p>}
    {error && <p role="alert" className="mb-4 rounded border border-red-200 bg-red-50 p-3 text-sm text-red-900">{error}</p>}
    {!hasPermission('adminapp.agents.approve') ? <Card className="p-5">Your Admin account needs Agent approval permission to review this queue.</Card> : items.length === 0 ? <Card className="p-5">There are no pending Agent approval requests.</Card> : <div className="space-y-3">{items.map(item => <Card key={item.approval_id} className="flex flex-wrap items-center justify-between gap-4 p-4"><div><h2 className="font-semibold">{item.applicant_name}</h2><p className="text-sm text-text-secondary">{item.phone_masked} · {item.agent_type} · application {item.application_id}</p><p className="text-xs text-text-secondary">Status: {item.application_status.replaceAll('_', ' ')} · KYC: {item.kyc_result ?? 'not started'} · requested {new Date(item.requested_at).toLocaleString()}</p>{item.maker_id === user?.id && <p className="mt-1 text-xs text-amber-800">You submitted this request and cannot check it.</p>}</div><div className="flex gap-2"><Button variant="secondary" disabled={busy !== null || item.maker_id === user?.id} onClick={() => void resolve(item, 'reject')}>Reject</Button><Button disabled={busy !== null || item.maker_id === user?.id} loading={busy === item.approval_id} onClick={() => void resolve(item, 'approve')}>Approve Agent</Button></div></Card>)}</div>}
  </PageContainer>;
}
