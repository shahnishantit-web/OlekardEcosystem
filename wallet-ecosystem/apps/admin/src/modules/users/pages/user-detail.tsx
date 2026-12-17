'use client';

import { Dialog } from '@/components/ui/Dialog';

import { useCallback, useEffect, useState } from 'react';
import Link from 'next/link';
import { useRouter } from 'next/navigation';
import { PageContainer } from '@/components/layout/PageContainer';
import { PageHeader } from '@/components/layout/PageHeader';
import { Card } from '@/components/ui/Card';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Loading } from '@/components/ui/Loading';
import { ErrorState } from '@/components/ui/ErrorState';
import { useAuth } from '@/lib/auth/context';
import { AdminAppClient } from '@/lib/api/admin-app-client';
import type { AdminUser, AdminUserAddress, AdminWallet, AdminTransaction, AdminRole } from '@/lib/api/admin-app-client';
import { generateIdempotencyKey } from '@/lib/utils/idempotency';

interface Props {
  userId: string;
}

interface ActionDialog {
  open: boolean;
  action: 'suspend' | 'reactivate';
  reason: string;
}

interface LocationOption {
  id: string;
  display_name: string;
  level: 'country' | 'state_province' | 'district' | 'city';
}
type AccountEntity = { account_type: 'ADMIN' | 'CUSTOMER'; status: string; provisioning_source: string; provisioned_by_identity_user_id: string | null };

const emptyAddress: AdminUserAddress = {
  line_1: '', line_2: '', postal_code: '', country_id: '', state_province_id: '',
  district_id: '', city_id: '', country_name: null, state_province_name: null,
  district_name: null, city_name: null,
};

function statusVariant(status: string): 'success' | 'error' | 'warning' | 'neutral' {
  if (status === 'active')    return 'success';
  if (status === 'suspended') return 'error';
  if (status === 'closed')    return 'neutral';
  return 'neutral';
}

function formatMinorUnits(amount: number, currency: string): string {
  return `${currency} ${(amount / 100).toLocaleString('en-US', { minimumFractionDigits: 2 })}`;
}

