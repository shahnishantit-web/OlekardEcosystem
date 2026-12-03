'use client';

import { useEffect, useMemo, useState } from 'react';
import { Eye, RefreshCw, Search } from 'lucide-react';
import { useAuth } from '@/lib/auth/context';
import { PageContainer } from '@/components/layout/PageContainer';
import { PageHeader } from '@/components/layout/PageHeader';
import { Table } from '@/components/ui/Table';
import { Button } from '@/components/ui/Button';
import { Dialog } from '@/components/ui/Dialog';
import { Loading } from '@/components/ui/Loading';
import { ErrorState } from '@/components/ui/ErrorState';
import { NotificationsApi, errorMessage, type MailpitMessage, type MailpitMessageSummary, type Page } from './api';
import { NotificationNav, field } from './shared';

export function MailpitInboxPage() {
  const { authenticatedClient: client, hasPermission } = useAuth();
  const api = useMemo(() => client ? new NotificationsApi(client) : null, [client]);
  const allowed = hasPermission('notifications.mailpit.read');
  const [query, setQuery] = useState('');
  const [appliedQuery, setAppliedQuery] = useState('');
  const [page, setPage] = useState(1);
  const [data, setData] = useState<Page<MailpitMessageSummary> | null>(null);
  const [error, setError] = useState('');
  const [reload, setReload] = useState(0);
  const [selectedId, setSelectedId] = useState<string | null>(null);
  const [message, setMessage] = useState<MailpitMessage | null>(null);
  const [detailError, setDetailError] = useState('');
  const [detailReload, setDetailReload] = useState(0);

  useEffect(() => {
    let active = true;
    if (!api || !allowed) return () => { active = false; };
    setData(null);
    setError('');
    const params = new URLSearchParams({ page: String(page), per_page: '20' });
    if (appliedQuery) params.set('q', appliedQuery);
    api.mailpitMessages(params).then(result => { if (active) setData(result); })
      .catch(cause => { if (active) setError(errorMessage(cause)); });
    return () => { active = false; };
  }, [api, allowed, appliedQuery, page, reload]);

  useEffect(() => {
    let active = true;
    if (!api || selectedId === null || !allowed) return () => { active = false; };
    setMessage(null);
    setDetailError('');
    api.mailpitMessage(selectedId).then(result => { if (active) setMessage(result); })
      .catch(cause => { if (active) setDetailError(errorMessage(cause)); });
    return () => { active = false; };
  }, [api, selectedId, allowed, detailReload]);

  if (!allowed) return <PageContainer><p role="alert">Access denied</p></PageContainer>;

  return <PageContainer>
    <PageHeader title="Mailpit inbox" description="Inspect email captured by the local development mail server. Messages here are not proof of delivery to a real recipient." actions={(
      <Button variant="secondary" onClick={() => setReload(value => value + 1)} disabled={!api}>
        <RefreshCw size={14} aria-hidden="true" /> Refresh
      </Button>
    )} />
    <NotificationNav />
    <form className="mb-5 flex max-w-2xl gap-2" onSubmit={event => { event.preventDefault(); setPage(1); setAppliedQuery(query.trim()); }}>
      <label className="sr-only" htmlFor="mailpit-search">Search captured mail</label>
      <input id="mailpit-search" className={field} value={query} onChange={event => setQuery(event.target.value)} placeholder="Search sender, recipient, or subject" />
      <Button type="submit"><Search size={15} aria-hidden="true" /> Search</Button>
    </form>
    {error && <ErrorState message={error} onRetry={() => setReload(value => value + 1)} />}
    {!error && !data ? <Loading label="Loading Mailpit messages" /> : data && <>
      <p className="mb-3 text-sm text-text-secondary">{data.meta.total} captured message{data.meta.total === 1 ? '' : 's'}</p>
      <Table data={data.data} getRowKey={row => row.id} emptyMessage="No captured messages found." columns={[
        { key: 'created_at', header: 'Received', render: row => row.created_at ? new Date(row.created_at).toLocaleString() : '—' },
        { key: 'from', header: 'From', render: row => <span className="block min-w-[10rem] break-all">{row.from ?? 'Unknown sender'}</span> },
        { key: 'to', header: 'To', render: row => <span className="block min-w-[10rem] break-all">{row.to.join(', ') || 'No recipient'}</span> },
        { key: 'subject', header: 'Subject', render: row => <span className="block min-w-[12rem] break-words">{row.subject || '(no subject)'}</span> },
        { key: 'snippet', header: 'Preview', render: row => <span className="block max-w-sm truncate text-text-secondary">{row.snippet}</span> },
        { key: 'actions', header: 'Actions', render: row => <Button variant="secondary" onClick={() => setSelectedId(row.id)}><Eye size={14} aria-hidden="true" /> View</Button> },
      ]} />
      <div className="mt-4 flex items-center gap-3">
        <Button variant="secondary" disabled={page <= 1} onClick={() => setPage(value => value - 1)}>Previous</Button>
        <span>Page {page} of {data.meta.last_page}</span>
        <Button variant="secondary" disabled={page >= data.meta.last_page} onClick={() => setPage(value => value + 1)}>Next</Button>
      </div>
    </>}

    <Dialog open={selectedId !== null} onClose={() => setSelectedId(null)} title="Captured email details"
      overlayClassName="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4"
      className="max-h-[90vh] w-full max-w-3xl overflow-y-auto rounded-xl bg-ok-surface p-6 shadow-xl">
      {detailError ? <ErrorState message={detailError} onRetry={() => setDetailReload(value => value + 1)} /> : !message ? <Loading label="Loading message" /> : <div className="mt-4 space-y-4 text-sm">
        <dl className="grid gap-3 sm:grid-cols-2">
          <Detail label="Subject" value={message.subject} />
          <Detail label="Received" value={message.created_at ? new Date(message.created_at).toLocaleString() : '—'} />
          <Detail label="From" value={message.from ?? 'Unknown sender'} />
          <Detail label="To" value={message.to.join(', ') || '—'} />
          {message.cc.length > 0 && <Detail label="CC" value={message.cc.join(', ')} />}
          {message.bcc.length > 0 && <Detail label="BCC" value={message.bcc.join(', ')} />}
        </dl>
        {message.text && <section><h3 className="mb-1 font-semibold">Plain text body</h3><pre className="max-h-96 overflow-auto whitespace-pre-wrap break-words rounded-lg border border-ok-border bg-ok-hover-bg p-3 font-sans">{message.text}</pre></section>}
        {message.html && <details><summary className="cursor-pointer font-semibold">HTML source</summary><pre className="mt-2 max-h-96 overflow-auto whitespace-pre-wrap break-words rounded-lg border border-ok-border bg-ok-hover-bg p-3">{message.html}</pre></details>}
        {!message.text && !message.html && <p className="text-text-secondary">No message body is available.</p>}
        {message.attachments.length > 0 && <p className="text-text-secondary">Attachments: {message.attachments.length} (open them in the local Mailpit interface).</p>}
      </div>}
    </Dialog>
  </PageContainer>;
}

function Detail({ label, value }: { label: string; value: string }) {
  return <div className="min-w-0"><dt className="text-xs font-medium uppercase tracking-wide text-text-secondary">{label}</dt><dd className="mt-1 break-words text-text-primary">{value}</dd></div>;
}
