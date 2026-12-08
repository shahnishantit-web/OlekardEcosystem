'use client';

import { useCallback, useEffect, useState, type ChangeEvent } from 'react';
import { Pencil, RefreshCw, Search, ToggleLeft, ToggleRight } from 'lucide-react';
import { PageContainer } from '@/components/layout/PageContainer';
import { PageHeader } from '@/components/layout/PageHeader';
import { Card } from '@/components/ui/Card';
import { Button } from '@/components/ui/Button';
import { Input } from '@/components/ui/Input';
import { useAuth } from '@/lib/auth/context';

export type LocationLevel = 'country' | 'state_province' | 'district' | 'city';
type Location = { id:string; parent_id:string|null; parent_name:string|null; level:LocationLevel; code:string; iso_alpha3?:string|null; display_name:string; location_type:string|null; active:boolean };
type PageProps = { level:LocationLevel };
type Meta = { total?:number; last_page?:number };
const pageSize = 50;
const settings: Record<LocationLevel, { title:string; singular:string; parents:LocationLevel[]; help:string }> = {
  country: { title:'Countries', singular:'country', parents:[], help:'Manage the countries available to all location selectors.' },
  state_province: { title:'States', singular:'state', parents:['country'], help:'Add states under their country.' },
  district: { title:'Districts', singular:'district', parents:['state_province'], help:'Add districts under their state.' },
  city: { title:'Cities / Locations', singular:'city or location', parents:['district'], help:'Add cities, towns, villages, and other localities under their district.' },
};

