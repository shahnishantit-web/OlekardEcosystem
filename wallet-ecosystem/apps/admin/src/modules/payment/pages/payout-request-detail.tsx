'use client';

import { useCallback, useEffect, useState } from 'react';
import Link from 'next/link';
import { PageContainer } from '@/components/layout/PageContainer';
import { PageHeader } from '@/components/layout/PageHeader';
import { LoadingState } from '@/components/ui/LoadingState';
import { ErrorState } from '@/components/ui/ErrorState';
import { Card } from '@/components/ui/Card';
import { useAuth } from '@/lib/auth/context';
import { PaymentApiClient, type PayoutRequestSummary } from '@/lib/api/payment';
import { PayoutStatusBadge } from '../components/PayoutStatusBadge';
import { CurrencyAmount } from '../components/CurrencyAmount';

interface Props { id: string }
interface PayableBalance { payable_minor: number; custody_balance_minor: number; confirmed_refunds_minor: number; open_dispute_holds_minor: number; existing_reservations_minor: number; currency_code: string }

export function PayoutRequestDetailPage({ id }: Props) {
  const { authenticatedClient, hasPermission, user } = useAuth();
  const [payout, setPayout] = useState<PayoutRequestSummary | null>(null);
  const [balance, setBalance] = useState<PayableBalance | null>(null);
  const [amount, setAmount] = useState('');
  const [isLoading, setIsLoading] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [message, setMessage] = useState<string | null>(null);

  const load = useCallback(async () => {
    if (!authenticatedClient) return;
    setIsLoading(true); setError(null);
    try {
      const client = new PaymentApiClient(authenticatedClient);
      const [request, currentBalance] = await Promise.all([client.getPayoutRequest(id), client.getPayoutBalance(id)]);
      setPayout(request.data as unknown as PayoutRequestSummary);
      setBalance(currentBalance.data);
      setAmount(String(currentBalance.data.payable_minor));
    } catch { setError('Failed to load payout request and current payable balance.'); }
    finally { setIsLoading(false); }
  }, [authenticatedClient, id]);
  useEffect(() => { void load(); }, [load]);

  const createReservation = async () => {
    if (!authenticatedClient) return;
    setBusy(true); setError(null); setMessage(null);
    try { await new PaymentApiClient(authenticatedClient).reservePayout(id, Number(amount), crypto.randomUUID()); setMessage('Reservation submitted. A different authorised user must approve it.'); await load(); }
    catch (e) { setError(e instanceof Error ? e.message : 'Unable to create payout reservation.'); }
    finally { setBusy(false); }
  };
  const approveReservation = async () => {
    if (!authenticatedClient) return;
    setBusy(true); setError(null); setMessage(null);
    try { await new PaymentApiClient(authenticatedClient).approvePayoutReservation(id, crypto.randomUUID()); setMessage('Reservation approved. Payout execution remains gated pending settlement policy and provider integration.'); await load(); }
    catch (e) { setError(e instanceof Error ? e.message : 'Unable to approve the reservation.'); }
    finally { setBusy(false); }
  };

  if (!hasPermission('payment.payout.view')) return <PageContainer><div role="alert" className="py-16 text-center text-sm text-text-secondary">You do not have permission to view payout requests.</div></PageContainer>;
  return <PageContainer>
    <PageHeader title="Payout Request Detail" actions={<div className="flex gap-3"><button type="button" onClick={() => void load()} className="text-sm text-blue-600 hover:underline">Refresh</button><Link href="/payments/finance/payouts" className="text-sm text-blue-600 hover:underline">Back to list</Link></div>} />
    {isLoading && <LoadingState label="Loading payout detail…" />}
    {error && <ErrorState message={error} onRetry={() => void load()} />}
    {message && <p role="status" className="mb-4 rounded border border-blue-200 bg-blue-50 p-3 text-sm text-blue-800">{message}</p>}
    {!isLoading && !error && payout && <div className="space-y-4">
      <Card semanticLabel="Payout request detail"><dl className="grid grid-cols-2 gap-4 text-sm sm:grid-cols-3">
        <div><dt className="text-xs font-medium uppercase text-text-secondary">Status</dt><dd className="mt-1"><PayoutStatusBadge status={payout.status} /></dd></div>
        <div><dt className="text-xs font-medium uppercase text-text-secondary">Purpose</dt><dd className="mt-1 text-text-primary">{payout.purpose_type}</dd></div>
        <div><dt className="text-xs font-medium uppercase text-text-secondary">Amount</dt><dd className="mt-1">{payout.computed_payable_minor != null ? <CurrencyAmount amountMinor={payout.computed_payable_minor} currency={payout.currency_code} /> : '—'}</dd></div>
        <div><dt className="text-xs font-medium uppercase text-text-secondary">Beneficiary</dt><dd className="mt-1 break-all font-mono text-xs">{payout.beneficiary_id}</dd></div>
        <div><dt className="text-xs font-medium uppercase text-text-secondary">Fund reference</dt><dd className="mt-1 break-all font-mono text-xs">{payout.fund_reference_id}</dd></div>
        <div><dt className="text-xs font-medium uppercase text-text-secondary">Organisation</dt><dd className="mt-1 break-all text-xs">{payout.organisation_id}</dd></div>
        <div><dt className="text-xs font-medium uppercase text-text-secondary">Created</dt><dd className="mt-1 text-text-secondary">{new Date(payout.created_at).toLocaleString()}</dd></div>
      </dl></Card>
      {balance && <Card semanticLabel="Payout reservation"><h2 className="font-medium">Reservation</h2><dl className="mt-3 grid grid-cols-2 gap-3 text-sm sm:grid-cols-3"><div><dt className="text-xs text-text-secondary">Custody balance</dt><dd><CurrencyAmount amountMinor={balance.custody_balance_minor} currency={balance.currency_code} /></dd></div><div><dt className="text-xs text-text-secondary">Reserved</dt><dd><CurrencyAmount amountMinor={balance.existing_reservations_minor} currency={balance.currency_code} /></dd></div><div><dt className="text-xs text-text-secondary">Payable now</dt><dd className="font-semibold"><CurrencyAmount amountMinor={balance.payable_minor} currency={balance.currency_code} /></dd></div></dl>
        {payout.reservation && <p className="mt-3 text-sm text-text-secondary">Reservation status: {payout.reservation.status}; expires {new Date(payout.reservation.expires_at).toLocaleString()}.</p>}
        {payout.status === 'awaiting_approval' && hasPermission('payment.payout.initiate') && <div className="mt-4 flex flex-wrap items-end gap-3"><label className="text-sm">Reserve amount (minor units)<input type="number" min={1} max={balance.payable_minor} value={amount} onChange={e => setAmount(e.target.value)} className="mt-1 block rounded border px-3 py-2" /></label><button type="button" disabled={busy || Number(amount) < 1 || Number(amount) > balance.payable_minor} onClick={() => void createReservation()} className="rounded bg-blue-600 px-4 py-2 text-sm text-white disabled:opacity-50">{busy ? 'Submitting…' : 'Create reservation'}</button></div>}
        {payout.status === 'reserved' && hasPermission('payment.payout.approve') && <button type="button" disabled={busy || payout.reservation?.maker_id === user?.id} title={payout.reservation?.maker_id === user?.id ? 'Maker cannot approve their own reservation' : undefined} onClick={() => void approveReservation()} className="mt-4 rounded bg-blue-600 px-4 py-2 text-sm text-white disabled:opacity-50">{busy ? 'Approving…' : 'Approve reservation'}</button>}
      </Card>}
      <Card semanticLabel="Payout execution status"><h2 className="font-medium">Execution and settlement</h2><p className="mt-2 text-sm text-text-secondary">Bank execution and settlement confirmation are disabled until payout provider contracts, settlement policy and ledger controls are approved. No funds are moved from this screen.</p><button type="button" disabled title="Settlement policy and bank execution integration are not configured" className="mt-3 rounded border px-4 py-2 text-sm text-text-secondary disabled:opacity-60">Execution unavailable</button></Card>
    </div>}
  </PageContainer>;
}
