'use client';

import { useCallback, useEffect, useMemo, useState } from 'react';
import { PageContainer } from '@/components/layout/PageContainer';
import { PageHeader } from '@/components/layout/PageHeader';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { useAuth } from '@/lib/auth/context';

type Stage = 'mine' | 'all' | 'pending_review' | 'pending_approval' | 'active' | 'rejected' | 'suspended';
type Organisation = { id: string; registry_reference: string; display_name: string; evidence_reference: string; status: string; creator_email: string | null; reviewer_email: string | null; approver_email: string | null; reviewer_comments: string | null; approver_comments: string | null };
type Member = { id: string; user_id: string; membership_type: 'staff' | 'member'; status: string; email: string | null; mobile_number: string | null; actor_type: string | null; evidence_reference: string | null };
type Candidate = { id: string; email: string | null; mobile_number: string | null; actor_type: 'ADMIN' | 'CUSTOMER' };

const API = '/api/v1/community/funeral/organisation-registry';

export function FuneralOrganisationsPage() {
  const { authenticatedClient, hasPermission } = useAuth();
  const canRequest = hasPermission('community.funeral.organisation.request');
  const canRead = hasPermission('community.funeral.organisation.read');
  const canReview = hasPermission('community.funeral.organisation.review');
  const canApprove = hasPermission('community.funeral.organisation.approve');
  const canManageStaff = hasPermission('community.funeral.organisation.staff.manage');
  const [stage, setStage] = useState<Stage>('mine');
  const [rows, setRows] = useState<Organisation[]>([]);
  const [selected, setSelected] = useState<Organisation | null>(null);
  const [members, setMembers] = useState<Member[]>([]);
  const [candidates, setCandidates] = useState<Candidate[]>([]);
  const [candidateId, setCandidateId] = useState('');
  const [membershipType, setMembershipType] = useState<'staff' | 'member'>('staff');
  const [evidence, setEvidence] = useState('');
  const [registryReference, setRegistryReference] = useState('');
  const [displayName, setDisplayName] = useState('');
  const [organisationEvidence, setOrganisationEvidence] = useState('');
  const [comments, setComments] = useState<Record<string, string>>({});
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const [busy, setBusy] = useState(false);

  const stages = useMemo(() => {
    const values: Stage[] = [];
    if (canRequest) values.push('mine');
    if (canRead) values.push('all', 'active');
    if (canReview) values.push('pending_review');
    if (canApprove) values.push('pending_approval');
    if (canRead) values.push('rejected', 'suspended');
    return [...new Set(values)];
  }, [canRequest, canRead, canReview, canApprove]);

  const load = useCallback(async () => {
    if (!authenticatedClient || stages.length === 0) return;
    if (!stages.includes(stage)) setStage(stages[0]!);
    try {
      const response = await authenticatedClient.get<Organisation[]>(`${API}?stage=${stages.includes(stage) ? stage : stages[0]}`);
      setRows(response.data ?? []);
      setError('');
    } catch (cause) { setError(readError(cause)); }
  }, [authenticatedClient, stage, stages]);

  const loadMembers = useCallback(async (organisationId: string) => {
    if (!authenticatedClient) return;
    try {
      const response = await authenticatedClient.get<Member[]>(`${API}/${organisationId}/members`);
      setMembers(response.data ?? []);
      if (canManageStaff) {
        const candidatesResponse = await authenticatedClient.get<Candidate[]>(`${API}/staff-candidates`);
        setCandidates(candidatesResponse.data ?? []);
      } else setCandidates([]);
    } catch (cause) { setError(readError(cause)); }
  }, [authenticatedClient, canManageStaff]);

  useEffect(() => { void load(); }, [load]);
  useEffect(() => { if (selected) void loadMembers(selected.id); }, [selected, loadMembers]);

  async function run(action: () => Promise<unknown>, success: string): Promise<void> {
    setBusy(true); setError(''); setNotice('');
    try {
      await action(); setNotice(success); await load();
      if (selected) await loadMembers(selected.id);
    } catch (cause) { setError(readError(cause)); }
    finally { setBusy(false); }
  }

  async function create(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!authenticatedClient) return;
    await run(() => authenticatedClient.post(API, {
      registry_reference: registryReference.trim(), display_name: displayName.trim(),
      evidence_reference: organisationEvidence.trim(), organisation_type: 'community_support',
    }, { idempotencyKey: crypto.randomUUID() }), 'Submitted to the Community Support reviewer queue.');
    setRegistryReference(''); setDisplayName(''); setOrganisationEvidence('');
  }

  async function decide(row: Organisation, phase: 'review' | 'approve', decision: string) {
    if (!authenticatedClient) return;
    const commentsText = comments[row.id]?.trim() ?? '';
    await run(() => authenticatedClient.post(`${API}/${row.id}/${phase}`, {
      decision, comments: commentsText === '' ? null : commentsText,
    }, { idempotencyKey: crypto.randomUUID() }), decision === 'pending_approval' ? 'Forwarded for separate approval.' : decision === 'active' ? 'Community Support organisation approved.' : 'Organisation request rejected.');
  }

  async function assignMember() {
    if (!authenticatedClient || !selected || candidateId === '' || evidence.trim() === '') return;
    await run(() => authenticatedClient.post(`${API}/${selected.id}/members`, {
      user_id: candidateId, membership_type: membershipType, evidence_reference: evidence.trim(),
    }, { idempotencyKey: crypto.randomUUID() }), 'Membership submitted for independent review.');
    setCandidateId(''); setEvidence('');
  }

  return <PageContainer>
    <PageHeader title="Funeral Support Organisation Onboarding" description="A Community Support organisation register, independent of Events organisations and the general Identity registry." />
    <Card className="mb-5 border-l-4 border-l-ok-primary"><p className="font-semibold">Community Support organisations only</p><p className="mt-1 text-sm text-text-secondary">Requests, decisions, staff memberships, and audit events are stored in the Funeral Assistance module. Event organisation records and assignments are not shared.</p></Card>
    {error !== '' && <div role="alert" className="mb-4 rounded border border-red-300 bg-red-50 p-3 text-sm text-red-900">{error}</div>}
    {notice !== '' && <div role="status" className="mb-4 rounded border border-green-300 bg-green-50 p-3 text-sm text-green-900">{notice}</div>}
    {canRequest && <Card className="mb-5"><h2 className="mb-3 text-lg font-semibold">Register a Community Support organisation</h2><form onSubmit={create} className="grid gap-3 md:grid-cols-2">
      <label className="text-sm">Organisation name<input required maxLength={200} value={displayName} onChange={e => setDisplayName(e.target.value)} className="mt-1 w-full rounded border p-2" /></label>
      <label className="text-sm">Registry reference<input required maxLength={120} value={registryReference} onChange={e => setRegistryReference(e.target.value)} className="mt-1 w-full rounded border p-2" /></label>
      <label className="text-sm md:col-span-2">Evidence reference<input required maxLength={255} value={organisationEvidence} onChange={e => setOrganisationEvidence(e.target.value)} className="mt-1 w-full rounded border p-2" /><span className="text-xs text-text-secondary">Enter a reference to reviewed evidence; do not enter passwords or sensitive documents.</span></label>
      <div><Button type="submit" loading={busy}>Submit organisation</Button></div>
    </form></Card>}
    <Card className="mb-5"><div className="mb-3 flex flex-wrap items-center justify-between gap-3"><h2 className="text-lg font-semibold">Community Support organisation register</h2><div className="flex gap-2"><select aria-label="Organisation status" value={stage} onChange={e => setStage(e.target.value as Stage)} className="rounded border p-2">{stages.map(value => <option key={value} value={value}>{value.replaceAll('_', ' ')}</option>)}</select><Button variant="secondary" onClick={() => void load()}>Refresh</Button></div></div>
      <div className="overflow-x-auto"><table className="w-full text-left text-sm"><thead><tr><th className="p-2">Organisation</th><th className="p-2">Registry reference</th><th className="p-2">Evidence</th><th className="p-2">Status</th><th className="p-2">Actors and notes</th><th className="p-2">Actions</th></tr></thead><tbody>{rows.map(row => <tr key={row.id} className="border-t align-top"><td className="p-2">{row.display_name}</td><td className="p-2">{row.registry_reference}</td><td className="p-2">{row.evidence_reference}</td><td className="p-2">{row.status.replaceAll('_', ' ')}</td><td className="p-2">Creator: {row.creator_email ?? '—'}<br />Reviewer: {row.reviewer_email ?? '—'}{row.reviewer_comments !== null && row.reviewer_comments !== '' && <><br />Review: {row.reviewer_comments}</>}<br />Approver: {row.approver_email ?? '—'}{row.approver_comments !== null && row.approver_comments !== '' && <><br />Approval: {row.approver_comments}</>}</td><td className="p-2"><div className="flex min-w-56 flex-col items-start gap-2">{row.status === 'pending_review' && canReview && <><textarea aria-label={`Review comments for ${row.display_name}`} maxLength={2000} value={comments[row.id] ?? ''} onChange={e => setComments(current => ({ ...current, [row.id]: e.target.value }))} className="w-full rounded border p-2" placeholder="Reviewer comments (optional)" /><div className="flex gap-2"><Button loading={busy} onClick={() => void decide(row, 'review', 'pending_approval')}>Forward</Button><Button variant="danger" loading={busy} onClick={() => void decide(row, 'review', 'rejected')}>Reject</Button></div></>}{row.status === 'pending_approval' && canApprove && <><textarea aria-label={`Approval comments for ${row.display_name}`} maxLength={2000} value={comments[row.id] ?? ''} onChange={e => setComments(current => ({ ...current, [row.id]: e.target.value }))} className="w-full rounded border p-2" placeholder="Approver comments (optional)" /><div className="flex gap-2"><Button loading={busy} onClick={() => void decide(row, 'approve', 'active')}>Approve</Button><Button variant="danger" loading={busy} onClick={() => void decide(row, 'approve', 'rejected')}>Reject</Button></div></>}{row.status === 'active' && (canRead || canManageStaff) && <Button variant="secondary" onClick={() => setSelected(row)}>Manage memberships</Button>}</div></td></tr>)}</tbody></table>{rows.length === 0 && <p className="p-4 text-sm text-text-secondary">No Community Support organisations found for this status.</p>}</div>
    </Card>
    {selected && <Card><div className="mb-3 flex items-center justify-between"><h2 className="text-lg font-semibold">Memberships for {selected.display_name}</h2><Button variant="ghost" onClick={() => setSelected(null)}>Close</Button></div>
      {canManageStaff && <div className="mb-4 grid gap-2 md:grid-cols-[minmax(200px,1fr)_160px_minmax(180px,1fr)_auto]"><select aria-label="Active Admin or Customer" value={candidateId} onChange={e => setCandidateId(e.target.value)} className="rounded border p-2"><option value="">Choose active Admin or Customer</option>{candidates.map(candidate => <option key={candidate.id} value={candidate.id}>{candidate.actor_type} · {candidate.email ?? candidate.mobile_number ?? candidate.id}</option>)}</select><select aria-label="Membership type" value={membershipType} onChange={e => setMembershipType(e.target.value as 'staff' | 'member')} className="rounded border p-2"><option value="staff">Organisation staff</option><option value="member">Community member</option></select><input aria-label="Membership evidence reference" value={evidence} onChange={e => setEvidence(e.target.value)} className="rounded border p-2" placeholder="Evidence reference"/><Button loading={busy} disabled={!candidateId || !evidence.trim()} onClick={() => void assignMember()}>Request membership</Button></div>}
      <ul className="divide-y">{members.map(member => <li key={member.id} className="flex flex-wrap items-center justify-between gap-2 py-2 text-sm"><span>{member.actor_type ?? 'Account'} · {member.email ?? member.mobile_number ?? member.user_id} · {member.membership_type} · {member.status}</span><span className="flex gap-2">{member.status === 'pending_review' && canReview && <><Button variant="secondary" loading={busy} onClick={() => void run(() => authenticatedClient!.post(`${API}/members/${member.id}/review`, { decision: 'active' }, { idempotencyKey: crypto.randomUUID() }), 'Membership activated.')}>Approve</Button><Button variant="danger" loading={busy} onClick={() => void run(() => authenticatedClient!.post(`${API}/members/${member.id}/review`, { decision: 'rejected' }, { idempotencyKey: crypto.randomUUID() }), 'Membership rejected.')}>Reject</Button></>}{member.status === 'active' && canManageStaff && <Button variant="danger" loading={busy} onClick={() => void run(() => authenticatedClient!.post(`${API}/members/${member.id}/revoke`, {}, { idempotencyKey: crypto.randomUUID() }), 'Membership revoked.')}>Revoke</Button>}</span></li>)}</ul>
      {members.length === 0 && <p className="py-4 text-sm text-text-secondary">No organisation memberships have been requested.</p>}
    </Card>}
  </PageContainer>;
}

function readError(cause: unknown): string {
  const error = cause as { error?: { message?: string; details?: Array<{ message?: string }> }; message?: string };
  const detail = error.error?.details?.map(item => item.message).filter((item): item is string => typeof item === 'string').join(' ');
  if (detail !== undefined && detail.length > 0) return detail;
  if (error.error?.message !== undefined && error.error.message.length > 0) return error.error.message;
  if (error.message !== undefined && error.message.length > 0) return error.message;
  return 'The Community Support organisation request failed. Retry or contact an administrator.';
}
