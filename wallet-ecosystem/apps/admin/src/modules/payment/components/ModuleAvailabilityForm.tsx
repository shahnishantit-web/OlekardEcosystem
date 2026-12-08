'use client';

import { useEffect, useMemo, useState } from 'react';
import Link from 'next/link';
import type { ConfigDraft, CreateModuleConfigPayload, ModuleConfig, UpdateModuleConfigPayload } from '@/lib/api/payment';

interface Props {
  modules: ModuleConfig[];
  pendingDrafts: ConfigDraft[];
  pendingStatusUnavailable?: boolean;
  readOnly?: boolean;
  onSubmit: (payload: UpdateModuleConfigPayload) => void;
  onAdd: (payload: CreateModuleConfigPayload) => void;
  submitting?: boolean;
}

interface RequestedModule {
  module_key: string;
  display_name?: string;
  is_enabled?: boolean;
}

function requestedModules(draft: ConfigDraft): RequestedModule[] {
  const payload = draft.change_payload?.modules;
  return Array.isArray(payload) ? payload.filter((item): item is RequestedModule =>
    item !== null && typeof item === 'object' && typeof (item as RequestedModule).module_key === 'string'
  ) : [];
}

export function ModuleAvailabilityForm({ modules, pendingDrafts, pendingStatusUnavailable = false, readOnly = false, onSubmit, onAdd, submitting = false }: Props) {
  const [changes, setChanges] = useState<Record<string, { is_enabled?: boolean; display_order?: number }>>({});
  const safeModules = useMemo(() => Array.isArray(modules) ? modules : [], [modules]);
  const safeDrafts = useMemo(() => Array.isArray(pendingDrafts) ? pendingDrafts : [], [pendingDrafts]);
  const [moduleKey, setModuleKey] = useState('');
  const [displayName, setDisplayName] = useState('');
  const [description, setDescription] = useState('');
  const [enableAfterApproval, setEnableAfterApproval] = useState(false);

  const pendingByKey = useMemo(() => {
    const result = new Map<string, { draft: ConfigDraft; requestedModule: RequestedModule }>();
    for (const draft of safeDrafts) {
      for (const requestItem of requestedModules(draft)) {
        result.set(requestItem.module_key, { draft, requestedModule: requestItem });
      }
    }
    return result;
  }, [safeDrafts]);

  const existingKeys = useMemo(() => new Set(safeModules.map((item) => item.module_key)), [safeModules]);
  const normalizedKey = moduleKey.trim().toLowerCase();
  const duplicateMessage = normalizedKey && (existingKeys.has(normalizedKey) || pendingByKey.has(normalizedKey))
    ? pendingByKey.has(normalizedKey)
      ? 'A request for this module is already awaiting approval.'
      : 'This module is already configured.'
    : null;

  useEffect(() => {
    if (safeDrafts.length > 0) setChanges((previous) => {
      const next = { ...previous };
      for (const key of pendingByKey.keys()) delete next[key];
      return next;
    });
  }, [pendingByKey, safeDrafts.length]);

  const handleToggle = (key: string, is_enabled: boolean) => setChanges((prev) => ({ ...prev, [key]: { ...prev[key], is_enabled } }));
  const handleOrderChange = (key: string, display_order: number) => setChanges((prev) => ({ ...prev, [key]: { ...prev[key], display_order } }));

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    const modulesPayload = Object.entries(changes)
      .filter(([module_key]) => !pendingByKey.has(module_key))
      .map(([module_key, change]) => ({ module_key, ...change }));
    if (!pendingStatusUnavailable && modulesPayload.length > 0) onSubmit({ modules: modulesPayload });
  };

  const handleAdd = (e: React.FormEvent) => {
    e.preventDefault();
    if (pendingStatusUnavailable || duplicateMessage) return;
    onAdd({ module_key: normalizedKey, display_name: displayName.trim(), ...(description.trim() ? { description: description.trim() } : {}), is_enabled: enableAfterApproval });
  };

  return (
    <div className="space-y-6">
      {pendingStatusUnavailable && (
        <div role="alert" className="rounded border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900">
          Pending approval status is unavailable. Refresh this page before submitting module changes to prevent duplicate requests.
        </div>
      )}

      <section aria-labelledby="pending-module-title" className="rounded-lg border bg-white">
        <div className="flex flex-wrap items-start justify-between gap-3 border-b p-4">
          <div>
            <h2 id="pending-module-title" className="font-semibold">Module requests awaiting approval</h2>
            <p className="mt-1 text-xs text-muted-foreground">Pending requests are listed here and cannot be submitted again.</p>
          </div>
          <Link href="/payments/providers/approvals" className="text-sm text-primary underline">Open approval queue</Link>
        </div>
        {safeDrafts.length === 0 ? (
          <p className="p-4 text-sm text-muted-foreground">No module requests are awaiting approval.</p>
        ) : (
          <ul className="divide-y">
            {safeDrafts.flatMap((draft) => requestedModules(draft).map((requestItem) => (
              <li key={`${draft.id}:${requestItem.module_key}`} className="flex flex-wrap items-center justify-between gap-3 p-4">
                <div>
                  <p className="font-medium">{requestItem.display_name || requestItem.module_key}</p>
                  <p className="font-mono text-xs text-muted-foreground">{requestItem.module_key}</p>
                  <p className="mt-1 text-xs text-muted-foreground">Submitted {new Date(draft.created_at).toLocaleString()}</p>
                </div>
                <div className="flex items-center gap-2">
                  <span className="rounded-full bg-amber-100 px-2.5 py-1 text-xs font-medium text-amber-900">Pending approval</span>
                  <span className="text-xs text-muted-foreground">Requested {requestItem.is_enabled ? 'enabled' : 'disabled'}</span>
                </div>
              </li>
            ))) }
          </ul>
        )}
      </section>

      {safeModules.length === 0 ? (
        <div className="rounded border border-dashed p-6 text-center text-sm text-muted-foreground">
          No payment modules are configured yet. Add one below to submit it for independent approval.
        </div>
      ) : (
        <form onSubmit={handleSubmit} className="space-y-4">
          <div className="overflow-x-auto">
            <table className="w-full border-collapse text-sm">
              <thead><tr className="border-b"><th className="py-2 pr-4 text-left">Module</th><th className="py-2 pr-4 text-left">Enabled</th><th className="py-2 pr-4 text-left">Display Order</th></tr></thead>
              <tbody>
                {safeModules.map((configuredModule) => {
                  const localChange = changes[configuredModule.module_key] ?? {};
                  const pending = pendingByKey.has(configuredModule.module_key);
                  return (
                    <tr key={configuredModule.module_key} className="border-b">
                      <td className="py-2 pr-4">
                        <span className="font-medium">{configuredModule.display_name}</span>
                        <div className="font-mono text-xs text-muted-foreground">{configuredModule.module_key}</div>
                        {configuredModule.description && <p className="mt-1 text-xs text-muted-foreground">{configuredModule.description}</p>}
                        {pending && <span className="mt-1 inline-flex rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-900">Pending approval</span>}
                      </td>
                      <td className="py-2 pr-4"><input type="checkbox" checked={localChange.is_enabled ?? configuredModule.is_enabled} onChange={(e) => handleToggle(configuredModule.module_key, e.target.checked)} disabled={readOnly || pending || pendingStatusUnavailable} aria-label={`Enable ${configuredModule.display_name}`} /></td>
                      <td className="py-2 pr-4"><input type="number" min={0} value={localChange.display_order ?? configuredModule.display_order} onChange={(e) => handleOrderChange(configuredModule.module_key, Number.parseInt(e.target.value, 10) || 0)} disabled={readOnly || pending || pendingStatusUnavailable} className="w-20 rounded border px-2 py-1 text-sm" aria-label={`Display order for ${configuredModule.display_name}`} /></td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>
          {!readOnly && <button type="submit" disabled={submitting || pendingStatusUnavailable || Object.keys(changes).length === 0} className="rounded bg-primary px-4 py-2 text-sm text-primary-foreground disabled:opacity-50">{submitting ? 'Submitting…' : 'Submit changes for approval'}</button>}
        </form>
      )}

      {!readOnly && (
        <form onSubmit={handleAdd} className="space-y-3 rounded-lg border p-4">
          <div><h2 className="font-semibold">Add payment module</h2><p className="text-xs text-muted-foreground">The module is added only after a different authorised approver approves it.</p></div>
          <div className="grid gap-3 sm:grid-cols-2">
            <label className="flex flex-col gap-1 text-sm">Module key
              <input required pattern="[a-z][a-z0-9_]*" maxLength={100} value={moduleKey} onChange={(e) => setModuleKey(e.target.value.toLowerCase())} placeholder="funeral_contribution" className="rounded border px-3 py-2 font-mono" disabled={pendingStatusUnavailable} />
              <span className="text-xs text-muted-foreground">Lowercase letters, numbers and underscores; start with a letter.</span>
              {duplicateMessage && <span role="alert" className="text-xs text-destructive">{duplicateMessage}</span>}
            </label>
            <label className="flex flex-col gap-1 text-sm">Display name
              <input required maxLength={128} value={displayName} onChange={(e) => setDisplayName(e.target.value)} className="rounded border px-3 py-2" disabled={pendingStatusUnavailable} />
            </label>
          </div>
          <label className="flex flex-col gap-1 text-sm">Description <span className="text-xs text-muted-foreground">Optional</span>
            <textarea maxLength={2000} value={description} onChange={(e) => setDescription(e.target.value)} rows={2} className="rounded border px-3 py-2" disabled={pendingStatusUnavailable} />
          </label>
          <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={enableAfterApproval} onChange={(e) => setEnableAfterApproval(e.target.checked)} disabled={pendingStatusUnavailable} />Enable after approval</label>
          <button type="submit" disabled={submitting || pendingStatusUnavailable || !!duplicateMessage || !moduleKey.trim() || !displayName.trim()} className="rounded bg-primary px-4 py-2 text-sm text-primary-foreground disabled:opacity-50">{submitting ? 'Submitting…' : 'Submit new module for approval'}</button>
        </form>
      )}
    </div>
  );
}
