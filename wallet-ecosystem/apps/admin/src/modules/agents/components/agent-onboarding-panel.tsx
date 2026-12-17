'use client';

import { useEffect, useState } from 'react';
import type { AuthenticatedApiClient } from '@/lib/api/authenticated-client';
import { AdminAppClient } from '@/lib/api/admin-app-client';
import { Button } from '@/components/ui/Button';

type Location = { id: string; level: string; code: string; display_name: string };

export function AgentOnboardingPanel({ client, onStarted }: { client: AuthenticatedApiClient; onStarted: () => void }) {
  const [open, setOpen] = useState(false); const [countries,setCountries]=useState<Location[]>([]); const [states,setStates]=useState<Location[]>([]); const [districts,setDistricts]=useState<Location[]>([]); const [cities,setCities]=useState<Location[]>([]);
  const [country,setCountry]=useState(''); const [state,setState]=useState(''); const [district,setDistrict]=useState(''); const [city,setCity]=useState('');
  const [agentType,setAgentType]=useState('individual'); const [firstName,setFirstName]=useState(''); const [lastName,setLastName]=useState(''); const [phone,setPhone]=useState(''); const [email,setEmail]=useState(''); const [idType,setIdType]=useState('national_id'); const [idNumber,setIdNumber]=useState(''); const [dob,setDob]=useState(''); const [line1,setLine1]=useState(''); const [line2,setLine2]=useState(''); const [postal,setPostal]=useState('');
  const [busy,setBusy]=useState(false); const [error,setError]=useState(''); const [notice,setNotice]=useState('');
  useEffect(()=>{if(open) void client.get<Location[]>('/v1/identity/locations?level=country').then(r=>setCountries(r.data.filter(x=>x.level==='country'))).catch(()=>setError('Could not load active locations.'));},[open,client]);
  async function loadChildren(id:string){return (await client.get<Location[]>(`/v1/identity/locations?parent_id=${encodeURIComponent(id)}`)).data;}
  async function submit(e:React.FormEvent){e.preventDefault();setBusy(true);setError('');setNotice('');try{
    const result=await new AdminAppClient(client).initiateAgentOnboarding({agent_type:agentType,first_name:firstName.trim(),last_name:lastName.trim(),phone:phone.trim(),email:email.trim()||null,national_id_type:idType,national_id_number:idNumber.trim(),date_of_birth:dob,address:{line_1:line1.trim(),line_2:line2.trim()||null,postal_code:postal.trim()||null,country_id:country,state_province_id:state||null,district_id:district,city_id:city}});
    setNotice(`Application ${result.data?.application_id ?? ''} started for ${result.data?.phone_masked ?? 'the applicant'}. Verification is dispatched through the configured channel; no OTP or PIN is shown in Admin.`);onStarted();
  }catch(cause){setError(cause instanceof Error?cause.message:'Could not start Agent onboarding.');}finally{setBusy(false);}}
  return <section className="mb-5 rounded-xl border border-ok-border bg-ok-surface p-4"><div className="flex flex-wrap items-center justify-between gap-3"><div><h2 className="font-semibold">Agent onboarding</h2><p className="text-sm text-text-secondary">Create a restricted applicant account. Operational access waits for verification and approval.</p></div><Button type="button" variant="secondary" onClick={()=>{setOpen(x=>!x);setError('');}}>{open?'Close':'Start Agent onboarding'}</Button></div>
    {open&&<form onSubmit={submit} className="mt-4 grid gap-3 md:grid-cols-2">
      <label className="grid gap-1 text-sm">Application type<select value={agentType} onChange={e=>setAgentType(e.target.value)} className="rounded border border-ok-border px-3 py-2"><option value="individual">Individual</option><option value="business">Business</option></select></label>
      <label className="grid gap-1 text-sm">Date of birth<input required type="date" max={new Date().toISOString().slice(0,10)} value={dob} onChange={e=>setDob(e.target.value)} className="rounded border border-ok-border px-3 py-2"/></label>
      <label className="grid gap-1 text-sm">First name<input required maxLength={100} value={firstName} onChange={e=>setFirstName(e.target.value)} className="rounded border border-ok-border px-3 py-2"/></label>
      <label className="grid gap-1 text-sm">Last name<input required maxLength={100} value={lastName} onChange={e=>setLastName(e.target.value)} className="rounded border border-ok-border px-3 py-2"/></label>
      <label className="grid gap-1 text-sm">Phone (international format)<input required placeholder="+267…" value={phone} onChange={e=>setPhone(e.target.value)} className="rounded border border-ok-border px-3 py-2"/></label>
      <label className="grid gap-1 text-sm">Email (optional)<input type="email" value={email} onChange={e=>setEmail(e.target.value)} className="rounded border border-ok-border px-3 py-2"/></label>
      <label className="grid gap-1 text-sm">ID type<select value={idType} onChange={e=>setIdType(e.target.value)} className="rounded border border-ok-border px-3 py-2"><option value="national_id">National ID</option><option value="passport">Passport</option><option value="drivers_license">Driver’s licence</option></select></label>
      <label className="grid gap-1 text-sm">ID number<input required maxLength={50} value={idNumber} onChange={e=>setIdNumber(e.target.value)} className="rounded border border-ok-border px-3 py-2"/></label>
      <label className="grid gap-1 text-sm md:col-span-2">Address line<input required maxLength={255} value={line1} onChange={e=>setLine1(e.target.value)} className="rounded border border-ok-border px-3 py-2"/></label>
      <label className="grid gap-1 text-sm">Address line 2<input maxLength={255} value={line2} onChange={e=>setLine2(e.target.value)} className="rounded border border-ok-border px-3 py-2"/></label>
      <label className="grid gap-1 text-sm">Postal code<input maxLength={32} value={postal} onChange={e=>setPostal(e.target.value)} className="rounded border border-ok-border px-3 py-2"/></label>
      <label className="grid gap-1 text-sm">Country<select required value={country} onChange={async e=>{const id=e.target.value;setCountry(id);setState('');setDistrict('');setCity('');const rows=id?await loadChildren(id):[];const stateRows=rows.filter(x=>x.level==='state_province');setStates(stateRows);setDistricts(stateRows.length===0?rows.filter(x=>x.level==='district'):[]);setCities([]);}} className="rounded border border-ok-border px-3 py-2"><option value="">Select country</option>{countries.map(x=><option key={x.id} value={x.id}>{x.display_name}</option>)}</select></label>
      {states.length>0&&<label className="grid gap-1 text-sm">State / Province<select required value={state} disabled={!country} onChange={async e=>{const id=e.target.value;setState(id);setDistrict('');setCity('');setDistricts(id?(await loadChildren(id)).filter(x=>x.level==='district'):[]);setCities([]);}} className="rounded border border-ok-border px-3 py-2"><option value="">Select state / province</option>{states.map(x=><option key={x.id} value={x.id}>{x.display_name}</option>)}</select></label>}
      <label className="grid gap-1 text-sm">{countries.find(x=>x.id===country)?.code==='BW'?'Census district / urban authority':'District'}<select required value={district} disabled={!country||(states.length>0&&!state)} onChange={async e=>{const id=e.target.value;setDistrict(id);setCity('');setCities(id?(await loadChildren(id)).filter(x=>x.level==='city'):[]);}} className="rounded border border-ok-border px-3 py-2"><option value="">Select district</option>{districts.map(x=><option key={x.id} value={x.id}>{x.display_name}</option>)}</select></label>
      <label className="grid gap-1 text-sm">City / locality<select required value={city} disabled={!district} onChange={e=>setCity(e.target.value)} className="rounded border border-ok-border px-3 py-2"><option value="">Select city / locality</option>{cities.map(x=><option key={x.id} value={x.id}>{x.display_name}</option>)}</select></label>
      {error&&<p role="alert" className="md:col-span-2 rounded bg-red-50 p-3 text-sm text-red-800">{error}</p>}{notice&&<p role="status" className="md:col-span-2 rounded bg-green-50 p-3 text-sm text-green-800">{notice}</p>}
      <div className="md:col-span-2 flex justify-end"><Button type="submit" disabled={busy||!city}>{busy?'Starting…':'Start Agent onboarding'}</Button></div>
    </form>}
  </section>;
}
