'use client';

import { useCallback, useEffect, useState } from 'react';
import Link from 'next/link';
import { useAuth } from '@/lib/auth/context';
import { buildBanksApi, type Bank, type IntegrationAccount } from '@/lib/api/payments/banks';

export default function BankDetailPage({ params }: { params: { id: string } }) {
  const { authenticatedClient, hasPermission } = useAuth();
  const [bank, setBank] = useState<Bank | null>(null);
  const [accounts, setAccounts] = useState<IntegrationAccount[]>([]);
  const [error, setError] = useState<string | null>(null);
  const [refresh, setRefresh] = useState(0);
  const load = useCallback(async () => {
    if (!authenticatedClient) return;
    setError(null);
    try {
      const api = buildBanksApi(authenticatedClient);
      const [bankResponse, accountResponse] = await Promise.all([api.getBank(params.id), api.listAccounts(params.id)]);
      setBank(bankResponse.data); setAccounts(Array.isArray(accountResponse.data) ? accountResponse.data : []);
    } catch { setError('Unable to load bank integration details.'); }
  }, [authenticatedClient, params.id]);
  useEffect(() => { void load(); }, [load, refresh]);
  if (!hasPermission('payment.configuration')) return <div role="alert" className="p-6 text-red-700">Access denied.</div>;
  return <main className="space-y-6 p-6">
    <header className="flex items-center justify-between"><div><Link href="/payments/banks" className="text-sm text-blue-700 underline">← Bank integrations</Link><h1 className="mt-2 text-2xl font-semibold">{bank?.display_name ?? 'Bank Integration'}</h1><p className="mt-1 text-sm text-gray-500">{bank?.code ?? params.id}</p></div><div className="flex gap-2"><button onClick={() => setRefresh(x => x + 1)} className="rounded border px-3 py-2 text-sm">Refresh</button><Link href={`/payments/banks/${params.id}/edit`} className="rounded border px-3 py-2 text-sm">Edit metadata</Link><Link href={`/payments/banks/${params.id}/accounts/new`} className="rounded bg-blue-600 px-3 py-2 text-sm text-white">Add account</Link></div></header>
    {error && <p role="alert" className="rounded border border-red-200 bg-red-50 p-3 text-sm text-red-800">{error} <button className="underline" onClick={() => setRefresh(x => x + 1)}>Try again</button></p>}
    {!bank ? <p role="status">Loading bank integration…</p> : <section className="rounded-lg border bg-white p-5"><h2 className="font-medium">Provider details</h2><dl className="mt-4 grid gap-4 sm:grid-cols-2"><div><dt className="text-xs uppercase text-gray-500">Status</dt><dd className="capitalize">{bank.bank_lifecycle_status}</dd></div><div><dt className="text-xs uppercase text-gray-500">Countries</dt><dd>{bank.supported_countries?.join(', ') || 'Unrestricted'}</dd></div><div><dt className="text-xs uppercase text-gray-500">Description</dt><dd>{bank.description || 'No description'}</dd></div></dl></section>}
    <section className="space-y-3"><div className="flex justify-between"><h2 className="text-lg font-medium">Integration Accounts</h2><Link className="text-sm text-blue-700 underline" href={`/payments/banks/${params.id}/accounts`}>View all</Link></div>{accounts.length === 0 ? <div className="rounded-lg border border-dashed bg-white p-6 text-sm text-gray-600">No accounts configured. Add a draft account to begin sandbox setup.</div> : <ul className="divide-y rounded-lg border bg-white">{accounts.slice(0, 5).map(account => <li className="flex flex-wrap items-center justify-between gap-2 p-4" key={account.id}><div><Link className="font-medium text-blue-700 underline" href={`/payments/banks/${params.id}/accounts/${account.id}`}>{account.display_label || account.id}</Link><p className="text-xs text-gray-500">{account.supported_currencies?.join(', ') || 'No currencies'} · {account.account_lifecycle_status.replaceAll('_', ' ')}</p></div><Link className="text-sm underline" href={`/payments/banks/${params.id}/accounts/${account.id}`}>Manage</Link></li>)}</ul>}</section>
  </main>;
}
