'use client';

import { useCallback, useEffect, useState } from 'react';
import Link from 'next/link';
import { useAuth } from '@/lib/auth/context';
import { buildBanksApi, type IntegrationAccount } from '@/lib/api/payments/banks';

export default function AccountDetailPage({ params }: { params: { id: string; accountId: string } }) {
  const { authenticatedClient, hasPermission } = useAuth();
  const [account, setAccount] = useState<IntegrationAccount | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [saved, setSaved] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);
  const [currencies, setCurrencies] = useState('');
  const [methods, setMethods] = useState('');
  const [modules, setModules] = useState('');
  const [purposes, setPurposes] = useState('');
  const [minimum, setMinimum] = useState('0');
  const [maximum, setMaximum] = useState('');
  const [secretRole, setSecretRole] = useState('callback');
  const [secretKeyName, setSecretKeyName] = useState('');
  const [rotationReason, setRotationReason] = useState('');
  const [busy, setBusy] = useState(false);
  const [refresh, setRefresh] = useState(0);
  const load = useCallback(async () => {
    if (!authenticatedClient) return;
    setError(null);
    try { const response = await buildBanksApi(authenticatedClient).getAccount(params.id, params.accountId); const value = response.data; setAccount(value); setCurrencies(value.supported_currencies?.join(', ') ?? ''); setMethods(value.supported_payment_methods?.join(', ') ?? ''); setModules(value.enabled_modules?.join(', ') ?? ''); setPurposes(value.enabled_purpose_types?.join(', ') ?? ''); setMinimum(String(value.min_amount_minor ?? 0)); setMaximum(String(value.max_amount_minor ?? '')); }
    catch (e) { setError(e instanceof Error ? e.message : 'Unable to load account.'); }
  }, [authenticatedClient, params.id, params.accountId]);
  useEffect(() => { void load(); }, [load, refresh]);

  const transition = async (action: string) => {
    if (!authenticatedClient) return;
    const reason = window.prompt(`Enter the operational reason for ${action.replaceAll('_', ' ')}:`);
    if (!reason?.trim()) return;
    setBusy(true); setError(null);
    try { await buildBanksApi(authenticatedClient).transition(params.id, params.accountId, action, { reason: reason.trim() }, crypto.randomUUID()); setRefresh(x => x + 1); }
    catch (e) { setError(e instanceof Error ? e.message : 'Lifecycle action was rejected. Check required evidence and the account status.'); }
    finally { setBusy(false); }
  };

  const saveConfiguration = async (event: React.FormEvent) => {
    event.preventDefault(); if (!authenticatedClient || !account) return;
    setSaving(true); setError(null); setSaved(null);
    try {
      const response = await buildBanksApi(authenticatedClient).updateAccount(params.id, params.accountId, {
        config_version: account.config_version,
        supported_currencies: currencies.split(',').map(v => v.trim().toUpperCase()).filter(Boolean),
        supported_payment_methods: methods.split(',').map(v => v.trim()).filter(Boolean),
        enabled_modules: modules.split(',').map(v => v.trim()).filter(Boolean),
        enabled_purpose_types: purposes.split(',').map(v => v.trim()).filter(Boolean),
        min_amount_minor: Number(minimum || 0), ...(maximum ? { max_amount_minor: Number(maximum) } : {}),
      });
      const updated = response.data as IntegrationAccount & { draft_created?: boolean };
      setAccount(updated);
      setSaved(updated.draft_created ? 'A new draft version was created. The active configuration remains unchanged.' : 'Account configuration saved. Continue through lifecycle validation before activation.');
    } catch (e) { setError(e instanceof Error ? e.message : 'Unable to save account configuration. Refresh and retry if another administrator made changes.'); }
    finally { setSaving(false); }
  };

  const rotateCredential = async (event: React.FormEvent) => {
    event.preventDefault(); if (!authenticatedClient) return;
    setSaving(true); setError(null); setSaved(null);
    try {
      const result = await buildBanksApi(authenticatedClient).rotateCredential(params.id, params.accountId, { secret_role: secretRole, new_key_name: secretKeyName.trim(), ...(rotationReason.trim() ? { reason: rotationReason.trim() } : {}) }, crypto.randomUUID());
      setSecretKeyName(''); setRotationReason('');
      setSaved(`Credential rotation recorded (${result.data.rotation_log_id}). The secret value was not returned or displayed.`);
    } catch (e) { setError(e instanceof Error ? e.message : 'Credential rotation was rejected. Confirm the secret-manager reference and permission.'); }
    finally { setSaving(false); }
  };

  if (!hasPermission('payment.configuration')) return <div role="alert" className="p-6 text-red-700">Access denied.</div>;
  const lifecycleActions: Record<string, string[]> = {
    draft: ['submit_for_validation'], validated: ['initiate_sandbox_testing'], sandbox_testing: ['submit_evidence'],
    evidence_review: ['approve', 'reject', 'request_changes'], approved: ['activate'], active: ['suspend', 'retire'], suspended: ['reactivate', 'retire'],
  };
  return <main className="space-y-6 p-6">
    <header className="flex items-center justify-between"><div><Link className="text-sm text-blue-700 underline" href={`/payments/banks/${params.id}/accounts`}>← Integration accounts</Link><h1 className="mt-2 text-2xl font-semibold">Integration Account</h1><p className="mt-1 text-sm text-gray-500">{params.accountId}</p></div><button type="button" onClick={() => setRefresh(x => x + 1)} className="rounded border px-3 py-2 text-sm">Refresh</button></header>
    {error && <p role="alert" className="rounded border border-red-200 bg-red-50 p-3 text-sm text-red-800">{error}</p>}{saved && <p role="status" className="rounded border border-green-200 bg-green-50 p-3 text-sm text-green-800">{saved}</p>}
    {!account ? <p role="status">Loading account…</p> : <>
      <section className="rounded-lg border bg-white p-5"><h2 className="text-lg font-medium">Account configuration</h2><dl className="mt-4 grid gap-4 sm:grid-cols-2"><div><dt className="text-xs uppercase text-gray-500">Label</dt><dd>{account.display_label || 'Not set'}</dd></div><div><dt className="text-xs uppercase text-gray-500">Merchant reference</dt><dd>{account.merchant_account_reference || 'Not set'}</dd></div><div><dt className="text-xs uppercase text-gray-500">Lifecycle</dt><dd className="capitalize">{account.account_lifecycle_status.replaceAll('_', ' ')}</dd></div><div><dt className="text-xs uppercase text-gray-500">Version</dt><dd>{account.config_version}</dd></div><div><dt className="text-xs uppercase text-gray-500">Currencies</dt><dd>{account.supported_currencies?.join(', ') || 'None configured'}</dd></div><div><dt className="text-xs uppercase text-gray-500">Methods</dt><dd>{account.supported_payment_methods?.join(', ') || 'None configured'}</dd></div><div><dt className="text-xs uppercase text-gray-500">Approval</dt><dd>{account.approved_at ? `Approved ${new Date(account.approved_at).toLocaleString()}` : 'Not approved'}</dd></div><div><dt className="text-xs uppercase text-gray-500">Callback secret reference</dt><dd>{account.callback_secret_reference?.masked ?? 'Not configured'}</dd></div></dl></section>
      <section className="rounded-lg border bg-white p-5"><h2 className="text-lg font-medium">Lifecycle actions</h2><p className="mt-1 text-sm text-gray-500">Actions remain subject to backend validation, evidence requirements and approval permissions.</p><div className="mt-4 flex flex-wrap gap-2">{(lifecycleActions[account.account_lifecycle_status] ?? []).map(action => <button key={action} type="button" disabled={busy} onClick={() => void transition(action)} className="rounded border px-3 py-2 text-sm capitalize disabled:opacity-50">{busy ? 'Processing…' : action.replaceAll('_', ' ')}</button>)}</div><div className="mt-4 flex flex-wrap gap-3"><Link className="text-sm text-blue-700 underline" href={`/payments/banks/${params.id}/accounts/${params.accountId}/operations`}>Configure Operations</Link><Link className="text-sm text-blue-700 underline" href={`/payments/banks/${params.id}/accounts/${params.accountId}/evidence`}>Evidence & Sandbox Test</Link><Link className="text-sm text-blue-700 underline" href={`/payments/providers/${params.id}/accounts/${params.accountId}/history`}>Configuration History</Link></div></section>
      <form onSubmit={saveConfiguration} className="space-y-4 rounded-lg border bg-white p-5"><h2 className="text-lg font-medium">Edit draft configuration</h2><p className="text-sm text-gray-500">Use comma-separated codes. Empty module and purpose lists mean unrestricted. Active-account changes create a separate draft.</p><div className="grid gap-3 sm:grid-cols-2"><label className="text-sm">Currencies<input value={currencies} onChange={e => setCurrencies(e.target.value)} className="mt-1 block w-full rounded border px-3 py-2" /></label><label className="text-sm">Payment methods<input value={methods} onChange={e => setMethods(e.target.value)} className="mt-1 block w-full rounded border px-3 py-2" /></label><label className="text-sm">Enabled modules<input value={modules} onChange={e => setModules(e.target.value)} className="mt-1 block w-full rounded border px-3 py-2" /></label><label className="text-sm">Purpose types<input value={purposes} onChange={e => setPurposes(e.target.value)} className="mt-1 block w-full rounded border px-3 py-2" /></label><label className="text-sm">Minimum (minor units)<input type="number" min="0" value={minimum} onChange={e => setMinimum(e.target.value)} className="mt-1 block w-full rounded border px-3 py-2" /></label><label className="text-sm">Maximum (minor units)<input type="number" min="0" value={maximum} onChange={e => setMaximum(e.target.value)} className="mt-1 block w-full rounded border px-3 py-2" /></label></div><button type="submit" disabled={saving} className="rounded bg-blue-600 px-4 py-2 text-sm text-white disabled:opacity-50">{saving ? 'Saving…' : 'Save configuration'}</button></form>
      <form onSubmit={rotateCredential} className="space-y-4 rounded-lg border bg-white p-5"><h2 className="text-lg font-medium">Rotate credential reference</h2><p className="text-sm text-gray-500">Enter the new secret-manager key name only. Never paste a credential value here; the API returns rotation metadata only.</p><div className="grid gap-3 sm:grid-cols-2"><label className="text-sm">Secret role<input required maxLength={128} value={secretRole} onChange={e => setSecretRole(e.target.value)} className="mt-1 block w-full rounded border px-3 py-2" /></label><label className="text-sm">New secret key name<input required maxLength={500} value={secretKeyName} onChange={e => setSecretKeyName(e.target.value)} className="mt-1 block w-full rounded border px-3 py-2 font-mono" placeholder="payments/provider/sandbox/callback" /></label><label className="text-sm sm:col-span-2">Reason<textarea maxLength={1000} value={rotationReason} onChange={e => setRotationReason(e.target.value)} className="mt-1 block w-full rounded border px-3 py-2" rows={2} /></label></div><button type="submit" disabled={saving || !secretKeyName.trim()} className="rounded border px-4 py-2 text-sm disabled:opacity-50">{saving ? 'Recording…' : 'Record rotation'}</button></form>
    </>}
  </main>;
}
