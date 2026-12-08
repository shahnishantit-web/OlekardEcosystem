'use client';

import { useCallback, useEffect, useState, type ChangeEvent } from 'react';
import { MapPin, Pencil, RefreshCw, Search, ToggleLeft, ToggleRight } from 'lucide-react';
import { PageContainer } from '@/components/layout/PageContainer';
import { PageHeader } from '@/components/layout/PageHeader';
import { Card } from '@/components/ui/Card';
import { Button } from '@/components/ui/Button';
import { Input } from '@/components/ui/Input';
import { useAuth } from '@/lib/auth/context';

type Location = { id:string; parent_id:string|null; parent_name:string|null; level:'country'|'state_province'|'district'|'city'; code:string; iso_alpha3?:string|null; display_name:string; location_type:string|null; active:boolean; source_version?:string|null };
const managementTypes: Array<{id:'all'|Location['level'];label:string}> = [
  {id:'country',label:'Countries'}, {id:'state_province',label:'States / Provinces'},
  {id:'district',label:'Districts'}, {id:'city',label:'Cities / Locations'}, {id:'all',label:'All locations'},
];

export function LocationCataloguePage() {
  const { authenticatedClient, hasPermission } = useAuth();
  const canRead = hasPermission('configuration.policy.view');
  const canEdit = hasPermission('configuration.policy.update');
  const [rows,setRows]=useState<Location[]>([]),[parentRows,setParentRows]=useState<Location[]>([]),[parentListsLoaded,setParentListsLoaded]=useState<string[]>([]),[category,setCategory]=useState<'all'|Location['level']>('country'),[search,setSearch]=useState(''),[page,setPage]=useState(1),[total,setTotal]=useState(0),[lastPage,setLastPage]=useState(1),[draft,setDraft]=useState({level:'country' as Location['level'],parent_id:'',code:'',iso_alpha3:'',display_name:'',location_type:''}),[editing,setEditing]=useState<Location|null>(null),[notice,setNotice]=useState(''),[error,setError]=useState(''),[busy,setBusy]=useState(false);
  const pageSize=50;
  const load=useCallback(async()=>{if(!authenticatedClient||!canRead)return;setError('');try{const query=new URLSearchParams({all:'true',include_inactive:'true',page:String(page),per_page:String(pageSize)});if(category!=='all')query.set('level',category);if(search.trim())query.set('search',search.trim());const response=await authenticatedClient.get<Location[]>(`/v1/admin/identity/locations?${query}`);const meta=response.meta as {total?:number;last_page?:number}|null;setRows(response.data);setTotal(meta?.total??response.data.length);setLastPage(meta?.last_page??1);}catch(e){setError(readError(e));}},[authenticatedClient,canRead,category,page,search]);
  useEffect(()=>{void load();},[load]);
  const parentLevels=draft.level==='state_province'?['country']:draft.level==='district'?['country','state_province']:draft.level==='city'?['district']:[];
  const parentOptions=parentRows.filter(row=>row.active&&parentLevels.includes(row.level)&&!(draft.level==='district'&&row.level==='country'&&parentRows.some(state=>state.level==='state_province'&&state.parent_id===row.id)));
  const selectedParent=[...parentRows,...rows].find(row=>row.id===draft.parent_id);
  async function loadParentOptions(){if(!authenticatedClient||parentLevels.length===0)return;const missing=parentLevels.filter(level=>!parentListsLoaded.includes(level));if(!missing.length)return;try{const fetched=await Promise.all(missing.map(async level=>{const result:Location[]=[];let apiPage=1;while(true){const query=new URLSearchParams({all:'true',include_inactive:'true',level,page:String(apiPage),per_page:'100'});const response=await authenticatedClient.get<Location[]>(`/v1/admin/identity/locations?${query}`);result.push(...response.data);if(response.data.length<100)break;apiPage++;}return {level,rows:result};}));setParentRows(existing=>[...existing,...fetched.flatMap(item=>item.rows)]);setParentListsLoaded(existing=>[...existing,...missing]);}catch(e){setError(readError(e));}}
  const isBotswanaCensusArea=draft.level==='district'&&selectedParent?.code==='BW';
  function startEdit(row:Location){setCategory(row.level);setEditing(row);setDraft({level:row.level,parent_id:row.parent_id??'',code:row.code,iso_alpha3:row.iso_alpha3??'',display_name:row.display_name,location_type:row.location_type??''});setError('');setNotice('');}
  function reset(){setEditing(null);setDraft({level:category==='all'?'country':category,parent_id:'',code:'',iso_alpha3:'',display_name:'',location_type:''});}
  function invalidateParentOptions(){setParentRows([]);setParentListsLoaded([]);}
  async function save(){if(!authenticatedClient||!canEdit)return;setBusy(true);setError('');setNotice('');try{const payload={...draft,parent_id:draft.parent_id||null,location_type:draft.location_type||null,active:true};if(editing)await authenticatedClient.put(`/v1/admin/identity/locations/${editing.id}`,payload,{idempotencyKey:crypto.randomUUID()});else await authenticatedClient.post('/v1/admin/identity/locations',payload,{idempotencyKey:crypto.randomUUID()});setNotice(editing?'Location renamed.':'Location added.');invalidateParentOptions();reset();await load();}catch(e){setError(readError(e));}finally{setBusy(false);}}
  async function toggle(row:Location){if(!authenticatedClient||!canEdit)return;setBusy(true);setError('');try{await authenticatedClient.patch(`/v1/admin/identity/locations/${row.id}/active`,{active:!row.active},{idempotencyKey:crypto.randomUUID()});setNotice(`${row.display_name} ${row.active?'deactivated':'activated'}. Existing address and membership references remain intact.`);invalidateParentOptions();await load();}catch(e){setError(readError(e));}finally{setBusy(false);}}
  async function importLocationsFile(event: ChangeEvent<HTMLInputElement>){
    const file=event.target.files?.[0]; if(!file||!authenticatedClient||!canEdit)return;
    setBusy(true);setError('');setNotice('');
    try{
      if(file.size>5*1024*1024)throw new Error('Location import files must be 5 MB or smaller.');
      const parsed:unknown=JSON.parse(await file.text());
      const source=Array.isArray(parsed)?parsed:(parsed as {locations?:unknown})?.locations;
      if(!Array.isArray(source)||source.length===0)throw new Error('Choose a JSON file containing a non-empty locations array.');
      const locations=source as Array<Record<string,unknown>>;
      if(locations.length>50000)throw new Error('The import is larger than the supported 50,000 locations.');
      const hierarchy=locations.filter(item=>item.level!=='city');
      const cities=locations.filter(item=>item.level==='city');
      const refs=new Map(locations.filter(item=>typeof item.ref==='string').map(item=>[String(item.ref),item]));
      const send=async(items:Array<Record<string,unknown>>)=>authenticatedClient.post<{created:number;updated:number;processed:number}>('/v1/admin/identity/locations/import',{locations:items},{idempotencyKey:crypto.randomUUID()});
      let created=0,updated=0,processed=0,requests=0;
      const merge=async(items:Array<Record<string,unknown>>)=>{if(items.length===0)return;const result=await send(items);created+=result.data.created;updated+=result.data.updated;processed+=result.data.processed;requests++;setNotice(`Importing locations… ${processed} processed so far.`);};
      await merge(hierarchy);
      let chunk:Array<Record<string,unknown>>=[];
      const ancestry=(city:Record<string,unknown>)=>{const chain:Array<Record<string,unknown>>=[];let parent=typeof city.parent_ref==='string'?refs.get(city.parent_ref):undefined;while(parent){chain.unshift(parent);parent=typeof parent.parent_ref==='string'?refs.get(parent.parent_ref):undefined;}return chain;};
      const dedupe=(items:Array<Record<string,unknown>>)=>[...new Map(items.map(item=>[String(item.ref??`${item.level}:${item.code}`),item])).values()];
      const withParents=(items:Array<Record<string,unknown>>)=>dedupe([...items.flatMap(ancestry),...items]);
      for(const city of cities){
        if(chunk.length>0&&new TextEncoder().encode(JSON.stringify({locations:withParents([...chunk,city])})).byteLength>400000){await merge(withParents(chunk));chunk=[];}
        chunk.push(city);
      }
      if(chunk.length)await merge(withParents(chunk));
      invalidateParentOptions();setNotice(`Location import complete: ${processed} records processed (${created} created, ${updated} refreshed) in ${requests} small requests.`);await load();
    }catch(e){invalidateParentOptions();setError(readError(e));await load();}finally{event.target.value='';setBusy(false);}
  }
  return <PageContainer><PageHeader title="Location Catalogue" />
    <p className="mb-5 max-w-4xl text-sm text-text-secondary">Maintain the canonical hierarchy used by onboarding and Funeral Assistance memberships. Rename or deactivate locations to preserve history; referenced locations cannot be reassigned or deleted. Botswana entries are identified as the Statistics Botswana 2022 census district/urban-authority snapshot, not a current legal boundary register.</p>
    {notice&&<div role="status" className="mb-4 rounded border border-green-200 bg-green-50 p-3 text-sm text-green-900">{notice}</div>}{error&&<div role="alert" className="mb-4 rounded border border-red-200 bg-red-50 p-3 text-sm text-red-900">{error}</div>}
    {category!=='all'&&<Card className="mb-6 p-5"><h2 className="mb-4 font-semibold">{editing?'Modify':'Add'} {category==='country'?'country':category==='state_province'?'state / province':category==='district'?'district':'city / location'}</h2>{!canEdit?<p className="text-sm text-text-secondary">Your account can view the catalogue but needs configuration policy update permission to make changes.</p>:<div className="grid gap-4 md:grid-cols-2">
      {draft.level!=='country'&&<label className="flex flex-col gap-1 text-sm">Parent<select value={draft.parent_id} disabled={!!editing||busy} onFocus={()=>void loadParentOptions()} onChange={e=>setDraft({...draft,parent_id:e.target.value})} className="rounded border border-border px-3 py-2"><option value="">Select parent</option>{parentOptions.map(row=><option key={row.id} value={row.id}>{row.display_name} · {row.level}</option>)}</select><span className="text-xs text-text-secondary">{isBotswanaCensusArea?'Use the PHC 2022 census district / urban-authority grouping here; it is not the current legal district boundary register.':'For countries without a state/province tier, the appropriate district/area may be parented directly to the country.'}</span></label>}
      <Input label="Code" value={draft.code} disabled={!!editing||busy} onChange={e=>setDraft({...draft,code:e.target.value})} hint="Unique within the selected parent; use a stable source code where available." />
      {draft.level==='country'&&<Input label="ISO alpha-3 code (optional)" value={draft.iso_alpha3} disabled={busy} onChange={e=>setDraft({...draft,iso_alpha3:e.target.value.toUpperCase()})} hint="Botswana uses BW and BWA." />}
      <Input label="Display name" value={draft.display_name} disabled={busy} onChange={e=>setDraft({...draft,display_name:e.target.value})} />
      <Input label="Locality type (optional)" value={draft.location_type} disabled={busy} onChange={e=>setDraft({...draft,location_type:e.target.value})} hint="Examples: city, town, village, cattle_post, associated_locality." />
      <div className="flex items-end gap-2"><Button type="button" disabled={busy||!draft.code.trim()||!draft.display_name.trim()||(draft.level!=='country'&&!draft.parent_id)} onClick={()=>void save()}>{busy?'Saving…':editing?'Save name':'Add location'}</Button>{editing&&<Button type="button" variant="secondary" onClick={reset} disabled={busy}>Cancel</Button>}</div>
    </div>}</Card>}{category==='all'&&<Card className="mb-6 p-5"><p className="text-sm text-text-secondary">Choose Countries, States / Provinces, Districts, or Cities / Locations to manage that level and its parent relationship.</p></Card>}
    <Card className="p-5"><div className="mb-4 flex flex-wrap items-end justify-between gap-3"><div><h2 className="font-semibold">Catalogue entries</h2><p className="mt-1 text-sm text-text-secondary">{total} matching locations (including inactive)</p></div><div className="flex flex-wrap items-end gap-2"><div className="relative"><Search className="absolute left-3 top-2.5 h-4 w-4 text-text-secondary"/><input aria-label="Search locations" value={search} onChange={e=>{setSearch(e.target.value);setPage(1);}} placeholder="Search name or code" className="rounded border border-border py-2 pl-9 pr-3 text-sm" /></div>{canEdit&&<label className="grid gap-1 text-xs text-text-secondary">Import location JSON (up to 5 MB)<input type="file" accept="application/json,.json" onChange={e=>void importLocationsFile(e)} disabled={busy} className="max-w-64 rounded border border-border p-2 text-sm" /></label>}<Button type="button" variant="secondary" onClick={()=>void load()} disabled={busy}><RefreshCw className="mr-2 h-4 w-4"/>Refresh</Button></div></div>
      <div className="mb-4 flex flex-wrap gap-2" role="tablist" aria-label="Location types">{managementTypes.map(type=><Button key={type.id} type="button" variant={category===type.id?'primary':'secondary'} role="tab" aria-selected={category===type.id} onClick={()=>{setCategory(type.id);setPage(1);setEditing(null);setDraft({level:type.id==='all'?'country':type.id,parent_id:'',code:'',iso_alpha3:'',display_name:'',location_type:''});}}>{type.label}</Button>)}</div>
      {!canRead?<p className="text-sm text-text-secondary">Your account needs configuration policy view permission to browse locations.</p>:rows.length===0&&total===0?<div className="rounded border border-dashed border-border p-8 text-center"><MapPin className="mx-auto mb-2 h-8 w-8 text-text-secondary"/><p className="font-medium">No locations configured</p><p className="mt-1 text-sm text-text-secondary">Add locations here or run the approved Botswana seed from the API directory.</p></div>:rows.length===0?<p className="py-8 text-center text-sm text-text-secondary">No locations match your search.</p>:<><div className="overflow-x-auto"><table className="w-full min-w-[850px] text-left text-sm"><thead><tr className="border-b border-border"><th className="p-2">Location</th><th className="p-2">Level / type</th><th className="p-2">Parent</th><th className="p-2">Code</th><th className="p-2">Status</th><th className="p-2">Actions</th></tr></thead><tbody>{rows.map(row=><tr key={row.id} className="border-b border-border"><td className="p-2 font-medium">{row.display_name}</td><td className="p-2 capitalize">{row.level.replace('_',' / ')}{row.location_type?` · ${row.location_type.replaceAll('_',' ')}`:''}</td><td className="p-2">{row.parent_name??'—'}</td><td className="p-2 font-mono text-xs">{row.code}</td><td className="p-2"><span className={row.active?'text-green-700':'text-slate-500'}>{row.active?'Active':'Inactive'}</span></td><td className="p-2"><div className="flex gap-2">{canEdit&&<><Button type="button" variant="secondary" onClick={()=>startEdit(row)} disabled={busy}><Pencil className="mr-1 h-3 w-3"/>Rename</Button><Button type="button" variant="secondary" onClick={()=>void toggle(row)} disabled={busy}>{row.active?<ToggleLeft className="mr-1 h-4 w-4"/>:<ToggleRight className="mr-1 h-4 w-4"/>}{row.active?'Deactivate':'Activate'}</Button></>}</div></td></tr>)}</tbody></table></div><div className="mt-4 flex items-center justify-between text-sm"><span>Showing {(page-1)*pageSize+1}–{Math.min(page*pageSize,total)} of {total}</span><div className="flex gap-2"><Button type="button" variant="secondary" onClick={()=>setPage(p=>Math.max(1,p-1))} disabled={page===1}>Previous</Button><span className="self-center">Page {page} of {lastPage}</span><Button type="button" variant="secondary" onClick={()=>setPage(p=>Math.min(lastPage,p+1))} disabled={page===lastPage}>Next</Button></div></div></>}</Card>
  </PageContainer>;
}

function readError(cause:unknown):string{const error=cause as {error?:{message?:string;details?:Array<{message?:string}>};message?:string};return error.error?.details?.map(x=>x.message).filter((x):x is string=>!!x).join(' ')??error.error?.message??error.message??'Could not update the location catalogue.';}
