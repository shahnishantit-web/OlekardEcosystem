'use client';

import { useCallback, useEffect, useMemo, useState, type ChangeEvent } from 'react';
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
  created_at: string; organisation_name: string; user_email: string; requester_email: string | null; reviewer_email: string | null;
};
type DirectoryMember = Membership & { user_mobile_number: string | null; user_status: string; user_actor_type: string };
type RuleReview = { id: string; organisation_name: string; customer_email: string; previous_city: string; current_city: string | null; reason: string; created_at: string };
type Stage = 'mine' | 'review';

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
  const [stage, setStage] = useState<Stage>(canReview ? 'review' : 'mine');
  const [memberships, setMemberships] = useState<Membership[]>([]);
  const [ruleReviews, setRuleReviews] = useState<RuleReview[]>([]);
  const [directoryMembers, setDirectoryMembers] = useState<Record<string, DirectoryMember[]>>({});
  const [openDirectoryId, setOpenDirectoryId] = useState<string | null>(null);
  const [directoryLoadingId, setDirectoryLoadingId] = useState<string | null>(null);
  const [selectedIds, setSelectedIds] = useState<string[]>([]);
  const [notice, setNotice] = useState('');
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);

  const loadMemberships = useCallback(async (queueStage: Stage = stage) => {
    if (!authenticatedClient || (!canReview && !canRequest)) return;
    try {
      const response = await authenticatedClient.get<Membership[]>(`/v1/identity/organisations/memberships?stage=${queueStage}`);
      setMemberships(response.data); setSelectedIds([]);
    } catch (cause) { setError(readError(cause)); }
  }, [authenticatedClient, canRequest, canReview, stage]);

  const loadLocations = useCallback(async (parentId?: string) => {
    if (!authenticatedClient) return [] as Location[];
    const query = parentId ? `?parent_id=${encodeURIComponent(parentId)}` : '';
    const response = await authenticatedClient.get<Location[]>(`/v1/identity/locations${query}`);
    return response.data;
  }, [authenticatedClient]);

  const loadMembershipRule = useCallback(async (id: string) => {
    if (!authenticatedClient || !id) return;
    try {
      const response = await authenticatedClient.get<Record<string, unknown>>(`/v1/identity/organisations/${encodeURIComponent(id)}/membership-rule`);
      const rule = response.data;
      if (!rule) return;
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
      try { const children=await loadLocations(country); setStates(children.filter(location=>location.level==='state_province')); setDistricts(children.filter(location=>location.level==='district')); } catch (cause) { setError(readError(cause)); }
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
      setNotice(`City rule saved. ${result.enrolled_count} customers enrolled; existing memberships were preserved.`);
      if (canReview) await loadMemberships('review');
      if (openDirectoryId === organisationId) await loadDirectory(organisationId);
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
      setDirectoryMembers(current => ({ ...current, [id]: response.data }));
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

    <Card className="mb-6 p-5">
      <h2 className="mb-1 text-base font-semibold">Assign customers by city</h2>
      <p className="mb-4 text-sm text-text-secondary">Select the organisation’s country, then State / Province → district/area → City or locality. For Botswana, the available parents come from the 2022 census district/urban-authority grouping, not a current legal boundary register. Preview eligible active Customer accounts before saving the rule. Agents and Admins are excluded.</p>
      {!canRequest ? <p className="rounded border border-border bg-neutral-50 p-3 text-sm text-text-secondary">Your account does not have permission to configure organisation membership rules.</p> : <div className="grid gap-3 md:grid-cols-2">
        <label className="grid gap-1 text-sm">Organisation
          <select value={organisationId} onChange={event => void chooseOrganisation(event.target.value)} className="rounded border border-border px-3 py-2"><option value="">Select an active organisation</option>{organisations.map(org => <option key={org.id} value={org.id}>{org.display_name}</option>)}</select>
        </label>
        <label className="grid gap-1 text-sm">Country
          <select value={countryId} onChange={async event => { const value = event.target.value; setCountryId(value); setStateId(''); setDistrictId(''); setCityId(''); setPreview(null); setDistricts([]); setCities([]); const children=value?await loadLocations(value):[];setStates(children.filter(location=>location.level==='state_province'));setDistricts(children.filter(location=>location.level==='district')); }} disabled={!organisationId} className="rounded border border-border px-3 py-2"><option value="">Select country</option>{countries.map(location => <option key={location.id} value={location.id}>{location.display_name}</option>)}</select>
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
        {preview && <div className="md:col-span-2 rounded border border-blue-200 bg-blue-50 p-4 text-sm text-blue-950"><strong>Preview: {preview.city}, {preview.district}, {preview.state_province}, {preview.country}</strong><p className="mt-2">{preview.matching_customer_count} matching active customers · {preview.already_member_count} already members · {preview.eligible_to_enrol_count} eligible to enroll.</p><p className="mt-2">Confirming activates the city rule and adds eligible customers. Existing memberships are retained. If a customer or organisation later changes city, the existing membership is preserved and marked for review.</p></div>}
        {ruleResult && <div className="md:col-span-2 rounded border border-green-200 bg-green-50 p-3 text-sm text-green-900">Last result: {ruleResult.matching_customer_count} matched, {ruleResult.enrolled_count} enrolled, {ruleResult.existing_memberships_preserved} existing memberships preserved.</div>}
        {selectedOrganisation && !selectedOrganisation.country_id && <p className="md:col-span-2 text-xs text-text-secondary">This legacy organisation has no saved country. The country you confirm with this city rule will be saved as its country.</p>}
      </div>}
    </Card>

    {canRead && <Card className="mb-6 overflow-x-auto p-5"><h2 className="text-base font-semibold">City-change cases for review</h2><p className="mb-4 mt-1 text-sm text-text-secondary">Existing membership is preserved while the community lifecycle policy for a changed city is pending. No membership was silently revoked.</p>{ruleReviews.length === 0 ? <p className="text-sm text-text-secondary">There are no open city-change cases.</p> : <table className="w-full min-w-[720px] border-collapse text-left text-sm"><thead><tr className="border-b border-border"><th className="p-2">Organisation</th><th className="p-2">Customer</th><th className="p-2">Previous city</th><th className="p-2">Current city</th><th className="p-2">Reason</th><th className="p-2">Opened</th></tr></thead><tbody>{ruleReviews.map(item => <tr key={item.id} className="border-b border-border"><td className="p-2">{item.organisation_name}</td><td className="p-2">{item.customer_email}</td><td className="p-2">{item.previous_city}</td><td className="p-2">{item.current_city ?? 'Not available'}</td><td className="p-2">{item.reason.replaceAll('_', ' ')}</td><td className="p-2">{new Date(item.created_at).toLocaleString()}</td></tr>)}</tbody></table>}</Card>}

    <Card className="mb-6 overflow-x-auto p-5">
      <div className="mb-4 flex flex-wrap items-center justify-between gap-3"><div><h2 className="text-base font-semibold">Memberships pending review</h2><p className="mt-1 text-sm text-text-secondary">Review legacy manual requests. Geographic city assignments are activated by the authorised rule.</p></div><div className="flex gap-2">{canRequest && <Button type="button" variant={stage === 'mine' ? 'primary' : 'secondary'} onClick={() => { setStage('mine'); void loadMemberships('mine'); }}>My requests</Button>}{canReview && <Button type="button" variant={stage === 'review' ? 'primary' : 'secondary'} onClick={() => { setStage('review'); void loadMemberships('review'); }}>Refresh pending</Button>}</div></div>
      {!canReview && <p className="mb-3 rounded border border-border bg-neutral-50 p-3 text-sm text-text-secondary">Review actions require organisation membership review permission.</p>}
      {canReview && <div className="mb-3 flex gap-2"><Button type="button" variant="secondary" disabled={busy || reviewable.length === 0} onClick={() => setSelectedIds(allSelected ? [] : reviewable.map(item => item.id))}>{allSelected ? 'Clear selection' : 'Select all reviewable'}</Button><Button type="button" disabled={busy || selectedCount === 0} loading={busy} onClick={() => void activateSelected()}>Activate selected{selectedCount ? ` (${selectedCount})` : ''}</Button></div>}
      {memberships.length === 0 ? <p className="text-sm text-text-secondary">No membership requests are pending review.</p> : <table className="w-full min-w-[920px] border-collapse text-left text-sm"><thead><tr className="border-b border-border"><th className="w-10 p-2">Select</th><th className="p-2">Organisation</th><th className="p-2">Customer</th><th className="p-2">Source</th><th className="p-2">Status</th><th className="p-2">Requested</th><th className="p-2">Action</th></tr></thead><tbody>{memberships.map(item => { const canReviewThis = item.status === 'pending_review' && item.requested_by !== user?.id && item.user_id !== user?.id; return <tr key={item.id} className="border-b border-border"><td className="p-2"><input type="checkbox" aria-label={`Select ${item.user_email}`} checked={selectedIds.includes(item.id)} onChange={() => setSelectedIds(current => current.includes(item.id) ? current.filter(id => id !== item.id) : [...current, item.id])} disabled={!canReview || !canReviewThis || busy} /></td><td className="p-2">{item.organisation_name}</td><td className="p-2">{item.user_email}</td><td className="p-2">{item.membership_source === 'geographic_city' ? 'Geographic city rule' : item.membership_source === 'manual' ? 'Manual review' : 'Legacy record'}</td><td className="p-2 capitalize">{item.status.replaceAll('_', ' ')}</td><td className="p-2">{new Date(item.created_at).toLocaleString()}</td><td className="p-2">{canReviewThis && <div className="flex gap-2"><Button type="button" disabled={busy} onClick={() => void reviewMembership(item, 'active')}>Activate</Button><Button type="button" variant="secondary" disabled={busy} onClick={() => void reviewMembership(item, 'rejected')}>Reject</Button></div>}</td></tr>; })}</tbody></table>}
    </Card>

    <Card className="mt-6 overflow-x-auto p-5"><div className="mb-4"><h2 className="text-base font-semibold">Organisation membership directory</h2><p className="mt-1 text-sm text-text-secondary">Browse active members and distinguish geographic assignment from earlier records.</p></div>{!canRead ? <p className="rounded border border-border bg-neutral-50 p-3 text-sm text-text-secondary">Your account needs organisation registry read permission to view the directory.</p> : organisations.length === 0 ? <p className="text-sm text-text-secondary">No active organisations are available.</p> : <div className="divide-y divide-border">{organisations.map(org => <div key={org.id} className="py-3 first:pt-0 last:pb-0"><div className="flex flex-wrap items-center justify-between gap-3"><div><h3 className="font-medium">{org.display_name}</h3><p className="text-xs text-text-secondary">{org.registry_reference} · {org.status}</p></div><Button type="button" variant="secondary" onClick={() => void toggleDirectory(org.id)} disabled={directoryLoadingId === org.id}>{directoryLoadingId === org.id ? 'Loading members…' : openDirectoryId === org.id ? 'Hide members' : 'View members'}</Button></div>{openDirectoryId === org.id && <div className="mt-3">{(directoryMembers[org.id]?.length ?? 0) === 0 ? <p className="rounded bg-neutral-50 p-3 text-sm text-text-secondary">This organisation has no active members.</p> : <table className="w-full min-w-[900px] border-collapse text-left text-sm"><thead><tr className="border-b border-border"><th className="p-2">Member</th><th className="p-2">Phone</th><th className="p-2">Actor type</th><th className="p-2">Source</th><th className="p-2">Requested</th><th className="p-2">Reviewed by</th></tr></thead><tbody>{directoryMembers[org.id]?.map(member => <tr key={member.id} className="border-b border-border"><td className="p-2">{member.user_email}</td><td className="p-2">{member.user_mobile_number ?? '—'}</td><td className="p-2">{member.user_actor_type}</td><td className="p-2">{member.membership_source === 'geographic_city' ? 'Geographic city rule' : member.membership_source === 'manual' ? 'Manual' : 'Legacy'}</td><td className="p-2">{new Date(member.created_at).toLocaleString()}</td><td className="p-2">{member.reviewer_email ?? '—'}</td></tr>)}</tbody></table>}</div>}</div>)}</div>}</Card>
  </PageContainer>;
}

function readError(cause: unknown): string {
  const error = cause as { error?: { message?: string; details?: Array<{ message?: string }> }; message?: string };
  const detail = error.error?.details?.map(item => item.message).filter((message): message is string => !!message).join(' ');
  return detail ?? error.error?.message ?? error.message ?? 'Membership operation failed.';
}
