'use client';

import { useCallback, useEffect, useState } from 'react';
import { useRouter } from 'next/navigation';
import { PageContainer } from '@/components/layout/PageContainer';
import { PageHeader } from '@/components/layout/PageHeader';
import { Card } from '@/components/ui/Card';
import { Button } from '@/components/ui/Button';
import { useAuth } from '@/lib/auth/context';

type EventOrganisation = { id: string; registry_reference: string; display_name: string; status: string; evidence_reference: string; requested_by: string; creator_email: string | null; reviewer_email: string | null; approver_email: string | null; reviewer_comments?: string | null; approver_comments?: string | null };
type Staff = { id: string; user_id: string; status: string; email: string | null; mobile_number: string | null; actor_type: 'ADMIN' | 'AGENT' | null; has_gate_validate_permission: boolean };
type Candidate = { id: string; email: string | null; mobile_number: string | null; actor_type: 'ADMIN' | 'AGENT' };
type Stage = 'all' | 'mine' | 'pending_review' | 'pending_approval' | 'active' | 'rejected' | 'suspended';

const stages: Stage[] = ['mine', 'all', 'pending_review', 'pending_approval', 'active', 'rejected', 'suspended'];

export function EventOrganisationsPage() {
  const { authenticatedClient, hasPermission } = useAuth();
  const router = useRouter();
  const canRequest = hasPermission('events.organisation.request');
  const canReview = hasPermission('events.organisation.review');
  const canApprove = hasPermission('events.organisation.approve');
  const canRead = hasPermission('events.organisation.read');
  const canManageStaff = hasPermission('events.organisation.staff.manage');
  const [stage, setStage] = useState<Stage>('mine');
  const [rows, setRows] = useState<EventOrganisation[]>([]);
  const [selected, setSelected] = useState<EventOrganisation | null>(null);
  const [staff, setStaff] = useState<Staff[]>([]);
  const [candidates, setCandidates] = useState<Candidate[]>([]);
  const [selectedCandidateIds, setSelectedCandidateIds] = useState<string[]>([]);
  const [registryReference, setRegistryReference] = useState('');
  const [displayName, setDisplayName] = useState('');
  const [evidence, setEvidence] = useState('');
  const [decisionComments, setDecisionComments] = useState<Record<string, string>>({});
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const [busy, setBusy] = useState(false);
  const visibleStages = stages.filter(value => value === 'mine' ? canRequest : value === 'pending_review' ? canReview : value === 'pending_approval' ? canApprove : canRead);

  const load = useCallback(async () => {
    if (!authenticatedClient) return;
    try {
      const response = await authenticatedClient.get<EventOrganisation[]>(`/v1/events/organisation-management?stage=${stage}`);
      setRows(response.data);
      setError('');
    } catch (cause) { setError(readError(cause)); }
  }, [authenticatedClient, stage]);

  const loadStaff = useCallback(async (organisationId: string) => {
    if (!authenticatedClient) return;
    try {
      const staffResponse = await authenticatedClient.get<Staff[]>(`/v1/events/organisation-management/${organisationId}/staff`);
      setStaff(staffResponse.data);
      if (canManageStaff) {
        const candidateResponse = await authenticatedClient.get<Candidate[]>('/v1/events/organisation-management/staff-candidates');
        setCandidates(candidateResponse.data);
      } else setCandidates([]);
    } catch (cause) { setError(readError(cause)); }
  }, [authenticatedClient, canManageStaff]);

  useEffect(() => { void load(); }, [load]);
  useEffect(() => { if (selected) void loadStaff(selected.id); }, [selected, loadStaff]);
  useEffect(() => {
    if (visibleStages.includes(stage)) return;
    setStage(canRequest ? 'mine' : canReview ? 'pending_review' : canApprove ? 'pending_approval' : 'all');
  }, [visibleStages, stage, canRequest, canReview, canApprove]);

  async function run(action: () => Promise<unknown>, success: string): Promise<boolean> {
    setBusy(true); setError(''); setNotice('');
    try { await action(); setNotice(success); await load(); if (selected) await loadStaff(selected.id); return true; }
    catch (cause) { setError(readError(cause)); return false; }
    finally { setBusy(false); }
  }

  async function grantGateRole(member: Staff) {
    if (!authenticatedClient || !selected) return;
    const granted = await run(() => authenticatedClient.post(
      `/v1/events/organisation-management/${selected.id}/staff/${member.user_id}/gate-attendant-role`,
      {}, { idempotencyKey: crypto.randomUUID() },
    ), 'Agent received the gate-validation role in the Agent permission context.');
    if (granted) await loadStaff(selected.id);
  }

  async function assignSelectedStaff() {
    if (!authenticatedClient || !selected || selectedCandidateIds.length === 0) return;
    const count = selectedCandidateIds.length;
    const assigned = await run(() => authenticatedClient.post(
      `/v1/events/organisation-management/${selected.id}/staff`,
      { user_ids: selectedCandidateIds, evidence_reference: 'admin-assigned' },
      { idempotencyKey: crypto.randomUUID() },
    ), `${count} staff ${count === 1 ? 'member was' : 'members were'} assigned to the organisation.`);
    if (assigned) setSelectedCandidateIds([]);
  }

  async function createOrganisation(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!authenticatedClient) return;
    const created = await run(() => authenticatedClient.post('/v1/events/organisation-management', {
      registry_reference: registryReference.trim(), display_name: displayName.trim(), evidence_reference: evidence.trim(), organisation_type: 'event_organiser',
    }, { idempotencyKey: crypto.randomUUID() }), 'Submitted to Events organisation review.');
    if (created) { setRegistryReference(''); setDisplayName(''); setEvidence(''); }
  }

  async function decideOrganisation(row: EventOrganisation, decision: 'pending_approval' | 'rejected' | 'active', phase: 'review' | 'approve') {
    if (!authenticatedClient) return;
    const comments = decisionComments[row.id]?.trim() ?? '';
    const success = decision === 'pending_approval' ? 'Forwarded for separate approval.'
      : decision === 'active' ? 'Organisation approved and available in Event Authoring.'
      : 'Organisation rejected.';
    const completed = await run(() => authenticatedClient.post(
      `/v1/events/organisation-management/${row.id}/${phase}`,
      { decision, comments: comments === '' ? null : comments },
      { idempotencyKey: crypto.randomUUID() },
    ), success);
    if (completed) setDecisionComments(current => ({ ...current, [row.id]: '' }));
  }

  return <PageContainer>
    <PageHeader title="Event Organisation Onboarding & Staff" description="Manage organisations and staff for Events only. This workflow is independent and does not create shared Identity organisation memberships." />
    <Card className="mb-5 border-l-4 border-l-ok-primary">
      <p className="font-semibold">Events-only organisation lifecycle</p>
      <p className="mt-1 text-sm text-text-secondary">Submit Ã¢â€ â€™ independent reviewer Ã¢â€ â€™ separate approver. Once approved, assign active Admin staff and approved active Agents here. Admins receive event permissions; Agents can be assigned gate validation after their global permission is granted.</p>
    </Card>
    {error !== '' && <div role="alert" className="mb-4 rounded border border-red-300 bg-red-50 p-3 text-sm text-red-900">{error}</div>}
    {notice !== '' && <div role="status" className="mb-4 rounded border border-green-300 bg-green-50 p-3 text-sm text-green-900">{notice}</div>}
    {canRequest && <Card className="mb-5"><h2 className="mb-1 text-lg font-semibold">Register an event organisation</h2><p className="mb-3 text-xs text-text-secondary"><RequiredMark /> marks a required field.</p><form onSubmit={createOrganisation} className="grid gap-3 md:grid-cols-2">
      <label className="text-sm">Organisation name <RequiredMark /><input required maxLength={200} value={displayName} onChange={e => setDisplayName(e.target.value)} className="mt-1 w-full rounded border p-2" /></label>
      <label className="text-sm">Registry reference <RequiredMark /><input required maxLength={120} value={registryReference} onChange={e => setRegistryReference(e.target.value)} className="mt-1 w-full rounded border p-2" /></label>
      <label className="text-sm md:col-span-2">Evidence reference <RequiredMark /><input required maxLength={255} value={evidence} onChange={e => setEvidence(e.target.value)} className="mt-1 w-full rounded border p-2" /><span className="text-xs text-text-secondary">Store a reference to the reviewed evidence; do not enter credentials or sensitive documents here.</span></label>
      <div><Button type="submit" loading={busy}>Submit organisation</Button></div>
    </form></Card>}
    <Card className="mb-5"><div className="mb-3 flex flex-wrap items-center justify-between gap-3"><h2 className="text-lg font-semibold">Events organisations</h2><div className="flex gap-2"><select aria-label="Organisation status" value={stage} onChange={e => setStage(e.target.value as Stage)} className="rounded border p-2">{visibleStages.map(value => <option key={value} value={value}>{value.replaceAll('_', ' ')}</option>)}</select><Button variant="secondary" onClick={() => void load()}>Refresh</Button></div></div>
      <div className="overflow-x-auto"><table className="w-full text-left text-sm"><thead><tr><th className="p-2">Organisation</th><th className="p-2">Registry reference</th><th className="p-2">Evidence reference</th><th className="p-2">Status</th><th className="p-2">Actors and notes</th><th className="p-2">Actions</th></tr></thead><tbody>{rows.map(row => <tr key={row.id} className="border-t align-top"><td className="p-2">{row.display_name}</td><td className="p-2">{row.registry_reference}</td><td className="p-2">{row.evidence_reference}</td><td className="p-2">{row.status.replaceAll('_', ' ')}</td><td className="p-2">Created: {row.creator_email ?? row.requested_by}<br />Reviewed: {row.reviewer_email ?? '?'}{row.reviewer_comments && <><br />Review note: {row.reviewer_comments}</>}<br />Approved: {row.approver_email ?? '?'}{row.approver_comments && <><br />Approval note: {row.approver_comments}</>}</td><td className="p-2"><div className="flex min-w-52 flex-col items-start gap-2">{row.status === 'pending_review' && canReview && <><label className="w-full text-xs">Reviewer comments (optional)<textarea aria-label={`Reviewer comments for ${row.display_name}`} maxLength={2000} value={decisionComments[row.id] ?? ''} onChange={event => setDecisionComments(current => ({ ...current, [row.id]: event.target.value }))} className="mt-1 w-full rounded border p-2" /></label><div className="flex flex-wrap gap-2"><Button loading={busy} onClick={() => void decideOrganisation(row, 'pending_approval', 'review')}>Review &amp; forward</Button><Button variant="danger" loading={busy} onClick={() => void decideOrganisation(row, 'rejected', 'review')}>Reject</Button></div></>}{row.status === 'pending_approval' && canApprove && <><label className="w-full text-xs">Approver comments (optional)<textarea aria-label={`Approver comments for ${row.display_name}`} maxLength={2000} value={decisionComments[row.id] ?? ''} onChange={event => setDecisionComments(current => ({ ...current, [row.id]: event.target.value }))} className="mt-1 w-full rounded border p-2" /></label><div className="flex flex-wrap gap-2"><Button loading={busy} onClick={() => void decideOrganisation(row, 'active', 'approve')}>Approve</Button><Button variant="danger" loading={busy} onClick={() => void decideOrganisation(row, 'rejected', 'approve')}>Reject</Button></div></>}{row.status === 'active' && (canRead || canRequest) && <Button variant="secondary" onClick={() => { setSelected(row); }}>Manage staff</Button>}</div></td></tr>)}</tbody></table>{rows.length === 0 && <p className="p-4 text-sm text-text-secondary">No Events organisations found for this status.</p>}</div>
    </Card>
    {selected && <Card><div className="mb-3 flex items-center justify-between"><h2 className="text-lg font-semibold">Staff for {selected.display_name}</h2><Button variant="ghost" onClick={() => { setSelectedCandidateIds([]); setSelected(null); }}>Close</Button></div>{canManageStaff && <div className="mb-5"><fieldset disabled={busy} className="rounded border p-3"><legend className="px-1 text-sm font-semibold">Select staff to assign <RequiredMark /></legend>{candidates.filter(candidate => !staff.some(member => member.user_id === candidate.id && member.status === 'active')).length === 0 ? <p className="text-sm text-text-secondary">No unassigned eligible Admins or Agents are available.</p> : <><div className="max-h-64 space-y-2 overflow-y-auto">{candidates.filter(candidate => !staff.some(member => member.user_id === candidate.id && member.status === 'active')).map(candidate => <label key={candidate.id} className="flex cursor-pointer items-center gap-3 rounded px-2 py-2 text-sm hover:bg-surface-secondary"><input type="checkbox" checked={selectedCandidateIds.includes(candidate.id)} onChange={event => setSelectedCandidateIds(current => event.target.checked ? [...current, candidate.id] : current.filter(id => id !== candidate.id))} /> <span>{candidate.actor_type} · {candidate.email ?? candidate.mobile_number ?? candidate.id}</span></label>)}</div><div className="mt-3 flex flex-wrap items-center gap-3"><Button loading={busy} disabled={selectedCandidateIds.length === 0} onClick={() => void assignSelectedStaff()}>Assign selected staff ({selectedCandidateIds.length})</Button><span className="text-sm text-text-secondary">Assignments activate together; if one account is ineligible, none are assigned.</span></div></>}</fieldset></div>}<h3 className="mb-2 font-medium">Assigned staff</h3><ul className="divide-y">{staff.map(member => <li key={member.id} className="flex items-center justify-between py-2 text-sm"><span>{member.actor_type ?? 'Account'} · {member.email ?? member.mobile_number ?? member.user_id} · {member.status}</span>{member.status === 'active' && canManageStaff && <Button variant="danger" loading={busy} onClick={() => void run(() => authenticatedClient!.delete(`/v1/events/organisation-management/staff/${member.id}`, { idempotencyKey: crypto.randomUUID() }), 'Staff affiliation revoked; event assignments were revoked too.')}>Revoke</Button>}</li>)}</ul>{hasPermission('events.assignment.grant') && <div className="mt-3 flex flex-wrap gap-2">{staff.filter(member => member.status === 'active' && member.actor_type === 'AGENT' && !member.has_gate_validate_permission).map(member => <Button key={member.user_id} variant="secondary" loading={busy} onClick={() => void grantGateRole(member)}>Grant gate attendant role to {member.email ?? member.mobile_number ?? member.user_id}</Button>)}</div>}<p className="mt-4 text-sm text-text-secondary">Next: open <button className="underline" onClick={() => router.push('/community/events')}>Event Authoring &amp; Review</button> to assign the event team, create gates and assign Agents.</p></Card>}
  </PageContainer>;
}

function readError(cause: unknown): string {
  const error = cause as { error?: { message?: string; details?: Array<{ message?: string }> }; message?: string };
  const detail = error.error?.details?.map(item => item.message).filter((item): item is string => typeof item === 'string').join(' ');
  if (detail !== undefined && detail.length > 0) return detail;
  if (error.error?.message !== undefined && error.error.message.length > 0) return error.error.message;
  if (error.message !== undefined && error.message.length > 0) return error.message;
  return 'The Events organisation request failed. Retry or contact an administrator.';
}

function RequiredMark() {
  return <span aria-hidden="true" className="contents font-semibold text-red-600">*</span>;
}
