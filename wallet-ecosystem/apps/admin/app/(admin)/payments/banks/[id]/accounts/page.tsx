'use client';

import { useCallback, useEffect, useState } from 'react';
import Link from 'next/link';
import { useAuth } from '@/lib/auth/context';
import { buildBanksApi, type IntegrationAccount } from '@/lib/api/payments/banks';

export default function AccountsPage({ params }: { params: { id: string } }) {
  const { authenticatedClient, hasPermission } = useAuth();
  const [accounts, setAccounts] = useState<IntegrationAccount[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [refresh, setRefresh] = useState(0);
  const load = useCallback(async () => {
    if (!authenticatedClient) return;
    setLoading(true); setError(null);
    try {
      const response = await buildBanksApi(authenticatedClient).listAccounts(params.id);
      setAccounts(Array.isArray(response.data) ? response.data : []);
    } catch { setError('Unable to load integration accounts.'); }
    finally { setLoading(false); }
  }, [authenticatedClient, params.id]);
  useEffect(() => { void load(); }, [load, refresh]);

  if (!hasPermission('payment.configuration')) return <div role="alert" className="p-6 text-red-700">Access denied.</div>;
  return <main className="space-y-6 p-6">
    <header className="flex flex-wrap items-center justify-between gap-3">
      <div><h1 className="text-2xl font-semibold">Integration Accounts</h1><p className="mt-1 text-sm text-gray-500">Provider: {params.id}</p></div>
      <div className="flex gap-2"><button type="button" onClick={() => setRefresh(x => x + 1)} disabled={loading} className="rounded border px-3 py-2 text-sm">Refresh</button><Link href={`/payments/banks/${params.id}/accounts/new`} className="rounded bg-blue-600 px-4 py-2 text-sm font-medium text-white">Add Account</Link></div>
    </header>
    {error && <p role="alert" className="rounded border border-red-200 bg-red-50 p-3 text-sm text-red-800">{error} <button type="button" onClick={() => setRefresh(x => x + 1)} className="underline">Try again</button></p>}
    {loading ? <p role="status">Loading accounts…</p> : !error && accounts.length === 0 ? <section className="rounded-lg border bg-white p-8 text-center"><h2 className="font-medium">No integration accounts yet</h2><p className="mt-1 text-sm text-gray-500">Create a sandbox account to configure payment operations and certification evidence.</p><Link className="mt-4 inline-block text-sm text-blue-700 underline" href={`/payments/banks/${params.id}/accounts/new`}>Add the first account</Link></section> : !error && <div className="overflow-x-auto rounded-lg border bg-white"><table className="w-full text-left text-sm"><thead><tr className="border-b bg-gray-50"><th className="p-3">Account</th><th className="p-3">Reference</th><th className="p-3">Currencies</th><th className="p-3">Lifecycle</th><th className="p-3">Version</th></tr></thead><tbody>{accounts.map(a => <tr key={a.id} className="border-b last:border-0"><td className="p-3"><Link className="text-blue-700 underline" href={`/payments/banks/${params.id}/accounts/${a.id}`}>{a.display_label || a.id}</Link></td><td className="p-3">{a.merchant_account_reference || 'Not set'}</td><td className="p-3">{a.supported_currencies?.join(', ') || 'None configured'}</td><td className="p-3 capitalize">{a.account_lifecycle_status.replaceAll('_', ' ')}</td><td className="p-3">{a.config_version}</td></tr>)}</tbody></table></div>}
  </main>;
}
