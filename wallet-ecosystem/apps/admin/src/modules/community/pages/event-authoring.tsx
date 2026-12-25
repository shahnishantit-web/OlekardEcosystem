'use client';

import { useEffect, useRef, useState } from 'react';
import { PageContainer } from '@/components/layout/PageContainer';
import { PageHeader } from '@/components/layout/PageHeader';
import { Card } from '@/components/ui/Card';
import { Button } from '@/components/ui/Button';
import { useAuth } from '@/lib/auth/context';

type EventDraft = {
  id: string;
  organisation_id: string;
  version: number;
  title: string;
  image_url: string | null;
  event_category?: 'community' | 'music' | 'sports' | 'club_game' | 'business' | 'arts' | 'family' | 'other';
  description?: string | null;
  lineup?: string | null;
  gallery_image_urls?: string[] | null;
  status: string;
  approval_workflow?: 'standard' | 'separate_review';
  submitted_version?: number | null;
  approved_version?: number | null;
  published_version?: number | null;
  rejection_reason?: string | null;
  published_snapshot?: Record<string, unknown> | null;
  sales_state: string;
  lifecycle_state?: string;
  event_format: 'physical' | 'online' | 'hybrid';
  venue_country_code: string | null;
  venue_name: string | null;
  venue_city: string | null;
  venue_address: string | null;
  organiser_name: string;
  sponsors: string[];
  capacity: number;
  currency_code?: string | null;
  currency_locked_at?: string | null;
  timezone: string;
  starts_at: string;
  ends_at: string;
  expires_at?: string | null;
  expiry_on?: string | null;
  ticketing_mode?: 'single_day' | 'full_event' | 'separate_days';
  scheduled_days?: Array<{ id: string; local_date: string; capacity: number | null }>;
  sales_start_at: string;
  sales_end_at: string;
  max_tickets_per_order: number;
  cancellation_policy: string;
  transfer_policy: string;
  entry_policy: string;
  categories: EventCategory[];
  [key: string]: unknown;
};
type EventReviewAudit = { id: string; actor_id: string; admin_account_id: string | null; action: string; version: number; comment: string | null; created_at: string };

type EventCategory = { id?: string; name: string; capacity: number; price_minor: number; allocation_type: 'paid' | 'free' | 'complimentary'; complimentary_quota?: number | null; max_per_person?: number | null };
type OrganisationOption = { id: string; display_name: string; registry_reference: string; status: string };
type ActorOption = { id: string; display_name: string; email: string | null; mobile_number: string | null };
type SponsorOption = { id: string; name: string; description: string; logo_url: string | null; report_actor_id: string | null; active: boolean };
type LinkedSponsor = SponsorOption & { linked_at: string };
type EventReportCategory = { category: string; allocation_type: string; capacity: number; tickets_issued: number; paid_sales: number; free_registrations: number; complimentary_allocations_used: number; active_holds: number; remaining_capacity: number; admissions: number; no_shows: number | null; no_shows_finalized: boolean };
type EventReport = { event_id: string; event_title: string; event_starts_at: string; event_ends_at: string; event_status: string; event_capacity: number; totals: Record<string, number | boolean | null>; categories: EventReportCategory[]; privacy: string };
type SponsorReport = EventReport & { sponsors: string[] };
type CurrencyOption = { code: string; name: string; decimal_places: number; is_active: boolean };
type POCSettlement = { id: string; requested_by_actor_id: string; approved_by_actor_id: string | null; amount_minor: number; currency_code: string; status: string; poc_reference: string };
type POCRefund = { id: string; cancellation_request_id: string; amount_minor: number; currency_code: string; status: string; poc_reference: string };
type POCEventEnd = { id: string; actor_id: string; simulated_at: string };
type EventForm = {
  title: string; image_url: string; gallery_image_urls: string; description: string; lineup: string; event_category: 'community' | 'music' | 'sports' | 'club_game' | 'business' | 'arts' | 'family' | 'other'; event_format: 'physical' | 'online' | 'hybrid'; venue_country_code: string; venue_name: string; venue_city: string; venue_address: string;
  organiser_name: string; sponsors: string; capacity: string; timezone: string; starts_at: string;
  ends_at: string; expiry_on: string; ticketing_mode: 'single_day' | 'full_event' | 'separate_days'; scheduled_days: string;
  sales_start_at: string; sales_end_at: string; max_tickets_per_order: string;
  cancellation_policy: string; transfer_policy: string; entry_policy: string; categories: Array<{
    name: string; capacity: string; price_minor: string; allocation_type: 'paid' | 'free' | 'complimentary';
    complimentary_quota: string; max_per_person: string;
  }>;
};

const emptyEventForm: EventForm = {
  title: '', image_url: '', gallery_image_urls: '', description: '', lineup: '', event_category: 'community', event_format: 'physical', venue_country_code: '', venue_name: '', venue_city: '', venue_address: '', organiser_name: '', sponsors: '', capacity: '',
  timezone: 'Africa/Gaborone', starts_at: '', ends_at: '', expiry_on: '', ticketing_mode: 'single_day', scheduled_days: '', sales_start_at: '', sales_end_at: '',
  max_tickets_per_order: '', cancellation_policy: '', transfer_policy: '', entry_policy: '', categories: [],
};

type CancellationRequest = {
  id: string;
  event_version: number;
  requested_by_actor_id: string;
  reviewed_by_actor_id: string | null;
  status: string;
  reason: string;
  review_reason: string | null;
};

type ComplimentaryApproval = {
  approval_id: string;
  version: number;
  category_id: string;
  requested_by_actor_id: string;
  approved_by_actor_id: string | null;
  approved_quota: number;
  valid_from: string;
  expires_at: string;
  status: string;
};

type IssuedAuthorityAssignment = {
  id: string;
  actor_id: string;
  permission_slug: string;
  revoked_at: string | null;
};
type EventGate = {
  id: string;
  event_id: string;
  name: string;
  status: string;
  assignments: Array<{ id: string; actor_id: string; email: string | null; mobile_number: string | null; permission_slug: string; revoked_at: string | null }>;
};
type TeamRoleAssignment = { id: string; actor_id: string; role_key: string; scope_type: 'organisation' | 'event'; event_id: string | null; reason_code: string; granted_at: string; email: string | null };
const teamRoleOptions = [
  { key: 'event_creator', label: 'Event Creator' },
  { key: 'event_reviewer', label: 'Event Reviewer' },
  { key: 'event_publisher', label: 'Event Publisher' },
  { key: 'event_finance', label: 'Finance' },
  { key: 'event_sales', label: 'Sales Operations' },
  { key: 'event_gate_manager', label: 'Gate Manager' },
] as const;

type AttendanceCategory = {
  category: string;
  free_registrations: number;
  paid_sales: number;
  unique_admissions: number;
  admitted_count: number;
  no_shows: number | null;
  no_shows_finalized: boolean;
};

