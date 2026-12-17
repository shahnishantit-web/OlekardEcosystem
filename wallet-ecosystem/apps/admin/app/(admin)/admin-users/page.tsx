import type { Metadata } from 'next';
import { AdminUserManagementPage } from '@/src/modules/identity/pages/admin-user-management';

export const metadata: Metadata = {
  title: 'Admin Users — OleKard Admin',
};

export default function AdminUsersRoute() {
  return <AdminUserManagementPage />;
}
