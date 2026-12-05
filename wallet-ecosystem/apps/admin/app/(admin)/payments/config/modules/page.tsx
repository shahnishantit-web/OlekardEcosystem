'use client';

import Link from 'next/link';
import { useAuth } from '@/lib/auth/context';
import { useModuleConfig } from '@/src/modules/payment/hooks/useModuleConfig';
import { ModuleAvailabilityForm } from '@/src/modules/payment/components/ModuleAvailabilityForm';
import type { CreateModuleConfigPayload, UpdateModuleConfigPayload } from '@/lib/api/payment';

export default function ModulesPage() {
  const { hasPermission } = useAuth();
  const { modules, pendingDrafts, loading, error, pendingError, updating, updateResult, updateModules, createModule, refetch } = useModuleConfig();
  const canManage = hasPermission('payment.providers.manage');

  if (!hasPermission('payment.providers.read')) {
    return <div className="p-6 text-destructive">Access denied.</div>;
  }

  const handleSubmit = (payload: UpdateModuleConfigPayload) => {
    void updateModules(payload);
  };

  return (
    <div className="p-6 max-w-2xl">
      <div className="mb-6 flex items-center justify-between gap-4">
        <h1 className="text-2xl font-semibold">Payment Module Availability</h1>
        <button
          type="button"
          onClick={refetch}
          disabled={loading}
          className="rounded border px-3 py-2 text-sm disabled:opacity-50"
        >
          {loading ? 'Refreshing…' : 'Refresh'}
        </button>
      </div>
      {loading && <p>Loading modules...</p>}
      {error && (
        <div role="alert" className="mb-4 flex items-center justify-between gap-4 rounded border border-destructive/30 p-3 text-destructive">
          <p>{error}</p>
          <button type="button" onClick={refetch} className="shrink-0 underline">Try again</button>
        </div>
      )}
      {updateResult?.type === 'error' && <p role="alert" className="mb-4 text-sm text-destructive">{updateResult.message || 'The change could not be submitted. Check the module key, your permission, and try again.'}</p>}
      {pendingError && (
        <div role="alert" className="mb-4 flex items-center justify-between gap-4 rounded border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900">
          <p>{pendingError}</p>
          <button type="button" onClick={refetch} className="shrink-0 underline">Refresh</button>
        </div>
      )}
      {!loading && !error && (
        <ModuleAvailabilityForm
          modules={modules}
          pendingDrafts={pendingDrafts}
          pendingStatusUnavailable={Boolean(pendingError)}
          readOnly={!canManage}
          onSubmit={handleSubmit}
          onAdd={(payload: CreateModuleConfigPayload) => void createModule(payload)}
          submitting={updating}
        />
      )}
      {updateResult?.type === 'requires_approval' && (
        <div className="mt-4 bg-amber-50 border border-amber-200 rounded p-3 text-sm text-amber-800">
          Module changes submitted for approval.{' '}
          <Link href="/payments/providers/approvals" className="underline">View approval queue →</Link>
        </div>
      )}
    </div>
  );
}
