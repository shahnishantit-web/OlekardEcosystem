'use client';

import { useCallback, useEffect, useState } from 'react';
import Link from 'next/link';
import { useAuth } from '@/lib/auth/context';
import { buildBanksApi, type CertificationEvidence, type SandboxTestResult } from '@/lib/api/payments/banks';

export default function EvidencePage({ params }: { params: { id: string; accountId: string } }) {
  const { authenticatedClient, hasPermission } = useAuth();
  const [evidence, setEvidence] = useState<CertificationEvidence[]>([]);
  const [testResult, setTestResult] = useState<SandboxTestResult | null>(null);
  const [testing, setTesting] = useState(false);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [message, setMessage] = useState<string | null>(null);
  const [evidenceType, setEvidenceType] = useState('documentation');
  const [description, setDescription] = useState('');
  const [referenceUrl, setReferenceUrl] = useState('');

  const load = useCallback(async () => {
    if (!authenticatedClient) return;
    try { const result = await buildBanksApi(authenticatedClient).listEvidence(params.id, params.accountId); setEvidence(Array.isArray(result.data) ? result.data : []); }
    catch { setError('Unable to load certification evidence.'); }
  }, [authenticatedClient, params.id, params.accountId]);
  useEffect(() => { void load(); }, [load]);

  const handleSandboxTest = async () => {
    if (!authenticatedClient) return;
    setTesting(true); setError(null); setMessage(null);
    try { const response = await buildBanksApi(authenticatedClient).runSandboxTest(params.id, params.accountId, crypto.randomUUID()); setTestResult(response.data); }
    catch (e) { setTestResult(null); setError(e instanceof Error ? e.message : 'Sandbox connectivity test failed.'); }
    finally { setTesting(false); }
  };

  const addEvidence = async (event: React.FormEvent) => {
    event.preventDefault(); if (!authenticatedClient) return;
    setSaving(true); setError(null); setMessage(null);
    try {
      await buildBanksApi(authenticatedClient).addEvidence(params.id, params.accountId, { evidence_type: evidenceType, description: description.trim() || null, reference_url: referenceUrl.trim() || null }, crypto.randomUUID());
      setDescription(''); setReferenceUrl(''); setMessage('Evidence reference recorded. The file itself remains in your approved document store.'); await load();
    } catch (e) { setError(e instanceof Error ? e.message : 'Unable to record evidence reference.'); }
    finally { setSaving(false); }
  };

  if (!hasPermission('payment.configuration')) return <div role="alert" className="p-6 text-red-700">Access denied.</div>;
  return <main className="space-y-6 p-6">
    <header><Link className="text-sm text-blue-700 underline" href={`/payments/banks/${params.id}/accounts/${params.accountId}`}>← Integration account</Link><h1 className="mt-3 text-2xl font-semibold">Certification Evidence</h1><p className="mt-1 text-sm text-gray-500">Evidence is stored as a reference to the approved document repository; this form does not upload files.</p></header>
    {error && <p role="alert" className="rounded border border-red-200 bg-red-50 p-3 text-sm text-red-800">{error}</p>}{message && <p role="status" className="rounded border border-green-200 bg-green-50 p-3 text-sm text-green-800">{message}</p>}
    <section className="rounded-lg border bg-white p-5"><h2 className="font-medium">Submitted evidence</h2>{evidence.length === 0 ? <p className="mt-3 text-sm text-gray-500">No evidence references recorded.</p> : <ul className="mt-3 divide-y">{evidence.map(item => <li key={item.id} className="py-3"><p className="font-medium">{item.evidence_type.replaceAll('_', ' ')}</p>{item.description && <p className="text-sm text-gray-600">{item.description}</p>}{item.reference_url && <a className="text-sm text-blue-700 underline" href={item.reference_url} target="_blank" rel="noreferrer">Open evidence reference</a>}<p className="text-xs text-gray-500">Recorded {new Date(item.created_at).toLocaleString()}</p></li>)}</ul>}</section>
    <section className="rounded-lg border bg-white p-5"><h2 className="font-medium">Record evidence reference</h2><form onSubmit={addEvidence} className="mt-3 grid gap-3 md:grid-cols-2"><label className="text-sm">Evidence type<input required maxLength={128} value={evidenceType} onChange={e => setEvidenceType(e.target.value)} className="mt-1 block w-full rounded border px-3 py-2" /></label><label className="text-sm">Reference URL<input type="url" value={referenceUrl} onChange={e => setReferenceUrl(e.target.value)} className="mt-1 block w-full rounded border px-3 py-2" /></label><label className="text-sm md:col-span-2">Description<textarea value={description} onChange={e => setDescription(e.target.value)} rows={2} className="mt-1 block w-full rounded border px-3 py-2" /></label><div><button disabled={saving} className="rounded bg-blue-600 px-4 py-2 text-sm font-medium text-white disabled:opacity-50">{saving ? 'Saving…' : 'Record evidence'}</button></div></form></section>
    <section className="rounded-lg border bg-white p-5"><h2 className="font-medium">Sandbox connectivity test</h2><p className="mt-1 text-sm text-gray-600">Runs the backend’s configured status-query probe. It does not initiate a payment.</p><button type="button" onClick={() => void handleSandboxTest()} disabled={testing} className="mt-3 rounded bg-blue-600 px-4 py-2 text-sm font-medium text-white disabled:opacity-50">{testing ? 'Testing…' : 'Run Sandbox Test'}</button>{testResult && <p role="status" className={`mt-3 rounded border p-3 text-sm ${testResult.result === 'pass' ? 'border-green-200 bg-green-50 text-green-800' : 'border-red-200 bg-red-50 text-red-800'}`}>{testResult.result.toUpperCase()}: {testResult.message} ({testResult.duration_ms} ms). Evidence reference: {testResult.evidence_id}</p>}</section>
  </main>;
}