export function LocationManagementPage({ level }: PageProps) {
  const config = settings[level];
  const { authenticatedClient, hasPermission } = useAuth();
  const canRead = hasPermission('configuration.policy.view');
  const canEdit = hasPermission('configuration.policy.update');
  const [rows,setRows] = useState<Location[]>([]);
  const [parents,setParents] = useState<Location[]>([]);
  const [parentsLoaded,setParentsLoaded] = useState(false);
  const [search,setSearch] = useState('');
  const [page,setPage] = useState(1);
  const [total,setTotal] = useState(0);
  const [lastPage,setLastPage] = useState(1);
  const [editing,setEditing] = useState<Location|null>(null);
  const [draft,setDraft] = useState({ parent_id:'', code:'', iso_alpha3:'', display_name:'', location_type:'' });
  const [busy,setBusy] = useState(false);
  const [countryTab,setCountryTab] = useState<'add'|'import'>('add');
  const [notice,setNotice] = useState('');
  const [error,setError] = useState('');

  const load = useCallback(async () => {
    if (!authenticatedClient || !canRead) return;
    setError('');
    try {
      const query = new URLSearchParams({ level, all:'true', include_inactive:'true', page:String(page), per_page:String(pageSize) });
      if (search.trim()) query.set('search', search.trim());
      const response = await authenticatedClient.get<Location[]>(`/v1/admin/identity/locations?${query}`);
      const meta = response.meta as Meta|null;
      setRows(response.data);
      setTotal(meta?.total ?? response.data.length);
      setLastPage(meta?.last_page ?? 1);
    } catch (cause) { setError(readError(cause)); }
  }, [authenticatedClient, canRead, level, page, search]);
  useEffect(() => { void load(); }, [load]);

  const loadParents = useCallback(async () => {
    if (!authenticatedClient || parentsLoaded || config.parents.length === 0) return;
    try {
      const fetched = await Promise.all(config.parents.map(async parentLevel => {
        const values: Location[] = [];
        let currentPage = 1;
        while (true) {
          const query = new URLSearchParams({ level:parentLevel, all:'true', include_inactive:'true', page:String(currentPage), per_page:'100' });
          const response = await authenticatedClient.get<Location[]>(`/v1/admin/identity/locations?${query}`);
          values.push(...response.data);
          if (response.data.length < 100) break;
          currentPage++;
        }
        return values;
      }));
      setParents(fetched.flat());
      setParentsLoaded(true);
    } catch (cause) { setError(readError(cause)); }
  }, [authenticatedClient, config.parents, parentsLoaded]);

  const parentOptions = parents.filter(parent => {
    if (!parent.active || !config.parents.includes(parent.level)) return false;
    return true;
  });
  const selectedParent = parents.find(parent => parent.id === draft.parent_id);

  function startEdit(location: Location) {
    setEditing(location);
    setDraft({ parent_id:location.parent_id ?? '', code:location.code, iso_alpha3:location.iso_alpha3 ?? '', display_name:location.display_name, location_type:location.location_type ?? '' });
    setError(''); setNotice('');
  }
  function reset() {
    setEditing(null);
    setDraft({ parent_id:'', code:'', iso_alpha3:'', display_name:'', location_type:'' });
  }
  async function save() {
    if (!authenticatedClient || !canEdit) return;
    setBusy(true); setError(''); setNotice('');
    try {
      const payload = { level, parent_id:draft.parent_id || null, code:draft.code.trim(), iso_alpha3:draft.iso_alpha3.trim() || null, display_name:draft.display_name.trim(), location_type:draft.location_type.trim() || null };
      if (editing) await authenticatedClient.put(`/v1/admin/identity/locations/${editing.id}`, payload, { idempotencyKey:crypto.randomUUID() });
      else await authenticatedClient.post('/v1/admin/identity/locations', payload, { idempotencyKey:crypto.randomUUID() });
      setNotice(editing ? `${config.singular} updated.` : `${config.singular} added.`);
      setParentsLoaded(false); setParents([]); reset(); await load();
    } catch (cause) { setError(readError(cause)); }
    finally { setBusy(false); }
  }
  async function toggle(location: Location) {
    if (!authenticatedClient || !canEdit) return;
    setBusy(true); setError(''); setNotice('');
    try {
      await authenticatedClient.patch(`/v1/admin/identity/locations/${location.id}/active`, { active:!location.active }, { idempotencyKey:crypto.randomUUID() });
      setNotice(`${location.display_name} ${location.active ? 'deactivated' : 'activated'}.`);
      setParentsLoaded(false); setParents([]); await load();
    } catch (cause) { setError(readError(cause)); }
    finally { setBusy(false); }
  }

  async function importLocationsFile(event: ChangeEvent<HTMLInputElement>) {
    const file = event.target.files?.[0];
    if (!file || !authenticatedClient || !canEdit) return;
    setBusy(true); setError(''); setNotice('');
    try {
      if (file.size > 5 * 1024 * 1024) throw new Error('Location JSON files must be 5 MB or smaller.');
      const parsed: unknown = JSON.parse(await file.text());
      const source = Array.isArray(parsed) ? parsed : (parsed as { locations?: unknown } | null)?.locations;
      if (!Array.isArray(source) || source.length === 0) throw new Error('Choose JSON containing a non-empty locations array.');
      const locations = source as Array<Record<string, unknown>>;
      if (locations.length > 50000) throw new Error('The import is larger than the supported 50,000 locations.');
      const validLevels = new Set(['country', 'district', 'state_province', 'city']);
      if (locations.some(item => !validLevels.has(String(item.level)))) throw new Error('Each record level must be country, district, state_province, or city.');
      const refs = new Map(locations.filter(item => typeof item.ref === 'string').map(item => [String(item.ref), item]));
      const depth = (item: Record<string, unknown>): number => item.level === 'country' ? 0 : item.level === 'state_province' ? 1 : item.level === 'district' ? 2 : 3;
      const ordered = [...locations].sort((a, b) => depth(a) - depth(b));
      const send = async (items: Array<Record<string, unknown>>) => authenticatedClient.post<{ created:number; updated:number; processed:number }>('/v1/admin/identity/locations/import', { locations:items }, { idempotencyKey:crypto.randomUUID() });
      let created = 0, updated = 0, processed = 0, requests = 0;
      const merge = async (items: Array<Record<string, unknown>>) => {
        if (!items.length) return;
        for (let start = 0; start < items.length; start += 1000) {
          const result = await send(items.slice(start, start + 1000));
          created += result.data.created; updated += result.data.updated; processed += result.data.processed; requests++;
          setNotice(`Importing location records… ${processed} processed.`);
        }
      };
      const ancestry = (city: Record<string, unknown>) => {
        const chain: Array<Record<string, unknown>> = [];
        let parent = typeof city.parent_ref === 'string' ? refs.get(city.parent_ref) : undefined;
        while (parent) { chain.unshift(parent); parent = typeof parent.parent_ref === 'string' ? refs.get(parent.parent_ref) : undefined; }
        return chain;
      };
      // Import each parent level in order and repeat its ancestor chain in a
      // request, since parent_ref resolution is intentionally request-local.
      for (const level of ['country', 'state_province', 'district'] as const) {
        const records = ordered.filter(item => item.level === level);
        for (let start = 0; start < records.length; start += 1000) {
          const batch = records.slice(start, start + 1000);
          const parents = new Map<string, Record<string, unknown>>();
          for (const record of batch) for (const parent of ancestry(record)) parents.set(String(parent.ref ?? `${parent.level}:${parent.code}`), parent);
          await merge([...parents.values(), ...batch]);
        }
      }
      const cities = ordered.filter(item => item.level === 'city');
      for (let start = 0; start < cities.length; start += 500) {
        const batch = cities.slice(start, start + 500);
        const parents = new Map<string, Record<string, unknown>>();
        for (const city of batch) for (const parent of ancestry(city)) parents.set(String(parent.ref ?? `${parent.level}:${parent.code}`), parent);
        await merge([...parents.values(), ...batch]);
      }
      setNotice(`Import complete: ${processed} records processed (${created} created, ${updated} refreshed) across ${requests} requests.`);
      setParentsLoaded(false); setParents([]); await load();
    } catch (cause) { setError(readError(cause)); }
    finally { event.target.value = ''; setBusy(false); }
  }

  return <PageContainer>
    <PageHeader title={config.title} />
    <p className="mb-5 max-w-4xl text-sm text-text-secondary">{config.help} Names and status changes are reflected in Customer, Consumer, Agent, onboarding, and address forms.</p>
    {notice && <div role="status" className="mb-4 rounded border border-green-200 bg-green-50 p-3 text-sm text-green-900">{notice}</div>}
    {error && <div role="alert" className="mb-4 rounded border border-red-200 bg-red-50 p-3 text-sm text-red-900">{error}</div>}

    {level === 'country' && <div className="mb-4 flex gap-2 border-b border-border" role="tablist" aria-label="Country management">
      <Button type="button" role="tab" aria-selected={countryTab === 'add'} variant={countryTab === 'add' ? 'primary' : 'secondary'} onClick={() => setCountryTab('add')}>Add Country</Button>
      <Button type="button" role="tab" aria-selected={countryTab === 'import'} variant={countryTab === 'import' ? 'primary' : 'secondary'} onClick={() => setCountryTab('import')}>Import</Button>
    </div>}

    {(level !== 'country' || countryTab === 'add') && <Card className="mb-6 p-5" role={level === 'country' ? 'tabpanel' : undefined}>
      <h2 className="mb-4 font-semibold">{editing ? `Modify ${config.singular}` : `Add ${config.singular}`}</h2>
      {!canEdit ? <p className="text-sm text-text-secondary">Your account can view this list but needs configuration policy update permission to make changes.</p> : <div className="grid gap-4 md:grid-cols-2">
        {config.parents.length > 0 && <label className="flex flex-col gap-1 text-sm">Parent
          <select value={draft.parent_id} disabled={!!editing || busy} onFocus={() => void loadParents()} onChange={event => setDraft({ ...draft, parent_id:event.target.value })} className="rounded border border-border px-3 py-2">
            <option value="">Select parent</option>{parentOptions.map(parent => <option key={parent.id} value={parent.id}>{parent.display_name} · {parent.level.replace('_',' / ')}</option>)}
          </select>
        </label>}
        <Input label="Code" value={draft.code} disabled={!!editing || busy} onChange={event => setDraft({ ...draft, code:event.target.value })} hint="Stable code, unique within the parent." />
        {level === 'country' && <Input label="ISO alpha-3 code (optional)" value={draft.iso_alpha3} disabled={busy} onChange={event => setDraft({ ...draft, iso_alpha3:event.target.value.toUpperCase() })} />}
        <Input label="Display name" value={draft.display_name} disabled={busy} onChange={event => setDraft({ ...draft, display_name:event.target.value })} />
        {(level === 'district' || level === 'city') && <Input label={level === 'city' ? 'City / locality type (optional)' : 'District type (optional)'} value={draft.location_type} disabled={busy} onChange={event => setDraft({ ...draft, location_type:event.target.value })} hint={level === 'city' ? 'Examples: city, town, village, cattle_post.' : 'Examples: administrative district, census district.'} />}
        <div className="flex items-end gap-2"><Button type="button" disabled={busy || !draft.code.trim() || !draft.display_name.trim() || (config.parents.length > 0 && !draft.parent_id)} onClick={() => void save()}>{busy ? 'Saving…' : editing ? 'Save changes' : `Add ${config.singular}`}</Button>{editing && <Button type="button" variant="secondary" onClick={reset} disabled={busy}>Cancel</Button>}</div>
      </div>}
    </Card>}

    {level === 'country' && countryTab === 'import' && <Card className="mb-6 p-5" role="tabpanel">
      <h2 className="font-semibold">Import location hierarchy</h2>
      <p className="my-2 max-w-3xl text-sm text-text-secondary">Upload a JSON array or an object with a <code>locations</code> array. Records need stable <code>ref</code> values and <code>parent_ref</code> links for Country → District → State → City. Parent levels are imported first; city records are sent in batches.</p>
      <label className="grid max-w-md gap-1 text-sm">Location JSON (up to 5 MB)
        <input type="file" accept="application/json,.json" onChange={event => void importLocationsFile(event)} disabled={busy || !canEdit} className="rounded border border-border p-2" />
      </label>
    </Card>}

    <Card className="p-5">
      <div className="mb-4 flex flex-wrap items-end justify-between gap-3"><div><h2 className="font-semibold">{config.title}</h2><p className="mt-1 text-sm text-text-secondary">{total} records, including inactive</p></div>
        <div className="flex flex-wrap items-end gap-2"><div className="relative"><Search className="absolute left-3 top-2.5 h-4 w-4 text-text-secondary" /><input aria-label={`Search ${config.title.toLowerCase()}`} value={search} onChange={event => { setSearch(event.target.value); setPage(1); }} placeholder="Search name or code" className="rounded border border-border py-2 pl-9 pr-3 text-sm" /></div><Button type="button" variant="secondary" onClick={() => void load()} disabled={busy}><RefreshCw className="mr-2 h-4 w-4" />Refresh</Button></div>
      </div>
      {!canRead ? <p className="py-8 text-center text-sm text-text-secondary">Your account needs configuration policy view permission to browse {config.title.toLowerCase()}.</p> : rows.length === 0 ? <div className="rounded border border-dashed border-border p-8 text-center"><p className="font-medium">No {config.title.toLowerCase()} found</p><p className="mt-1 text-sm text-text-secondary">{config.parents.length ? 'Add the required parent record first, then add a record here.' : `Add a ${config.singular} to make it available to the apps.`}</p></div> : <>
        <div className="overflow-x-auto"><table className="w-full min-w-[800px] text-left text-sm"><thead><tr className="border-b border-border"><th className="p-2">Name</th><th className="p-2">Parent</th><th className="p-2">Code</th>{level === 'country' && <th className="p-2">ISO alpha-3</th>}{level === 'district' || level === 'city' ? <th className="p-2">Type</th> : null}<th className="p-2">Status</th><th className="p-2">Actions</th></tr></thead>
          <tbody>{rows.map(location => <tr key={location.id} className="border-b border-border"><td className="p-2 font-medium">{location.display_name}</td><td className="p-2">{location.parent_name ?? '—'}</td><td className="p-2 font-mono text-xs">{location.code}</td>{level === 'country' && <td className="p-2">{location.iso_alpha3 ?? '—'}</td>}{(level === 'district' || level === 'city') && <td className="p-2">{location.location_type?.replaceAll('_',' ') ?? '—'}</td>}<td className="p-2"><span className={location.active ? 'text-green-700' : 'text-slate-500'}>{location.active ? 'Active' : 'Inactive'}</span></td><td className="p-2"><div className="flex gap-2">{canEdit && <><Button type="button" variant="secondary" onClick={() => startEdit(location)} disabled={busy}><Pencil className="mr-1 h-3 w-3" />Modify</Button><Button type="button" variant="secondary" onClick={() => void toggle(location)} disabled={busy}>{location.active ? <ToggleLeft className="mr-1 h-4 w-4" /> : <ToggleRight className="mr-1 h-4 w-4" />}{location.active ? 'Deactivate' : 'Activate'}</Button></>}</div></td></tr>)}</tbody>
        </table></div>
        <div className="mt-4 flex items-center justify-between text-sm"><span>Showing {(page - 1) * pageSize + 1}–{Math.min(page * pageSize, total)} of {total}</span><div className="flex items-center gap-2"><Button type="button" variant="secondary" onClick={() => setPage(value => Math.max(1, value - 1))} disabled={page === 1}>Previous</Button><span>Page {page} of {lastPage}</span><Button type="button" variant="secondary" onClick={() => setPage(value => Math.min(lastPage, value + 1))} disabled={page === lastPage}>Next</Button></div></div>
      </>}
    </Card>
  </PageContainer>;
}

function readError(cause: unknown): string {
  const error = cause as { error?: { message?: string; details?: Array<{ message?: string }> }; message?: string };
  return error.error?.details?.map(item => item.message).filter((message): message is string => !!message).join(' ')
    ?? error.error?.message ?? error.message ?? 'Could not update this location list.';
}
