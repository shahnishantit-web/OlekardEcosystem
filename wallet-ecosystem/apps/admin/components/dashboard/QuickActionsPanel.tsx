'use client';

import Link from 'next/link';
import {
  Users,
  ClipboardList,
  UserCheck,
  ArrowLeftRight,
  RefreshCw,
  Percent,
  ArrowRight,
  CalendarDays,
  Building2,
  HeartHandshake,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useAuth } from '@/lib/auth/context';

interface QuickAction {
  label: string;
  href: string;
  icon: LucideIcon;
  permissions: string[];
}

const QUICK_ACTIONS: QuickAction[] = [
  { label: 'Manage customers', href: '/admin-portal/users', icon: Users, permissions: ['adminapp.users.read', 'admin.read'] },
  { label: 'Review KYC requests', href: '/kyc', icon: ClipboardList, permissions: ['adminapp.kyc.review'] },
  { label: 'Manage agents', href: '/agents', icon: UserCheck, permissions: ['adminapp.agents.manage'] },
  { label: 'View transactions', href: '/admin-portal/transactions', icon: ArrowLeftRight, permissions: ['adminapp.transactions.read', 'payment.history.read.platform'] },
  { label: 'Reconciliation', href: '/reconciliation/batches', icon: RefreshCw, permissions: ['adminapp.reconciliation.read'] },
  { label: 'Fee rules', href: '/fees/rules', icon: Percent, permissions: ['fees.rules.view', 'fees.rules.create'] },
  { label: 'Manage events', href: '/community/events', icon: CalendarDays, permissions: ['events.event.create', 'events.event.read', 'events.event.review', 'events.event.publish'] },
  { label: 'Organisation onboarding', href: '/organisations/onboarding', icon: Building2, permissions: ['organisation.registry.read', 'organisation.registry.request', 'organisation.registry.review', 'organisation.registry.approve'] },
  { label: 'Funeral assistance', href: '/community/funeral-assistance', icon: HeartHandshake, permissions: ['community.funeral.manage', 'community.funeral.review', 'community.funeral.report'] },
];

export function QuickActionsPanel() {
  const { hasPermission } = useAuth();
  const isPlatformAdmin = hasPermission('admin.read') || hasPermission('adminapp.*');
  const actions = isPlatformAdmin
    ? QUICK_ACTIONS
    : QUICK_ACTIONS.filter((action) => action.permissions.some(hasPermission));

  return (
    <div className="bg-ok-card-bg border border-ok-card-border rounded-[11px] p-4 flex flex-col">
      <div className="mb-3">
        <h2 className="text-sm font-semibold text-text-primary">{isPlatformAdmin ? 'Quick actions' : 'Your tasks'}</h2>
        <p className="text-xs text-text-secondary mt-0.5">{isPlatformAdmin ? 'Frequently used operations' : 'Available from your assigned permissions'}</p>
      </div>

      {actions.length > 0 ? <ul className="flex flex-col gap-1.5">
        {actions.map(({ label, href, icon: Icon }) => (
          <li key={href}>
            <Link
              href={href}
              className="flex items-center justify-between border border-ok-border rounded-md px-3 py-2.5 text-sm text-text-secondary hover:bg-ok-hover-bg hover:text-text-primary transition-colors group"
            >
              <span className="flex items-center gap-2.5">
                <Icon size={14} aria-hidden="true" className="shrink-0" />
                {label}
              </span>
              <ArrowRight
                size={13}
                aria-hidden="true"
                className="shrink-0 opacity-40 group-hover:opacity-100 transition-opacity"
              />
            </Link>
          </li>
        ))}
      </ul> : <p className="rounded-md border border-dashed border-ok-border px-3 py-4 text-sm text-text-secondary">
        No dashboard shortcuts are enabled for this account. Use the menu to open an available module.
      </p>}
    </div>
  );
}