export function UserDetailPage({ userId }: Props) {
  const { authenticatedClient, hasPermission } = useAuth();
  const router = useRouter();

  const [user, setUser]             = useState<AdminUser | null>(null);
  const [accountEntity, setAccountEntity] = useState<AccountEntity | null>(null);
  const [wallets, setWallets]       = useState<AdminWallet[]>([]);
  const [transactions, setTxns]     = useState<AdminTransaction[]>([]);
  const [loading, setLoading]       = useState(false);
  const [walletsLoading, setWalletsLoading] = useState(false);
  const [txnsLoading, setTxnsLoading]       = useState(false);
  const [error, setError]           = useState<string | null>(null);
  const [actionLoading, setActionLoading]   = useState(false);
  const [successMsg, setSuccessMsg] = useState<string | null>(null);
  const [dialog, setDialog]         = useState<ActionDialog>({ open: false, action: 'suspend', reason: '' });
  const [roles, setRoles]           = useState<AdminRole[]>([]);
  const [rolesLoading, setRolesLoading] = useState(false);
  const [roleDialog, setRoleDialog] = useState<{ open: boolean; selectedRoleId: string }>({ open: false, selectedRoleId: '' });
  const [roleActionLoading, setRoleActionLoading] = useState(false);
  const [editingDetails, setEditingDetails] = useState(false);
  const [detailsSaving, setDetailsSaving] = useState(false);
  const [detailsError, setDetailsError] = useState<string | null>(null);
  const [addressVerifying, setAddressVerifying] = useState(false);
  const [addressVerificationEvidence, setAddressVerificationEvidence] = useState('');
  const [firstName, setFirstName] = useState('');
  const [lastName, setLastName] = useState('');
  const [address, setAddress] = useState<AdminUserAddress>(emptyAddress);
  const [countries, setCountries] = useState<LocationOption[]>([]);
  const [states, setStates] = useState<LocationOption[]>([]);
  const [districts, setDistricts] = useState<LocationOption[]>([]);
  const [cities, setCities] = useState<LocationOption[]>([]);
  const canManageCustomer = hasPermission('adminapp.users.write');
  const canVerifyCommunityAddress = hasPermission('community.funeral.manage');

  const fetchUser = useCallback(async () => {
    if (!authenticatedClient) return;
    setLoading(true);
    setError(null);
    try {
      const client = new AdminAppClient(authenticatedClient);
      const res = await client.getUser(userId);
      setUser(res.data);
      if (res.data.actor_type === 'CUSTOMER') {
        try { setAccountEntity((await authenticatedClient.get<AccountEntity>(`/v1/admin/customers/${userId}/account`)).data); }
        catch { setAccountEntity(null); }
      } else setAccountEntity(null);
      setFirstName(res.data.first_name ?? '');
      setLastName(res.data.last_name ?? '');
      setAddress(res.data.address ? { ...emptyAddress, ...res.data.address } : { ...emptyAddress });
    } catch {
      setError('Failed to load user.');
    } finally {
      setLoading(false);
    }
  }, [authenticatedClient, userId]);

  useEffect(() => {
    if (!authenticatedClient) return;
    void authenticatedClient.get<LocationOption[]>('/v1/identity/locations?level=country')
      .then(response => setCountries(response.data.filter(row => row.level === 'country')))
      .catch(() => setCountries([]));
  }, [authenticatedClient]);

  useEffect(() => {
    if (!authenticatedClient || !address.country_id) { setStates([]); return; }
    void authenticatedClient.get<LocationOption[]>(`/v1/identity/locations?parent_id=${encodeURIComponent(address.country_id)}`)
      .then(response => {
        const stateRows = response.data.filter(row => row.level === 'state_province');
        setStates(stateRows);
        if (stateRows.length === 0) setDistricts(response.data.filter(row => row.level === 'district'));
      })
      .catch(() => { setStates([]); setDistricts([]); });
  }, [authenticatedClient, address.country_id]);

  useEffect(() => {
    if (!authenticatedClient || !address.state_province_id) { setDistricts([]); return; }
    void authenticatedClient.get<LocationOption[]>(`/v1/identity/locations?parent_id=${encodeURIComponent(address.state_province_id)}`)
      .then(response => setDistricts(response.data.filter(row => row.level === 'district')))
      .catch(() => setDistricts([]));
  }, [authenticatedClient, address.state_province_id]);

  useEffect(() => {
    if (!authenticatedClient || !address.district_id) { setCities([]); return; }
    void authenticatedClient.get<LocationOption[]>(`/v1/identity/locations?parent_id=${encodeURIComponent(address.district_id)}`)
      .then(response => setCities(response.data.filter(row => row.level === 'city')))
      .catch(() => setCities([]));
  }, [authenticatedClient, address.district_id]);

  const fetchWallets = useCallback(async () => {
    if (!authenticatedClient) return;
    setWalletsLoading(true);
    try {
      const client = new AdminAppClient(authenticatedClient);
      const res = await client.listWallets({ user_id: userId, per_page: '10' });
      setWallets(res.data);
    } catch {
      // Non-fatal — wallet section shows empty gracefully
    } finally {
      setWalletsLoading(false);
    }
  }, [authenticatedClient, userId]);

  const fetchTransactions = useCallback(async () => {
    if (!authenticatedClient) return;
    setTxnsLoading(true);
    try {
      const client = new AdminAppClient(authenticatedClient);
      const res = await client.listTransactions({ user_id: userId, per_page: '10' });
      setTxns(res.data);
    } catch {
      // Non-fatal
    } finally {
      setTxnsLoading(false);
    }
  }, [authenticatedClient, userId]);

  const fetchRoles = useCallback(async () => {
    if (!authenticatedClient) return;
    setRolesLoading(true);
    try {
      const client = new AdminAppClient(authenticatedClient);
      setRoles(await client.listAllRoles());
    } catch {
      // Non-fatal
    } finally {
      setRolesLoading(false);
    }
  }, [authenticatedClient]);

  useEffect(() => {
    void fetchUser();
    void fetchWallets();
    void fetchTransactions();
    void fetchRoles();
  }, [fetchUser, fetchWallets, fetchTransactions, fetchRoles]);

  const openDialog = (action: 'suspend' | 'reactivate') => {
    setSuccessMsg(null);
    setError(null);
    setDialog({ open: true, action, reason: '' });
  };

  const closeDialog = () => setDialog(d => ({ ...d, open: false, reason: '' }));

  const handleConfirm = async () => {
    if (!authenticatedClient || !dialog.reason.trim()) return;
    setActionLoading(true);
    setError(null);
    try {
      const client = new AdminAppClient(authenticatedClient);
      await client.updateUserStatus(userId, dialog.action, dialog.reason.trim());
      setSuccessMsg(
        dialog.action === 'suspend'
          ? 'Suspension submitted for checker review.'
          : 'Reactivation submitted for checker review.',
      );
      closeDialog();
      void fetchUser();
    } catch {
      setError(`Failed to submit ${dialog.action}.`);
    } finally {
      setActionLoading(false);
    }
  };

  const changeAccountLifecycle = async () => {
    if (!authenticatedClient || !accountEntity) return;
    const status = accountEntity.status === 'active' ? 'suspended' : 'active';
    const reason = window.prompt(`Reason for setting the ${accountEntity.account_type} account to ${status}`);
    if (reason === null || reason.trim().length < 5) return;
    setActionLoading(true);
    try {
      await authenticatedClient.patch(`/v1/admin/customers/${userId}/account-lifecycle`, {
        status, reason: reason.trim(),
      }, { idempotencyKey: generateIdempotencyKey(`account-lifecycle-${userId}-${status}`) });
      setSuccessMsg(`${accountEntity.account_type} account ${status}.`);
      await fetchUser();
    } catch { setError('Failed to change account lifecycle.'); }
    finally { setActionLoading(false); }
  };

  const handleAssignRole = async () => {
    if (!authenticatedClient || !roleDialog.selectedRoleId) return;
    setRoleActionLoading(true);
    setError(null);
    try {
      const client = new AdminAppClient(authenticatedClient);
      const idemKey = generateIdempotencyKey(`assign-role-${userId}-${roleDialog.selectedRoleId}`);
      await client.assignUserRole(userId, roleDialog.selectedRoleId, idemKey);
      setSuccessMsg('Role assigned successfully. Event ADMIN_ROLE_ASSIGNED fired.');
      setRoleDialog({ open: false, selectedRoleId: '' });
    } catch {
      setError('Failed to assign role.');
    } finally {
      setRoleActionLoading(false);
    }
  };

  const handleSaveCustomerDetails = async () => {
    if (!authenticatedClient || !canManageCustomer) return;
    if (!firstName.trim() || !lastName.trim() || !address.line_1?.trim()
      || !address.country_id || (states.length > 0 && !address.state_province_id) || !address.district_id || !address.city_id) {
      setDetailsError('Enter the customer name and complete address hierarchy before saving.');
      return;
    }
    setDetailsSaving(true);
    setDetailsError(null);
    try {
      const response = await new AdminAppClient(authenticatedClient).updateCustomerProfile(userId, {
        first_name: firstName.trim(),
        last_name: lastName.trim(),
        address: {
          line_1: address.line_1.trim(),
          line_2: address.line_2?.trim() || null,
          postal_code: address.postal_code?.trim() || null,
          country_id: address.country_id,
          state_province_id: address.state_province_id || null,
          district_id: address.district_id,
          city_id: address.city_id,
        },
      });
      setSuccessMsg(`${response.data.profile_message} ${response.data.address.message}`);
      setEditingDetails(false);
      await fetchUser();
    } catch (e) {
      setDetailsError(e instanceof Error ? e.message : 'Failed to update customer details.');
    } finally {
      setDetailsSaving(false);
    }
  };

  const verifyCommunityAddress = async () => {
    if (!authenticatedClient || !address.city_id || !canVerifyCommunityAddress || addressVerificationEvidence.trim().length < 5) return;
    setAddressVerifying(true); setError(null); setSuccessMsg(null);
    try {
      await authenticatedClient.post(`/api/v1/community/funeral/admin/users/${userId}/address/verify`, { verification_method: 'admin_review', evidence_reference: addressVerificationEvidence.trim() }, { idempotencyKey: generateIdempotencyKey(`verify-address-${userId}`) });
      setSuccessMsg('Customer City/Town verified for Funeral Assistance community eligibility.');
      setAddressVerificationEvidence('');
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'Could not verify the customer address.');
    } finally { setAddressVerifying(false); }
  };

  return (
    <PageContainer>
      <PageHeader
        title="User Detail"
        actions={
          <Button variant="secondary" onClick={() => router.back()} aria-label="Back to user list">
            ← Back
          </Button>
        }
      />

      {loading && <Loading label="Loading user…" />}
      {!loading && error && <ErrorState message={error} onRetry={() => void fetchUser()} />}

      {successMsg && (
        <div role="status" className="mb-4 rounded bg-green-50 border border-green-200 px-4 py-3 text-sm text-green-800">
          {successMsg}
        </div>
      )}

      {!loading && !error && user && (
        <div className="space-y-6">
          {/* Profile + actions */}
          <Card className="p-6">
            <div className="flex items-start justify-between gap-4 flex-wrap mb-6">
              <div className="flex items-center gap-3">
                <div
                  className="w-12 h-12 rounded-full bg-ok-surface flex items-center justify-center text-xl font-semibold text-text-secondary"
                  aria-hidden="true"
                >
                  {user.full_name?.[0] ?? user.email?.[0] ?? '?'}
                </div>
                <div>
                  <h2 className="text-base font-semibold text-text-primary">{user.full_name || user.email}</h2>
                  <p className="text-sm text-text-secondary">{user.email}</p>
                </div>
              </div>
              <Badge
                label={user.status.toUpperCase()}
                variant={statusVariant(user.status)}
                aria-label={`Account status: ${user.status}`}
              />
            </div>

            {accountEntity && <section aria-label="Account entity lifecycle" className="mb-5 rounded border border-border p-3">
              <div className="flex flex-wrap items-center justify-between gap-3">
                <div>
                  <h3 className="font-semibold">{accountEntity.account_type} account</h3>
                  <p className="text-sm text-text-secondary">Lifecycle: {accountEntity.status} · provisioned through {accountEntity.provisioning_source}</p>
                </div>
                <div className="flex flex-wrap gap-2">
                  {accountEntity.status !== 'pending_verification' && hasPermission('admin.user.deactivate') && <Button variant={accountEntity.status === 'active' ? 'danger' : 'secondary'} onClick={() => void changeAccountLifecycle()} disabled={actionLoading || (accountEntity.account_type === 'ADMIN' && accountEntity.status === 'suspended')}>{accountEntity.status === 'active' ? 'Suspend account entity' : 'Activate account entity'}</Button>}
                </div>
              </div>
            </section>}

            <dl className="grid grid-cols-2 gap-4">
              <div>
                <dt className="text-xs font-semibold uppercase text-text-secondary">First name</dt>
                <dd className="mt-1 text-sm text-text-primary">{user.first_name || '—'}</dd>
              </div>
              <div>
                <dt className="text-xs font-semibold uppercase text-text-secondary">Last name</dt>
                <dd className="mt-1 text-sm text-text-primary">{user.last_name || '—'}</dd>
              </div>
              <div>
                <dt className="text-xs font-semibold uppercase text-text-secondary">Phone</dt>
                <dd className="mt-1 text-sm text-text-primary">{user.phone_number || '—'}</dd>
              </div>
              <div>
                <dt className="text-xs font-semibold uppercase text-text-secondary">KYC Tier</dt>
                <dd className="mt-1 text-sm text-text-primary">Tier {user.kyc_tier}</dd>
              </div>
              <div>
                <dt className="text-xs font-semibold uppercase text-text-secondary">Wallets</dt>
                <dd className="mt-1 text-sm text-text-primary">{user.wallet_count}</dd>
              </div>
              <div>
                <dt className="text-xs font-semibold uppercase text-text-secondary">Joined</dt>
                <dd className="mt-1 text-sm text-text-primary">{new Date(user.created_at).toLocaleDateString()}</dd>
              </div>
            </dl>

            <section className="mt-6 border-t border-ok-border pt-5" aria-label="Customer address">
              <div className="mb-3 flex items-center justify-between gap-3">
                <div>
                  <h3 className="text-sm font-semibold text-text-primary">Address</h3>
                  {!editingDetails && user.address && <p className="mt-1 text-sm text-text-secondary">
                    {[user.address.line_1, user.address.line_2, user.address.city_name, user.address.district_name, user.address.state_province_name, user.address.country_name, user.address.postal_code].filter(Boolean).join(', ')}
                  </p>}
                  {!editingDetails && user.address && <p className="mt-1 text-xs text-text-secondary">City verification: {user.address.verified_at ? `verified by Admin on ${new Date(user.address.verified_at).toLocaleString()} · evidence ${user.address.verification_evidence_reference ?? 'not recorded'}` : 'pending review'}</p>}
                  {!editingDetails && !user.address && <p className="mt-1 text-sm text-text-secondary">No address has been recorded.</p>}
                  {!editingDetails && user.address && <p className="mt-1 text-xs text-text-secondary">Funeral Assistance eligibility requires an authorized Admin to verify this City/Town.</p>}
                </div>
                {canManageCustomer && !editingDetails && <Button variant="secondary" size="sm" onClick={() => { setDetailsError(null); setEditingDetails(true); }}>
                  Edit Customer Details
                </Button>}
              </div>
              {!editingDetails && user.address?.city_id && <div className="mt-3 grid gap-2 rounded border border-ok-border p-3 md:grid-cols-[1fr_auto]"><label className="text-sm text-text-secondary">Manual POC review evidence reference<input value={addressVerificationEvidence} onChange={event => setAddressVerificationEvidence(event.target.value)} maxLength={255} placeholder="Customer-provided document or review reference" className="mt-1 w-full rounded border border-ok-border px-3 py-2 text-sm text-text-primary" /></label><Button variant="secondary" size="sm" onClick={() => void verifyCommunityAddress()} disabled={!canVerifyCommunityAddress || addressVerifying || addressVerificationEvidence.trim().length < 5}>{addressVerifying ? 'Verifying…' : 'Verify City/Town'}</Button><p className="text-xs text-text-secondary md:col-span-2">Record the evidence checked. A changed address requires new verification. POC review is a staff decision and does not query an external registry.</p></div>}

              {editingDetails && <div className="space-y-4 rounded border border-ok-border p-4">
                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                  <label className="text-sm font-medium text-text-secondary">First name
                    <input value={firstName} onChange={e => setFirstName(e.target.value)} maxLength={100} className="mt-1 w-full rounded border border-ok-border px-3 py-2 text-sm text-text-primary" />
                  </label>
                  <label className="text-sm font-medium text-text-secondary">Last name
                    <input value={lastName} onChange={e => setLastName(e.target.value)} maxLength={100} className="mt-1 w-full rounded border border-ok-border px-3 py-2 text-sm text-text-primary" />
                  </label>
                  <label className="text-sm font-medium text-text-secondary sm:col-span-2">Address line
                    <input value={address.line_1 ?? ''} onChange={e => setAddress(current => ({ ...current, line_1: e.target.value }))} maxLength={255} className="mt-1 w-full rounded border border-ok-border px-3 py-2 text-sm text-text-primary" />
                  </label>
                  <label className="text-sm font-medium text-text-secondary sm:col-span-2">Address line 2
                    <input value={address.line_2 ?? ''} onChange={e => setAddress(current => ({ ...current, line_2: e.target.value }))} maxLength={255} className="mt-1 w-full rounded border border-ok-border px-3 py-2 text-sm text-text-primary" />
                  </label>
                  <label className="text-sm font-medium text-text-secondary">Country
                    <select value={address.country_id} onChange={e => setAddress(current => ({ ...current, country_id: e.target.value, state_province_id: '', district_id: '', city_id: '' }))} className="mt-1 w-full rounded border border-ok-border px-3 py-2 text-sm text-text-primary">
                      <option value="">Select country</option>
                      {address.country_id && !countries.some(row => row.id === address.country_id) && <option value={address.country_id}>{address.country_name ?? 'Current country'}</option>}
                      {countries.map(row => <option key={row.id} value={row.id}>{row.display_name}</option>)}
                    </select>
                  </label>
                  {states.length > 0 && <label className="text-sm font-medium text-text-secondary">State / Province
                    <select value={address.state_province_id ?? ''} onChange={e => setAddress(current => ({ ...current, state_province_id: e.target.value || null, district_id: '', city_id: '' }))} disabled={!address.country_id} className="mt-1 w-full rounded border border-ok-border px-3 py-2 text-sm text-text-primary disabled:opacity-60">
                      <option value="">Select state / province</option>
                      {address.state_province_id && !states.some(row => row.id === address.state_province_id) && <option value={address.state_province_id}>{address.state_province_name ?? 'Current state / province'}</option>}
                      {states.map(row => <option key={row.id} value={row.id}>{row.display_name}</option>)}
                    </select>
                  </label>}
                  <label className="text-sm font-medium text-text-secondary">District
                    <select value={address.district_id} onChange={e => setAddress(current => ({ ...current, district_id: e.target.value, city_id: '' }))} disabled={!address.country_id || (states.length > 0 && !address.state_province_id)} className="mt-1 w-full rounded border border-ok-border px-3 py-2 text-sm text-text-primary disabled:opacity-60">
                      <option value="">Select district</option>
                      {address.district_id && !districts.some(row => row.id === address.district_id) && <option value={address.district_id}>{address.district_name ?? 'Current district'}</option>}
                      {districts.map(row => <option key={row.id} value={row.id}>{row.display_name}</option>)}
                    </select>
                  </label>
                  <label className="text-sm font-medium text-text-secondary">City / Locality
                    <select value={address.city_id} onChange={e => setAddress(current => ({ ...current, city_id: e.target.value }))} disabled={!address.district_id} className="mt-1 w-full rounded border border-ok-border px-3 py-2 text-sm text-text-primary disabled:opacity-60">
                      <option value="">Select city / locality</option>
                      {address.city_id && !cities.some(row => row.id === address.city_id) && <option value={address.city_id}>{address.city_name ?? 'Current city / locality'}</option>}
                      {cities.map(row => <option key={row.id} value={row.id}>{row.display_name}</option>)}
                    </select>
                  </label>
                  <label className="text-sm font-medium text-text-secondary">Postal code
                    <input value={address.postal_code ?? ''} onChange={e => setAddress(current => ({ ...current, postal_code: e.target.value }))} maxLength={32} className="mt-1 w-full rounded border border-ok-border px-3 py-2 text-sm text-text-primary" />
                  </label>
                </div>
                {detailsError && <p role="alert" className="text-sm text-red-700">{detailsError}</p>}
                <div className="flex justify-end gap-2">
                  <Button variant="secondary" onClick={() => { setEditingDetails(false); setDetailsError(null); setFirstName(user.first_name ?? ''); setLastName(user.last_name ?? ''); setAddress(user.address ? { ...emptyAddress, ...user.address } : { ...emptyAddress }); }} disabled={detailsSaving}>Cancel</Button>
                  <Button variant="primary" onClick={() => void handleSaveCustomerDetails()} disabled={detailsSaving}>
                    {detailsSaving ? 'Saving…' : 'Save Customer Details'}
                  </Button>
                </div>
              </div>}
            </section>

            {/* Action buttons */}
            <div className="flex gap-3 mt-6">
              <span title={user.status === 'suspended' ? 'User is already suspended' : undefined}>
                <Button
                  variant="danger"
                  onClick={() => openDialog('suspend')}
                  disabled={actionLoading || user.status !== 'active'}
                  aria-label="Suspend this user"
                  aria-disabled={user.status !== 'active'}
                >
                  Suspend
                </Button>
              </span>
              {user.status === 'suspended' && (
                <Button
                  variant="primary"
                  onClick={() => openDialog('reactivate')}
                  disabled={actionLoading}
                  aria-label="Reactivate this user"
                >
                  Reactivate
                </Button>
              )}
            </div>
          </Card>

          {/* Wallet balances */}
          <section aria-label="Wallet balances">
            <div className="flex items-center justify-between mb-3">
              <h3 className="text-sm font-semibold text-text-primary">Wallets</h3>
              <Link
                href={`/wallets?user_id=${userId}`}
                className="text-xs text-ok-primary hover:underline"
              >
                View all →
              </Link>
            </div>
            {walletsLoading && <Loading label="Loading wallets…" />}
            {!walletsLoading && wallets.length === 0 && (
              <p className="text-sm text-text-secondary">No wallets found.</p>
            )}
            {!walletsLoading && wallets.length > 0 && (
              <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                {wallets.map(w => (
                  <Card key={w.id} as="div" className="p-4">
                    <div className="flex items-center justify-between mb-2">
                      <span className="text-xs font-semibold uppercase text-text-secondary">{w.currency}</span>
                      <Badge
                        label={w.status}
                        variant={w.status === 'active' ? 'success' : w.frozen_at ? 'warning' : 'neutral'}
                      />
                    </div>
                    <p className="text-xl font-bold tabular-nums text-text-primary">
                      {formatMinorUnits(w.balance_minor_units, w.currency)}
                    </p>
                  </Card>
                ))}
              </div>
            )}
          </section>

          {/* Recent transactions */}
          <section aria-label="Recent transactions">
            <div className="flex items-center justify-between mb-3">
              <h3 className="text-sm font-semibold text-text-primary">Recent Transactions</h3>
              <Link
                href={`/transactions?user_id=${userId}`}
                className="text-xs text-ok-primary hover:underline"
              >
                View all →
              </Link>
            </div>
            {txnsLoading && <Loading label="Loading transactions…" />}
            {!txnsLoading && transactions.length === 0 && (
              <p className="text-sm text-text-secondary">No transactions found.</p>
            )}
            {!txnsLoading && transactions.length > 0 && (
              <div className="overflow-x-auto rounded border border-ok-border">
                <table className="min-w-full" aria-label="Recent transactions">
                  <thead className="bg-ok-surface">
                    <tr>
                      {['Type', 'Amount', 'Status', 'Date'].map(h => (
                        <th key={h} className="py-2 px-4 text-left text-xs font-semibold text-text-secondary uppercase tracking-wider">
                          {h}
                        </th>
                      ))}
                    </tr>
                  </thead>
                  <tbody>
                    {transactions.slice(0, 10).map(tx => (
                      <tr key={tx.id} className="border-b border-ok-border">
                        <td className="py-2 px-4 text-sm text-text-primary capitalize">{tx.type}</td>
                        <td className="py-2 px-4 text-sm tabular-nums text-text-primary">
                          {formatMinorUnits(tx.amount_minor_units, tx.currency)}
                        </td>
                        <td className="py-2 px-4">
                          <Badge
                            label={tx.status}
                            variant={
                              tx.status === 'completed' ? 'success'
                              : tx.status === 'failed'    ? 'error'
                              : 'warning'
                            }
                          />
                        </td>
                        <td className="py-2 px-4 text-sm text-text-secondary">
                          {new Date(tx.created_at).toLocaleDateString()}
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </section>

          {/* KYC status */}
          <section aria-label="KYC status">
            <div className="flex items-center justify-between mb-3">
              <h3 className="text-sm font-semibold text-text-primary">KYC</h3>
              <Link href={`/kyc?user_id=${userId}`} className="text-xs text-ok-primary hover:underline">
                View all →
              </Link>
            </div>
            <Card as="div" className="p-4">
              <dl className="flex gap-6">
                <div>
                  <dt className="text-xs font-semibold uppercase text-text-secondary">Tier</dt>
                  <dd className="mt-1 text-sm text-text-primary">Tier {user.kyc_tier}</dd>
                </div>
                <div>
                  <dt className="text-xs font-semibold uppercase text-text-secondary">Actor type</dt>
                  <dd className="mt-1 text-sm text-text-primary capitalize">{user.actor_type}</dd>
                </div>
              </dl>
            </Card>
          </section>

          {/* Role assignment */}
          <section aria-label="Role assignment">
            <div className="flex items-center justify-between mb-3">
              <h3 className="text-sm font-semibold text-text-primary">Roles</h3>
              <Button
                variant="secondary"
                size="sm"
                onClick={() => setRoleDialog({ open: true, selectedRoleId: '' })}
                aria-label="Edit roles for this user"
              >
                Edit Roles
              </Button>
            </div>
            <Card as="div" className="p-4">
              {rolesLoading && <p className="text-sm text-text-secondary">Loading roles…</p>}
              {!rolesLoading && (
                <p className="text-sm text-text-secondary">
                  Use <strong>Edit Roles</strong> to assign a role to this user.
                </p>
              )}
            </Card>
          </section>

          {/* Devices + sessions links */}
          <section aria-label="Devices and sessions">
            <h3 className="text-sm font-semibold text-text-primary mb-3">Devices &amp; Sessions</h3>
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <Link
                href={`/devices?user_id=${userId}`}
                className="flex items-center justify-between rounded-lg border border-ok-border px-4 py-3 text-sm text-text-primary hover:bg-ok-hover-bg transition-colors"
                aria-label="View enrolled devices"
              >
                <span>Enrolled Devices</span>
                <span className="text-text-secondary" aria-hidden="true">→</span>
              </Link>
              <Link
                href={`/sessions?user_id=${userId}`}
                className="flex items-center justify-between rounded-lg border border-ok-border px-4 py-3 text-sm text-text-primary hover:bg-ok-hover-bg transition-colors"
                aria-label="View active sessions"
              >
                <span>Active Sessions</span>
                <span className="text-text-secondary" aria-hidden="true">→</span>
              </Link>
            </div>
          </section>
        </div>
      )}

      {/* Assign Role dialog */}
      {roleDialog.open && (
        <Dialog open showCloseButton={false} onClose={() => setRoleDialog({ open: false, selectedRoleId: '' })} overlayClassName="fixed inset-0 z-50 flex items-center justify-center bg-black/40" className="bg-white rounded-lg shadow-xl max-w-md w-full mx-4 p-6" labelledBy="assign-role-title">
            <h2 id="assign-role-title" className="text-lg font-semibold text-text-primary mb-4">
              Assign Role
            </h2>
            <p className="text-sm text-text-secondary mb-4">
              Select a role to assign to this user. This action fires <code>ADMIN_ROLE_ASSIGNED</code>.
            </p>
            <div className="mb-4">
              <label htmlFor="role-select" className="block text-sm font-medium text-text-secondary mb-1">
                Role <span aria-hidden="true">*</span>
              </label>
              <select
                id="role-select"
                value={roleDialog.selectedRoleId}
                onChange={e => setRoleDialog(d => ({ ...d, selectedRoleId: e.target.value }))}
                className="w-full rounded border border-ok-border px-3 py-2 text-sm focus:outline-none focus:border-ok-primary"
              >
                <option value="">— Select a role —</option>
                {roles.map(r => (
                  <option key={r.role_id} value={r.role_id}>{r.role_name}</option>
                ))}
              </select>
            </div>
            <div className="flex justify-end gap-3">
              <Button
                variant="secondary"
                onClick={() => setRoleDialog({ open: false, selectedRoleId: '' })}
                disabled={roleActionLoading}
              >
                Cancel
              </Button>
              <Button
                variant="primary"
                onClick={() => void handleAssignRole()}
                disabled={!roleDialog.selectedRoleId || roleActionLoading}
                loading={roleActionLoading}
                aria-label="Confirm role assignment"
              >
                Assign Role
              </Button>
            </div>
          </Dialog>
      )}

      {/* Suspend / Reactivate dialog */}
      {dialog.open && (
        <Dialog open showCloseButton={false} onClose={closeDialog} overlayClassName="fixed inset-0 z-50 flex items-center justify-center bg-black/40" className="bg-white rounded-lg shadow-xl max-w-md w-full mx-4 p-6" labelledBy="confirm-dialog-title">
            <h2 id="confirm-dialog-title" className="text-lg font-semibold text-text-primary mb-4">
              {dialog.action === 'suspend' ? 'Suspend User' : 'Reactivate User'}
            </h2>
            <p className="text-sm text-text-secondary mb-4">
              {dialog.action === 'suspend'
                ? "This action will suspend the user's account and submit for checker approval."
                : "This action will reactivate the user's account and submit for checker approval."}
            </p>
            <div className="mb-4">
              <label htmlFor="action-reason" className="block text-sm font-medium text-text-secondary mb-1">
                Reason <span aria-hidden="true">*</span>
              </label>
              <textarea
                id="action-reason"
                value={dialog.reason}
                onChange={e => setDialog(d => ({ ...d, reason: e.target.value }))}
                rows={3}
                className="w-full rounded border border-ok-border px-3 py-2 text-sm focus:outline-none focus:border-ok-primary"
                placeholder="Enter reason…"
              />
            </div>
            <div className="flex justify-end gap-3">
              <Button variant="secondary" onClick={closeDialog} disabled={actionLoading}>
                Cancel
              </Button>
              <Button
                variant={dialog.action === 'suspend' ? 'danger' : 'primary'}
                onClick={() => void handleConfirm()}
                disabled={!dialog.reason.trim() || actionLoading}
                loading={actionLoading}
                aria-label={dialog.action === 'suspend' ? 'Confirm suspension' : 'Confirm reactivation'}
              >
                {dialog.action === 'suspend' ? 'Suspend' : 'Reactivate'}
              </Button>
            </div>
          </Dialog>
      )}
    </PageContainer>
  );
}
