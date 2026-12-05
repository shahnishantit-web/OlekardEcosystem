'use client';

import { useEffect, useState } from 'react';
import Link from 'next/link';
import { useRouter } from 'next/navigation';
import { useAuth } from '@/lib/auth/context';
import { buildBanksApi, type Bank } from '@/lib/api/payments/banks';

export default function EditBankPage({ params }: { params: { id: string } }) {
  const { authenticatedClient, hasPermission } = useAuth();
  const router = useRouter();
  const [bank, setBank] = useState<Bank | null>(null);
  const [name, setName] = useState(''); const [description, setDescription] = useState(''); const [countries, setCountries] = useState('');
  const [error, setError] = useState<string | null>(null); const [saving, setSaving] = useState(false);
  useEffect(() => { if (!authenticatedClient) return; buildBanksApi(authenticatedClient).getBank(params.id).then(r => { setBank(r.data); setName(r.data.display_name); setDescription(r.data.description ?? ''); setCountries((r.data.supported_countries ?? []).join(', ')); }).catch(() => setError('Unable to load bank metadata.')); }, [authenticatedClient, params.id]);
  const submit = async (event: React.FormEvent) => { event.preventDefault(); if (!authenticatedClient || !bank) return; setSaving(true); setError(null); try { await buildBanksApi(authenticatedClient).updateBank(params.id, { display_name: name.trim(), description: description.trim() || null, supported_countries: countries.split(',').map(v => v.trim().toUpperCase()).filter(Boolean), metadata_version: bank.metadata_version } as Partial<Bank>); router.push(`/payments/banks/${params.id}`); } catch (e) { setError(e instanceof Error ? e.message : 'Unable to update bank metadata. Refresh if another administrator changed it.'); } finally { setSaving(false); } };
  if (!hasPermission('payment.configuration')) return <div role="alert" className="p-6 text-red-700">Access denied.</div>;
  return <main className="mx-auto max-w-xl space-y-5 p-6"><header><Link href={`/payments/banks/${params.id}`} className="text-sm text-blue-700 underline">← Bank integration</Link><h1 className="mt-3 text-2xl font-semibold">Edit Bank Metadata</h1></header>{error && <p role="alert" className="rounded border border-red-200 bg-red-50 p-3 text-sm text-red-800">{error}</p>}{!bank ? <p role="status">Loading bank…</p> : <form onSubmit={submit} className="space-y-4 rounded-lg border bg-white p-5"><label className="block text-sm">Display name<input required value={name} onChange={e => setName(e.target.value)} className="mt-1 w-full rounded border px-3 py-2" /></label><label className="block text-sm">Description<textarea value={description} onChange={e => setDescription(e.target.value)} rows={3} className="mt-1 w-full rounded border px-3 py-2" /></label><label className="block text-sm">Supported countries<input value={countries} onChange={e => setCountries(e.target.value)} placeholder="BW, ZA" className="mt-1 w-full rounded border px-3 py-2" /><span className="text-xs text-gray-500">Two-letter ISO codes, comma separated. Leave blank for unrestricted.</span></label><p className="text-xs text-gray-500">Metadata version {bank.metadata_version}; the API enforces optimistic concurrency.</p><button disabled={saving} className="rounded bg-blue-600 px-4 py-2 text-sm text-white disabled:opacity-50">{saving ? 'Saving…' : 'Save metadata'}</button></form>}</main>;
}
