'use client';

import { useEffect, useMemo, useState } from 'react';
import { Eye, RefreshCw } from 'lucide-react';
import { useAuth } from '@/lib/auth/context';
import { PageContainer } from '@/components/layout/PageContainer';
import { PageHeader } from '@/components/layout/PageHeader';
import { Table } from '@/components/ui/Table';
import { Button } from '@/components/ui/Button';
import { Badge } from '@/components/ui/Badge';
import { Dialog } from '@/components/ui/Dialog';
import { Loading } from '@/components/ui/Loading';
import { ErrorState } from '@/components/ui/ErrorState';
import { NotificationsApi, errorMessage, type Delivery, type Page } from './api';
import { NotificationNav, field, notificationEventLabel } from './shared';

export function NotificationLogPage() {
  const { authenticatedClient: client, hasPermission } = useAuth();
  const api = useMemo(() => client ? new NotificationsApi(client) : null, [client]);
  const canRead = hasPermission('notifications.log.read');
  const canRetry = hasPermission('notifications.retry');
  const [filters, setFilters] = useState({ channel: '', status: '', from: '', to: '' });
  const [page, setPage] = useState(1);
  const [data, setData] = useState<Page<Delivery> | null>(null);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const [reload, setReload] = useState(0);
  const [busy, setBusy] = useState<string | null>(null);
  const [selectedDelivery, setSelectedDelivery] = useState<Delivery | null>(null);
  const invalid = Boolean(filters.from && filters.to && filters.from > filters.to);

  useEffect(() => {
    let active = true;
    if (api && canRead && !invalid) {
      setData(null);
      setError('');
      const query = new URLSearchParams({ page: String(page) });
      Object.entries(filters).forEach(([key, value]) => {
        if (value) query.set(key, value);
      });
      api.log(query)
        .then((result) => { if (active) setData(result); })
        .catch((cause: unknown) => { if (active) setError(errorMessage(cause)); });
    }
    return () => { active = false; };
  }, [api, canRead, filters, page, reload, invalid]);

  useEffect(() => {
    if (!data) return;
    const expirations = data.data
      .filter((row) => row.poc_preview && row.poc_preview_expires_at)
      .map((row) => new Date(row.poc_preview_expires_at as string).getTime());
    if (expirations.length === 0) return;
    const delay = Math.max(0, Math.min(...expirations) - Date.now());
    const timer = window.setTimeout(() => {
      const expired = (row: Delivery) => Boolean(
        row.poc_preview && row.poc_preview_expires_at
        && new Date(row.poc_preview_expires_at).getTime() <= Date.now(),
      );
      setData((current) => current ? {
        ...current,
        data: current.data.map((row) => expired(row) ? {
          ...row,
          subject: null,
          body: null,
          poc_preview: false,
          message_preview_label: null,
          poc_preview_expired: true,
        } : row),
      } : current);
      setSelectedDelivery((current) => current && expired(current) ? {
        ...current,
        subject: null,
        body: null,
        poc_preview: false,
        message_preview_label: null,
        poc_preview_expired: true,
      } : current);
    }, delay);
    return () => window.clearTimeout(timer);
  }, [data]);

  async function retryDelivery(id: string) {
    if (!api) return;
    setBusy(id);
    setError('');
    try {
      await api.retry(id);
      setNotice('Retry queued.');
      setReload((value) => value + 1);
    } catch (cause) {
      setError(errorMessage(cause));
    } finally {
      setBusy(null);
    }
  }

  function updateFilter(key: keyof typeof filters, value: string) {
    setFilters((current) => ({ ...current, [key]: value }));
    setPage(1);
  }

  if (!canRead) {
    return <PageContainer><p role="alert">Access denied</p></PageContainer>;
  }

  return (
    <PageContainer>
      <PageHeader
        title="Notification delivery log"
        description="Inspect delivery outcomes and the message details recorded for customer notifications."
        actions={(
          <Button variant="secondary" onClick={() => { setNotice(''); setReload((value) => value + 1); }} disabled={!api || busy !== null}>
            <RefreshCw size={14} aria-hidden="true" /> Refresh
          </Button>
        )}
      />
      <NotificationNav />

      <div className="mb-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <label>Channel
          <select aria-label="Channel" className={field} value={filters.channel} onChange={(event) => updateFilter('channel', event.target.value)}>
            <option value="">All channels</option>
            {['email', 'sms', 'push', 'in_app', 'system'].map((value) => (
              <option key={value} value={value}>{value === 'system' ? 'System (not sent)' : value.toUpperCase()}</option>
            ))}
          </select>
        </label>
        <label>Status
          <select aria-label="Status" className={field} value={filters.status} onChange={(event) => updateFilter('status', event.target.value)}>
            <option value="">All statuses</option>
            {['sent', 'failed', 'bounced', 'queued', 'delivered', 'permanently_failed'].map((value) => (
              <option key={value} value={value}>{value.replaceAll('_', ' ')}</option>
            ))}
          </select>
        </label>
        {(['from', 'to'] as const).map((key) => (
          <label key={key}>{key === 'from' ? 'From date (UTC)' : 'To date (UTC)'}
            <input
              aria-label={key === 'from' ? 'From date (UTC)' : 'To date (UTC)'}
              className={field}
              type="date"
              value={filters[key]}
              onChange={(event) => updateFilter(key, event.target.value)}
            />
          </label>
        ))}
      </div>

      {invalid && <p role="alert" className="mb-3 text-sm text-ok-error">To date must be on or after From date.</p>}
      {error && <ErrorState message={error} onRetry={() => setReload((value) => value + 1)} />}
      <p role="status" aria-label="Delivery action status" className="mb-3 text-sm text-text-secondary">{notice}</p>

      {!invalid && (!data ? <Loading label="Loading deliveries" /> : <>
        {data.data.length === 0 ? (
          <p className="py-8 text-center text-text-secondary">No deliveries match these filters.</p>
        ) : (
          <Table
            data={data.data}
            getRowKey={(row) => row.id}
            emptyMessage="No deliveries match these filters."
            columns={[
              { key: 'recipient', header: 'Recipient', render: (row) => <span className="block min-w-[10rem] break-all">{row.recipient}</span> },
              { key: 'channel', header: 'Channel', render: (row) => row.channel === 'system' ? 'System (not sent)' : row.channel.toUpperCase() },
              { key: 'event', header: 'Notification', render: (row) => notificationEventLabel(row.event) },
              { key: 'status', header: 'Status', render: (row) => <Badge>{row.status.replaceAll('_', ' ')}</Badge> },
              { key: 'timestamp', header: 'Timestamp', render: (row) => new Date(row.timestamp).toLocaleString() },
              { key: 'correlation_id', header: 'Correlation ID', render: (row) => row.correlation_id ? <span title={row.correlation_id}>{row.correlation_id.slice(0, 8)}...</span> : '-' },
              { key: 'last_attempt_at', header: 'Last attempt', render: (row) => row.last_attempt_at ? new Date(row.last_attempt_at).toLocaleString() : 'Not attempted' },
              { key: 'attempt_count', header: 'Attempts' },
              { key: 'error', header: 'Delivery detail', render: (row) => row.error_code ? <span title={row.error_message ?? undefined}>{row.error_code.replaceAll('_', ' ')}</span> : '-' },
              { key: 'actions', header: 'Actions', render: (row) => (
                <div className="flex flex-wrap gap-2">
                  <Button variant="secondary" onClick={() => setSelectedDelivery(row)}>
                    <Eye size={14} aria-hidden="true" /> View details
                  </Button>
                  {canRetry && row.channel !== 'system' && ['failed', 'permanently_failed'].includes(row.status) && (
                    <Button variant="secondary" disabled={busy !== null} onClick={() => void retryDelivery(row.id)}>Retry</Button>
                  )}
                </div>
              ) },
            ]}
          />
        )}
        <div className="mt-4 flex items-center gap-3">
          <Button variant="secondary" disabled={page <= 1} onClick={() => setPage((value) => value - 1)}>Previous</Button>
          <span>Page {page} of {data.meta.last_page}</span>
          <Button variant="secondary" disabled={page >= data.meta.last_page} onClick={() => setPage((value) => value + 1)}>Next</Button>
        </div>
      </>)}

      <Dialog
        open={selectedDelivery !== null}
        onClose={() => setSelectedDelivery(null)}
        title="Notification delivery details"
        overlayClassName="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4"
        className="max-h-[90vh] w-full max-w-2xl overflow-y-auto rounded-xl bg-ok-surface p-6 shadow-xl"
      >
        {selectedDelivery && (
          <div className="mt-4 space-y-4 text-sm">
            <dl className="grid gap-3 sm:grid-cols-2">
              <Detail label="Notification" value={notificationEventLabel(selectedDelivery.event)} />
              <Detail label="Recipient" value={selectedDelivery.recipient} />
              <Detail label="Channel" value={selectedDelivery.channel === 'system' ? 'System (not sent)' : selectedDelivery.channel.toUpperCase()} />
              <Detail label="Status" value={selectedDelivery.status.replaceAll('_', ' ')} />
              <Detail label="Created" value={new Date(selectedDelivery.timestamp).toLocaleString()} />
              <Detail label="Last attempt" value={selectedDelivery.last_attempt_at ? new Date(selectedDelivery.last_attempt_at).toLocaleString() : 'Not attempted'} />
              <Detail label="Attempts" value={String(selectedDelivery.attempt_count)} />
              <Detail label="Provider reference" value={selectedDelivery.provider_reference ?? 'Not provided'} />
              <Detail label="Correlation ID" value={selectedDelivery.correlation_id ?? 'Not provided'} />
              <Detail label="Delivery error" value={selectedDelivery.error_code ? `${selectedDelivery.error_code}${selectedDelivery.error_message ? ` — ${selectedDelivery.error_message}` : ''}` : 'None'} />
            </dl>
            {selectedDelivery.poc_preview_expired ? (
              <p className="rounded-lg border border-ok-border bg-ok-hover-bg p-3 text-text-secondary">
                This POC code preview has expired. Request a new OTP or temporary PIN to view a fresh demo message.
              </p>
            ) : selectedDelivery.content_redacted ? (
              <p className="rounded-lg border border-ok-border bg-ok-hover-bg p-3 text-text-secondary">
                Message content is hidden for this security notification.
              </p>
            ) : (
              <div className="space-y-3 rounded-lg border border-ok-border p-4">
                {selectedDelivery.poc_preview && (
                  <p className="rounded-md border border-amber-300 bg-amber-50 p-3 text-amber-900">
                    {selectedDelivery.message_preview_label ?? 'POC message preview'} — simulated because the SMS/email provider is not connected. This preview expires shortly.
                  </p>
                )}
                <div>
                  <h3 className="mb-1 font-semibold text-text-primary">Subject</h3>
                  <p className="whitespace-pre-wrap break-words text-text-secondary">{selectedDelivery.subject || 'No subject recorded'}</p>
                </div>
                <div>
                  <h3 className="mb-1 font-semibold text-text-primary">{selectedDelivery.poc_preview ? 'Message body' : 'Message sent'}</h3>
                  <p className="whitespace-pre-wrap break-words text-text-secondary">{selectedDelivery.body || 'No message content recorded'}</p>
                </div>
              </div>
            )}
          </div>
        )}
      </Dialog>
    </PageContainer>
  );
}

function Detail({ label, value }: { label: string; value: string }) {
  return <div className="min-w-0"><dt className="text-xs font-medium uppercase tracking-wide text-text-secondary">{label}</dt><dd className="mt-1 break-words text-text-primary">{value}</dd></div>;
}
