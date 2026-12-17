'use client';

import { useCallback, useEffect, useMemo, useState, type ChangeEvent, type FormEvent } from 'react';
import { PageContainer } from '@/components/layout/PageContainer';
import { PageHeader } from '@/components/layout/PageHeader';
import { Card } from '@/components/ui/Card';
import { Button } from '@/components/ui/Button';
import { useAuth } from '@/lib/auth/context';

type Organisation = { id: string; display_name: string; registry_reference: string; status: string; country_id?: string | null };
type Location = { id: string; parent_id: string | null; level: string; code: string; display_name: string; location_type?: string | null };
type Membership = {
  id: string; organisation_id: string; user_id: string; status: string; evidence_reference: string;
  membership_source?: string; source_reference?: string | null; requested_by: string; reviewed_by: string | null;
  created_at: string; organisation_name: string; user_email: string | null; user_mobile_number?: string | null; user_actor_type?: string; requester_email: string | null; reviewer_email: string | null;
};
type DirectoryMember = Membership & { user_mobile_number: string | null; user_status: string; user_actor_type: string };
type StaffCandidate = { id: string; actor_type: 'CUSTOMER' | 'ADMIN' | 'AGENT'; email?: string | null; mobile_number?: string | null; first_name?: string | null; last_name?: string | null };
type RuleReview = { id: string; organisation_name: string; customer_email: string; previous_city: string; current_city: string | null; membership_status: string | null; reason: string; created_at: string };
type Stage = 'mine' | 'review';
type MembershipTab = 'staff' | 'funeral';

