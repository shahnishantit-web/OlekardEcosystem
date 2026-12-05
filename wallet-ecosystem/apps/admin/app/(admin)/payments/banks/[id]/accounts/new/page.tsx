'use client';

import { useState } from 'react';
import Link from 'next/link';
import { useRouter } from 'next/navigation';
import { useAuth } from '@/lib/auth/context';
import { buildBanksApi } from '@/lib/api/payments/banks';

export default function NewIntegrationAccountPage({ params }: { params: { id: string } }) {
  const { authenticatedClient, hasPermission } = useAuth();
  const router = useRouter();
  const [reference, setReference] = useState('');
  const [label, setLabel] = useState('');
  const [currencies, setCurrencies] = useState('BWP');
  const [methods, setMethods] = useState('bank_transfer');
  const [error, setError] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);

  const submit = async (event: React.FormEvent) => {
    event.preventDefault(); setError(null); setSaving(true);
    try {
      if (!authenticatedClient) throw new Error('Your session has expired. Sign in again.');
      await buildBanksApi(authenticatedClient).createAccount(params.id, {
        merchant_account_reference: reference.trim(),
        display_label: label.trim() || null,
        supported_currencies: currencies.split(',').map(x => x.trim().toUpperCase()).filter(Boolean),
        supported_payment_methods: methods.split(',').map(x => x.trim()).filter(Boolean),
      }, crypto.randomUUID());
      router.push(`/payments/banks/${params.id}/accounts`);
    } catch (e) { setError(e instanceof Error ? e.message : 'Unable to create the integration account.'); }
    finally { setSaving(false); }
  };

  if (!hasPermission('payment.configuration')) return <div role="alert" className="p-6 text-red-700">Access denied.</div>;
  return <main className="mx-auto max-w-2xl space-y-6 p-6">
    <header><Link className="text-sm text-blue-700 underline" href={`/payments/banks/${params.id}/accounts`}>← Integration accounts</Link><h1 className="mt-3 text-2xl font-semibold">Add Integration Account</h1><p className="mt-1 text-sm text-gray-500">New accounts start as drafts and cannot accept payments until validated, tested, approved and activated.</p></header>
    <form onSubmit={submit} className="space-y-4 rounded-lg border bg-white p-6">
      {error && <p role="alert" className="rounded border border-red-200 bg-red-50 p-3 text-sm text-red-800">{error}</p>}
      <label className="block text-sm font-medium">Merchant account reference<input required maxLength={255} value={reference} onChange={e => setReference(e.target.value)} className="mt-1 w-full rounded border px-3 py-2 font-normal" /></label>
      <label className="block text-sm font-medium">Display label<input value={label} onChange={e => setLabel(e.target.value)} className="mt-1 w-full rounded border px-3 py-2 font-normal" placeholder="Demo bank transfer" /></label>
      <label className="block text-sm font-medium">Supported currencies<input required value={currencies} onChange={e => setCurrencies(e.target.value)} className="mt-1 w-full rounded border px-3 py-2 font-normal" placeholder="BWP, ZAR" /><span className="mt-1 block text-xs text-gray-500">Comma-separated ISO currency codes.</span></label>
      <label className="block text-sm font-medium">Payment methods<input value={methods} onChange={e => setMethods(e.target.value)} className="mt-1 w-full rounded border px-3 py-2 font-normal" placeholder="bank_transfer, card" /><span className="mt-1 block text-xs text-gray-500">Comma-separated method codes supported by the configured adapter.</span></label>
      <div className="flex gap-3"><button disabled={saving} className="rounded bg-blue-600 px-4 py-2 text-sm font-medium text-white disabled:opacity-50">{saving ? 'Creating…' : 'Create draft account'}</button><Link className="rounded border px-4 py-2 text-sm" href={`/payments/banks/${params.id}/accounts`}>Cancel</Link></div>
    </form>
  </main>;
}