export function EventAuthoringPage() {
  const { authenticatedClient, hasPermission, user } = useAuth();
  const [organisationId, setOrganisationId] = useState('');
  const [organisations, setOrganisations] = useState<OrganisationOption[]>([]);
  const [teamAssigneeId, setTeamAssigneeId] = useState('');
  const [teamRoleKey, setTeamRoleKey] = useState<string>('event_creator');
  const [teamRoleScope, setTeamRoleScope] = useState<'organisation' | 'event'>('organisation');
  const [teamRoleReason, setTeamRoleReason] = useState('');
  const [teamRoleAssignments, setTeamRoleAssignments] = useState<TeamRoleAssignment[]>([]);
  const [currencies, setCurrencies] = useState<CurrencyOption[]>([]);
  const [currencyCode, setCurrencyCode] = useState('');
  const [currencyApprovalReference, setCurrencyApprovalReference] = useState('');
  const [organisationMembers, setOrganisationMembers] = useState<ActorOption[]>([]);
  const [sponsorReportViewers, setSponsorReportViewers] = useState<ActorOption[]>([]);
  const [sponsors, setSponsors] = useState<SponsorOption[]>([]);
  const [linkedSponsors, setLinkedSponsors] = useState<LinkedSponsor[]>([]);
  const [sponsorPocEnabled, setSponsorPocEnabled] = useState(false);
  const [sponsorName, setSponsorName] = useState('');
  const [sponsorDescription, setSponsorDescription] = useState('');
  const [sponsorLogoUrl, setSponsorLogoUrl] = useState('');
  const [sponsorReportActorId, setSponsorReportActorId] = useState('');
  const [editingSponsorId, setEditingSponsorId] = useState<string | null>(null);
  const [selectedSponsorId, setSelectedSponsorId] = useState('');
  const [sponsorReport, setSponsorReport] = useState<SponsorReport | null>(null);
  const [pocSettlements, setPocSettlements] = useState<POCSettlement[]>([]);
  const [pocRefunds, setPocRefunds] = useState<POCRefund[]>([]);
  const [pocEventEnd, setPocEventEnd] = useState<POCEventEnd | null>(null);
  const [eventRows, setEventRows] = useState<EventDraft[]>([]);
  const [eventSearch, setEventSearch] = useState('');
  const [eventId, setEventId] = useState('');
  const [draft, setDraft] = useState<EventDraft | null>(null);
  const [eventForm, setEventForm] = useState<EventForm>(emptyEventForm);
  const [draftValidationMessage, setDraftValidationMessage] = useState('');
  const [message, setMessage] = useState('');
  const [busy, setBusy] = useState(false);
  const [separateReview, setSeparateReview] = useState(true);
  const [reviewHistory, setReviewHistory] = useState<EventReviewAudit[]>([]);
  const [attendance, setAttendance] = useState<AttendanceCategory[] | null>(null);
  const [gates, setGates] = useState<EventGate[]>([]);
  const [gateAttendants, setGateAttendants] = useState<ActorOption[]>([]);
  const [newGateName, setNewGateName] = useState('');
  const [gateAssigneeId, setGateAssigneeId] = useState('');
  const [gateAssignmentReason, setGateAssignmentReason] = useState('event_gate_assignment');
  const [eventReport, setEventReport] = useState<EventReport | null>(null);
  const [cancellationRequests, setCancellationRequests] = useState<CancellationRequest[]>([]);
  const [cancellationReason, setCancellationReason] = useState('');
  const [complimentaryApprovals, setComplimentaryApprovals] = useState<ComplimentaryApproval[]>([]);
  const [complimentaryAssignments, setComplimentaryAssignments] = useState<IssuedAuthorityAssignment[]>([]);
  const [complimentaryAssigneeId, setComplimentaryAssigneeId] = useState('');
  const [complimentaryAssignmentReason, setComplimentaryAssignmentReason] = useState('');
  const [approvalCategoryId, setApprovalCategoryId] = useState('');
  const [approvalQuota, setApprovalQuota] = useState('');
  const [approvalValidFrom, setApprovalValidFrom] = useState('');
  const [approvalExpiresAt, setApprovalExpiresAt] = useState('');
  const [invitationCategoryId, setInvitationCategoryId] = useState('');
  const [invitationRecipientId, setInvitationRecipientId] = useState('');
  const [invitationCustomers, setInvitationCustomers] = useState<ActorOption[]>([]);
  const [invitationSearch, setInvitationSearch] = useState('');
  const [invitationExpiry, setInvitationExpiry] = useState('');
  const [invitationUses, setInvitationUses] = useState('1');
  const [issuedInvitation, setIssuedInvitation] = useState<string | null>(null);
  const [issuedInvitationId, setIssuedInvitationId] = useState<string | null>(null);
  const invitationIdempotencyKey = useRef<string | null>(null);
  const invitationRevocationIdempotencyKey = useRef<string | null>(null);
  const createDraftIdempotencyKey = useRef<string | null>(null);
  const saveDraftIdempotencyKey = useRef<string | null>(null);
  const transitionIdempotencyKeys = useRef<Record<string, string>>({});
  const updateEventForm = <K extends keyof EventForm>(field: K, value: EventForm[K]) => {
    createDraftIdempotencyKey.current = null;
    saveDraftIdempotencyKey.current = null;
    setDraftValidationMessage('');
    setEventForm(current => ({ ...current, [field]: value }));
  };
  const categoryCapacityTotal = eventForm.categories.reduce((total, category) => total + (Number(category.capacity) || 0), 0);
  const categoryCapacityExceeded = Number(eventForm.capacity) > 0 && categoryCapacityTotal > Number(eventForm.capacity);
  const scheduleErrors = getScheduleErrors(eventForm);

  useEffect(() => {
    if (!authenticatedClient) return;
    void authenticatedClient.get<OrganisationOption[]>('/v1/events/organisations')
      .then(response => setOrganisations(response.data))
      .catch(showError);
    void authenticatedClient.get<CurrencyOption[]>('/v1/multi-currency/currencies')
      .then(response => setCurrencies(response.data.filter(currency => currency.is_active)))
      .catch(() => setCurrencies([]));
  }, [authenticatedClient, hasPermission]);

  useEffect(() => {
    if (!authenticatedClient || !organisationId) { setEventRows([]); setEventId(''); setOrganisationMembers([]); setTeamRoleAssignments([]); setSponsorReportViewers([]); return; }
    if (hasPermission('events.organisation.staff.manage')) {
      setTeamRoleAssignments([]);
      void authenticatedClient.get<ActorOption[]>(`/v1/events/organisations/${organisationId}/members`)
        .then(response => setOrganisationMembers(response.data))
        .catch(() => setOrganisationMembers([]));
      void authenticatedClient.get<TeamRoleAssignment[]>(`/v1/events/organisations/${organisationId}/team-roles`)
        .then(response => setTeamRoleAssignments(response.data))
        .catch(() => setTeamRoleAssignments([]));
    } else setOrganisationMembers([]);
    if (hasPermission('events.event.update')) {
      void authenticatedClient.get<ActorOption[]>(`/v1/events/organisations/${organisationId}/sponsor-report-viewers`)
        .then(response => setSponsorReportViewers(response.data))
        .catch(() => setSponsorReportViewers([]));
    } else setSponsorReportViewers([]);
    if (hasPermission('events.event.update')) {
      void authenticatedClient.get<SponsorOption[]>(`/v1/events/organisations/${organisationId}/sponsors`)
        .then(response => { setSponsors(response.data); setSponsorPocEnabled(true); })
        .catch(() => { setSponsors([]); setSponsorPocEnabled(false); });
    } else {
      setSponsors([]);
      setSponsorPocEnabled(false);
    }
  }, [authenticatedClient, organisationId, hasPermission]);

  useEffect(() => {
    if (!authenticatedClient || !organisationId || !hasPermission('events.event.read')) {
      setEventRows([]);
      return;
    }
    const params = new URLSearchParams();
    if (eventSearch.trim()) params.set('search', eventSearch.trim());
    const encoded = params.toString();
    const query = encoded ? `?${encoded}` : '';
    let active = true;
    void authenticatedClient.get<EventDraft[]>(`/v1/events/organisations/${organisationId}/drafts${query}`)
      .then(response => { if (active) setEventRows(response.data); })
      .catch(error => { if (active) showError(error); });
    return () => { active = false; };
  }, [authenticatedClient, organisationId, eventSearch, hasPermission]);

  const createSponsor = async () => {
    if (!authenticatedClient || !organisationId) return;
    setBusy(true); setMessage('');
    try {
      const response = await authenticatedClient.post<SponsorOption>(`/v1/events/organisations/${organisationId}/sponsors`, {
        name: sponsorName, description: sponsorDescription, logo_url: sponsorLogoUrl || null,
        report_actor_id: sponsorReportActorId || null,
      }, { idempotencyKey: crypto.randomUUID() });
      setSponsors(current => [...current, response.data]);
      setSponsorName(''); setSponsorDescription(''); setSponsorLogoUrl(''); setSponsorReportActorId('');
      setMessage('POC sponsor record created. Branding and report access are local demo data.');
    } catch (error) { showError(error); }
    finally { setBusy(false); }
  };

  const saveSponsor = async () => {
    if (!authenticatedClient || !organisationId || !editingSponsorId) return;
    setBusy(true); setMessage('');
    try {
      const response = await authenticatedClient.patch<SponsorOption>(
        `/v1/events/organisations/${organisationId}/sponsors/${editingSponsorId}`,
        { name: sponsorName, description: sponsorDescription, logo_url: sponsorLogoUrl || null, report_actor_id: sponsorReportActorId || null },
        { idempotencyKey: crypto.randomUUID() },
      );
      setSponsors(current => current.map(item => item.id === response.data.id ? response.data : item));
      setEditingSponsorId(null); setSponsorName(''); setSponsorDescription(''); setSponsorLogoUrl(''); setSponsorReportActorId('');
      setMessage('Sponsor details and report access updated.');
    } catch (error) { showError(error); }
    finally { setBusy(false); }
  };

  const setSponsorActive = async (sponsor: SponsorOption) => {
    if (!authenticatedClient || !organisationId) return;
    setBusy(true); setMessage('');
    try {
      const response = await authenticatedClient.patch<SponsorOption>(
        `/v1/events/organisations/${organisationId}/sponsors/${sponsor.id}`,
        { active: !sponsor.active },
        { idempotencyKey: crypto.randomUUID() },
      );
      setSponsors(current => current.map(item => item.id === response.data.id ? response.data : item));
      setMessage(response.data.active ? 'Sponsor reactivated.' : 'Sponsor deactivated.');
    } catch (error) { showError(error); }
    finally { setBusy(false); }
  };

  const linkSponsor = async () => {
    if (!authenticatedClient || !draft || !selectedSponsorId) return;
    setBusy(true); setMessage('');
    try {
      await authenticatedClient.post(`/v1/events/${draft.id}/sponsors`, { sponsor_id: selectedSponsorId }, { idempotencyKey: crypto.randomUUID() });
      const linked = await authenticatedClient.get<LinkedSponsor[]>(`/v1/events/${draft.id}/sponsors`);
      setLinkedSponsors(linked.data);
      setMessage('Sponsor linked to the event. Their report is aggregate-only and requires the assigned sponsor viewer account.');
    } catch (error) { showError(error); }
    finally { setBusy(false); }
  };

  const unlinkSponsor = async (sponsor: LinkedSponsor) => {
    if (!authenticatedClient || !draft) return;
    setBusy(true); setMessage('');
    try {
      await authenticatedClient.delete(`/v1/events/${draft.id}/sponsors/${sponsor.id}`, { idempotencyKey: crypto.randomUUID() });
      const linked = await authenticatedClient.get<LinkedSponsor[]>(`/v1/events/${draft.id}/sponsors`);
      setLinkedSponsors(linked.data);
      setMessage(`${sponsor.name} removed from this event.`);
    } catch (error) { showError(error); }
    finally { setBusy(false); }
  };

  const loadSponsorReport = async () => {
    if (!authenticatedClient || !draft) return;
    setBusy(true); setMessage('');
    try {
      const response = await authenticatedClient.get<SponsorReport>(`/v1/events/${draft.id}/sponsor-report`);
      setSponsorReport(response.data);
    } catch (error) { showError(error); }
    finally { setBusy(false); }
  };

  const loadEventReport = async () => {
    if (!authenticatedClient || !draft) return;
    setBusy(true); setMessage('');
    try {
      const response = await authenticatedClient.get<EventReport>(`/v1/events/${draft.id}/report`);
      setEventReport(response.data);
    } catch (error) { showError(error); }
    finally { setBusy(false); }
  };

  const exportEventReport = async () => {
    if (!authenticatedClient || !draft) return;
    try {
      const blob = await authenticatedClient.getBlob(`/v1/events/${draft.id}/report.csv`);
      const url = URL.createObjectURL(blob);
      const link = document.createElement('a'); link.href = url; link.download = `event-report-${draft.id}.csv`; link.click(); URL.revokeObjectURL(url);
    } catch (error) { showError(error); }
  };

  const assignCurrency = async () => {
    const selectedCurrency = currencyCode || draft?.currency_code || '';
    if (!authenticatedClient || !draft || !selectedCurrency || !currencyApprovalReference.trim()) return;
    setBusy(true); setMessage('');
    try {
      await authenticatedClient.post(`/v1/events/${draft.id}/currency-assignment`, {
        currency_code: selectedCurrency, approval_reference: currencyApprovalReference.trim(), policy_version: 'poc-local-v1',
      }, { idempotencyKey: crypto.randomUUID() });
      setMessage(`POC currency ${selectedCurrency} assigned. Currency is locked after the first inventory hold or order.`);
      await loadDraft();
    } catch (error) { showError(error); }
    finally { setBusy(false); }
  };

  const loadPocSettlements = async () => {
    if (!authenticatedClient || !draft) return;
    try {
      const response = await authenticatedClient.get<POCSettlement[]>(`/v1/events/${draft.id}/poc-settlements`);
      setPocSettlements(response.data);
    } catch (error) { showError(error); }
  };

  const loadPocRefunds = async () => {
    if (!authenticatedClient || !draft) return;
    try {
      const response = await authenticatedClient.get<POCRefund[]>(`/v1/events/${draft.id}/poc-refunds`);
      setPocRefunds(response.data);
    } catch (error) { showError(error); }
  };

  const loadPocEventEnd = async (targetEventId = draft?.id) => {
    if (!authenticatedClient || !targetEventId) return;
    try {
      const response = await authenticatedClient.get<POCEventEnd | null>(`/v1/events/${targetEventId}/poc-event-end`);
      setPocEventEnd(response.data);
    } catch (error) { showError(error); }
  };

  const simulatePocEventEnd = async () => {
    if (!authenticatedClient || !draft) return;
    setBusy(true); setMessage('');
    try {
      const response = await authenticatedClient.post<POCEventEnd>(`/v1/events/${draft.id}/poc-simulate-end`, {}, { idempotencyKey: crypto.randomUUID() });
      setPocEventEnd(response.data);
      setMessage('POC event end recorded and ticket sales paused. This does not change the real-world event date.');
      await loadDraft();
    } catch (error) { showError(error); }
    finally { setBusy(false); }
  };

  const requestPocSettlement = async () => {
    if (!authenticatedClient || !draft) return;
    setBusy(true); setMessage('');
    try {
      await authenticatedClient.post(`/v1/events/${draft.id}/poc-settlements`, {}, { idempotencyKey: crypto.randomUUID() });
      setMessage('POC settlement requested. This is a simulated record and does not transfer funds or post a Ledger journal.');
      await loadPocSettlements();
    } catch (error) { showError(error); }
    finally { setBusy(false); }
  };

  const approvePocSettlement = async (settlement: POCSettlement) => {
    if (!authenticatedClient) return;
    setBusy(true); setMessage('');
    try {
      await authenticatedClient.post(`/v1/events/poc-settlements/${settlement.id}/approve`, {}, { idempotencyKey: crypto.randomUUID() });
      setMessage('POC settlement marked simulated paid. No real disbursement occurred.');
      await loadPocSettlements();
    } catch (error) { showError(error); }
    finally { setBusy(false); }
  };

  const showError = (error: unknown) => {
    const candidate = error as {
      response?: { data?: { message?: string; error?: { message?: string; details?: Array<{ message?: string }> } } };
      error?: { message?: string; details?: Array<{ message?: string }> };
      message?: string;
    };
    const apiError = candidate.response?.data?.error ?? candidate.error;
    setMessage(apiError?.details?.map(detail => detail.message).filter(Boolean).join(' ') || apiError?.message || candidate.response?.data?.message || candidate.message || 'Request failed. Check your event assignment and permission.');
  };

  const acceptDraft = (value: EventDraft) => {
    setDraft(value);
    setSeparateReview(true);
    setEventId(value.id);
    setOrganisationId(value.organisation_id);
    setEventForm({
      title: value.title, image_url: value.image_url ?? '', gallery_image_urls: Array.isArray(value.gallery_image_urls) ? value.gallery_image_urls.join('\n') : '', description: value.description ?? '', lineup: value.lineup ?? '', event_category: value.event_category ?? 'other', event_format: value.event_format ?? 'physical', venue_country_code: value.venue_country_code ?? '', venue_name: value.venue_name ?? '', venue_city: value.venue_city ?? '', venue_address: value.venue_address ?? '',
      organiser_name: value.organiser_name, sponsors: (value.sponsors ?? []).join(', '), capacity: String(value.capacity),
      timezone: value.timezone, starts_at: toLocalDateTime(value.starts_at, value.timezone), ends_at: toLocalDateTime(value.ends_at, value.timezone),
      expiry_on: value.expiry_on ?? '', ticketing_mode: value.ticketing_mode ?? 'single_day',
      scheduled_days: (value.scheduled_days ?? []).map(day => day.local_date.slice(0, 10)).join('\n'),
      sales_start_at: toLocalDateTime(value.sales_start_at, value.timezone), sales_end_at: toLocalDateTime(value.sales_end_at, value.timezone),
      max_tickets_per_order: String(value.max_tickets_per_order ?? ''), cancellation_policy: value.cancellation_policy,
      transfer_policy: value.transfer_policy, entry_policy: value.entry_policy,
      categories: (value.categories ?? []).map(category => ({ name: category.name, capacity: String(category.capacity), price_minor: String(category.price_minor), allocation_type: category.allocation_type ?? 'paid', complimentary_quota: category.complimentary_quota ? String(category.complimentary_quota) : '', max_per_person: category.max_per_person ? String(category.max_per_person) : '' })),
    });
    setMessage(`Loaded ${value.title} · version ${value.version} · ${value.status}`);
  };

  const createDraft = async () => {
    if (!authenticatedClient || !organisationId) return;
    if (eventForm.categories.length === 0) {
      setDraftValidationMessage('Add at least one ticket category before creating the draft.');
      return;
    }
    if (categoryCapacityExceeded || scheduleErrors.length > 0) {
      setDraftValidationMessage(scheduleErrors.length > 0 ? scheduleErrors.join(' ') : `Ticket category capacities total ${categoryCapacityTotal}, exceeding the event capacity of ${eventForm.capacity}.`);
      return;
    }
    setBusy(true); setMessage(''); setDraftValidationMessage('');
    try {
      const response = await authenticatedClient.post<EventDraft>(
        `/v1/events/organisations/${organisationId}/drafts`,
        buildEventPayload(eventForm),
        { idempotencyKey: createDraftIdempotencyKey.current ??= crypto.randomUUID() },
      );
      createDraftIdempotencyKey.current = null;
      acceptDraft(response.data);
      const rows = await authenticatedClient.get<EventDraft[]>(`/v1/events/organisations/${organisationId}/drafts`);
      setEventRows(rows.data);
    } catch (error) { showError(error); }
    finally { setBusy(false); }
  };

  const loadDraft = async () => {
    if (!authenticatedClient) return;
    setBusy(true); setMessage('');
    try {
      const response = await authenticatedClient.get<EventDraft>(`/v1/events/${eventId}`);
      acceptDraft(response.data);
      const reviewResponse = await authenticatedClient.get<EventReviewAudit[]>(`/v1/events/${eventId}/review-history`);
      setReviewHistory(reviewResponse.data);
      const linkedSponsorsResponse = await authenticatedClient.get<LinkedSponsor[]>(`/v1/events/${eventId}/sponsors`);
      setLinkedSponsors(linkedSponsorsResponse.data);
      await loadPocEventEnd(eventId);
      const requests = await authenticatedClient.get<CancellationRequest[]>(`/v1/events/${eventId}/cancellation-requests`);
      setCancellationRequests(requests.data);
      const approvals = await authenticatedClient.get<ComplimentaryApproval[]>(`/v1/events/${eventId}/complimentary-approvals`);
      setComplimentaryApprovals(approvals.data);
      try {
        const customers = await authenticatedClient.get<ActorOption[]>(`/v1/events/${eventId}/invitation-customers`);
        setInvitationCustomers(customers.data);
      } catch { setInvitationCustomers([]); }
      if (user && hasPermission('events.assignment.revoke')) {
        const assignments = await authenticatedClient.get<IssuedAuthorityAssignment[]>(
          `/v1/events/organisations/${response.data.organisation_id}/assignments/issued-by/${user.id}?authority_type=organisation`,
        );
        setComplimentaryAssignments(assignments.data.filter(item => item.permission_slug === 'events.complimentary.approve'));
      }
    } catch (error) { showError(error); }
    finally { setBusy(false); }
  };

  const loadCancellationRequests = async (targetEventId: string) => {
    if (!authenticatedClient) return;
    try {
      const response = await authenticatedClient.get<CancellationRequest[]>(`/v1/events/${targetEventId}/cancellation-requests`);
      setCancellationRequests(response.data);
    } catch (error) { showError(error); }
  };

  const loadComplimentaryApprovals = async (targetEventId: string) => {
    if (!authenticatedClient) return;
    try {
      const response = await authenticatedClient.get<ComplimentaryApproval[]>(`/v1/events/${targetEventId}/complimentary-approvals`);
      setComplimentaryApprovals(response.data);
    } catch (error) { showError(error); }
  };

  const grantComplimentaryApprover = async () => {
    if (!authenticatedClient || !organisationId) return;
    setBusy(true); setMessage('');
    try {
      const response = await authenticatedClient.post<IssuedAuthorityAssignment>(`/v1/events/organisations/${organisationId}/assignments`, {
        target_actor_id: complimentaryAssigneeId,
        permission_slug: 'events.complimentary.approve',
        reason_code: complimentaryAssignmentReason,
      }, { idempotencyKey: crypto.randomUUID() });
      setComplimentaryAssignments(items => [...items.filter(item => item.id !== response.data.id), response.data]);
      setMessage('Organisation-scoped approval assignment granted by the authorized assignment service.');
      setComplimentaryAssigneeId(''); setComplimentaryAssignmentReason('');
    } catch (error) { showError(error); }
    finally { setBusy(false); }
  };

  const assignTeamRole = async () => {
    if (!authenticatedClient || !organisationId || !teamAssigneeId || !teamRoleReason.trim()) return;
    setBusy(true); setMessage('');
    try {
      await authenticatedClient.post(`/v1/events/organisations/${organisationId}/staff/${teamAssigneeId}/roles`, {
        role_key: teamRoleKey,
        scope_type: teamRoleScope,
        event_id: teamRoleScope === 'event' ? eventId : null,
        reason_code: teamRoleReason.trim(),
      }, { idempotencyKey: crypto.randomUUID() });
      const response = await authenticatedClient.get<TeamRoleAssignment[]>(`/v1/events/organisations/${organisationId}/team-roles`);
      setTeamRoleAssignments(response.data);
      setMessage(`${teamRoleOptions.find(role => role.key === teamRoleKey)?.label ?? 'Events role'} assigned with ${teamRoleScope} scope.`);
      setTeamAssigneeId(''); setTeamRoleReason('');
    } catch (error) { showError(error); }
    finally { setBusy(false); }
  };

  const revokeTeamRole = async (assignmentId: string) => {
    if (!authenticatedClient || !organisationId) return;
    const reason = window.prompt('Reason for removing this organisation Events role');
    if (reason === null || reason.trim() === '') return;
    setBusy(true); setMessage('');
    try {
      await authenticatedClient.delete(`/v1/events/organisations/${organisationId}/team-roles/${assignmentId}`, {
        body: { reason_code: reason.trim() }, idempotencyKey: crypto.randomUUID(),
      });
      const response = await authenticatedClient.get<TeamRoleAssignment[]>(`/v1/events/organisations/${organisationId}/team-roles`);
      setTeamRoleAssignments(response.data);
      setMessage('Organisation Events role revoked. Other staff assignments are unchanged.');
    } catch (error) { showError(error); }
    finally { setBusy(false); }
  };

  const revokeComplimentaryApprover = async (assignmentId: string) => {
    if (!authenticatedClient) return;
    setBusy(true); setMessage('');
    try {
      await authenticatedClient.delete(`/v1/events/assignments/${assignmentId}`, {
        body: { reason_code: 'complimentary_authority_revoked' }, idempotencyKey: crypto.randomUUID(),
      });
      setComplimentaryAssignments(items => items.map(item => item.id === assignmentId ? { ...item, revoked_at: new Date().toISOString() } : item));
      setMessage('Approver assignment revoked. Previously committed registrations and tickets are preserved.');
    } catch (error) { showError(error); }
    finally { setBusy(false); }
  };

  const requestComplimentaryApproval = async () => {
    if (!authenticatedClient || !draft) return;
    setBusy(true); setMessage('');
    try {
      await authenticatedClient.post(`/v1/events/${draft.id}/complimentary-approval-requests`, {
        category_id: approvalCategoryId, quota: Number(approvalQuota), valid_from: new Date(approvalValidFrom).toISOString(),
        expires_at: new Date(approvalExpiresAt).toISOString(), expected_version: draft.version,
      }, { idempotencyKey: crypto.randomUUID() });
      setMessage('Complimentary approval request recorded. A different actor with the organisation-scoped approval assignment must approve it.');
      await loadComplimentaryApprovals(draft.id);
    } catch (error) { showError(error); }
    finally { setBusy(false); }
  };

  const actOnComplimentaryApproval = async (approval: ComplimentaryApproval, action: 'approve' | 'revoke') => {
    if (!authenticatedClient || !draft) return;
    const reasonCode = action === 'revoke' ? window.prompt('Revocation reason code') : null;
    if (action === 'revoke' && (reasonCode === null || reasonCode.trim() === '')) return;
    setBusy(true); setMessage('');
    try {
      const url = `/v1/events/${draft.id}/complimentary-approvals/${approval.approval_id}`;
      if (action === 'approve') {
        await authenticatedClient.post(`${url}/approve`, { expected_version: draft.version }, { idempotencyKey: crypto.randomUUID() });
      } else {
        await authenticatedClient.delete(url, { body: { reason_code: reasonCode }, idempotencyKey: crypto.randomUUID() });
      }
      setMessage(action === 'approve' ? 'Complimentary approval recorded.' : 'Complimentary approval revoked. Existing registrations remain valid.');
      await loadComplimentaryApprovals(draft.id);
    } catch (error) { showError(error); }
    finally { setBusy(false); }
  };

  const requestCancellation = async () => {
    if (!authenticatedClient || !draft) return;
    setBusy(true); setMessage('');
    try {
      await authenticatedClient.post(`/v1/events/${draft.id}/cancellation-requests`, {
        expected_version: draft.version, reason: cancellationReason,
      }, { idempotencyKey: crypto.randomUUID() });
      setCancellationReason('');
      setMessage('Cancellation request recorded. The event remains active until a different authorised reviewer approves it.');
      await loadCancellationRequests(draft.id);
    } catch (error) { showError(error); }
    finally { setBusy(false); }
  };

  const reviewCancellation = async (request: CancellationRequest, approve: boolean) => {
    if (!authenticatedClient || !draft) return;
    let reason: string | undefined;
    if (!approve) {
      const response = window.prompt('Reason for rejecting cancellation');
      if (response === null || response.trim() === '') return;
      reason = response;
    }
    setBusy(true); setMessage('');
    try {
      await authenticatedClient.post(`/v1/events/${draft.id}/cancellation-requests/${request.id}/${approve ? 'approve' : 'reject'}`, {
        expected_version: draft.version, ...(reason === undefined ? {} : { reason }),
      }, { idempotencyKey: crypto.randomUUID() });
      setMessage(approve ? 'Cancellation is effective. Financial recovery remains separately pending where paid orders exist.' : 'Cancellation request rejected.');
      await loadDraft();
    } catch (error) { showError(error); }
    finally { setBusy(false); }
  };

  const saveDraft = async () => {
    if (!authenticatedClient || !draft) return;
    if (categoryCapacityExceeded || scheduleErrors.length > 0) {
      setMessage(scheduleErrors.length > 0 ? scheduleErrors.join(' ') : `Ticket category capacities total ${categoryCapacityTotal}, exceeding the event capacity of ${eventForm.capacity}.`);
      return;
    }
    setBusy(true); setMessage('');
    try {
      const response = await authenticatedClient.put<EventDraft>(`/v1/events/${draft.id}`, { ...buildEventPayload(eventForm), expected_version: draft.version }, { idempotencyKey: saveDraftIdempotencyKey.current ??= crypto.randomUUID() });
      saveDraftIdempotencyKey.current = null;
      acceptDraft(response.data);
      if (organisationId) {
        const rows = await authenticatedClient.get<EventDraft[]>(`/v1/events/organisations/${organisationId}/drafts`);
        setEventRows(rows.data);
      }
    } catch (error) { showError(error); }
    finally { setBusy(false); }
  };

  const transition = async (action: string, extra: Record<string, string | boolean> = {}) => {
    if (!authenticatedClient || !draft) return;
    setBusy(true); setMessage('');
    try {
      const response = await authenticatedClient.post<EventDraft>(
        `/v1/events/${draft.id}/${action}`,
        { expected_version: draft.version, ...extra },
        { idempotencyKey: transitionIdempotencyKeys.current[action] ??= crypto.randomUUID() },
      );
      delete transitionIdempotencyKeys.current[action];
      acceptDraft(response.data);
      const history = await authenticatedClient.get<EventReviewAudit[]>(`/v1/events/${draft.id}/review-history`);
      setReviewHistory(history.data);
    } catch (error) { showError(error); }
    finally { setBusy(false); }
  };

  const loadAttendance = async () => {
    if (!authenticatedClient || !draft) return;
    setBusy(true); setMessage('');
    try {
      const response = await authenticatedClient.get<AttendanceCategory[]>(`/v1/events/${draft.id}/attendance`);
      setAttendance(response.data);
    } catch (error) { showError(error); }
    finally { setBusy(false); }
  };

  const loadGateManagement = async () => {
    if (!authenticatedClient || !draft) return;
    setBusy(true); setMessage('');
    try {
      const [gateResponse, attendantResponse] = await Promise.all([
        authenticatedClient.get<EventGate[]>(`/v1/events/${draft.id}/gates`),
        authenticatedClient.get<ActorOption[]>(`/v1/events/${draft.id}/gate-attendants`),
      ]);
      setGates(gateResponse.data);
      setGateAttendants(attendantResponse.data);
      setMessage('Gate list and eligible affiliated Agents loaded.');
    } catch (error) { showError(error); }
    finally { setBusy(false); }
  };

  const createEventGate = async () => {
    if (!authenticatedClient || !draft || !newGateName.trim()) return;
    setBusy(true); setMessage('');
    try {
      await authenticatedClient.post(`/v1/events/${draft.id}/gates`, { name: newGateName.trim() }, { idempotencyKey: crypto.randomUUID() });
      setNewGateName('');
      const response = await authenticatedClient.get<EventGate[]>(`/v1/events/${draft.id}/gates`);
      setGates(response.data);
      setMessage('Gate created. Assign an eligible Agent to this gate.');
    } catch (error) { showError(error); }
    finally { setBusy(false); }
  };

  const assignGateAttendant = async (gate: EventGate) => {
    if (!authenticatedClient || !gateAssigneeId || !gateAssignmentReason.trim()) return;
    setBusy(true); setMessage('');
    try {
      await authenticatedClient.post(`/v1/events/gates/${gate.id}/validation-assignments`, {
        target_actor_id: gateAssigneeId, reason_code: gateAssignmentReason.trim(),
      }, { idempotencyKey: crypto.randomUUID() });
      setGateAssigneeId('');
      await loadGateManagement();
      setMessage(`Gate attendant assigned to ${gate.name}.`);
    } catch (error) { showError(error); }
    finally { setBusy(false); }
  };

  const revokeGateAssignment = async (assignmentId: string) => {
    if (!authenticatedClient) return;
    const reason = window.prompt('Reason for revoking gate access');
    if (reason === null || reason.trim() === '') return;
    setBusy(true); setMessage('');
    try {
      await authenticatedClient.delete(`/v1/events/assignments/${assignmentId}`, {
        body: { reason_code: reason.trim() }, idempotencyKey: crypto.randomUUID(),
      });
      await loadGateManagement();
      setMessage('Gate validation assignment revoked.');
    } catch (error) { showError(error); }
    finally { setBusy(false); }
  };

  const createInvitation = async () => {
    if (!authenticatedClient || !draft) return;
    setBusy(true); setMessage('');
    try {
      const response = await authenticatedClient.post<{ invitation_id: string; token: string }>(
        `/v1/events/${draft.id}/invitations`, {
          category_id: invitationCategoryId,
          recipient_actor_id: invitationRecipientId,
          expires_at: invitationExpiry,
          max_uses: Number(invitationUses),
        }, { idempotencyKey: invitationIdempotencyKey.current ??= crypto.randomUUID() },
      );
      invitationIdempotencyKey.current = null;
      setIssuedInvitationId(response.data.invitation_id);
      setIssuedInvitation(response.data.token);
      setMessage(`Invitation ${response.data.invitation_id} created. Copy the token securely; it is sensitive access material.`);
    } catch (error) { showError(error); }
    finally { setBusy(false); }
  };

  const searchInvitationCustomers = async () => {
    if (!authenticatedClient || !draft) return;
    setBusy(true);
    try {
      const params = new URLSearchParams();
      if (invitationSearch.trim()) params.set('search', invitationSearch.trim());
      const query = params.size ? `?${params.toString()}` : '';
      const response = await authenticatedClient.get<ActorOption[]>(`/v1/events/${draft.id}/invitation-customers${query}`);
      setInvitationCustomers(response.data);
      setInvitationRecipientId('');
    } catch (error) { showError(error); }
    finally { setBusy(false); }
  };

  const actorLabel = (actorId: string | null) => {
    if (!actorId) return 'Not assigned';
    const actor = organisationMembers.find(member => member.id === actorId);
    return actor ? `${actor.display_name}${actor.email ? ` · ${actor.email}` : actor.mobile_number ? ` · ${actor.mobile_number}` : ''}` : 'Organisation member';
  };

  const revokeInvitation = async () => {
    if (!authenticatedClient || issuedInvitationId === null) return;
    setBusy(true); setMessage('');
    try {
      await authenticatedClient.delete(`/v1/events/invitations/${issuedInvitationId}`, {
        idempotencyKey: invitationRevocationIdempotencyKey.current ??= crypto.randomUUID(),
      });
      invitationRevocationIdempotencyKey.current = null;
      setIssuedInvitation(null);
      setIssuedInvitationId(null);
      setMessage('Invitation revoked. Previously issued tickets remain valid.');
    } catch (error) { showError(error); }
    finally { setBusy(false); }
  };

  const revisionFields = ['title', 'description', 'starts_at', 'ends_at', 'venue_name', 'venue_city', 'venue_address', 'expires_at', 'sales_start_at', 'sales_end_at', 'capacity', 'ticketing_mode', 'entry_policy', 'cancellation_policy', 'transfer_policy'];
  const revisionDiff = draft?.revision_pending === true && draft.published_snapshot !== null && draft.published_snapshot !== undefined
    ? revisionFields.filter(field => JSON.stringify(draft[field]) !== JSON.stringify(draft.published_snapshot?.[field]))
    : [];
  return (
    <PageContainer>
      <PageHeader title="Events · authoring and review" />
      <p className="mb-3 text-xs text-text-secondary">Fields marked <span aria-hidden="true" className="font-semibold text-red-600">*</span> are required. Conditional requirements appear when they apply.</p>
      <p role="status" className="mb-4 rounded border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900">
        Local POC capabilities are simulated and available only when the API has EVENTS_POC_ENABLED=true in APP_ENV=local. POC payment, sponsor branding, notifications, refunds and settlement records must not be treated as production activity.
      </p>
      <Card className="mb-4 p-4">
        <h2 className="mb-3 text-lg font-semibold">Select an organisation or event</h2>
        <div className="grid gap-3 md:grid-cols-2">
          <label className="flex flex-col gap-1 text-sm"><span className="inline-flex items-center gap-1">Organisation <RequiredMark /></span>
            <select value={organisationId} onChange={event => {
              const selectedOrganisation = organisations.find(org => org.id === event.target.value);
              createDraftIdempotencyKey.current = null;
              setOrganisationId(event.target.value);
              setEventSearch('');
              setDraft(null);
              setEventForm({ ...emptyEventForm, organiser_name: selectedOrganisation?.display_name ?? '' });
            }} className="rounded border border-border px-3 py-2">
              <option value="">Choose an active organisation</option>
              {organisations.map(org => <option key={org.id} value={org.id}>{org.display_name} · {org.registry_reference}</option>)}
            </select>
          </label>
          <label className="flex flex-col gap-1 text-sm"><span className="inline-flex items-center gap-1">Existing event {teamRoleScope === 'event' && hasPermission('events.organisation.staff.manage') && <RequiredMark />}</span>
            <select value={eventId} onChange={event => setEventId(event.target.value)} disabled={!organisationId || !hasPermission('events.event.read')} className="rounded border border-border px-3 py-2">
              <option value="">{eventRows.length === 0 && hasPermission('events.event.create') && eventSearch.trim() === '' ? 'You haven’t created any events yet' : 'Create a new event or choose an existing event'}</option>
              {eventRows.map(row => <option key={row.id} value={row.id}>{row.title} · {row.status} · {(row.ticketing_mode ?? 'single_day') === 'full_event' ? 'one full-event ticket' : (row.ticketing_mode ?? 'single_day') === 'separate_days' ? 'tickets by day' : 'single day'} · {(row.scheduled_days ?? []).map(day => day.local_date).join(', ') || 'schedule review'} · expiry {row.expiry_on ?? 'review required'}</option>)}
            </select>
          </label>
          <label className="flex flex-col gap-1 text-sm">Search events
            <input value={eventSearch} onChange={event => setEventSearch(event.target.value)} disabled={!organisationId || !hasPermission('events.event.read')} placeholder="Search event or organiser" className="rounded border border-border px-3 py-2" />
          </label>
        </div>
        {organisationId && eventSearch.trim() !== '' && eventRows.length === 0 && <p role="status" className="mt-3 text-sm text-text-secondary">No events match your filters.</p>}
        {eventId && <Button className="mt-3" variant="secondary" onClick={loadDraft} disabled={busy || !hasPermission('events.event.read')}>Load selected event</Button>}
        {organisations.length === 0 && <p className="mt-3 text-sm text-text-secondary">No approved, active organisation is linked to this account. Organisation staff managers can assign affiliated staff after organisation approval.</p>}
        {organisationId && hasPermission('events.organisation.staff.manage') && <section className="mt-4 rounded border border-border p-3" aria-label="Grant organisation event permission">
          <h3 className="font-semibold">Organisation team roles</h3>
          <p className="mb-3 mt-1 text-sm text-text-secondary">Assign a predefined Events role to active affiliated staff. The role grants only its listed Events actions within this organisation; platform Roles &amp; Permissions access is not required.</p>
          <div className="grid gap-3 md:grid-cols-2">
            <label className="flex flex-col gap-1 text-sm"><span className="inline-flex items-center gap-1">Affiliated staff member <RequiredMark /></span><select value={teamAssigneeId} onChange={event => setTeamAssigneeId(event.target.value)} className="rounded border border-border px-3 py-2"><option value="">Choose affiliated staff</option>{organisationMembers.map(member => <option key={member.id} value={member.id}>{member.display_name}{member.email ? ` · ${member.email}` : member.mobile_number ? ` · ${member.mobile_number}` : ''}</option>)}</select></label>
            <label className="flex flex-col gap-1 text-sm"><span className="inline-flex items-center gap-1">Events role <RequiredMark /></span><select value={teamRoleKey} onChange={event => setTeamRoleKey(event.target.value)} className="rounded border border-border px-3 py-2">{teamRoleOptions.map(role => <option key={role.key} value={role.key}>{role.label}</option>)}</select></label>
            <label className="flex flex-col gap-1 text-sm"><span className="inline-flex items-center gap-1">Role scope <RequiredMark /></span><select value={teamRoleScope} onChange={event => setTeamRoleScope(event.target.value as 'organisation' | 'event')} className="rounded border border-border px-3 py-2"><option value="organisation">All events for this organisation</option><option value="event">Selected event only</option></select></label>
            <label className="flex flex-col gap-1 text-sm"><span className="inline-flex items-center gap-1">Reason <RequiredMark /></span><input value={teamRoleReason} onChange={event => setTeamRoleReason(event.target.value)} maxLength={80} placeholder="event_team_assignment" className="rounded border border-border px-3 py-2" /></label>
          </div>
          {teamRoleScope === 'event' && <p className="mt-2 text-xs text-text-secondary">Choose the event above in “Existing event”. Event Creator at event scope can edit and submit that event; event creation itself requires organisation scope.</p>}
          <Button className="mt-3" variant="secondary" onClick={() => void assignTeamRole()} disabled={busy || !teamAssigneeId || !teamRoleReason.trim() || (teamRoleScope === 'event' && !eventId)}>Assign role</Button>
          {teamRoleAssignments.length > 0 && <ul className="mt-3 space-y-2">{teamRoleAssignments.map(assignment => <li key={assignment.id} className="flex flex-wrap items-center justify-between gap-2 rounded border border-border p-2 text-sm"><span>{assignment.email ?? actorLabel(assignment.actor_id)} · {teamRoleOptions.find(role => role.key === assignment.role_key)?.label ?? assignment.role_key} · {assignment.scope_type === 'event' ? `selected event ${assignment.event_id}` : 'all organisation events'} · active · {assignment.reason_code}</span><Button variant="secondary" onClick={() => void revokeTeamRole(assignment.id)} disabled={busy || assignment.actor_id === user?.id}>Revoke</Button></li>)}</ul>}
          {teamRoleAssignments.length === 0 && <p className="mt-3 text-xs text-text-secondary">No active team roles are listed for this organisation.</p>}
        </section>}
      </Card>
      {draft && !hasPermission('events.event.update') && <Card className="mb-4 p-4" aria-label="Sponsors linked to this event">
        <h2 className="mb-2 text-lg font-semibold">Sponsors linked to this event</h2>
        {linkedSponsors.length === 0 ? <p className="text-sm text-text-secondary">No sponsors are linked to this event.</p> : <ul className="space-y-2">{linkedSponsors.map(sponsor => <li key={sponsor.id} className="rounded border border-border p-3"><p className="font-medium">{sponsor.name}{!sponsor.active ? ' · inactive' : ''}</p><p className="text-sm text-text-secondary">{sponsor.description}</p>{sponsor.logo_url && <p className="mt-1 text-xs text-text-secondary">Sponsor logo configured</p>}</li>)}</ul>}
      </Card>}
      {organisationId && sponsorPocEnabled && hasPermission('events.event.update') && <Card className="mb-4 p-4">
        <h2 className="mb-1 text-lg font-semibold">POC sponsors and branding</h2>
        <p className="mb-3 text-sm text-text-secondary">Local demo only. Sponsor names, descriptions and logos are displayed to customers. Report viewers see aggregate metrics only. Do not enter real BTC credentials or private contact data.</p>
        <div className="grid gap-3 md:grid-cols-2">
          <label className="flex flex-col gap-1 text-sm"><span className="inline-flex items-center gap-1">Sponsor name <RequiredMark /></span><input value={sponsorName} onChange={event => setSponsorName(event.target.value)} maxLength={200} className="rounded border border-border px-3 py-2" /></label>
          <label className="flex flex-col gap-1 text-sm">Brand logo URL<input type="url" value={sponsorLogoUrl} onChange={event => setSponsorLogoUrl(event.target.value)} className="rounded border border-border px-3 py-2" /></label>
          <label className="flex flex-col gap-1 text-sm md:col-span-2"><span className="inline-flex items-center gap-1">Sponsor description <RequiredMark /></span><textarea value={sponsorDescription} onChange={event => setSponsorDescription(event.target.value)} maxLength={2000} rows={2} className="rounded border border-border px-3 py-2" /></label>
          <label className="flex flex-col gap-1 text-sm">Sponsor report viewer<select value={sponsorReportActorId} onChange={event => setSponsorReportActorId(event.target.value)} className="rounded border border-border px-3 py-2"><option value="">No sponsor report viewer</option>{sponsorReportViewers.map(member => <option key={member.id} value={member.id}>{member.display_name}{member.email ? ` · ${member.email}` : member.mobile_number ? ` · ${member.mobile_number}` : ''}</option>)}</select></label>
        </div>
        <div className="mt-3 flex gap-2"><Button variant="secondary" onClick={() => void (editingSponsorId ? saveSponsor() : createSponsor())} disabled={busy || !sponsorName.trim() || !sponsorDescription.trim()}>{editingSponsorId ? 'Save sponsor' : 'Create sponsor'}</Button>{editingSponsorId && <Button variant="secondary" onClick={() => { setEditingSponsorId(null); setSponsorName(''); setSponsorDescription(''); setSponsorLogoUrl(''); setSponsorReportActorId(''); }} disabled={busy}>Cancel edit</Button>}</div>
        {sponsors.length > 0 && <ul className="mt-3 space-y-2">{sponsors.map(sponsor => <li key={sponsor.id} className="flex flex-wrap items-center justify-between gap-2 rounded border border-border p-2 text-sm"><span>{sponsor.name} · {sponsor.active ? 'active' : 'inactive'}{sponsor.report_actor_id ? ` · report access: ${actorLabel(sponsor.report_actor_id)}` : ' · no report viewer'}</span><span className="flex gap-2"><Button variant="secondary" onClick={() => { setEditingSponsorId(sponsor.id); setSponsorName(sponsor.name); setSponsorDescription(sponsor.description); setSponsorLogoUrl(sponsor.logo_url ?? ''); setSponsorReportActorId(sponsor.report_actor_id ?? ''); }} disabled={busy}>Edit</Button><Button variant="secondary" onClick={() => void setSponsorActive(sponsor)} disabled={busy}>{sponsor.active ? 'Deactivate' : 'Reactivate'}</Button></span></li>)}</ul>}
        {draft && <div className="mt-3 flex flex-wrap items-end gap-2"><label className="flex min-w-64 flex-1 flex-col gap-1 text-sm"><span className="inline-flex items-center gap-1">Link sponsor to selected event <RequiredMark /></span><select value={selectedSponsorId} onChange={event => setSelectedSponsorId(event.target.value)} className="rounded border border-border px-3 py-2"><option value="">Choose a sponsor</option>{sponsors.filter(sponsor => sponsor.active && !linkedSponsors.some(linked => linked.id === sponsor.id)).map(sponsor => <option key={sponsor.id} value={sponsor.id}>{sponsor.name}</option>)}</select></label><Button variant="secondary" onClick={linkSponsor} disabled={busy || !selectedSponsorId}>Link sponsor</Button><Button variant="secondary" onClick={loadSponsorReport} disabled={busy || !sponsors.some(sponsor => sponsor.report_actor_id === user?.id)}>Load sponsor report</Button></div>}
        {draft && linkedSponsors.length > 0 && <ul className="mt-3 space-y-2">{linkedSponsors.map(sponsor => <li key={sponsor.id} className="flex items-center justify-between gap-2 rounded border border-border p-2 text-sm"><span>{sponsor.name} · {sponsor.active ? 'active' : 'inactive'}{sponsor.logo_url ? ' · logo configured' : ''}</span><Button variant="secondary" onClick={() => void unlinkSponsor(sponsor)} disabled={busy || !hasPermission('events.event.update')}>Remove from event</Button></li>)}</ul>}
        {sponsorReport && <div className="mt-3 rounded border border-border p-3"><h3 className="font-medium">{sponsorReport.event_title} · sponsor report</h3><p className="text-xs text-text-secondary">Assigned sponsor(s): {sponsorReport.sponsors.join(', ')}. {sponsorReport.privacy}</p><table className="mt-2 w-full text-left text-sm"><thead><tr><th>Category</th><th>Capacity</th><th>Issued</th><th>Free</th><th>Paid</th><th>Admissions</th></tr></thead><tbody>{sponsorReport.categories.map(row => <tr key={row.category}><td>{row.category}</td><td>{row.capacity}</td><td>{row.tickets_issued}</td><td>{row.free_registrations + row.complimentary_allocations_used}</td><td>{row.paid_sales}</td><td>{row.admissions}</td></tr>)}</tbody></table></div>}
      </Card>}
      {organisationId && !draft && hasPermission('events.event.create') && <Card className="mb-4 p-4">
        <h2 className="mb-1 text-lg font-semibold">Create event draft</h2>
        <p className="mb-4 text-sm text-text-secondary">Enter event details and ticket categories below. Finance assigns currency separately.</p>
        <form noValidate onSubmit={event => {
          event.preventDefault();
          if (!event.currentTarget.reportValidity()) {
            setDraftValidationMessage('Complete the required fields and correct any highlighted values before creating the draft.');
            return;
          }
          void createDraft();
        }}>
          <EventDraftFields value={eventForm} onChange={updateEventForm} />
          {draftValidationMessage && <p role="alert" className="mt-3 text-sm text-error">{draftValidationMessage}</p>}
          <Button type="submit" className="mt-4" disabled={busy}>Create draft</Button>
        </form>
      </Card>}
      {draft && <Card className="p-4">
        <h2 className="mb-2 text-lg font-semibold">{draft.title} · version {draft.version}</h2>
        <p className="mb-3 text-sm">State: {draft.status} · lifecycle: {draft.lifecycle_state ?? 'active'} · sales: {draft.sales_state}</p>
        <p className="mb-3 text-sm text-text-secondary">Approval workflow: {draft.approval_workflow ?? 'legacy'} · submitted version: {draft.submitted_version ?? '—'} · approved version: {draft.approved_version ?? '—'} · currently live version: {draft.published_version ?? 'none'}</p>
        {draft.rejection_reason && <p role="status" className="mb-3 rounded border border-amber-300 bg-amber-50 p-3 text-sm">Returned for changes: {draft.rejection_reason}</p>}
        {draft.revision_pending === true && <section aria-label="Revision differences from live version" className="mb-4 rounded border border-indigo-200 bg-indigo-50 p-3 text-sm">
          <h3 className="font-semibold">Pending revision · live version {draft.published_version ?? 'unknown'} remains available until publication</h3>
          <p className="mt-1">Changed fields: {revisionDiff.length === 0 ? 'Ticket categories or schedule' : revisionDiff.join(', ')}.</p>
          {revisionDiff.map(field => <p key={field} className="mt-1"><strong>{field}:</strong> live {String(draft.published_snapshot?.[field] ?? '—')} → submitted {String(draft[field] ?? '—')}</p>)}
        </section>}
        <section aria-label="Event approval history" className="mb-4 rounded border border-border p-3">
          <h3 className="font-semibold">Approval and publication history</h3>
          {reviewHistory.length === 0 ? <p className="mt-1 text-sm text-text-secondary">No workflow actions recorded yet.</p> : <ol className="mt-2 space-y-2 text-sm">{reviewHistory.map(item => <li key={item.id} className="border-l-2 border-slate-300 pl-3"><span className="font-medium">{item.action.replaceAll('_', ' ')} · version {item.version}</span><span className="block text-text-secondary">{new Date(item.created_at).toLocaleString()} · Admin {item.admin_account_id ?? item.actor_id}</span>{item.comment && <span className="block">Reason: {item.comment}</span>}</li>)}</ol>}
        </section>
        <p className="mb-4 rounded border border-border bg-slate-50 p-3 text-sm">Schedule: {(draft.scheduled_days ?? []).map(day => day.local_date).join(', ') || 'review required'} · Ticket mode: {(draft.ticketing_mode ?? 'single_day') === 'full_event' ? 'one ticket for all days' : (draft.ticketing_mode ?? 'single_day') === 'separate_days' ? 'separate ticket for each selected day' : 'single day'} · Customer visibility expiry: {draft.expiry_on ?? 'review required'} (event local time zone)</p>
        <section aria-label="Event currency assignment" className="mb-4 rounded border border-border p-3">
          <h3 className="mb-2 font-semibold">Finance currency assignment</h3>
          <p className="mb-2 text-sm text-text-secondary">Current currency: {draft.currency_code ?? 'not assigned'}. POC events must use an active currency from the local currency registry.</p>
          {hasPermission('events.currency.assign') && <div className="flex flex-wrap items-end gap-2">
            <label className="flex min-w-48 flex-1 flex-col gap-1 text-sm"><span className="inline-flex items-center gap-1">Currency {draft.categories.some(category => category.allocation_type === 'paid') && <RequiredMark />}</span><select value={currencyCode || draft.currency_code || ''} onChange={event => setCurrencyCode(event.target.value)} disabled={draft.currency_locked_at != null} className="rounded border border-border px-3 py-2"><option value="">Choose active currency</option>{currencies.map(currency => <option key={currency.code} value={currency.code}>{currency.code} · {currency.name}</option>)}</select></label>
            <label className="flex min-w-56 flex-1 flex-col gap-1 text-sm"><span className="inline-flex items-center gap-1">Finance approval reference <RequiredMark /></span><input value={currencyApprovalReference} onChange={event => setCurrencyApprovalReference(event.target.value)} placeholder="FIN-2026-001" disabled={draft.currency_locked_at != null} className="rounded border border-border px-3 py-2" /></label>
            <Button variant="secondary" onClick={assignCurrency} disabled={busy || !currencyCode && !draft.currency_code || !currencyApprovalReference.trim() || draft.currency_locked_at != null}>Assign currency</Button>
          </div>}
        </section>
        {draft.status === 'draft' && hasPermission('events.event.review') && !hasPermission('events.event.submit') && <p role="status" className="mb-3 rounded border border-sky-200 bg-sky-50 p-3 text-sm">This event is still a draft. The creator must submit it with “Require separate review” enabled before you can forward it to the approver.</p>}
        {!busy && ['draft', 'rejected', 'change_pending'].includes(draft.status) && !hasPermission('events.event.submit') && <p role="status" className="mb-3 rounded border border-amber-300 bg-amber-50 p-3 text-sm">You cannot submit this event because the current Admin session does not have the global Events Event Submit permission. Ask an administrator to grant events.event.submit to your role, then sign out and back in to refresh your session. The API also requires an active events.event.submit assignment for this event.</p>}
        {!busy && hasPermission('events.event.submit') && !['draft', 'rejected', 'change_pending'].includes(draft.status) && <p role="status" className="mb-3 rounded border border-amber-300 bg-amber-50 p-3 text-sm">This event cannot be submitted in its current state ({draft.status}). It must be a draft or returned for changes.</p>}
        <form onSubmit={event => { event.preventDefault(); void saveDraft(); }}>
          {!hasPermission('events.event.update') && <p role="status" className="mb-3 text-sm text-text-secondary">Read-only event details. Reviewers cannot change this event.</p>}
          <EventDraftFields value={eventForm} onChange={updateEventForm} readOnly={!hasPermission('events.event.update')} />
          <Button type="submit" className="mt-4" disabled={busy || !hasPermission('events.event.update') || categoryCapacityExceeded || scheduleErrors.length > 0}>Save new version</Button>
        </form>
        <div className="mt-3 flex flex-wrap gap-2">
          <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={separateReview} onChange={event => { setSeparateReview(event.target.checked); delete transitionIdempotencyKeys.current['submit-review']; }} disabled={busy} />Require separate review</label>
          <Button variant="secondary" onClick={() => transition('submit-review', { separate_review: separateReview })} disabled={busy || !hasPermission('events.event.submit') || !['draft', 'rejected', 'change_pending'].includes(draft.status)}>{separateReview ? 'Submit for review' : 'Submit for approval'}</Button>
          <Button variant="secondary" onClick={() => transition('approve-prices')} disabled={busy || !hasPermission('events.price.approve')}>Finance: approve prices</Button>
          {draft.status === 'pending_review' && <Button variant="secondary" onClick={() => transition('forward-for-approval')} disabled={busy || !hasPermission('events.event.review')}>Forward for approval</Button>}
          {draft.status === 'pending_approval' && <Button variant="secondary" onClick={() => transition('approve-review')} disabled={busy || !hasPermission('events.event.review')}>Approve publication</Button>}
          <Button variant="secondary" onClick={() => transition('publish')} disabled={busy || !hasPermission('events.event.publish') || draft.status !== 'approved'}>Publish approved version</Button>
          {draft.status === 'published' && draft.sales_state !== 'active' && <Button variant="secondary" onClick={() => transition('resume-sales')} disabled={busy || !hasPermission('events.sales.resume')}>Resume sales</Button>}
          {['pending_review', 'pending_approval'].includes(draft.status) && <Button variant="secondary" onClick={() => {
            const reason = window.prompt('Reason for returning this version for changes');
            if (reason !== null && reason.trim() !== '') void transition('reject', { reason });
          }} disabled={busy || !hasPermission('events.event.review')}>Return for changes</Button>}
          {hasPermission('events.attendance.read') && <><Button variant="secondary" onClick={loadAttendance} disabled={busy}>Load aggregate attendance</Button><Button variant="secondary" onClick={loadEventReport} disabled={busy}>Load event report</Button>{eventReport && <Button variant="secondary" onClick={exportEventReport} disabled={busy}>Export report CSV</Button>}</>}
        </div>
        {hasPermission('events.gate.assignment.manage') && <section className="mt-6 border-t border-border pt-4" aria-label="Event gates and attendants">
          <h3 className="mb-2 font-semibold">Event gates and attendants</h3>
          <p className="mb-3 text-sm text-text-secondary">Create the event’s gates and assign approved active Agents who are affiliated with this Events organisation and already hold the global Events Gate Validate permission. Each assignment grants access only to its selected gate. Ticket validation is online-only.</p>
          <div className="mb-3 flex flex-wrap items-end gap-2">
            <label className="flex min-w-56 flex-1 flex-col gap-1 text-sm"><span className="inline-flex items-center gap-1">New gate name <RequiredMark /></span><input value={newGateName} onChange={event => setNewGateName(event.target.value)} maxLength={120} placeholder="Main Entrance" className="rounded border border-border px-3 py-2" /></label>
            <Button variant="secondary" onClick={() => void createEventGate()} disabled={busy || !newGateName.trim()}>Create gate</Button>
            <Button variant="secondary" onClick={() => void loadGateManagement()} disabled={busy}>Load gates and eligible Agents</Button>
          </div>
          {gateAttendants.length === 0 && gates.length > 0 && <p role="status" className="mb-3 rounded border border-amber-300 bg-amber-50 p-3 text-sm">No eligible Agents are available. First affiliate an approved active Agent in Event Organisation Onboarding &amp; Staff, then grant that Agent the global local-event-gate-attendant role under Access &amp; Governance → Roles.</p>}
          {gates.length === 0 ? <p className="text-sm text-text-secondary">No gates loaded yet.</p> : <ul className="space-y-3">{gates.map(gate => <li key={gate.id} className="rounded border border-border p-3">
            <div className="flex flex-wrap items-center justify-between gap-2"><h4 className="font-medium">{gate.name} · {gate.status}</h4><span className="text-xs text-text-secondary">{gate.id}</span></div>
            {gateAttendants.length > 0 && <div className="mt-3 flex flex-wrap items-end gap-2">
              <label className="flex min-w-56 flex-1 flex-col gap-1 text-sm"><span className="inline-flex items-center gap-1">Eligible Agent <RequiredMark /></span><select value={gateAssigneeId} onChange={event => setGateAssigneeId(event.target.value)} className="rounded border border-border px-3 py-2"><option value="">Choose an affiliated Agent</option>{gateAttendants.map(agent => <option key={agent.id} value={agent.id}>{agent.display_name}{agent.mobile_number ? ` · ${agent.mobile_number}` : agent.email ? ` · ${agent.email}` : ''}</option>)}</select></label>
              <label className="flex min-w-52 flex-1 flex-col gap-1 text-sm"><span className="inline-flex items-center gap-1">Assignment reason <RequiredMark /></span><input value={gateAssignmentReason} onChange={event => setGateAssignmentReason(event.target.value)} maxLength={80} className="rounded border border-border px-3 py-2" /></label>
              <Button variant="secondary" onClick={() => void assignGateAttendant(gate)} disabled={busy || !gateAssigneeId || !gateAssignmentReason.trim()}>Assign to this gate</Button>
            </div>}
            {gate.assignments.length > 0 && <ul className="mt-3 space-y-2">{gate.assignments.map(assignment => <li key={assignment.id} className="flex flex-wrap items-center justify-between gap-2 rounded bg-slate-50 p-2 text-sm"><span>{assignment.email ?? assignment.mobile_number ?? assignment.actor_id} · {assignment.revoked_at === null ? 'active' : 'revoked'}</span>{assignment.revoked_at === null && <Button variant="secondary" onClick={() => void revokeGateAssignment(assignment.id)} disabled={busy}>Revoke gate access</Button>}</li>)}</ul>}
          </li>)}</ul>}
        </section>}
        <section className="mt-6 border-t border-border pt-4" aria-label="Event cancellation">
          <h3 className="mb-2 font-semibold">Event cancellation</h3>
          <p className="mb-3 text-sm text-muted-foreground">A request does not pause registration or admission. Effectiveness requires a different authorised event reviewer. Paid financial recovery remains separate and unresolved where orders exist.</p>
          {draft.lifecycle_state !== 'cancelled' && <div className="flex flex-wrap items-end gap-3">
            <label className="flex min-w-72 flex-1 flex-col gap-1 text-sm"><span className="inline-flex items-center gap-1">Reason <RequiredMark /></span>
              <textarea value={cancellationReason} onChange={event => setCancellationReason(event.target.value)} maxLength={1000} rows={2} className="rounded border border-border px-3 py-2" />
            </label>
            <Button variant="secondary" onClick={requestCancellation} disabled={busy || !cancellationReason.trim() || !hasPermission('events.event.cancel.request')}>Request cancellation</Button>
          </div>}
          {cancellationRequests.length > 0 && <ul className="mt-3 space-y-3">{cancellationRequests.map(request => <li key={request.id} className="rounded border border-border p-3">
            <p className="text-sm">{request.status} · {request.reason}</p>
            {request.status === 'pending' && draft.lifecycle_state !== 'cancelled' && <div className="mt-2 flex gap-2">
              <Button variant="secondary" onClick={() => void reviewCancellation(request, true)} disabled={busy || !hasPermission('events.event.cancel.approve')}>Approve (different reviewer)</Button>
              <Button variant="secondary" onClick={() => void reviewCancellation(request, false)} disabled={busy || !hasPermission('events.event.cancel.approve')}>Reject</Button>
            </div>}
            {request.review_reason !== null && request.review_reason !== '' && <p className="mt-1 text-sm">Review: {request.review_reason}</p>}
          </li>)}</ul>}
          <div className="mt-3"><Button variant="secondary" onClick={loadPocRefunds} disabled={busy}>Refresh POC refund simulations</Button>
            {pocRefunds.length > 0 && <ul className="mt-2 space-y-2">{pocRefunds.map(refund => <li key={refund.id} className="rounded border border-border p-2 text-sm">{refund.status} · {`${(refund.amount_minor / 100).toFixed(2)} ${refund.currency_code}`} · {refund.poc_reference}</li>)}</ul>}
            <p className="mt-1 text-xs text-text-secondary">Simulated records only. No refund provider was called and no compensating Ledger journal was posted.</p>
          </div>
        </section>
        <section className="mt-6 border-t border-border pt-4" aria-label="Complimentary allocation approval">
          <h3 className="mb-2 font-semibold">Complimentary allocation approval</h3>
          {hasPermission('events.organisation.staff.manage') && <div className="mb-4 rounded border border-border p-3">
            <h4 className="mb-2 font-medium">Approver assignments</h4>
            <p className="mb-3 text-sm text-muted-foreground">Assignments are organisation-scoped and server-authorized. No global role or membership automatically grants this authority.</p>
            <div className="grid gap-3 md:grid-cols-2">
          <label className="flex flex-col gap-1 text-sm"><span className="inline-flex items-center gap-1">Approver <RequiredMark /></span><select value={complimentaryAssigneeId} onChange={event => setComplimentaryAssigneeId(event.target.value)} className="rounded border border-border px-3 py-2"><option value="">Choose an organisation member</option>{organisationMembers.map(member => <option key={member.id} value={member.id}>{member.display_name}{member.email ? ` · ${member.email}` : member.mobile_number ? ` · ${member.mobile_number}` : ''}</option>)}</select></label>
              <label className="flex flex-col gap-1 text-sm"><span className="inline-flex items-center gap-1">Assignment reason <RequiredMark /></span><input value={complimentaryAssignmentReason} onChange={event => setComplimentaryAssignmentReason(event.target.value)} className="rounded border border-border px-3 py-2" /></label>
            </div>
            <Button className="mt-3" variant="secondary" onClick={grantComplimentaryApprover} disabled={busy || !complimentaryAssigneeId.trim() || !complimentaryAssignmentReason.trim()}>Grant organisation approver</Button>
            {complimentaryAssignments.length > 0 && <ul className="mt-3 space-y-2">{complimentaryAssignments.map(assignment => <li key={assignment.id} className="flex items-center justify-between gap-2 rounded border border-border p-2 text-sm">
              <span>{actorLabel(assignment.actor_id)} · {assignment.revoked_at !== null ? 'revoked' : 'active'}</span>
              {assignment.revoked_at === null && hasPermission('events.organisation.staff.manage') && <Button variant="secondary" onClick={() => void revokeComplimentaryApprover(assignment.id)} disabled={busy}>Revoke</Button>}
            </li>)}</ul>}
          </div>}
          <p className="mb-3 text-sm text-muted-foreground">Requests are scoped to this event and category. Approval requires a separately assigned organisation approver; requester and approver must differ. No authority is granted automatically.</p>
          <div className="grid gap-3 md:grid-cols-2">
            <label className="flex flex-col gap-1 text-sm"><span className="inline-flex items-center gap-1">Ticket category <RequiredMark /></span><select value={approvalCategoryId} onChange={event => setApprovalCategoryId(event.target.value)} className="rounded border border-border px-3 py-2"><option value="">Choose a category</option>{draft.categories.map(category => <option key={category.id} value={category.id}>{category.name}</option>)}</select></label>
            <label className="flex flex-col gap-1 text-sm"><span className="inline-flex items-center gap-1">Approved quota <RequiredMark /></span><input type="number" min={1} value={approvalQuota} onChange={event => setApprovalQuota(event.target.value)} className="rounded border border-border px-3 py-2" /></label>
            <label className="flex flex-col gap-1 text-sm"><span className="inline-flex items-center gap-1">Valid from <RequiredMark /></span><input type="datetime-local" value={approvalValidFrom} onChange={event => setApprovalValidFrom(event.target.value)} className="rounded border border-border px-3 py-2" /></label>
            <label className="flex flex-col gap-1 text-sm"><span className="inline-flex items-center gap-1">Expires at <RequiredMark /></span><input type="datetime-local" value={approvalExpiresAt} onChange={event => setApprovalExpiresAt(event.target.value)} className="rounded border border-border px-3 py-2" /></label>
          </div>
          <Button className="mt-3" variant="secondary" onClick={requestComplimentaryApproval} disabled={busy || !approvalCategoryId || !approvalQuota || !approvalValidFrom || !approvalExpiresAt || !hasPermission('events.event.update')}>Request complimentary approval</Button>
          {complimentaryApprovals.length > 0 && <ul className="mt-3 space-y-2">{complimentaryApprovals.map(approval => <li key={approval.approval_id} className="rounded border border-border p-3 text-sm">
            <p>Category {approval.category_id} · quota {approval.approved_quota} · {approval.status} · version {approval.version}</p>
            <p>Requester {actorLabel(approval.requested_by_actor_id)}{approval.approved_by_actor_id !== null ? ` · approver ${actorLabel(approval.approved_by_actor_id)}` : ''}</p>
            {approval.status === 'requested' && <Button className="mt-2" variant="secondary" onClick={() => void actOnComplimentaryApproval(approval, 'approve')} disabled={busy || !hasPermission('events.complimentary.approve')}>Approve (different assigned actor)</Button>}
            {approval.status === 'approved' && <Button className="mt-2" variant="secondary" onClick={() => void actOnComplimentaryApproval(approval, 'revoke')} disabled={busy || !hasPermission('events.complimentary.approve')}>Revoke approval</Button>}
          </li>)}</ul>}
        </section>
        {attendance !== null && <section aria-label="Aggregate attendance" className="mt-5">
          <h3 className="mb-2 font-semibold">Aggregate event outcomes by ticket category</h3>
          {attendance.length === 0 ? <p className="text-sm">No admissions recorded.</p> : <table className="w-full text-left text-sm">
            <thead><tr><th scope="col">Category</th><th scope="col">Free registrations</th><th scope="col">Paid sales</th><th scope="col">Unique admissions</th><th scope="col">No-shows</th></tr></thead>
            <tbody>{attendance.map((row) => <tr key={row.category}><td>{row.category}</td><td>{row.free_registrations}</td><td>{row.paid_sales}</td><td>{row.unique_admissions ?? row.admitted_count}</td><td>{row.no_shows_finalized ? row.no_shows : 'Event not ended'}</td></tr>)}</tbody>
          </table>}
          <p className="mt-2 text-xs text-muted-foreground">Aggregate counts only. No attendee names, ticket identifiers or scan records are available here.</p>
        </section>}
        {eventReport && <section aria-label="Event performance report" className="mt-5 rounded border border-border p-3">
          <h3 className="mb-2 font-semibold">Event performance report</h3>
          <p className="mb-3 text-sm text-text-secondary">{eventReport.privacy} Event capacity: {eventReport.event_capacity}. Current status: {eventReport.event_status}.</p>
          <div className="overflow-x-auto"><table className="w-full text-left text-sm"><thead><tr><th>Category</th><th>Allocation</th><th>Capacity</th><th>Issued</th><th>Paid sales</th><th>Free</th><th>Complimentary</th><th>Holds</th><th>Remaining</th><th>Admissions</th><th>No-shows</th></tr></thead><tbody>{eventReport.categories.map(row => <tr key={row.category}><td>{row.category}</td><td>{row.allocation_type}</td><td>{row.capacity}</td><td>{row.tickets_issued}</td><td>{row.paid_sales}</td><td>{row.free_registrations}</td><td>{row.complimentary_allocations_used}</td><td>{row.active_holds}</td><td>{row.remaining_capacity}</td><td>{row.admissions}</td><td>{row.no_shows_finalized ? row.no_shows : 'Event not ended'}</td></tr>)}</tbody></table></div>
        </section>}
        <section className="mt-6 border-t border-border pt-4" aria-label="POC settlement">
          <h3 className="mb-2 font-semibold">Local POC organiser settlement</h3>
          <p className="mb-3 text-sm text-text-secondary">The manager can simulate event completion for a fast POC, which pauses sales and records an audit entry without changing the event dates. Then a different assigned approver can complete a simulated settlement based on issued paid orders with verified accounting. No funds move and no Ledger journal is posted.</p>
          {hasPermission('events.payout.request') && <Button variant="secondary" onClick={simulatePocEventEnd} disabled={busy || pocEventEnd !== null || draft.lifecycle_state === 'cancelled'}>Simulate event end (POC only)</Button>}
          {pocEventEnd && <p className="mt-2 text-sm">POC end recorded {pocEventEnd.simulated_at} by {actorLabel(pocEventEnd.actor_id)}.</p>}
          <div className="flex flex-wrap gap-2"><Button variant="secondary" onClick={requestPocSettlement} disabled={busy || !hasPermission('events.payout.request')}>Request simulated settlement</Button><Button variant="secondary" onClick={loadPocSettlements} disabled={busy}>Refresh settlement records</Button></div>
          {pocSettlements.length > 0 && <ul className="mt-3 space-y-2">{pocSettlements.map(settlement => <li key={settlement.id} className="rounded border border-border p-3 text-sm"><p>{settlement.status} · {`${(settlement.amount_minor / 100).toFixed(2)} ${settlement.currency_code}`} · {settlement.poc_reference}</p><p>Requested by {actorLabel(settlement.requested_by_actor_id)}{settlement.approved_by_actor_id ? ` · approved by ${actorLabel(settlement.approved_by_actor_id)}` : ''}</p>{settlement.status === 'pending_approval' && <Button className="mt-2" variant="secondary" onClick={() => void approvePocSettlement(settlement)} disabled={busy || !hasPermission('events.payout.approve') || settlement.requested_by_actor_id === user?.id}>Approve simulated settlement</Button>}</li>)}</ul>}
        </section>
        <section className="mt-6 border-t border-border pt-4" aria-label="Complimentary invitation management">
          <h3 className="mb-2 font-semibold">Issue a free or complimentary invitation</h3>
          <p className="mb-3 text-sm text-muted-foreground">Development and event-scoped controls only. Complimentary approval authority and production publication remain pending. The token is shown once in this response and must be shared securely.</p>
          <div className="grid gap-3 md:grid-cols-2">
            <label className="flex flex-col gap-1 text-sm"><span className="inline-flex items-center gap-1">Free/complimentary ticket category <RequiredMark /></span>
              <select value={invitationCategoryId} onChange={(event) => { invitationIdempotencyKey.current = null; setInvitationCategoryId(event.target.value); }} className="rounded border border-border px-3 py-2"><option value="">Choose a category</option>{draft.categories.map(category => <option key={category.id} value={category.id}>{category.name}</option>)}</select>
            </label>
            <label className="flex flex-col gap-1 text-sm"><span className="inline-flex items-center gap-1">Recipient customer <RequiredMark /></span>
              <select value={invitationRecipientId} onChange={(event) => { invitationIdempotencyKey.current = null; setInvitationRecipientId(event.target.value); }} className="rounded border border-border px-3 py-2"><option value="">Choose a customer</option>{invitationCustomers.map(customer => <option key={customer.id} value={customer.id}>{customer.display_name}{customer.email ? ` · ${customer.email}` : customer.mobile_number ? ` · ${customer.mobile_number}` : ''}</option>)}</select>
            </label>
            <label className="flex flex-col gap-1 text-sm"><span className="inline-flex items-center gap-1">Expiry <RequiredMark /></span>
              <input type="datetime-local" value={invitationExpiry} onChange={(event) => { invitationIdempotencyKey.current = null; setInvitationExpiry(event.target.value); }} className="rounded border border-border px-3 py-2" />
            </label>
            <label className="flex flex-col gap-1 text-sm"><span className="inline-flex items-center gap-1">Maximum uses <RequiredMark /></span>
              <input type="number" min={1} max={10000} value={invitationUses} onChange={(event) => { invitationIdempotencyKey.current = null; setInvitationUses(event.target.value); }} className="rounded border border-border px-3 py-2" />
            </label>
          </div>
          <div className="mt-3 flex flex-wrap items-end gap-2"><label className="flex min-w-72 flex-1 flex-col gap-1 text-sm">Find customer by email or mobile number<input value={invitationSearch} onChange={event => setInvitationSearch(event.target.value)} className="rounded border border-border px-3 py-2" /></label><Button type="button" variant="secondary" onClick={() => void searchInvitationCustomers()} disabled={busy}>Search customers</Button></div>
          <Button className="mt-3" onClick={createInvitation} disabled={busy || !invitationCategoryId || !invitationRecipientId || !invitationExpiry || !hasPermission('events.event.update')}>Create invitation</Button>
          {issuedInvitation !== null && <label className="mt-3 flex flex-col gap-1 text-sm">Invitation token — handle as a secret
            <textarea readOnly aria-label="New invitation token" value={issuedInvitation} rows={2} className="rounded border border-border px-3 py-2 font-mono" />
          </label>}
          {issuedInvitationId !== null && <Button variant="secondary" onClick={revokeInvitation} disabled={busy || !hasPermission('events.event.update')}>Revoke this invitation</Button>}
        </section>
      </Card>}
      {message && <p role="status" className="mt-4 text-sm">{message}</p>}
    </PageContainer>
  );
}

