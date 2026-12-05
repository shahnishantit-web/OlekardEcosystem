'use client';

import { useState, useEffect, useCallback } from 'react';
import { PaymentApiClient } from '@/lib/api/payment';
import { useAuth } from '@/lib/auth/context';
import { isApiError } from '@/lib/utils/errors';
import type { ConfigDraft, CreateModuleConfigPayload, ModuleConfig, UpdateModuleConfigPayload } from '@/lib/api/payment';

interface UseModuleConfigResult {
  modules: ModuleConfig[];
  pendingDrafts: ConfigDraft[];
  loading: boolean;
  error: string | null;
  pendingError: string | null;
  updating: boolean;
  updateResult: { type: 'requires_approval'; draft_id?: string } | { type: 'error'; message?: string } | null;
  updateModules: (payload: UpdateModuleConfigPayload) => Promise<void>;
  createModule: (payload: CreateModuleConfigPayload) => Promise<void>;
  refetch: () => void;
}

export function useModuleConfig(): UseModuleConfigResult {
  const { authenticatedClient } = useAuth();
  const [modules, setModules] = useState<ModuleConfig[]>([]);
  const [pendingDrafts, setPendingDrafts] = useState<ConfigDraft[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [pendingError, setPendingError] = useState<string | null>(null);
  const [updating, setUpdating] = useState(false);
  const [updateResult, setUpdateResult] = useState<{ type: 'requires_approval'; draft_id?: string } | { type: 'error'; message?: string } | null>(null);
  const [tick, setTick] = useState(0);

  useEffect(() => {
    if (!authenticatedClient) return;
    const client = new PaymentApiClient(authenticatedClient);
    setLoading(true);
    setError(null);
    Promise.all([client.getModuleConfigs(), client.getModuleConfigDrafts()])
      .then(([moduleResponse, draftResponse]) => {
        // API versions may return the list directly inside the response envelope
        // or retain the controller's { data: [...] } wrapper. Normalize both
        // shapes before passing data to the table component.
        const listFrom = (payload: unknown): unknown[] | null => {
          if (Array.isArray(payload)) return payload;
          if (payload !== null && typeof payload === 'object' && 'data' in payload) {
            const nested = (payload as { data?: unknown }).data;
            if (Array.isArray(nested)) return nested;
            if (nested !== null && typeof nested === 'object' && 'data' in nested) {
              const rows = (nested as { data?: unknown }).data;
              if (Array.isArray(rows)) return rows;
            }
          }
          return null;
        };

        const records = listFrom(moduleResponse.data);

        if (records === null) {
          setModules([]);
          setError('Payment module configuration returned an unexpected response. Refresh the page or contact support.');
          return;
        }

        setModules(records as ModuleConfig[]);
        const drafts = listFrom(draftResponse.data);
        if (drafts === null) {
          setPendingDrafts([]);
          setPendingError('Pending module approval status could not be loaded. Refresh before submitting another change.');
        } else {
          setPendingDrafts(drafts as ConfigDraft[]);
          setPendingError(null);
        }
      })
      .catch(() => {
        setModules([]);
        setPendingDrafts([]);
        setError('Failed to load payment modules. Refresh the page and try again.');
        setPendingError('Pending module approval status could not be loaded. Refresh before submitting another change.');
      })
      .finally(() => setLoading(false));
  }, [authenticatedClient, tick]);

  const updateModules = useCallback(async (payload: UpdateModuleConfigPayload) => {
    if (!authenticatedClient) return;
    const client = new PaymentApiClient(authenticatedClient);
    setUpdating(true);
    setUpdateResult(null);
    try {
      const res = await client.updateModuleConfigs(payload);
      const data = res.data as { requires_approval: true; draft_id?: string };
      const dr = data.draft_id;
      setUpdateResult({
        type: 'requires_approval',
        ...(dr !== undefined ? { draft_id: dr } : {}),
      });
      setTick((t) => t + 1);
    } catch (error) {
      setUpdateResult({ type: 'error', ...(isApiError(error) ? { message: error.error.message } : {}) });
    } finally {
      setUpdating(false);
    }
  }, [authenticatedClient]);

  const createModule = useCallback(async (payload: CreateModuleConfigPayload) => {
    if (!authenticatedClient) return;
    const client = new PaymentApiClient(authenticatedClient);
    setUpdating(true);
    setUpdateResult(null);
    try {
      const res = await client.createModuleConfig(payload);
      const data = res.data as { requires_approval: true; draft_id?: string };
      setUpdateResult({
        type: 'requires_approval',
        ...(data.draft_id !== undefined ? { draft_id: data.draft_id } : {}),
      });
      setTick((t) => t + 1);
    } catch (error) {
      setUpdateResult({ type: 'error', ...(isApiError(error) ? { message: error.error.message } : {}) });
    } finally {
      setUpdating(false);
    }
  }, [authenticatedClient]);

  const refetch = useCallback(() => setTick((t) => t + 1), []);
  return { modules, pendingDrafts, loading, error, pendingError, updating, updateResult, updateModules, createModule, refetch };
}
