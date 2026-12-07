'use client';

import { useState } from 'react';
import type { AuthenticatedApiClient } from '@/lib/api/authenticated-client';
import { Button } from '@/components/ui/Button';

type Props = { client: AuthenticatedApiClient; onStarted: () => void };

export function CustomerOnboardingPanel({ client, onStarted }: Props) {
  const [open, setOpen] = useState(false);
  const [firstName, setFirstName] = useState('');
  const [lastName, setLastName] = useState('');
  const [phone, setPhone] = useState('+267');
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState('');
  const [error, setError] = useState('');

  async function submit(event: React.FormEvent) {
    event.preventDefault();
    setBusy(true); setError(''); setMessage('');
    try {
      const result = await client.post<Record<string, unknown>>(
        '/v1/admin/customers/onboarding',
        { first_name: firstName.trim(), last_name: lastName.trim(), phone: phone.trim() },
        { idempotencyKey: crypto.randomUUID() },
      );
      const status = (result.data.status ?? 'pending_verification').toString();
      setMessage(status === 'pending_verification'
        ? 'Pending customer verification. Ask the customer to open the Customer App, tap Get started, enter this same number, verify the code, review their name, and set their private PIN. Admin cannot view the code or PIN.'
        : `Customer onboarding status: ${status}.`);
      onStarted();
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'Could not start or resume Customer onboarding. Check the number and try again.');
    } finally { setBusy(false); }
  }

  return <section className="mb-5 rounded-xl border border-ok-border bg-ok-surface p-4">
    <div className="flex flex-wrap items-center justify-between gap-3">
      <div>
        <h2 className="font-semibold text-text-primary">Onboard Customer</h2>
        <p className="text-sm text-text-secondary">Start or resume the shared phone-verification process. Customers finish setup in the Customer App.</p>
      </div>
      <Button type="button" variant="secondary" onClick={() => { setOpen(v => !v); setError(''); setMessage(''); }}>{open ? 'Close' : 'Onboard Customer'}</Button>
    </div>
    {open && <form onSubmit={submit} className="mt-4 grid gap-3 md:grid-cols-2">
      <label className="grid gap-1 text-sm">First name<input required maxLength={100} autoComplete="given-name" value={firstName} onChange={e => setFirstName(e.target.value)} className="rounded border border-ok-border px-3 py-2" /></label>
      <label className="grid gap-1 text-sm">Last name<input required maxLength={100} autoComplete="family-name" value={lastName} onChange={e => setLastName(e.target.value)} className="rounded border border-ok-border px-3 py-2" /></label>
      <label className="grid gap-1 text-sm md:col-span-2">Mobile number<input required type="tel" autoComplete="tel" inputMode="tel" placeholder="+267 71 000 000" value={phone} onChange={e => setPhone(e.target.value)} className="rounded border border-ok-border px-3 py-2" /><span className="text-xs text-text-secondary">Botswana numbers may be entered locally; use a country calling code for other countries.</span></label>
      {error && <p role="alert" className="md:col-span-2 rounded bg-red-50 p-3 text-sm text-red-800">{error}</p>}
      {message && <p role="status" className="md:col-span-2 rounded bg-blue-50 p-3 text-sm text-blue-900">{message}</p>}
      <div className="md:col-span-2 flex justify-end"><Button type="submit" disabled={busy}>{busy ? 'Starting…' : 'Start or resume onboarding'}</Button></div>
    </form>}
  </section>;
}
