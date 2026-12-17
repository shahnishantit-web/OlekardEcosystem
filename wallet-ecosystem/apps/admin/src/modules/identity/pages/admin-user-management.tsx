'use client';

import { useCallback, useEffect, useState } from 'react';
import { PageContainer } from '@/components/layout/PageContainer';
import { PageHeader } from '@/components/layout/PageHeader';
import { Card } from '@/components/ui/Card';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Dialog } from '@/components/ui/Dialog';
import { Empty } from '@/components/ui/Empty';
import { ErrorState } from '@/components/ui/ErrorState';
import { Input } from '@/components/ui/Input';
import { Loading } from '@/components/ui/Loading';
import { Select } from '@/components/ui/Select';
import { useAuth } from '@/lib/auth/context';
interface IdentityRole {
  id: string;
  slug: string;
  display_name: string;
}

interface AdminAccount {
  id: string;
  email: string;
  status: 'active' | 'inactive' | string;
  provisioning_source?: string;
  identity_status?: string;
  actor_type: 'ADMIN' | string;
  default_role_id: string | null;
  last_login_at: string | null;
  created_at: string;
}

interface AdminAccountsResponse {
  success: boolean;
  data: AdminAccount[];
  meta: { total: number; page: number; per_page: number; pages: number };
}

export function AdminUserManagementPage() {
  const { authenticatedClient, hasPermission, user } = useAuth();
  const [accounts, setAccounts] = useState<AdminAccount[]>([]);
  const [roles, setRoles] = useState<IdentityRole[]>([]);
  const [total, setTotal] = useState(0);
  const [statusFilter, setStatusFilter] = useState('');
  const [loading, setLoading] = useState(true);
  const [busyId, setBusyId] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const [createOpen, setCreateOpen] = useState(false);
  const [canReadRoles, setCanReadRoles] = useState(false);
  const [form, setForm] = useState({ email: '', password: '', roleId: '' });
  const [roleAccount, setRoleAccount] = useState<AdminAccount | null>(null);
  const [assignedRoles, setAssignedRoles] = useState<{ default_role: IdentityRole | null; additional_roles: IdentityRole[] } | null>(null);
  const [roleToAssign, setRoleToAssign] = useState('');

  const canRead = hasPermission('admin.user.read');
  const canCreate = hasPermission('admin.user.create');
  const canDeactivate = hasPermission('admin.user.deactivate');
  const canAssignRole = hasPermission('admin.role.assign');

  const load = useCallback(async () => {
    if (authenticatedClient === null || !canRead) return;
    setLoading(true);
    setError(null);
    try {
      const query = new URLSearchParams({ page: '1', per_page: '100' });
      if (statusFilter !== '') query.set('status', statusFilter);
      const [usersResponse, rolesResponse] = await Promise.all([
        authenticatedClient.get<AdminAccountsResponse>(`/v1/admin/users?${query.toString()}`),
        hasPermission('admin.role.read')
        ? authenticatedClient.get<IdentityRole[]>('/v1/admin/roles?page=1&per_page=100')
          : Promise.resolve(null),
      ]);
      const usersPayload = usersResponse as unknown as AdminAccountsResponse;
      setAccounts(Array.isArray(usersPayload.data) ? usersPayload.data : []);
      setTotal(usersPayload.meta?.total ?? 0);
      if (rolesResponse !== null) {
        setRoles(Array.isArray(rolesResponse.data) ? rolesResponse.data : []);
        setCanReadRoles(true);
      } else {
        setCanReadRoles(false);
        setRoles([]);
      }
    } catch {
      setError('Could not load Admin accounts. Check your access and try again.');
    } finally {
      setLoading(false);
    }
  }, [authenticatedClient, canRead, hasPermission, statusFilter]);

  useEffect(() => { void load(); }, [load]);

  const createAccount = async (event: React.FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    if (authenticatedClient === null || form.roleId === '') return;
    setBusyId('create');
    setError(null);
    setNotice(null);
    try {
      await authenticatedClient.post('/v1/admin/users', {
        email: form.email.trim(),
        password: form.password,
        role_id: form.roleId,
      }, { idempotencyKey: crypto.randomUUID() });
      setCreateOpen(false);
      setForm({ email: '', password: '', roleId: '' });
      setNotice('Admin account created with the selected role.');
      await load();
    } catch {
      setError('Could not create the Admin account. Check the email, password policy, and selected role.');
    } finally {
      setBusyId(null);
    }
  };

  const changeStatus = async (account: AdminAccount, status: 'active' | 'inactive') => {
    if (authenticatedClient === null) return;
    setBusyId(account.id);
    setError(null);
    setNotice(null);
    try {
      const response = await authenticatedClient.patch<{ sessions_revoked?: number }>(
        `/v1/admin/users/${encodeURIComponent(account.id)}/status`,
        { status },
        { idempotencyKey: crypto.randomUUID() },
      );
      const data = response.data as { sessions_revoked?: number };
      setNotice(status === 'inactive'
        ? `Admin account deactivated. ${data.sessions_revoked ?? 0} active session(s) revoked.`
        : 'Admin account reactivated. The user must sign in again.');
      await load();
    } catch {
      setError(account.id === user?.id && status === 'inactive'
        ? 'You cannot deactivate your own Admin account.'
        : 'Could not update this Admin account status. Please retry.');
    } finally {
      setBusyId(null);
    }
  };

  const verifyLegacyAccount = async (account: AdminAccount) => {
    if (authenticatedClient === null) return;
    const reason = window.prompt('Enter the verification evidence or reason (at least 5 characters).');
    if (reason === null || reason.trim().length < 5) return;
    setBusyId(account.id);
    setError(null);
    setNotice(null);
    try {
      await authenticatedClient.post(`/v1/admin/users/${encodeURIComponent(account.id)}/account/verify`,
        { reason: reason.trim() }, { idempotencyKey: crypto.randomUUID() });
      setNotice('Legacy Admin account verified and activated.');
      await load();
    } catch {
      setError('Could not verify this legacy Admin account. Confirm the account is active and that another Admin is performing the review.');
    } finally {
      setBusyId(null);
    }
  };

  const assignRole = async (account: AdminAccount, roleId: string) => {
    if (authenticatedClient === null || roleId === '') return;
    setBusyId(account.id);
    setError(null);
    setNotice(null);
    try {
      await authenticatedClient.post(`/v1/admin/users/${encodeURIComponent(account.id)}/roles`,
        { role_id: roleId }, { idempotencyKey: crypto.randomUUID() });
      setNotice('Role assigned to Admin account.');
      await load();
    } catch {
      setError('Could not assign the role. It may already be assigned.');
    } finally {
      setBusyId(null);
    }
  };

  const manageRoles = async (account: AdminAccount) => {
    if (authenticatedClient === null || !canReadRoles) return;
    setBusyId(account.id);
    setError(null);
    try {
      const response = await authenticatedClient.get<{ default_role: IdentityRole | null; additional_roles: IdentityRole[] }>(`/v1/admin/users/${encodeURIComponent(account.id)}/roles`);
      setRoleAccount(account);
      setAssignedRoles({ default_role: response.data.default_role, additional_roles: response.data.additional_roles ?? [] });
      setRoleToAssign('');
    } catch {
      setError(`Could not load roles for ${account.email}.`);
    } finally {
      setBusyId(null);
    }
  };

  if (!canRead) {
    return <PageContainer><PageHeader title="Admin Users" description="Manage back-office Admin panel accounts." /><Card><Empty title="Access not granted" description="Your account needs the admin.user.read permission to manage Admin panel users." /></Card></PageContainer>;
  }

  return (
    <PageContainer>
      <PageHeader
        title="Admin Users"
        description="Manage back-office accounts that can sign in to the Admin panel. Customer and Agent accounts are managed in their own sections."
          actions={canCreate && canReadRoles ? <Button onClick={() => { setError(null); setNotice(null); setCreateOpen(true); }}>Add Admin user</Button> : undefined}
      />
      {error !== null && <div role="alert" className="mb-4"><ErrorState message={error} onRetry={() => void load()} /></div>}
      {notice !== null && <div role="status" className="mb-4 rounded border border-ok-success-border bg-ok-success-bg px-4 py-3 text-sm text-ok-success-fg">{notice}</div>}
      <Card className="mb-4">
        <div className="flex flex-wrap items-end justify-between gap-3">
          <p className="text-sm text-text-secondary">{total} Admin account(s)</p>
          <Select aria-label="Filter Admin users by status" value={statusFilter} onChange={event => setStatusFilter(event.target.value)} options={[
            { value: '', label: 'All statuses' }, { value: 'active', label: 'Active' }, { value: 'pending_verification', label: 'Pending verification' }, { value: 'inactive', label: 'Inactive' },
          ]} />
        </div>
      </Card>
      {loading ? <Loading label="Loading Admin accounts" /> : error !== null ? null : accounts.length === 0 ? (
        <Card><Empty title="No Admin accounts found" description="Try another status filter or create an Admin account if you have permission." /></Card>
      ) : (
        <Card className="overflow-x-auto p-0">
          <table className="min-w-full" aria-label="Admin panel users">
            <thead><tr className="border-b border-ok-border text-left text-xs uppercase text-text-secondary">{['Email', 'Status', 'Default role', 'Last sign-in', 'Created', 'Actions'].map(label => <th key={label} className="px-4 py-3">{label}</th>)}</tr></thead>
            <tbody>{accounts.map(account => {
              const role = roles.find(item => item.id === account.default_role_id);
              const self = account.id === user?.id;
              return <tr key={account.id} className="border-b border-ok-border last:border-0">
                <td className="px-4 py-3 text-sm font-medium text-text-primary">{account.email}</td>
                <td className="px-4 py-3"><Badge label={account.status.toUpperCase()} variant={account.status === 'active' ? 'success' : 'neutral'} /></td>
                <td className="px-4 py-3 text-sm text-text-secondary">{role?.display_name ?? '—'}</td>
                <td className="px-4 py-3 text-sm text-text-secondary">{account.last_login_at === null ? 'Never' : new Date(account.last_login_at).toLocaleString()}</td>
                <td className="px-4 py-3 text-sm text-text-secondary">{new Date(account.created_at).toLocaleDateString()}</td>
                <td className="px-4 py-3"><div className="flex flex-wrap items-center gap-2">
                  {canReadRoles && <Button variant="secondary" disabled={busyId === account.id} onClick={() => void manageRoles(account)}>Manage roles</Button>}
                  {canCreate && account.status === 'pending_verification' && <Button variant="secondary" loading={busyId === account.id} onClick={() => void verifyLegacyAccount(account)}>Verify legacy account</Button>}
                  {canDeactivate && !self && <Button variant={account.status === 'active' ? 'danger' : 'secondary'} loading={busyId === account.id} onClick={() => void changeStatus(account, account.status === 'active' ? 'inactive' : 'active')}>{account.status === 'active' ? 'Deactivate' : 'Reactivate'}</Button>}
                </div></td>
              </tr>;
            })}</tbody>
          </table>
        </Card>
      )}
      <Dialog open={createOpen} onClose={() => setCreateOpen(false)} title="Add Admin user" overlayClassName="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4" className="w-[min(100%,34rem)] rounded-xl bg-ok-surface p-6 shadow-xl">
        <form onSubmit={event => void createAccount(event)} className="mt-4 w-[min(100%,32rem)] space-y-4">
          <p className="text-sm text-text-secondary">This creates a back-office account. Share the temporary password securely; it will not be shown again.</p>
          <Input label="Email" type="email" autoComplete="email" required maxLength={255} value={form.email} onChange={event => setForm(current => ({ ...current, email: event.target.value }))} />
          <Input label="Temporary password" type="password" autoComplete="new-password" required minLength={8} value={form.password} onChange={event => setForm(current => ({ ...current, password: event.target.value }))} hint="Must satisfy the configured password policy." />
          {canReadRoles ? <Select label="Admin role" required value={form.roleId} onChange={event => setForm(current => ({ ...current, roleId: event.target.value }))} placeholder="Choose a role" options={roles.map(role => ({ value: role.id, label: `${role.display_name}${role.slug.toLowerCase() === 'admin' ? ' — full Admin access' : ''}` }))} /> : <p role="alert" className="text-sm text-error-primary">Role list access is required before creating an Admin account.</p>}
          <div className="flex justify-end gap-2 pt-2"><Button type="button" variant="secondary" onClick={() => setCreateOpen(false)}>Cancel</Button><Button type="submit" loading={busyId === 'create'} disabled={!canReadRoles || roles.length === 0 || form.roleId === ''}>Create Admin user</Button></div>
        </form>
      </Dialog>
      <Dialog open={roleAccount !== null} onClose={() => { setRoleAccount(null); setAssignedRoles(null); }} title={`Manage roles${roleAccount === null ? '' : ` — ${roleAccount.email}`}`} overlayClassName="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4" className="w-[min(100%,34rem)] rounded-xl bg-ok-surface p-6 shadow-xl">
        {roleAccount !== null && assignedRoles !== null && <div className="mt-4 space-y-4">
          <p className="text-sm text-text-secondary">Default role: {assignedRoles.default_role?.display_name ?? 'None'}. The default role cannot be removed here.</p>
          <ul className="space-y-2" aria-label="Additional Admin roles">
            {assignedRoles.additional_roles.length === 0 ? <li className="text-sm text-text-secondary">No additional roles assigned.</li> : assignedRoles.additional_roles.map(role => <li key={role.id} className="flex items-center justify-between gap-3 rounded border border-ok-border px-3 py-2 text-sm"><span>{role.display_name}</span>{canAssignRole && <Button variant="danger" loading={busyId === roleAccount.id} onClick={async () => { if (authenticatedClient === null) return; setBusyId(roleAccount.id); try { await authenticatedClient.delete(`/v1/admin/users/${encodeURIComponent(roleAccount.id)}/roles/${encodeURIComponent(role.id)}`, { idempotencyKey: crypto.randomUUID() }); const next = await authenticatedClient.get<{ default_role: IdentityRole | null; additional_roles: IdentityRole[] }>(`/v1/admin/users/${encodeURIComponent(roleAccount.id)}/roles`); setAssignedRoles({ default_role: next.data.default_role, additional_roles: next.data.additional_roles ?? [] }); setNotice('Role removed.'); } catch { setError('Could not remove the role.'); } finally { setBusyId(null); } }}>Remove</Button>}</li>)}
          </ul>
          {canAssignRole && <div className="flex items-end gap-2"><Select label="Add role" value={roleToAssign} onChange={event => setRoleToAssign(event.target.value)} placeholder="Choose a role" options={roles.filter(role => role.id !== assignedRoles.default_role?.id && !assignedRoles.additional_roles.some(assigned => assigned.id === role.id)).map(role => ({ value: role.id, label: role.display_name }))} /><Button disabled={roleToAssign === '' || busyId === roleAccount.id} loading={busyId === roleAccount.id} onClick={async () => { await assignRole(roleAccount, roleToAssign); const next = await authenticatedClient?.get<{ default_role: IdentityRole | null; additional_roles: IdentityRole[] }>(`/v1/admin/users/${encodeURIComponent(roleAccount.id)}/roles`); if (next !== undefined) setAssignedRoles({ default_role: next.data.default_role, additional_roles: next.data.additional_roles ?? [] }); }}>Assign role</Button></div>}
          <div className="flex justify-end"><Button variant="secondary" onClick={() => { setRoleAccount(null); setAssignedRoles(null); }}>Done</Button></div>
        </div>}
      </Dialog>
    </PageContainer>
  );
}
