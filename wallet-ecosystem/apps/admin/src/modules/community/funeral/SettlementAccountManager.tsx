'use client';

import { useCallback, useEffect, useState } from 'react';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { useAuth } from '@/lib/auth/context';

type Beneficiary = {
  id: string;
  organisation_id: string;
  account_type: 'bank_account' | 'mobile_money' | 'wallet';
  account_holder_name: string;
  bank_name: string | null;
  currency_code: string;
  status: 'pending_verification' | 'verified' | 'suspended' | 'rejected';
  verification_reference: string | null;
};

type Props = { organisationId: string; onChanged: () => Promise<void> };
const API = '/api/v1/admin/payment/payout/beneficiaries';

export function SettlementAccountManager({ organisationId, onChanged }: Props) {
  const { authenticatedClient, hasPermission } = useAuth();
  const canView = hasPermission('payment.payout.view');
  const canManage = hasPermission('payment.payout.manage_beneficiaries');
  const [items, setItems] = useState<Beneficiary[]>([]);
  const [loading, setLoading] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const [accountType, setAccountType] = useState<Beneficiary['account_type']>('bank_account');
  const [accountNumber, setAccountNumber] = useState('');
  const [accountHolderName, setAccountHolderName] = useState('');
  const [currencyCode, setCurrencyCode] = useState('BWP');
  const [bankCode, setBankCode] = useState('');
  const [bankName, setBankName] = useState('');
  const [verificationReference, setVerificationReference] = useState('');

  const load = useCallback(async () => {
    if (!authenticatedClient || !canView || !organisationId) { setItems([]); return; }
    setLoading(true);
    setError('');
    try {
      const response = await authenticatedClient.get<Beneficiary[]>(`${API}?organisation_id=${encodeURIComponent(organisationId)}&per_page=100`);
      setItems(response.data ?? []);
    } catch {
      setError('Could not load settlement accounts. Check your payment beneficiary access and retry.');
    } finally { setLoading(false); }
  }, [authenticatedClient, canView, organisationId]);

  useEffect(() => { void load(); }, [load]);

  const register = async (event: React.FormEvent) => {
    event.preventDefault();
    if (!authenticatedClient || !canManage) return;
    setBusy(true); setError(''); setNotice('');
    try {
      await authenticatedClient.post(API, {
        organisation_id: organisationId,
        account_type: accountType,
        account_number: accountNumber.trim(),
        account_holder_name: accountHolderName.trim(),
        currency_code: currencyCode.trim().toUpperCase(),
        ...(bankCode.trim() ? { bank_code: bankCode.trim() } : {}),
        ...(bankName.trim() ? { bank_name: bankName.trim() } : {}),
      }, { idempotencyKey: crypto.randomUUID() });
      setAccountNumber(''); setAccountHolderName(''); setBankCode(''); setBankName('');
      setNotice('Settlement account registered as pending verification. Verify the organisation account before using it for a collection.');
      await load();
      await onChanged();
    } catch (cause) {
      const response = cause as { error?: { message?: string }; message?: string };
      setError(response.error?.message ?? response.message ?? 'Could not register the settlement account.');
    } finally { setBusy(false); }
  };

  const verify = async (item: Beneficiary) => {
    if (!authenticatedClient || !canManage || !verificationReference.trim()) return;
    setBusy(true); setError(''); setNotice('');
    try {
      await authenticatedClient.post(`${API}/${encodeURIComponent(item.id)}/verify`, {
        verification_reference: verificationReference.trim(),
      }, { idempotencyKey: crypto.randomUUID() });
      setVerificationReference('');
      setNotice('Settlement account verified. It is now eligible for this organisation’s collection dropdown.');
      await load();
      await onChanged();
    } catch (cause) {
      const response = cause as { error?: { message?: string }; message?: string };
      setError(response.error?.message ?? response.message ?? 'Could not verify the settlement account.');
    } finally { setBusy(false); }
  };

  return <Card className="mb-4">
    <h3 className="text-base font-semibold">Organisation settlement accounts</h3>
    <p className="mt-1 text-sm text-text-secondary">Register the organisation’s approved settlement destination here. Only verified accounts appear in the collection form. Account numbers are not shown after registration.</p>
    {!canView && <p className="mt-3 text-sm text-amber-800">Your account needs <code>payment.payout.view</code> to see settlement-account status.</p>}
    {canView && <div className="mt-3 space-y-2" aria-live="polite">
      {loading && <p className="text-sm text-text-secondary">Loading settlement accounts…</p>}
      {!loading && items.length === 0 && <p className="text-sm text-text-secondary">No settlement accounts are registered for this organisation yet.</p>}
      {items.map((item) => <div key={item.id} className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-border p-3 text-sm">
        <div><p className="font-medium">{item.account_holder_name} · {item.currency_code}</p><p className="text-text-secondary">{item.account_type.replaceAll('_', ' ')}{item.bank_name !== null && item.bank_name !== '' ? ` · ${item.bank_name}` : ''} · <span className="capitalize">{item.status.replaceAll('_', ' ')}</span></p>{item.verification_reference !== null && item.verification_reference !== '' && <p className="text-xs text-text-secondary">Verification reference: {item.verification_reference}</p>}</div>
        {item.status === 'pending_verification' && canManage && <div className="flex flex-wrap items-center gap-2"><label className="sr-only" htmlFor={`settlement-verification-${item.id}`}>Verification reference for {item.account_holder_name}</label><input id={`settlement-verification-${item.id}`} className="min-w-56 rounded-md border border-border bg-surface px-3 py-2" maxLength={200} value={verificationReference} onChange={(event) => setVerificationReference(event.target.value)} placeholder="Verification reference" /><Button variant="secondary" disabled={busy || !verificationReference.trim()} onClick={() => void verify(item)}>Verify account</Button></div>}
      </div>)}
    </div>}
    {canManage && <form className="mt-4 grid gap-3 border-t border-border pt-4 sm:grid-cols-2 lg:grid-cols-4" onSubmit={(event) => void register(event)}>
      <label className="text-sm font-medium">Account type<select className="mt-1 w-full rounded-md border border-border bg-surface px-3 py-2" value={accountType} onChange={(event) => setAccountType(event.target.value as Beneficiary['account_type'])}><option value="bank_account">Bank account</option><option value="mobile_money">Mobile money</option><option value="wallet">OleKard wallet</option></select></label>
      <label className="text-sm font-medium">Account holder name<input className="mt-1 w-full rounded-md border border-border bg-surface px-3 py-2" required minLength={2} maxLength={200} value={accountHolderName} onChange={(event) => setAccountHolderName(event.target.value)} /></label>
      <label className="text-sm font-medium">Account number / destination<input className="mt-1 w-full rounded-md border border-border bg-surface px-3 py-2" required minLength={4} maxLength={200} autoComplete="off" value={accountNumber} onChange={(event) => setAccountNumber(event.target.value)} /></label>
      <label className="text-sm font-medium">Currency<input className="mt-1 w-full rounded-md border border-border bg-surface px-3 py-2 uppercase" required minLength={3} maxLength={3} value={currencyCode} onChange={(event) => setCurrencyCode(event.target.value)} /></label>
      {accountType === 'bank_account' && <>
        <label className="text-sm font-medium">Bank name<input className="mt-1 w-full rounded-md border border-border bg-surface px-3 py-2" maxLength={200} value={bankName} onChange={(event) => setBankName(event.target.value)} /></label>
        <label className="text-sm font-medium">Bank code<input className="mt-1 w-full rounded-md border border-border bg-surface px-3 py-2" maxLength={50} value={bankCode} onChange={(event) => setBankCode(event.target.value)} /></label>
      </>}
      <div className="flex items-end"><Button variant="primary" disabled={busy || !organisationId}>Register settlement account</Button></div>
    </form>}
    {error && <p className="mt-3 text-sm text-red-700" role="alert">{error}</p>}
    {notice && <p className="mt-3 text-sm text-emerald-700" role="status">{notice}</p>}
  </Card>;
}