function buildEventPayload(form: EventForm): Record<string, unknown> {
  const payload: Record<string, unknown> = {
    title: form.title.trim(), image_url: form.image_url.trim() || null,
    gallery_image_urls: form.gallery_image_urls.split(/\r?\n/).map(url => url.trim()).filter(Boolean),
    description: form.description.trim() || null, lineup: form.lineup.trim() || null,
    event_category: form.event_category,
    event_format: form.event_format, organiser_name: form.organiser_name.trim(),
    sponsors: form.sponsors.split(',').map(name => name.trim()).filter(Boolean), capacity: Number(form.capacity),
    timezone: form.timezone.trim(), starts_at: toZonedIso(form.starts_at, form.timezone), ends_at: toZonedIso(form.ends_at, form.timezone),
    expiry_on: form.expiry_on.trim(), ticketing_mode: form.ticketing_mode,
    scheduled_days: form.scheduled_days.split(/\r?\n/).map(day => day.trim()).filter(Boolean),
    sales_start_at: toZonedIso(form.sales_start_at, form.timezone), sales_end_at: toZonedIso(form.sales_end_at, form.timezone),
    max_tickets_per_order: Number(form.max_tickets_per_order), cancellation_policy: form.cancellation_policy.trim(),
    transfer_policy: form.transfer_policy.trim(), entry_policy: form.entry_policy.trim(),
    categories: form.categories.map(category => ({
      name: category.name.trim(), capacity: Number(category.capacity), allocation_type: category.allocation_type,
      price_minor: category.allocation_type === 'paid' ? Number(category.price_minor) : 0,
      ...(category.allocation_type === 'complimentary' ? { complimentary_quota: Number(category.complimentary_quota) } : {}),
      ...(category.allocation_type !== 'paid' ? { max_per_person: Number(category.max_per_person) } : {}),
    })),
  };
  if (form.event_format === 'physical' || form.event_format === 'hybrid') {
    payload['venue_name'] = form.venue_name.trim();
    payload['venue_city'] = form.venue_city.trim() || null;
    payload['venue_address'] = form.venue_address.trim();
    payload['venue_country_code'] = form.venue_country_code.trim().toUpperCase();
  }
  return payload;
}

