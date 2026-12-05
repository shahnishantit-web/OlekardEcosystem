'use client';

import { useState, useEffect, useCallback } from 'react';
import { ApiOperationEditor } from '../../../../../components/ApiOperationEditor';
import { useAuth } from '@/lib/auth/context';
import { buildBanksApi, type ApiOperationConfig } from '@/lib/api/payments/banks';

// T088: API operation configuration editor.
export default function OperationsPage({
  params,
}: {
  params: { id: string; accountId: string };
}) {
  const { authenticatedClient, hasPermission } = useAuth();
  const [operations, setOperations] = useState<Partial<ApiOperationConfig>[]>([]);
  const [draftCreated, setDraftCreated] = useState(false);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [message, setMessage] = useState<string | null>(null);

  const load = useCallback(async () => {
    if (!authenticatedClient) return;
    setError(null);
    try { const result = await buildBanksApi(authenticatedClient).listOperations(params.id, params.accountId); setOperations(Array.isArray(result.data) ? result.data : []); }
    catch { setError('Unable to load API operations.'); }
  }, [authenticatedClient, params.id, params.accountId]);
  useEffect(() => { void load(); }, [load]);

  const handleSave = async () => {
    setSaving(true);
    setError(null); setMessage(null);
    try {
      if (!authenticatedClient) throw new Error('Your session has expired.');
      const result = await buildBanksApi(authenticatedClient).saveOperations(params.id, params.accountId, operations, crypto.randomUUID());
      setDraftCreated(Boolean(result.draft_created));
      setMessage(result.draft_created ? 'Operations saved to a draft account. The active configuration is unchanged.' : 'API operations saved.');
      await load();
    } catch (e) { setError(e instanceof Error ? e.message : 'Unable to save API operations.'); }
    finally {
      setSaving(false);
    }
  };

  const handleValidate = async () => {
    setError(null); setMessage(null);
    try {
      if (!authenticatedClient) throw new Error('Your session has expired.');
      const result = await buildBanksApi(authenticatedClient).validateOperations(params.id, params.accountId, operations);
      const resultData = result.data as unknown as { valid?: boolean; errors?: unknown };
      setMessage(resultData.valid ? 'Configuration is valid.' : `Validation found issues: ${JSON.stringify(resultData.errors ?? {})}`);
    } catch (e) { setError(e instanceof Error ? e.message : 'Unable to validate API operations.'); }
  };

  if (!hasPermission('payment.configuration')) return <p role="alert" className="p-6 text-red-700">Access denied.</p>;

  return (
    <div className="space-y-6 p-6">
      <div>
        <h1 className="text-2xl font-semibold text-gray-900">API Operations</h1>
        <p className="text-sm text-gray-500 mt-1">
          Bank: {params.id} · Account: {params.accountId}
        </p>
      </div>

      {draftCreated && (
        <div className="rounded-lg border border-yellow-200 bg-yellow-50 px-4 py-3 text-sm text-yellow-800">
          A new draft was created from the active configuration. The active account is unchanged until the draft is approved and activated.
        </div>
      )}
      {error && <p role="alert" className="rounded border border-red-200 bg-red-50 p-3 text-sm text-red-800">{error}</p>}
      {message && <p role="status" className="rounded border border-blue-200 bg-blue-50 p-3 text-sm text-blue-800">{message}</p>}

        {operations.map((op, i) => (
        <ApiOperationEditor
          key={i}
          initial={op}
          onChange={updated => {
            const next = [...operations];
            next[i] = updated;
            setOperations(next);
          }}
        />
      ))}

      <button
        type="button"
        onClick={() => setOperations(o => [...o, {}])}
        className="rounded-md border border-dashed border-gray-300 px-4 py-2 text-sm text-gray-600 hover:border-blue-400"
      >
        + Add Operation
      </button>

      <div className="flex gap-3">
        <button
          type="button"
          onClick={handleSave}
          disabled={saving}
          className="rounded-md bg-blue-600 px-4 py-2 text-sm font-medium text-white disabled:opacity-50"
        >
          {saving ? 'Saving…' : 'Save Operations'}
        </button>
        <button
          type="button"
          onClick={handleValidate}
          className="rounded-md border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700"
        >
          Validate (no save)
        </button>
      </div>
    </div>
  );
}