export function OrganisationMembershipsPage() {
  const { authenticatedClient, hasPermission, user } = useAuth();
  const canRequest = hasPermission('organisation.registry.request');
  const canReview = hasPermission('organisation.registry.review');
  const canRead = hasPermission('organisation.registry.read');
  const canConfigureLocations = hasPermission('configuration.policy.update');
  const [organisations, setOrganisations] = useState<Organisation[]>([]);
  const [organisationId, setOrganisationId] = useState('');
  const [countries, setCountries] = useState<Location[]>([]);
  const [states, setStates] = useState<Location[]>([]);
  const [districts, setDistricts] = useState<Location[]>([]);
  const [cities, setCities] = useState<Location[]>([]);
  const [countryId, setCountryId] = useState('');
  const [stateId, setStateId] = useState('');
  const [districtId, setDistrictId] = useState('');
  const [cityId, setCityId] = useState('');
  const selectedCountry = countries.find(location => location.id === countryId);
  const districtLabel = selectedCountry?.code === 'BW'
    ? 'Census district / urban authority (2022)'
    : 'District';
  const [preview, setPreview] = useState<{ matching_customer_count: number; already_member_count: number; eligible_to_enrol_count: number; city: string; district: string; state_province: string; country: string } | null>(null);
  const [ruleResult, setRuleResult] = useState<{ matching_customer_count: number; enrolled_count: number; existing_memberships_preserved: number } | null>(null);
  const [ruleStatus, setRuleStatus] = useState<'active' | 'inactive' | null>(null);
  const [activeTab, setActiveTab] = useState<MembershipTab>('staff');
  const [staffStage, setStaffStage] = useState<Stage>(canReview ? 'review' : 'mine');
  const [membershipStage, setMembershipStage] = useState<Stage>(canReview ? 'review' : 'mine');
  const [memberships, setMemberships] = useState<Membership[]>([]);
  const [ruleReviews, setRuleReviews] = useState<RuleReview[]>([]);
  const [directoryMembers, setDirectoryMembers] = useState<Record<string, DirectoryMember[]>>({});
  const [openDirectoryId, setOpenDirectoryId] = useState<string | null>(null);
  const [directoryLoadingId, setDirectoryLoadingId] = useState<string | null>(null);
  const [selectedIds, setSelectedIds] = useState<string[]>([]);
  const [notice, setNotice] = useState('');
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);
  const [staffSearch, setStaffSearch] = useState('');
  const [staffEvidence, setStaffEvidence] = useState('');
  const [staffOrganisationId, setStaffOrganisationId] = useState('');
  const [staffCandidates, setStaffCandidates] = useState<StaffCandidate[]>([]);
  const [selectedStaffId, setSelectedStaffId] = useState('');
  const [staffSearchDone, setStaffSearchDone] = useState(false);
  const [staffAffiliations, setStaffAffiliations] = useState<Membership[]>([]);
  const [staffDirectory, setStaffDirectory] = useState<Membership[]>([]);
  const [staffDirectoryLoaded, setStaffDirectoryLoaded] = useState(false);
  const [staffDirectoryOrganisationId, setStaffDirectoryOrganisationId] = useState('');
  const [firstName, setFirstName] = useState('');
  const [lastName, setLastName] = useState('');
  const [invitePhone, setInvitePhone] = useState('');
  const [inviteEmail, setInviteEmail] = useState('');
  const [inviteOrganisationId, setInviteOrganisationId] = useState('');
  const [inviteEvidence, setInviteEvidence] = useState('');

  const loadMemberships = useCallback(async (queueStage: Stage = membershipStage) => {
    if (!authenticatedClient || (!canReview && !canRequest)) return;
    try {
      const response = await authenticatedClient.get<Membership[]>(`/v1/identity/organisations/memberships?stage=${queueStage}`);
      setMemberships(response.data); setSelectedIds([]);
    } catch (cause) { setError(readError(cause)); }
  }, [authenticatedClient, canRequest, canReview, membershipStage]);

  const loadStaffAffiliations = useCallback(async (queueStage: Stage = staffStage) => {
    if (!authenticatedClient || (!canReview && !canRequest)) return;
    try {
      const response = await authenticatedClient.get<Membership[]>(`/v1/identity/organisations/staff-affiliations?stage=${queueStage}`);
      setStaffAffiliations(response.data);
    } catch (cause) { setError(readError(cause)); }
  }, [authenticatedClient, canRequest, canReview, staffStage]);

  const loadLocations = useCallback(async (parentId?: string) => {
    if (!authenticatedClient) return [] as Location[];
    const query = parentId ? `?parent_id=${encodeURIComponent(parentId)}` : '?level=country';
    const response = await authenticatedClient.get<Location[]>(`/v1/identity/locations${query}`);
    return response.data;
  }, [authenticatedClient]);

  const loadMembershipRule = useCallback(async (id: string) => {
    if (!authenticatedClient || !id) return;
    try {
      const response = await authenticatedClient.get<Record<string, unknown>>(`/v1/identity/organisations/${encodeURIComponent(id)}/membership-rule`);
      const rule = response.data;
      if (!rule) { setRuleStatus(null); return; }
      setRuleStatus(rule.status === 'inactive' ? 'inactive' : 'active');
      const country = String(rule.country_id ?? ''); const state = String(rule.state_province_id ?? ''); const district = String(rule.district_id ?? '');
      setCountryId(country); setStateId(state); setDistrictId(district); setCityId(String(rule.city_id ?? ''));
      const countryChildren = await loadLocations(country);
      setStates(countryChildren.filter(location => location.level === 'state_province'));
      setDistricts(state ? (await loadLocations(state)).filter(location => location.level === 'district') : countryChildren.filter(location => location.level === 'district'));
      setCities(district ? (await loadLocations(district)).filter(location => location.level === 'city') : []);
    } catch (cause) { setError(readError(cause)); }
  }, [authenticatedClient, loadLocations]);

  useEffect(() => {
    if (!authenticatedClient || !canRead) return;
    void authenticatedClient.get<Organisation[]>('/v1/identity/organisations?stage=active')
      .then(response => setOrganisations(response.data)).catch(cause => setError(readError(cause)));
    void loadLocations().then(setCountries).catch(cause => setError(readError(cause)));
    if (hasPermission('organisation.registry.read')) {
      void authenticatedClient.get<RuleReview[]>('/v1/identity/organisations/membership-rule-reviews')
        .then(response => setRuleReviews(response.data)).catch(cause => setError(readError(cause)));
    }
  }, [authenticatedClient, canRead, hasPermission, loadLocations]);
  useEffect(() => { void loadMemberships(); }, [loadMemberships]);
  useEffect(() => { void loadStaffAffiliations(); }, [loadStaffAffiliations]);

  const selectedOrganisation = useMemo(() => organisations.find(org => org.id === organisationId) ?? null, [organisations, organisationId]);
  const reviewable = memberships.filter(item => item.status === 'pending_review' && item.requested_by !== user?.id && item.user_id !== user?.id);
  const allSelected = reviewable.length > 0 && reviewable.every(item => selectedIds.includes(item.id));
  const selectedCount = reviewable.filter(item => selectedIds.includes(item.id)).length;

  async function chooseOrganisation(id: string) {
    setOrganisationId(id); setPreview(null); setRuleResult(null); setError('');
    const organisation = organisations.find(item => item.id === id);
    const country = organisation?.country_id ?? '';
    setCountryId(country); setStateId(''); setDistrictId(''); setCityId(''); setStates([]); setDistricts([]); setCities([]);
    if (country) {
      try { const children=await loadLocations(country); const stateRows=children.filter(location=>location.level==='state_province'); setStates(stateRows); setDistricts(stateRows.length===0?children.filter(location=>location.level==='district'):[]); } catch (cause) { setError(readError(cause)); }
    }
    await loadMembershipRule(id);
  }

  async function previewRule() {
    if (!authenticatedClient || !organisationId) return;
    setBusy(true); setError(''); setNotice(''); setRuleResult(null);
    try {
      const response = await authenticatedClient.post<typeof preview>(`/v1/identity/organisations/${encodeURIComponent(organisationId)}/membership-rule/preview`, {
        country_id: countryId, state_province_id: stateId || null, district_id: districtId || null, city_id: cityId,
      }, { idempotencyKey: crypto.randomUUID() });
      setPreview(response.data);
    } catch (cause) { setError(readError(cause)); setPreview(null); }
    finally { setBusy(false); }
  }

  async function importApprovedLocations(event: ChangeEvent<HTMLInputElement>) {
    const file = event.target.files?.[0]; if (!file || !authenticatedClient) return;
    setBusy(true); setError(''); setNotice('');
    try {
      const parsed: unknown = JSON.parse(await file.text());
      const locations = Array.isArray(parsed) ? parsed : (parsed as { locations?: unknown })?.locations;
      if (!Array.isArray(locations) || locations.length === 0) throw new Error('Choose a JSON file with a non-empty locations array.');
      const response = await authenticatedClient.post<{ created: number; updated: number; processed: number }>('/v1/admin/identity/locations/import', { locations }, { idempotencyKey: crypto.randomUUID() });
      setNotice(`Approved geography imported: ${response.data.created} created, ${response.data.updated} refreshed.`);
      setCountries(await loadLocations());
    } catch (cause) { setError(readError(cause)); }
    finally { event.target.value = ''; setBusy(false); }
  }

  async function configureRule() {
    if (!authenticatedClient || !organisationId || !preview) return;
    setBusy(true); setError(''); setNotice('');
    try {
      const response = await authenticatedClient.put<typeof ruleResult>(`/v1/identity/organisations/${encodeURIComponent(organisationId)}/membership-rule`, {
        country_id: countryId, state_province_id: stateId || null, district_id: districtId || null, city_id: cityId,
      }, { idempotencyKey: crypto.randomUUID() });
      const result = response.data;
      if (!result) throw new Error('The city rule was saved, but no enrollment result was returned. Refresh to confirm its status.');
      setRuleResult(result); setPreview(null);
      setRuleStatus('active');
      setNotice(`City rule saved. ${result.enrolled_count} verified customers were enrolled or reconciled. Review the open city membership reconciliations for previous access.`);
      if (canReview) await loadMemberships('review');
      if (canRead) {
        const reviews = await authenticatedClient.get<RuleReview[]>('/v1/identity/organisations/membership-rule-reviews');
        setRuleReviews(reviews.data);
      }
      if (openDirectoryId === organisationId) await loadDirectory(organisationId);
    } catch (cause) { setError(readError(cause)); }
    finally { setBusy(false); }
  }

  async function deactivateRule() {
    if (!authenticatedClient || !organisationId || ruleStatus !== 'active') return;
    const reason = window.prompt('Why is automatic city-based enrollment being stopped? Active city-derived access will be suspended for review. Historical assistance and payment records will be preserved.');
    if (!reason?.trim()) return;
    setBusy(true); setError(''); setNotice('');
    try {
      const response = await authenticatedClient.post<{suspended_memberships_count:number}>(`/v1/identity/organisations/${encodeURIComponent(organisationId)}/membership-rule/deactivate`, { reason: reason.trim() }, { idempotencyKey: crypto.randomUUID() });
      setRuleStatus('inactive');
      setNotice(`City rule deactivated. New enrollment has stopped and ${response.data.suspended_memberships_count} city memberships were suspended for review. Historical cases, contributions, and payments remain available.`);
      const reviews = await authenticatedClient.get<RuleReview[]>('/v1/identity/organisations/membership-rule-reviews');
      setRuleReviews(reviews.data);
    } catch (cause) { setError(readError(cause)); }
    finally { setBusy(false); }
  }

  async function resolveRuleReview(item: RuleReview) {
    if (!authenticatedClient) return;
    const comment = window.prompt('Record how you reviewed the customer’s current verified location and membership access.');
    if (!comment?.trim() || comment.trim().length < 5) return;
    setBusy(true); setError(''); setNotice('');
    try {
      await authenticatedClient.post(`/v1/identity/organisations/membership-rule-reviews/${encodeURIComponent(item.id)}/resolve`, { comment: comment.trim() }, { idempotencyKey: crypto.randomUUID() });
      setNotice(`City membership reconciliation for ${item.customer_email} was recorded.`);
      const response = await authenticatedClient.get<RuleReview[]>('/v1/identity/organisations/membership-rule-reviews');
      setRuleReviews(response.data);
    } catch (cause) { setError(readError(cause)); }
    finally { setBusy(false); }
  }

  async function reviewMembership(membership: Membership, decision: 'active' | 'rejected') {
    if (!authenticatedClient) return;
    setBusy(true); setError(''); setNotice('');
    try {
      await authenticatedClient.post(`/v1/identity/organisations/memberships/${encodeURIComponent(membership.id)}/review`, { decision }, { idempotencyKey: crypto.randomUUID() });
      setNotice(decision === 'active' ? `Membership for ${membership.user_email} is active.` : `Membership request for ${membership.user_email} was rejected.`);
      setSelectedIds(current => current.filter(id => id !== membership.id)); await loadMemberships();
    } catch (cause) { setError(readError(cause)); }
    finally { setBusy(false); }
  }

  async function reviewStaffAffiliation(affiliation: Membership, decision: 'active' | 'rejected') {
    if (!authenticatedClient) return;
    setBusy(true); setError(''); setNotice('');
    try {
      await authenticatedClient.post(`/v1/identity/organisations/staff-affiliations/${encodeURIComponent(affiliation.id)}/review`, { decision }, { idempotencyKey: crypto.randomUUID() });
      setNotice(decision === 'active' ? `Staff affiliation for ${affiliation.user_email} verified.` : `Staff affiliation for ${affiliation.user_email} rejected.`);
      await loadStaffAffiliations();
    } catch (cause) { setError(readError(cause)); }
    finally { setBusy(false); }
  }

  async function searchStaff() {
    if (!authenticatedClient || !staffOrganisationId || staffSearch.trim().length < 2) return;
    setBusy(true); setError(''); setStaffSearchDone(false); setStaffCandidates([]); setSelectedStaffId('');
    try {
      const query = new URLSearchParams({ q: staffSearch.trim(), organisation_id: staffOrganisationId, per_page: '50' });
      const response = await authenticatedClient.get<StaffCandidate[]>(`/v1/identity/organisations/staff-candidates?${query}`);
      setStaffCandidates(response.data.filter(candidate => candidate.id !== user?.id));
      setStaffSearchDone(true);
    } catch (cause) { setError(readError(cause)); }
    finally { setBusy(false); }
  }

  async function requestStaffAffiliation(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!authenticatedClient || !staffOrganisationId || !selectedStaffId || staffEvidence.trim().length < 3) return;
    setBusy(true); setError(''); setNotice('');
    try {
      const response = await authenticatedClient.post<{ id: string; status: string }>(
        `/v1/identity/organisations/${encodeURIComponent(staffOrganisationId)}/staff-affiliations`,
        { user_id: selectedStaffId, evidence_reference: staffEvidence.trim() },
        { idempotencyKey: crypto.randomUUID() },
      );
      setNotice(response.data.status === 'pending_registration'
        ? 'Invitation started. The staff member must finish account setup in the Customer App; the affiliation will become active automatically when setup is complete.'
        : 'Staff member is now active in this organisation. Assign service permissions separately if they need to use Events or Funeral Assistance.');
      setSelectedStaffId(''); setStaffEvidence(''); setStaffSearch(''); setStaffCandidates([]); setStaffSearchDone(false);
      await loadStaffAffiliations('mine');
    } catch (cause) { setError(readError(cause)); }
    finally { setBusy(false); }
  }

  async function inviteStaffMember(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!authenticatedClient || !inviteOrganisationId || !firstName.trim() || !lastName.trim() || !invitePhone.trim()) return;
    setBusy(true); setError(''); setNotice('');
    try {
      const onboarding = await authenticatedClient.post<{ user_id: string }>(
        '/v1/admin/customers/onboarding',
        { first_name: firstName.trim(), last_name: lastName.trim(), phone: invitePhone.trim(), email: inviteEmail.trim() || null },
        { idempotencyKey: crypto.randomUUID() },
      );
      await authenticatedClient.post(
        `/v1/identity/organisations/${encodeURIComponent(inviteOrganisationId)}/staff-affiliations`,
        { user_id: onboarding.data.user_id, evidence_reference: inviteEvidence.trim() },
        { idempotencyKey: crypto.randomUUID() },
      );
      setNotice('Invitation started. The staff member must open the Customer App, select Get started, verify the invited mobile number, and finish setup. Their affiliation will then enter the reviewer queue.');
      setFirstName(''); setLastName(''); setInvitePhone(''); setInviteEmail(''); setInviteEvidence('');
      await loadStaffAffiliations('mine');
    } catch (cause) { setError(readError(cause)); }
    finally { setBusy(false); }
  }

  async function loadStaffDirectory(organisationId: string) {
    if (!authenticatedClient || !organisationId) return;
    setBusy(true); setError('');
    try {
      const query = new URLSearchParams({ stage: 'directory', organisation_id: organisationId });
      const response = await authenticatedClient.get<Membership[]>(`/v1/identity/organisations/staff-affiliations?${query}`);
      setStaffDirectory(response.data);
      setStaffDirectoryLoaded(true);
    } catch (cause) { setError(readError(cause)); }
    finally { setBusy(false); }
  }

  async function revokeStaffAffiliation(affiliation: Membership) {
    if (!authenticatedClient) return;
    setBusy(true); setError(''); setNotice('');
    try {
      await authenticatedClient.post(`/v1/identity/organisations/staff-affiliations/${encodeURIComponent(affiliation.id)}/revoke`, {}, { idempotencyKey: crypto.randomUUID() });
      setNotice(`Staff affiliation for ${affiliation.user_email} was revoked.`);
      await loadStaffDirectory(staffDirectoryOrganisationId);
    } catch (cause) { setError(readError(cause)); }
    finally { setBusy(false); }
  }

  async function activateSelected() {
    if (!authenticatedClient || selectedCount === 0) return;
    setBusy(true); setError(''); let activated = 0; const failures: string[] = [];
    for (const item of reviewable.filter(m => selectedIds.includes(m.id))) {
      try { await authenticatedClient.post(`/v1/identity/organisations/memberships/${encodeURIComponent(item.id)}/review`, { decision: 'active' }, { idempotencyKey: crypto.randomUUID() }); activated++; }
      catch (cause) { failures.push(`${item.user_email}: ${readError(cause)}`); }
    }
    setNotice(`${activated} membership${activated === 1 ? '' : 's'} activated${failures.length ? `; ${failures.length} failed` : ''}.`);
    if (failures.length) setError(failures.slice(0, 5).join(' · '));
    await loadMemberships('review'); setBusy(false);
  }

  async function loadDirectory(id: string) {
    if (!authenticatedClient) return;
    setDirectoryLoadingId(id);
    try {
      const params = new URLSearchParams({ stage: 'directory', organisation_id: id });
      const response = await authenticatedClient.get<DirectoryMember[]>(`/v1/identity/organisations/memberships?${params.toString()}`);
      setDirectoryMembers(current => ({ ...current, [id]: response.data.filter(member => member.membership_source !== 'staff_affiliation') }));
    } catch (cause) { setError(readError(cause)); }
    finally { setDirectoryLoadingId(null); }
  }

  async function toggleDirectory(id: string) {
    if (openDirectoryId === id) { setOpenDirectoryId(null); return; }
    setOpenDirectoryId(id); if (directoryMembers[id] === undefined) await loadDirectory(id);
  }

  return <PageContainer>
    <PageHeader title="Organisation Memberships" />
    {notice && <div role="status" className="mb-4 rounded border border-green-200 bg-green-50 p-3 text-sm text-green-800">{notice}</div>}
    {error && <div role="alert" className="mb-4 rounded border border-red-200 bg-red-50 p-3 text-sm text-red-800">{error}</div>}

    <div className="mb-5 flex flex-wrap gap-2 border-b border-border" role="tablist" aria-label="Organisation membership workflows">
      <Button type="button" role="tab" aria-selected={activeTab === 'staff'} aria-controls="staff-affiliations-panel" variant={activeTab === 'staff' ? 'primary' : 'secondary'} onClick={() => setActiveTab('staff')}>Staff affiliation</Button>
      <Button type="button" role="tab" aria-selected={activeTab === 'funeral'} aria-controls="funeral-membership-panel" variant={activeTab === 'funeral' ? 'primary' : 'secondary'} onClick={() => setActiveTab('funeral')}>Funeral Assistance membership</Button>
    </div>

    <div id="staff-affiliations-panel" role="tabpanel" hidden={activeTab !== 'staff'} className="space-y-6">
    <p className="text-sm text-text-secondary">Use this tab to affiliate organisation staff. Staff affiliation is separate from customer Funeral Assistance membership and does not itself grant Events or Funeral Assistance permissions; roles and service assignments are managed separately.</p>
    {canRequest && <Card className="mb-6 p-5">
      <h2 className="mb-1 text-base font-semibold">Provision staff affiliation</h2>
      <p className="mb-4 text-sm text-text-secondary">Search active Customer, Admin, and Agent accounts. Because the organisation is already approved and active, adding a staff member activates their affiliation immediately. Service permissions are managed separately.</p>
      <div className="grid gap-3 sm:grid-cols-2">
        <label className="grid gap-1 text-sm">Organisation<select required value={staffOrganisationId} onChange={event => { setStaffOrganisationId(event.target.value); setStaffCandidates([]); setStaffSearchDone(false); setSelectedStaffId(''); }} className="rounded border border-border px-3 py-2"><option value="">Select an active organisation</option>{organisations.map(org => <option key={org.id} value={org.id}>{org.display_name}</option>)}</select></label>
        <div className="grid gap-1 text-sm"><label htmlFor="staff-candidate-search">Find existing account by name, mobile, or email</label><div className="flex gap-2"><input id="staff-candidate-search" value={staffSearch} onChange={event => setStaffSearch(event.target.value)} className="min-w-0 flex-1 rounded border border-border px-3 py-2" /><Button type="button" variant="secondary" disabled={busy || !staffOrganisationId || staffSearch.trim().length < 2} onClick={() => void searchStaff()}>Search</Button></div><span className="text-xs text-text-secondary">Enter at least 2 characters, then select Search.</span></div>
      </div>
      {canRead && organisations.length === 0 && <p className="mt-3 text-sm text-text-secondary">No active organisations are available. Approve and activate an organisation first.</p>}
      {!canRead && <p className="mt-3 text-sm text-text-secondary">Your role needs organisation registry read permission to load the active organisation list.</p>}
      {staffSearchDone && staffCandidates.length === 0 && <p role="status" className="mt-3 rounded bg-neutral-50 p-3 text-sm text-text-secondary">No eligible active accounts matched. Check the spelling or use Invite new staff member below.</p>}
      {staffCandidates.length > 0 && <form onSubmit={event => void requestStaffAffiliation(event)} className="mt-4 grid gap-3 sm:grid-cols-2">
        <label className="grid gap-1 text-sm">Staff member<select required value={selectedStaffId} onChange={event => setSelectedStaffId(event.target.value)} className="rounded border border-border px-3 py-2"><option value="">Select a person</option>{staffCandidates.map(candidate => { const name = [candidate.first_name, candidate.last_name].filter(Boolean).join(' '); const contact = candidate.mobile_number ?? candidate.email ?? 'No contact'; return <option key={candidate.id} value={candidate.id}>{name || contact} · {candidate.actor_type} · {contact}</option>; })}</select></label>
        <label className="grid gap-1 text-sm">Affiliation evidence reference<input value={staffEvidence} onChange={event => setStaffEvidence(event.target.value)} placeholder="Evidence reference" required minLength={3} maxLength={255} className="rounded border border-border px-3 py-2" /></label>
        <Button type="submit" disabled={busy || !staffOrganisationId || !selectedStaffId}>Submit affiliation for review</Button>
      </form>}
    </Card>}

    {canRequest && !hasPermission('admin.write') && <p className="mb-6 rounded border border-border bg-neutral-50 p-3 text-sm text-text-secondary">Inviting a person without an account also starts customer account verification and requires Admin write permission. Existing active accounts can still be affiliated above.</p>}
    {canRequest && hasPermission('admin.write') && <Card className="mb-6 p-5">
      <h2 className="mb-1 text-base font-semibold">Invite new staff member</h2>
      <p className="mb-4 text-sm text-text-secondary">Use this when the person has no OleKard account. They must complete the existing phone verification and account setup; their affiliation activates automatically after setup.</p>
      <form onSubmit={event => void inviteStaffMember(event)} className="grid gap-3 sm:grid-cols-2">
        <label className="grid gap-1 text-sm">Organisation<select required value={inviteOrganisationId} onChange={event => setInviteOrganisationId(event.target.value)} className="rounded border border-border px-3 py-2"><option value="">Select an active organisation</option>{organisations.map(org => <option key={org.id} value={org.id}>{org.display_name}</option>)}</select></label>
        <label className="grid gap-1 text-sm">Mobile number<input required type="tel" autoComplete="tel" value={invitePhone} onChange={event => setInvitePhone(event.target.value)} placeholder="+267 71 000 000" className="rounded border border-border px-3 py-2" /></label>
        <label className="grid gap-1 text-sm">First name<input required maxLength={100} value={firstName} onChange={event => setFirstName(event.target.value)} className="rounded border border-border px-3 py-2" /></label>
        <label className="grid gap-1 text-sm">Last name<input required maxLength={100} value={lastName} onChange={event => setLastName(event.target.value)} className="rounded border border-border px-3 py-2" /></label>
        <label className="grid gap-1 text-sm">Email (optional)<input type="email" maxLength={255} value={inviteEmail} onChange={event => setInviteEmail(event.target.value)} className="rounded border border-border px-3 py-2" /></label>
        <label className="grid gap-1 text-sm">Affiliation evidence reference<input required minLength={3} maxLength={255} value={inviteEvidence} onChange={event => setInviteEvidence(event.target.value)} className="rounded border border-border px-3 py-2" /></label>
        <div className="sm:col-span-2"><Button type="submit" disabled={busy || !inviteOrganisationId}>Invite and request affiliation</Button></div>
      </form>
    </Card>}

    {canRead && <Card className="mb-6 overflow-x-auto p-5">
      <h2 className="mb-1 text-base font-semibold">Active staff directory</h2>
      <p className="mb-3 text-sm text-text-secondary">View verified staff affiliations and revoke access when a person leaves the organisation.</p>
      <div className="mb-3 flex flex-wrap gap-2"><select aria-label="Staff directory organisation" value={staffDirectoryOrganisationId} onChange={event => { setStaffDirectoryOrganisationId(event.target.value); setStaffDirectory([]); setStaffDirectoryLoaded(false); }} className="rounded border border-border px-3 py-2"><option value="">Select an active organisation</option>{organisations.map(org => <option key={org.id} value={org.id}>{org.display_name}</option>)}</select><Button type="button" variant="secondary" disabled={busy || !staffDirectoryOrganisationId} onClick={() => void loadStaffDirectory(staffDirectoryOrganisationId)}>Load staff</Button></div>
      {staffDirectoryLoaded && staffDirectory.length === 0 ? <p className="text-sm text-text-secondary">No active staff affiliations found for this organisation.</p> : staffDirectory.length > 0 && <table className="w-full min-w-[720px] border-collapse text-left text-sm"><thead><tr className="border-b border-border"><th className="p-2">Staff member</th><th className="p-2">Account type</th><th className="p-2">Organisation</th><th className="p-2">Evidence reference</th><th className="p-2">Action</th></tr></thead><tbody>{staffDirectory.map(item => <tr key={item.id} className="border-b border-border"><td className="p-2">{item.user_email ?? item.user_mobile_number ?? item.user_id}</td><td className="p-2">{item.user_actor_type ?? '—'}</td><td className="p-2">{item.organisation_name}</td><td className="p-2">{item.evidence_reference}</td><td className="p-2">{hasPermission('organisation.registry.revoke') && <Button type="button" variant="secondary" disabled={busy} onClick={() => void revokeStaffAffiliation(item)}>Revoke affiliation</Button>}</td></tr>)}</tbody></table>}
    </Card>}

    {(canRequest || canReview) && <Card className="mb-6 overflow-x-auto p-5">
      <div className="mb-4 flex flex-wrap items-center justify-between gap-3"><div><h2 className="text-base font-semibold">Staff affiliation records</h2><p className="mt-1 text-sm text-text-secondary">New assignments to an active organisation activate immediately. This queue is retained to resolve older pending-review records; affiliation is separate from city membership and does not grant service permissions.</p></div><div className="flex gap-2"><Button type="button" variant={staffStage === 'mine' ? 'primary' : 'secondary'} onClick={() => { setStaffStage('mine'); void loadStaffAffiliations('mine'); }}>My affiliations</Button>{canReview && <Button type="button" variant={staffStage === 'review' ? 'primary' : 'secondary'} onClick={() => { setStaffStage('review'); void loadStaffAffiliations('review'); }}>Legacy reviewer queue</Button>}</div></div>
      {staffAffiliations.length === 0 ? <p className="text-sm text-text-secondary">No staff affiliations in this view.</p> : <table className="w-full min-w-[850px] border-collapse text-left text-sm"><thead><tr className="border-b border-border"><th className="p-2">Organisation</th><th className="p-2">Staff member</th><th className="p-2">Account type</th><th className="p-2">Evidence reference</th><th className="p-2">Status</th><th className="p-2">Action</th></tr></thead><tbody>{staffAffiliations.map(item => { const canReviewThis = item.status === 'pending_review' && item.requested_by !== user?.id && item.user_id !== user?.id; return <tr key={item.id} className="border-b border-border"><td className="p-2">{item.organisation_name}</td><td className="p-2">{item.user_email ?? item.user_mobile_number ?? item.user_id}</td><td className="p-2">{item.user_actor_type ?? '—'}</td><td className="p-2">{item.evidence_reference}</td><td className="p-2 capitalize">{item.status.replaceAll('_', ' ')}</td><td className="p-2">{canReviewThis && canReview && <div className="flex gap-2"><Button type="button" disabled={busy} onClick={() => void reviewStaffAffiliation(item, 'active')}>Verify affiliation</Button><Button type="button" variant="secondary" disabled={busy} onClick={() => void reviewStaffAffiliation(item, 'rejected')}>Reject</Button></div>}</td></tr>; })}</tbody></table>}
    </Card>}

    </div>

    <div id="funeral-membership-panel" role="tabpanel" hidden={activeTab !== 'funeral'} className="space-y-6">
    <p className="text-sm text-text-secondary">Use this tab to manage customer membership for Community Funeral Assistance. An organisation’s active city rule automatically includes eligible customers whose verified profile city matches. This does not create staff affiliation or Events access.</p>
    <Card className="mb-6 p-5">
      <h2 className="mb-1 text-base font-semibold">Assign customers by city</h2>
      <p className="mb-4 text-sm text-text-secondary">Select the organisation’s country, then State / Province → district/area → City or locality. For Botswana, the available parents come from the 2022 census district/urban-authority grouping, not a current legal boundary register. Preview eligible active Customer accounts before saving the rule. Agents and Admins are excluded.</p>
      {!canRequest ? <p className="rounded border border-border bg-neutral-50 p-3 text-sm text-text-secondary">Your account does not have permission to configure organisation membership rules.</p> : <div className="grid gap-3 md:grid-cols-2">
        <label className="grid gap-1 text-sm">Organisation
          <select value={organisationId} onChange={event => void chooseOrganisation(event.target.value)} className="rounded border border-border px-3 py-2"><option value="">Select an active organisation</option>{organisations.map(org => <option key={org.id} value={org.id}>{org.display_name}</option>)}</select>
        </label>
        <label className="grid gap-1 text-sm">Country
          <select value={countryId} onChange={async event => { const value = event.target.value; setCountryId(value); setStateId(''); setDistrictId(''); setCityId(''); setPreview(null); setDistricts([]); setCities([]); const children=value?await loadLocations(value):[];const stateRows=children.filter(location=>location.level==='state_province');setStates(stateRows);if(stateRows.length===0)setDistricts(children.filter(location=>location.level==='district')); }} disabled={!organisationId} className="rounded border border-border px-3 py-2"><option value="">Select country</option>{countries.map(location => <option key={location.id} value={location.id}>{location.display_name}</option>)}</select>
        </label>
        {states.length>0&&<label className="grid gap-1 text-sm">State / Province
          <select value={stateId} onChange={async event => { const value = event.target.value; setStateId(value); setDistrictId(''); setCityId(''); setPreview(null); setCities([]); setDistricts(value ? (await loadLocations(value)).filter(location=>location.level==='district') : []); }} disabled={!countryId} className="rounded border border-border px-3 py-2"><option value="">Select state / province</option>{states.map(location => <option key={location.id} value={location.id}>{location.display_name}</option>)}</select>
        </label>}
        <label className="grid gap-1 text-sm">{districtLabel}
          <select value={districtId} onChange={async event => { const value = event.target.value; setDistrictId(value); setCityId(''); setPreview(null); setCities(value ? (await loadLocations(value)).filter(location=>location.level==='city') : []); }} disabled={!countryId || (states.length>0&&!stateId)} className="rounded border border-border px-3 py-2"><option value="">Select {selectedCountry?.code === 'BW' ? '2022 census district / urban authority' : 'district / authority'}</option>{districts.map(location => <option key={location.id} value={location.id}>{location.display_name}</option>)}</select>
        </label>
        <label className="grid gap-1 text-sm md:col-span-2">City
          <select value={cityId} onChange={event => { setCityId(event.target.value); setPreview(null); }} disabled={!districtId} className="rounded border border-border px-3 py-2"><option value="">Select city / locality</option>{cities.map(location => <option key={location.id} value={location.id}>{location.display_name}{location.location_type?` · ${location.location_type.replaceAll('_',' ')}`:''}</option>)}</select>
        </label>
        {countries.length === 0 && <div className="md:col-span-2 rounded border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900"><p>The canonical location catalogue is empty. Load approved country, state/province, district, and city records before configuring a rule.</p>{canConfigureLocations && <div className="mt-3"><label className="grid gap-1 text-sm font-medium">Import approved location JSON<input type="file" accept="application/json,.json" onChange={event => void importApprovedLocations(event)} disabled={busy} className="mt-1 rounded border border-amber-300 bg-white p-2" /></label><details className="mt-2"><summary className="cursor-pointer">Expected JSON format</summary><pre className="mt-2 overflow-auto rounded bg-white p-3 text-xs">{`{\n  "locations": [\n    {"ref":"BW","level":"country","code":"BW","display_name":"Botswana"},\n    {"ref":"bw-central","parent_ref":"BW","level":"state_province","code":"CENTRAL","display_name":"Central District"},\n    {"ref":"bw-central-01","parent_ref":"bw-central","level":"district","code":"CENTRAL-01","display_name":"Central"},\n    {"ref":"bw-central-city","parent_ref":"bw-central-01","level":"city","code":"SEROWE","display_name":"Serowe"}\n  ]\n}`}</pre><p className="mt-2">Rows must be parent-first and sourced from the approved geography dataset. The example names are format-only and must not be imported unless verified against the approved source.</p></details></div>}</div>}
        <div className="flex flex-wrap gap-2 md:col-span-2"><Button type="button" variant="secondary" disabled={busy || !organisationId || !countryId || (states.length>0&&!stateId) || !districtId || !cityId} loading={busy && !preview} onClick={() => void previewRule()}>Preview matching customers</Button>
          {preview && <Button type="button" disabled={busy} loading={busy} onClick={() => void configureRule()}>Confirm city assignment</Button>}</div>
        {ruleStatus && <div className="md:col-span-2 flex flex-wrap items-center justify-between gap-3 rounded border border-border p-3 text-sm"><span>City membership rule: <b className="capitalize">{ruleStatus}</b>. Address changes require fresh verification. Deactivation suspends city-derived access and opens reconciliation records; historical cases, contributions, and payments remain available.</span>{ruleStatus === 'active' && <Button type="button" variant="secondary" disabled={busy || !canRequest} onClick={() => void deactivateRule()}>Deactivate city rule</Button>}</div>}
        {preview && <div className="md:col-span-2 rounded border border-blue-200 bg-blue-50 p-4 text-sm text-blue-950"><strong>Preview: {preview.city}, {preview.district}, {preview.state_province}, {preview.country}</strong><p className="mt-2">{preview.matching_customer_count} matching active customers · {preview.already_member_count} already members · {preview.eligible_to_enrol_count} eligible to enroll.</p><p className="mt-2">Confirming activates the rule for customers with verified addresses in this city. Moving or deactivating the rule suspends access derived from the former city and creates a reconciliation record. Historical assistance, contributions, and payments remain available.</p><Button type="button" className="mt-3" disabled={busy || !canRequest} onClick={() => void configureRule()}>Confirm and apply city rule</Button></div>}
        {ruleResult && <div className="md:col-span-2 rounded border border-green-200 bg-green-50 p-3 text-sm text-green-900">Last result: {ruleResult.matching_customer_count} matched, {ruleResult.enrolled_count} enrolled, {ruleResult.existing_memberships_preserved} existing memberships preserved.</div>}
        {selectedOrganisation && !selectedOrganisation.country_id && <p className="md:col-span-2 text-xs text-text-secondary">This legacy organisation has no saved country. The country you confirm with this city rule will be saved as its country.</p>}
      </div>}
    </Card>

    {canRead && <Card className="mb-6 overflow-x-auto p-5"><h2 className="text-base font-semibold">City membership reconciliations</h2><p className="mb-4 mt-1 text-sm text-text-secondary">Changed or unverified addresses and deactivated city rules suspend city-derived access. Review the current verified location and record reconciliation here. Historical cases, contributions, and payments remain preserved.</p>{ruleReviews.length === 0 ? <p className="text-sm text-text-secondary">There are no open city membership reconciliations.</p> : <table className="w-full min-w-[980px] border-collapse text-left text-sm"><thead><tr className="border-b border-border"><th className="p-2">Organisation</th><th className="p-2">Customer</th><th className="p-2">Previous city</th><th className="p-2">Current city</th><th className="p-2">Membership</th><th className="p-2">Reason</th><th className="p-2">Opened</th><th className="p-2">Action</th></tr></thead><tbody>{ruleReviews.map(item => <tr key={item.id} className="border-b border-border"><td className="p-2">{item.organisation_name}</td><td className="p-2">{item.customer_email}</td><td className="p-2">{item.previous_city}</td><td className="p-2">{item.current_city ?? 'Not available'}</td><td className="p-2 capitalize">{item.membership_status ?? 'not found'}</td><td className="p-2">{item.reason.replaceAll('_', ' ')}</td><td className="p-2">{new Date(item.created_at).toLocaleString()}</td><td className="p-2">{canReview && <Button type="button" disabled={busy} onClick={() => void resolveRuleReview(item)}>Record review</Button>}</td></tr>)}</tbody></table>}</Card>}


    <Card className="mb-6 overflow-x-auto p-5">
      <div className="mb-4 flex flex-wrap items-center justify-between gap-3"><div><h2 className="text-base font-semibold">Customer memberships pending review</h2><p className="mt-1 text-sm text-text-secondary">Review manual customer membership requests. Geographic city assignments are automatic when the authorised city rule matches.</p></div><div className="flex gap-2">{canRequest && <Button type="button" variant={membershipStage === 'mine' ? 'primary' : 'secondary'} onClick={() => { setMembershipStage('mine'); void loadMemberships('mine'); }}>My requests</Button>}{canReview && <Button type="button" variant={membershipStage === 'review' ? 'primary' : 'secondary'} onClick={() => { setMembershipStage('review'); void loadMemberships('review'); }}>Refresh pending</Button>}</div></div>
      {!canReview && <p className="mb-3 rounded border border-border bg-neutral-50 p-3 text-sm text-text-secondary">Review actions require organisation membership review permission.</p>}
      {canReview && <div className="mb-3 flex gap-2"><Button type="button" variant="secondary" disabled={busy || reviewable.length === 0} onClick={() => setSelectedIds(allSelected ? [] : reviewable.map(item => item.id))}>{allSelected ? 'Clear selection' : 'Select all reviewable'}</Button><Button type="button" disabled={busy || selectedCount === 0} loading={busy} onClick={() => void activateSelected()}>Activate selected{selectedCount ? ` (${selectedCount})` : ''}</Button></div>}
      {memberships.length === 0 ? <p className="text-sm text-text-secondary">No customer membership requests are pending review.</p> : <table className="w-full min-w-[920px] border-collapse text-left text-sm"><thead><tr className="border-b border-border"><th className="w-10 p-2">Select</th><th className="p-2">Organisation</th><th className="p-2">Person</th><th className="p-2">Source</th><th className="p-2">Status</th><th className="p-2">Requested</th><th className="p-2">Action</th></tr></thead><tbody>{memberships.map(item => { const canReviewThis = item.status === 'pending_review' && item.requested_by !== user?.id && item.user_id !== user?.id; return <tr key={item.id} className="border-b border-border"><td className="p-2"><input type="checkbox" aria-label={`Select ${item.user_email}`} checked={selectedIds.includes(item.id)} onChange={() => setSelectedIds(current => current.includes(item.id) ? current.filter(id => id !== item.id) : [...current, item.id])} disabled={!canReview || !canReviewThis || busy} /></td><td className="p-2">{item.organisation_name}</td><td className="p-2">{item.user_email}</td><td className="p-2">{item.membership_source === 'geographic_city' ? 'Customer city rule' : ['manual', 'staff_affiliation'].includes(item.membership_source ?? '') ? 'Reviewed staff affiliation' : 'Legacy record'}</td><td className="p-2 capitalize">{item.status.replaceAll('_', ' ')}</td><td className="p-2">{new Date(item.created_at).toLocaleString()}</td><td className="p-2">{canReviewThis && <div className="flex gap-2"><Button type="button" disabled={busy} onClick={() => void reviewMembership(item, 'active')}>Activate</Button><Button type="button" variant="secondary" disabled={busy} onClick={() => void reviewMembership(item, 'rejected')}>Reject</Button></div>}</td></tr>; })}</tbody></table>}
    </Card>

    <Card className="mt-6 overflow-x-auto p-5"><div className="mb-4"><h2 className="text-base font-semibold">Organisation membership directory</h2><p className="mt-1 text-sm text-text-secondary">City-rule membership determines customer Funeral Assistance eligibility. Staff affiliations attach people to an organisation; service roles and assignments must still be granted separately.</p></div>{!canRead ? <p className="rounded border border-border bg-neutral-50 p-3 text-sm text-text-secondary">Your account needs organisation registry read permission to view the directory.</p> : organisations.length === 0 ? <p className="text-sm text-text-secondary">No active organisations are available.</p> : <div className="divide-y divide-border">{organisations.map(org => <div key={org.id} className="py-3 first:pt-0 last:pb-0"><div className="flex flex-wrap items-center justify-between gap-3"><div><h3 className="font-medium">{org.display_name}</h3><p className="text-xs text-text-secondary">{org.registry_reference} · {org.status}</p></div><Button type="button" variant="secondary" onClick={() => void toggleDirectory(org.id)} disabled={directoryLoadingId === org.id}>{directoryLoadingId === org.id ? 'Loading members…' : openDirectoryId === org.id ? 'Hide members' : 'View members'}</Button></div>{openDirectoryId === org.id && <div className="mt-3">{(directoryMembers[org.id]?.length ?? 0) === 0 ? <p className="rounded bg-neutral-50 p-3 text-sm text-text-secondary">This organisation has no active members.</p> : <table className="w-full min-w-[900px] border-collapse text-left text-sm"><thead><tr className="border-b border-border"><th className="p-2">Member</th><th className="p-2">Phone</th><th className="p-2">Actor type</th><th className="p-2">Source</th><th className="p-2">Requested</th><th className="p-2">Reviewed by</th></tr></thead><tbody>{directoryMembers[org.id]?.map(member => <tr key={member.id} className="border-b border-border"><td className="p-2">{member.user_email}</td><td className="p-2">{member.user_mobile_number ?? '—'}</td><td className="p-2">{member.user_actor_type}</td><td className="p-2">{member.membership_source === 'geographic_city' ? 'Customer city rule' : ['manual', 'staff_affiliation'].includes(member.membership_source ?? '') ? 'Active staff affiliation' : 'Legacy affiliation'}</td><td className="p-2">{new Date(member.created_at).toLocaleString()}</td><td className="p-2">{member.reviewer_email ?? '—'}</td></tr>)}</tbody></table>}</div>}</div>)}</div>}</Card>
    </div>
  </PageContainer>;
}

function readError(cause: unknown): string {
  const error = cause as { error?: { message?: string; details?: Array<{ message?: string }> }; message?: string };
  const detail = error.error?.details?.map(item => item.message).filter((message): message is string => !!message).join(' ');
  return detail ?? error.error?.message ?? error.message ?? 'Membership operation failed.';
}