function toZonedIso(value: string, timezone: string): string {
  if (!value) return '';
  const [date, time = ''] = value.split('T');
  const [year, month, day] = (date ?? '').split('-').map(Number);
  const [hour, minute] = time.split(':').map(Number);
  const wall = `${date}T${time.length === 5 ? `${time}:00` : time}`;
  const utcGuess = new Date(Date.UTC(year ?? 0, (month ?? 1) - 1, day ?? 1, hour ?? 0, minute ?? 0));
  const parts = new Intl.DateTimeFormat('en-CA', { timeZone: timezone, year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23' }).formatToParts(utcGuess);
  const part = (type: string) => Number(parts.find(item => item.type === type)?.value ?? 0);
  const observedUtc = Date.UTC(part('year'), part('month') - 1, part('day'), part('hour'), part('minute'), part('second'));
  const offset = Math.round((observedUtc - utcGuess.getTime()) / 60000);
  const sign = offset >= 0 ? '+' : '-';
  const abs = Math.abs(offset);
  return `${wall}${sign}${String(Math.floor(abs / 60)).padStart(2, '0')}:${String(abs % 60).padStart(2, '0')}`;
}

function toLocalDateTime(value: string, timezone: string): string {
  if (!value) return '';
  const parts = new Intl.DateTimeFormat('en-CA', { timeZone: timezone, year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).formatToParts(new Date(value));
  const part = (type: string) => parts.find(item => item.type === type)?.value ?? '';
  return `${part('year')}-${part('month')}-${part('day')}T${part('hour')}:${part('minute')}`;
}

function getScheduleErrors(value: EventForm): string[] {
  const errors: string[] = [];
  if (value.starts_at && value.timezone) {
    try {
      if (Date.parse(toZonedIso(value.starts_at, value.timezone)) <= Date.now()) {
        errors.push('Event start time must be in the future. Events cannot be created for past dates or times.');
      }
    } catch {
      // The API reports invalid IANA time zones; avoid hiding the other schedule errors here.
    }
  }
  if (value.starts_at && value.ends_at && value.starts_at >= value.ends_at) {
    errors.push('Event start time must be before event end time.');
  }
  if (value.sales_start_at && value.sales_end_at && value.sales_start_at >= value.sales_end_at) {
    errors.push('Ticket sales start time must be before ticket sales end time.');
  }
  if (value.sales_end_at && value.starts_at && value.sales_end_at >= value.starts_at) {
    errors.push('Ticket sales end time must be before event start time.');
  }
  if (!/^\d{4}-\d{2}-\d{2}$/.test(value.expiry_on)) errors.push('Set an event expiry date. The event remains visible through this local date.');
  const dates = value.scheduled_days.split(/\r?\n/).map(day => day.trim()).filter(Boolean);
  if (value.starts_at && value.ends_at) {
    const startDate = value.starts_at.slice(0, 10); const endDate = value.ends_at.slice(0, 10);
    const effectiveDays = dates.length ? [...new Set(dates)].sort() : [startDate];
    const firstScheduledDay = effectiveDays.at(0);
    const finalScheduledDay = effectiveDays.at(-1);
    if (dates.length === 0 && startDate !== endDate) {
      errors.push('The event starts and ends on different local dates. Enter each scheduled date, including both dates, or change the end date to the start date for a single-day event.');
    } else if (firstScheduledDay !== startDate || finalScheduledDay !== endDate) {
      errors.push('Scheduled days must include the local start and final dates. Enter one local date per day; non-consecutive dates are supported.');
    }
    if (effectiveDays.length > 1 && !['full_event', 'separate_days'].includes(value.ticketing_mode)) errors.push('Select a ticketing mode for this multi-day event.');
    if (effectiveDays.length === 1 && value.ticketing_mode !== 'single_day') errors.push('One-day events use the single-day ticket mode.');
    if (value.expiry_on && finalScheduledDay && value.expiry_on < finalScheduledDay) errors.push('Expiry must be on or after the final scheduled event date.');
  }
  return errors;
}

function RequiredMark() {
  return <span aria-hidden="true" className="font-semibold text-red-600">*</span>;
}

function EventDraftFields({ value, onChange, readOnly = false }: { value: EventForm; onChange: <K extends keyof EventForm>(field: K, value: EventForm[K]) => void; readOnly?: boolean }) {
  const categoryCapacityTotal = value.categories.reduce((total, category) => total + (Number(category.capacity) || 0), 0);
  const capacity = Number(value.capacity) || 0;
  const categoryCapacityExceeded = capacity > 0 && categoryCapacityTotal > capacity;
  const scheduleErrors = getScheduleErrors(value);
  const galleryImageUrls = value.gallery_image_urls.split(/\r?\n/).map(url => url.trim()).filter(Boolean).slice(0, 8);
  const setCategory = (index: number, patch: Partial<EventForm['categories'][number]>) =>
    onChange('categories', value.categories.map((item, current) => current === index ? { ...item, ...patch } : item));
  return <fieldset disabled={readOnly} className="grid gap-4 border-0 p-0">
    <legend className="sr-only">Event details</legend>
    <div className="grid gap-3 md:grid-cols-2">
      <label className="flex flex-col gap-1 text-sm"><span className="inline-flex items-center gap-1">Event name <RequiredMark /></span><input required maxLength={200} value={value.title} onChange={e => onChange('title', e.target.value)} className="rounded border border-border px-3 py-2" /></label>
      <label className="flex flex-col gap-1 text-sm">Event category<select value={value.event_category} onChange={e => onChange('event_category', e.target.value as EventForm['event_category'])} className="rounded border border-border px-3 py-2"><option value="community">Community</option><option value="music">Music</option><option value="sports">Sports</option><option value="club_game">Club game</option><option value="business">Business</option><option value="arts">Arts &amp; culture</option><option value="family">Family</option><option value="other">Other</option></select></label>
      <label className="flex flex-col gap-1 text-sm">Event image URL<input type="url" maxLength={2048} placeholder="Enter the event image address" value={value.image_url} onChange={e => onChange('image_url', e.target.value)} className="rounded border border-border px-3 py-2" /><span className="text-xs text-text-secondary">Optional cover image. Use landscape artwork (16:9 recommended); customer cards crop to landscape and square thumbnails. If it cannot load, customers see artwork for the selected event category.</span></label>
      <label className="flex flex-col gap-1 text-sm md:col-span-2">Additional gallery image URLs<textarea rows={3} maxLength={16384} placeholder="https://example.com/event-photo-2.jpg&#10;https://example.com/event-photo-3.jpg" value={value.gallery_image_urls} onChange={e => onChange('gallery_image_urls', e.target.value)} className="rounded border border-border px-3 py-2" /><span className="text-xs text-text-secondary">Optional. Enter up to 8 HTTP/HTTPS image URLs, one per line. Use landscape images; the Event Detail screen lets customers swipe through the gallery.</span></label>
      <div className="flex flex-col gap-2 text-sm md:col-span-2"><span>Customer artwork preview</span><div className="flex flex-wrap items-end gap-3"><div className="h-24 w-40 overflow-hidden rounded border border-border bg-background bg-cover bg-center" style={value.image_url ? { backgroundImage: `url("${value.image_url.replaceAll('"', '')}")` } : undefined} role="img" aria-label="Landscape event artwork preview">{!value.image_url && <span className="grid h-full place-items-center text-xs text-text-secondary">Landscape crop</span>}</div><div className="h-20 w-20 overflow-hidden rounded border border-border bg-background bg-cover bg-center" style={value.image_url ? { backgroundImage: `url("${value.image_url.replaceAll('"', '')}")` } : undefined} role="img" aria-label="Square event thumbnail preview">{!value.image_url && <span className="grid h-full place-items-center text-center text-xs text-text-secondary">Square crop</span>}</div>{galleryImageUrls.map((url, index) => <div key={`${url}-${index}`} className="h-20 w-20 overflow-hidden rounded border border-border bg-background bg-cover bg-center" style={{ backgroundImage: `url("${url.replaceAll('"', '')}")` }} role="img" aria-label={`Gallery image ${index + 1} preview`} />)}</div></div>
      <label className="flex flex-col gap-1 text-sm md:col-span-2">About this event<textarea rows={4} maxLength={5000} value={value.description} onChange={e => onChange('description', e.target.value)} className="rounded border border-border px-3 py-2" placeholder="Describe the event for attendees" /></label>
      <label className="flex flex-col gap-1 text-sm md:col-span-2">Lineup or programme<textarea rows={4} maxLength={5000} value={value.lineup} onChange={e => onChange('lineup', e.target.value)} className="rounded border border-border px-3 py-2" placeholder="Optional, one item per line" /></label>
      <label className="flex flex-col gap-1 text-sm"><span className="inline-flex items-center gap-1">Organiser name <RequiredMark /></span><input required maxLength={200} value={value.organiser_name} onChange={e => onChange('organiser_name', e.target.value)} className="rounded border border-border px-3 py-2" /></label>
      <label className="flex flex-col gap-1 text-sm"><span className="inline-flex items-center gap-1">Event format <RequiredMark /></span><select value={value.event_format} onChange={e => onChange('event_format', e.target.value as EventForm['event_format'])} className="rounded border border-border px-3 py-2"><option value="physical">Physical</option><option value="online">Online</option><option value="hybrid">Hybrid</option></select></label>
      {(value.event_format === 'physical' || value.event_format === 'hybrid') && <>
        <label className="flex flex-col gap-1 text-sm"><span className="inline-flex items-center gap-1">Venue name <RequiredMark /></span><input required maxLength={200} value={value.venue_name} onChange={e => onChange('venue_name', e.target.value)} className="rounded border border-border px-3 py-2" /></label>
        <label className="flex flex-col gap-1 text-sm">City<input maxLength={120} value={value.venue_city} onChange={e => onChange('venue_city', e.target.value)} className="rounded border border-border px-3 py-2" /></label>
        <label className="flex flex-col gap-1 text-sm"><span className="inline-flex items-center gap-1">Venue address <RequiredMark /></span><input required maxLength={500} value={value.venue_address} onChange={e => onChange('venue_address', e.target.value)} className="rounded border border-border px-3 py-2" /></label>
        <label className="flex flex-col gap-1 text-sm"><span className="inline-flex items-center gap-1">Venue country code <RequiredMark /></span><input required maxLength={2} placeholder="BW" value={value.venue_country_code} onChange={e => onChange('venue_country_code', e.target.value.toUpperCase())} className="rounded border border-border px-3 py-2" /></label>
      </>}
      <label className="flex flex-col gap-1 text-sm"><span className="inline-flex items-center gap-1">Event capacity <RequiredMark /></span><input required type="number" min={1} value={value.capacity} onChange={e => onChange('capacity', e.target.value)} className="rounded border border-border px-3 py-2" /></label>
      <label className="flex flex-col gap-1 text-sm"><span className="inline-flex items-center gap-1">Maximum tickets per order <RequiredMark /></span><input required type="number" min={1} value={value.max_tickets_per_order} onChange={e => onChange('max_tickets_per_order', e.target.value)} className="rounded border border-border px-3 py-2" /></label>
      <label className="flex flex-col gap-1 text-sm"><span className="inline-flex items-center gap-1">Time zone (IANA) <RequiredMark /></span><input required placeholder="Africa/Gaborone" value={value.timezone} onChange={e => onChange('timezone', e.target.value)} className="rounded border border-border px-3 py-2" /></label>
      <label className="flex flex-col gap-1 text-sm"><span className="inline-flex items-center gap-1">Event expiry date (local) <RequiredMark /></span><input required type="date" value={value.expiry_on} onChange={e => onChange('expiry_on', e.target.value)} className="rounded border border-border px-3 py-2" /><span className="text-xs text-text-secondary">Visible through this date in the event time zone; hidden at midnight the following day.</span></label>
      <label className="flex flex-col gap-1 text-sm">Scheduled event days<textarea rows={3} value={value.scheduled_days} onChange={e => onChange('scheduled_days', e.target.value)} placeholder="For multi-day events, one YYYY-MM-DD date per line" className="rounded border border-border px-3 py-2" /><span className="text-xs text-text-secondary">Leave blank for a single-day event. Enter each actual date; do not include unscheduled dates.</span></label>
      <label className="flex flex-col gap-1 text-sm">Multi-day ticket mode<select value={value.ticketing_mode} onChange={e => onChange('ticketing_mode', e.target.value as EventForm['ticketing_mode'])} className="rounded border border-border px-3 py-2"><option value="single_day">Single-day event</option><option value="full_event">One ticket for the full event</option><option value="separate_days">Separate tickets by day</option></select></label>
      <label className="flex flex-col gap-1 text-sm">Legacy sponsor labels<input value={value.sponsors} onChange={e => onChange('sponsors', e.target.value)} className="rounded border border-border px-3 py-2" /><span className="text-xs text-text-secondary">For POC sponsor profiles and branding, create and link structured sponsors below.</span></label>
      {([['starts_at','Event starts'],['ends_at','Event ends'],['sales_start_at','Ticket sales start'],['sales_end_at','Ticket sales end']] as const).map(([key,label]) => <label key={key} className="flex flex-col gap-1 text-sm"><span className="inline-flex items-center gap-1">{label} <RequiredMark /></span><input required type="datetime-local" value={value[key]} onChange={e => onChange(key, e.target.value)} className="rounded border border-border px-3 py-2" /></label>)}
      {scheduleErrors.length > 0 && <ul role="alert" className="space-y-1 text-sm text-error">{scheduleErrors.map(error => <li key={error}>{error}</li>)}</ul>}
    </div>
    <fieldset className="grid gap-3"><legend className="text-sm font-semibold">Ticket categories <RequiredMark /></legend>
      {value.categories.map((category,index) => <div key={index} className="grid gap-2 rounded border border-border p-3 md:grid-cols-5">
        <label className="flex flex-col gap-1 text-sm"><span className="inline-flex items-center gap-1">Category name <RequiredMark /></span><input required value={category.name} onChange={e => setCategory(index,{name:e.target.value})} className="rounded border border-border px-3 py-2" /></label>
        <label className="flex flex-col gap-1 text-sm"><span className="inline-flex items-center gap-1">Capacity <RequiredMark /></span><input required type="number" min={1} value={category.capacity} onChange={e => setCategory(index,{capacity:e.target.value})} className="rounded border border-border px-3 py-2" /></label>
        <label className="flex flex-col gap-1 text-sm"><span className="inline-flex items-center gap-1">Allocation type <RequiredMark /></span><select value={category.allocation_type} onChange={e => { const allocation_type=e.target.value as EventForm['categories'][number]['allocation_type']; setCategory(index,{allocation_type,price_minor:allocation_type==='paid'?category.price_minor:'0'}); }} className="rounded border border-border px-3 py-2"><option value="paid">Paid</option><option value="free">Free registration</option><option value="complimentary">Complimentary</option></select></label>
        <label className="flex flex-col gap-1 text-sm"><span className="inline-flex items-center gap-1">Price in minor units {category.allocation_type === 'paid' && <RequiredMark />}</span><input required type="number" min={0} disabled={category.allocation_type!=='paid'} value={category.price_minor} onChange={e => setCategory(index,{price_minor:e.target.value})} className="rounded border border-border px-3 py-2" /></label>
        {category.allocation_type === 'complimentary' && <label className="flex flex-col gap-1 text-sm"><span className="inline-flex items-center gap-1">Complimentary quota <RequiredMark /></span><input required type="number" min={1} value={category.complimentary_quota} onChange={e => setCategory(index,{complimentary_quota:e.target.value})} className="rounded border border-border px-3 py-2" /></label>}
        {category.allocation_type !== 'paid' && <label className="flex flex-col gap-1 text-sm"><span className="inline-flex items-center gap-1">Per-person limit <RequiredMark /></span><input required type="number" min={1} value={category.max_per_person} onChange={e => setCategory(index,{max_per_person:e.target.value})} className="rounded border border-border px-3 py-2" /></label>}
        <Button type="button" variant="secondary" onClick={() => onChange('categories',value.categories.filter((_,i)=>i!==index))}>Remove category</Button>
      </div>)}
      <p role={categoryCapacityExceeded ? 'alert' : 'status'} className={`text-sm ${categoryCapacityExceeded ? 'text-error' : 'text-text-secondary'}`}>
        Category capacity total: {categoryCapacityTotal} / {capacity || 'enter event capacity'} tickets.
        {categoryCapacityExceeded && ` Reduce category capacity by ${categoryCapacityTotal - capacity} to continue.`}
      </p>
      <Button type="button" variant="secondary" onClick={() => onChange('categories',[...value.categories,{name:'',capacity:'',price_minor:'',allocation_type:'paid',complimentary_quota:'',max_per_person:''}])}>Add ticket category</Button>
    </fieldset>
    <div className="grid gap-3 md:grid-cols-3">
      <label className="flex flex-col gap-1 text-sm"><span className="inline-flex items-center gap-1">Entry policy <RequiredMark /></span><textarea required value={value.entry_policy} onChange={e=>onChange('entry_policy',e.target.value)} rows={3} className="rounded border border-border px-3 py-2" /></label>
      <label className="flex flex-col gap-1 text-sm"><span className="inline-flex items-center gap-1">Cancellation policy <RequiredMark /></span><textarea required value={value.cancellation_policy} onChange={e=>onChange('cancellation_policy',e.target.value)} rows={3} className="rounded border border-border px-3 py-2" /></label>
      <label className="flex flex-col gap-1 text-sm"><span className="inline-flex items-center gap-1">Transfer policy <RequiredMark /></span><textarea required value={value.transfer_policy} onChange={e=>onChange('transfer_policy',e.target.value)} rows={3} className="rounded border border-border px-3 py-2" /></label>
    </div>
  </fieldset>;
}
