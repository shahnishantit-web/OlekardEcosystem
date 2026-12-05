'use client';

import { useState } from 'react';
import { useRouter } from 'next/navigation';
import { useAuth } from '@/lib/auth/context';
import { buildBanksApi } from '@/lib/api/payments/banks';

// T084: Add bank form.
export default function NewBankPage() {
  const router = useRouter();
  const { authenticatedClient, hasPermission } = useAuth();
  const [form, setForm] = useState<{
    code: string; display_name: string; description: string; supported_countries: string[];
    environment: 'sandbox' | 'production'; adapter_identifier: string; adapter_version: string;
  }>({
    code: '',
    display_name: '',
    description: '',
    supported_countries: [] as string[],
    environment: 'sandbox' as const,
    adapter_identifier: '',
    adapter_version: '1.0.0',
  });
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [submitting, setSubmitting] = useState(false);
  const [submitError, setSubmitError] = useState<string | null>(null);

  const validate = () => {
    const e: Record<string, string> = {};
    if (!form.code.match(/^[A-Z0-9_-]+$/)) e.code = 'Code must be uppercase letters, digits, _ or -';
    if (!form.display_name.trim()) e.display_name = 'Display name is required';
    if (!form.adapter_identifier.trim()) e.adapter_identifier = 'Adapter identifier is required';
    if (!form.adapter_version.trim()) e.adapter_version = 'Adapter version is required';
    setErrors(e);
    return Object.keys(e).length === 0;
  };

  const handleSubmit = async (ev: React.FormEvent) => {
    ev.preventDefault();
    if (!validate()) return;
    setSubmitting(true);
    setSubmitError(null);
    try {
      if (!authenticatedClient) throw new Error('Your session is unavailable. Sign in again.');
      await buildBanksApi(authenticatedClient).createBank({
        code: form.code,
        display_name: form.display_name.trim(),
        description: form.description.trim() || null,
        supported_countries: form.supported_countries,
        adapter_identifier: form.adapter_identifier.trim(),
        adapter_version: form.adapter_version.trim(),
        environment: form.environment,
      }, crypto.randomUUID());
      router.push('/payments/banks');
    } catch (error) {
      setSubmitError(error instanceof Error ? error.message : 'Unable to create the bank integration.');
    } finally {
      setSubmitting(false);
    }
  };

  if (!hasPermission('payment.configuration')) return <div role="alert" className="p-6 text-red-700">Access denied.</div>;

  return (
    <div className="mx-auto max-w-xl space-y-6 p-6">
      <h1 className="text-2xl font-semibold text-gray-900">Add Bank</h1>

      <form onSubmit={handleSubmit} className="space-y-4">
        {submitError && <div role="alert" className="rounded border border-red-200 bg-red-50 p-3 text-sm text-red-800">{submitError}</div>}
        <div>
          <label htmlFor="bank-code" className="block text-sm font-medium text-gray-700 mb-1">Bank Code</label>
          <input
            type="text"
            id="bank-code"
            value={form.code}
            onChange={e => setForm(f => ({ ...f, code: e.target.value.toUpperCase() }))}
            placeholder="FNBZ"
            className={`w-full rounded border px-3 py-2 text-sm ${errors.code ? 'border-red-400' : 'border-gray-300'}`}
          />
          {errors.code && <p className="mt-1 text-xs text-red-600">{errors.code}</p>}
        </div>

        <div>
          <label htmlFor="bank-countries" className="block text-sm font-medium text-gray-700 mb-1">Supported countries (ISO codes, comma separated)</label>
          <input id="bank-countries" value={form.supported_countries.join(', ')} onChange={e => setForm(f => ({ ...f, supported_countries: e.target.value.split(',').map(v => v.trim().toUpperCase()).filter(Boolean) }))} placeholder="BW" className="w-full rounded border border-gray-300 px-3 py-2 text-sm" />
          <p className="mt-1 text-xs text-gray-500">Leave blank if this provider is not restricted by country.</p>
        </div>

        <div>
          <label htmlFor="bank-display-name" className="block text-sm font-medium text-gray-700 mb-1">Display Name</label>
          <input
            type="text"
            id="bank-display-name"
            value={form.display_name}
            onChange={e => setForm(f => ({ ...f, display_name: e.target.value }))}
            placeholder="FNB Botswana"
            className={`w-full rounded border px-3 py-2 text-sm ${errors.display_name ? 'border-red-400' : 'border-gray-300'}`}
          />
          {errors.display_name && <p className="mt-1 text-xs text-red-600">{errors.display_name}</p>}
        </div>

        <div>
          <label htmlFor="bank-description" className="block text-sm font-medium text-gray-700 mb-1">Description</label>
          <textarea
            value={form.description}
            id="bank-description"
            onChange={e => setForm(f => ({ ...f, description: e.target.value }))}
            rows={3}
            className="w-full rounded border border-gray-300 px-3 py-2 text-sm"
          />
        </div>

        <div>
          <label htmlFor="bank-adapter" className="block text-sm font-medium text-gray-700 mb-1">Adapter identifier</label>
          <input id="bank-adapter" value={form.adapter_identifier} onChange={e => setForm(f => ({ ...f, adapter_identifier: e.target.value }))} placeholder="mock_bank" className="w-full rounded border border-gray-300 px-3 py-2 text-sm" />
          {errors.adapter_identifier && <p className="mt-1 text-xs text-red-600">{errors.adapter_identifier}</p>}
        </div>
        <div>
          <label htmlFor="bank-adapter-version" className="block text-sm font-medium text-gray-700 mb-1">Adapter version</label>
          <input id="bank-adapter-version" value={form.adapter_version} onChange={e => setForm(f => ({ ...f, adapter_version: e.target.value }))} className="w-full rounded border border-gray-300 px-3 py-2 text-sm" />
          {errors.adapter_version && <p className="mt-1 text-xs text-red-600">{errors.adapter_version}</p>}
        </div>

        <div>
          <label htmlFor="bank-environment" className="block text-sm font-medium text-gray-700 mb-1">Environment</label>
          <select
            value={form.environment}
            id="bank-environment"
            onChange={e => setForm(f => ({ ...f, environment: e.target.value as 'sandbox' | 'production' }))}
            className="w-full rounded border border-gray-300 px-3 py-2 text-sm"
          >
            <option value="sandbox">Sandbox</option>
            <option value="production">Production</option>
          </select>
        </div>

        <div className="flex gap-3 pt-2">
          <button
            type="submit"
            disabled={submitting}
            className="rounded-md bg-blue-600 px-4 py-2 text-sm font-medium text-white disabled:opacity-50"
          >
            {submitting ? 'Creating…' : 'Create Bank'}
          </button>
          <button
            type="button"
            onClick={() => router.back()}
            className="rounded-md border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700"
          >
            Cancel
          </button>
        </div>
      </form>
    </div>
  );
}
