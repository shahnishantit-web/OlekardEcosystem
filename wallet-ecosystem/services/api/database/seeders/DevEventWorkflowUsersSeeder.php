<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Events\Domain\Permissions\EventPermissions;
use App\Modules\Identity\Domain\Services\PermissionResolverService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;

/** Local-only logins and scoped fixtures for organisation and event workflows. */
final class DevEventWorkflowUsersSeeder extends Seeder
{
    private const PASSWORDS = [
        'creator' => 'LocalEventCreator2026!',
        'reviewer' => 'LocalEventReviewer2026!',
        'approver' => 'LocalEventApprover2026!',
        'sales_operator' => 'LocalEventSales2026!',
        'gate_manager' => 'LocalEventGate2026!',
    ];

    private const ACCOUNTS = [
        'creator' => ['email' => 'event.creator@olekard.local', 'role' => 'local-event-creator'],
        'reviewer' => ['email' => 'event.reviewer@olekard.local', 'role' => 'local-event-reviewer'],
        'approver' => ['email' => 'event.approver@olekard.local', 'role' => 'local-event-approver'],
        'sales_operator' => ['email' => 'event.sales@olekard.local', 'role' => 'local-event-sales-operations'],
        'gate_manager' => ['email' => 'event.gate.manager@olekard.local', 'role' => 'local-event-gate-manager'],
    ];

    private function stableId(string $name): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, 'olekard.local/event-workflow/'.$name)->toString();
    }

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new \RuntimeException('DevEventWorkflowUsersSeeder only runs in local/testing.');
        }

        $identity = DB::connection('identity');
        $events = DB::connection('community_services');
        $rolePermissions = [
            'creator' => [
                'organisation.registry.read', 'organisation.registry.request', EventPermissions::CREATE, EventPermissions::READ,
                EventPermissions::UPDATE, EventPermissions::SUBMIT, EventPermissions::CANCEL_REQUEST,
            ],
            'reviewer' => [
                'organisation.registry.read', 'organisation.registry.review', EventPermissions::READ, EventPermissions::REVIEW,
            ],
            'approver' => [
                'organisation.registry.read', 'organisation.registry.approve', EventPermissions::READ,
                EventPermissions::REVIEW, EventPermissions::PUBLISH,
            ],
            'sales_operator' => [EventPermissions::READ, EventPermissions::SALES_PAUSE, EventPermissions::SALES_RESUME],
            'gate_manager' => [EventPermissions::READ, EventPermissions::GATE_ASSIGNMENT_MANAGE, EventPermissions::ATTENDANCE_READ],
        ];

        $roleIds = [];
        foreach (self::ACCOUNTS as $key => $account) {
            $roleIds[$key] = $this->ensureRole($identity, $account['role'], $key);
        }

        $userIds = [];
        foreach (self::ACCOUNTS as $key => $account) {
            $userIds[$key] = $this->ensureUser($identity, $account['email'], $roleIds[$key], self::PASSWORDS[$key]);
            $adminAccount = $identity->table('identity.admin_users')->where('identity_user_id', $userIds[$key])->first(['id', 'created_at']);
            $identity->table('identity.admin_users')->updateOrInsert(
                ['identity_user_id' => $userIds[$key]],
                [
                    'id' => $adminAccount?->id ?? $this->stableId('admin-account/'.$key),
                    'status' => 'active',
                    'provisioning_source' => 'local_event_workflow_seed',
                    'provisioned_by_identity_user_id' => null,
                    'updated_at' => now(),
                    'created_at' => $adminAccount?->created_at ?? now(),
                ],
            );
        }

        foreach ($rolePermissions as $key => $slugs) {
            foreach ($slugs as $slug) {
                $permissionId = $this->ensurePermission($identity, $slug);
                $identity->table('identity.role_permissions')->insertOrIgnore([
                    'id' => $this->stableId('role-permission/'.$key.'/'.$slug),
                    'role_id' => $roleIds[$key], 'permission_id' => $permissionId,
                    'created_by_actor_id' => $userIds['creator'], 'created_at' => now(),
                ]);
            }
        }

        foreach ($userIds as $key => $userId) {
            $identity->table('identity.user_roles')->insertOrIgnore([
                'id' => $this->stableId('user-role/'.$key), 'user_id' => $userId,
                'role_id' => $roleIds[$key], 'created_by_actor_id' => $userIds['creator'],
                'created_at' => now(),
            ]);
            app(PermissionResolverService::class)->invalidateCache($userId);
        }

        $organisationId = $this->ensureDemoOrganisation($identity, $userIds);
        $this->ensureEventsOrganisation($events, $organisationId, $userIds);
        $this->ensureMemberships($identity, $organisationId, array_intersect_key($userIds, array_flip(['creator', 'reviewer', 'approver'])));
        $this->ensureEventStaffAffiliations($events, $organisationId, $userIds);
        $this->ensureOrganisationCreatorAssignment($events, $organisationId, $userIds['creator']);
        $eventId = $this->ensureDemoEvent($events, $organisationId, $userIds['creator']);
        $this->ensureEventAssignments($events, $organisationId, $eventId, $userIds);
        $this->ensurePocSponsor($events, $organisationId, $eventId, $userIds['creator'], $userIds['approver']);

        $this->command?->info('Local event workflow users and scoped demo fixtures provisioned.');
        $this->command?->table(
            ['Role', 'Email', 'Password', 'User ID'],
            collect(self::ACCOUNTS)->map(fn (array $account, string $key): array => [
                Str::headline($key), $account['email'], self::PASSWORDS[$key], $userIds[$key],
            ])->values()->all(),
        );
        $this->command?->line('Demo organisation ID: '.$organisationId);
        $this->command?->line('Demo event ID: '.$eventId.' (draft; use /community/events to load it)');
        $this->command?->line('Sales operator: event.sales@olekard.local / '.self::PASSWORDS['sales_operator']);
        $this->command?->line('Gate manager: event.gate.manager@olekard.local / '.self::PASSWORDS['gate_manager']);
        $this->command?->warn('Local/testing only credentials. Synthetic publication and settlement are available only with the explicitly enabled local Events POC.');
        $this->call(EventRolesSeeder::class);
    }

    private function ensureRole($identity, string $slug, string $key): string
    {
        $roleId = $identity->table('identity.roles')->where('slug', $slug)->whereNull('deleted_at')->value('id');
        if ($roleId !== null) {
            return (string) $roleId;
        }
        $roleId = $this->stableId('role/'.$key);
        $identity->table('identity.roles')->insert([
            'id' => $roleId, 'slug' => $slug, 'display_name' => Str::headline($key).' (Local Events)',
            'description' => 'Local event workflow fixture role; least-privilege permissions for manual validation.',
            'is_system_role' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $roleId;
    }

    private function ensurePermission($identity, string $slug): string
    {
        $permission = $identity->table('identity.permissions')->where('slug', $slug)->first();
        if ($permission === null) {
            $permissionId = $this->stableId('permission/'.$slug);
            $identity->table('identity.permissions')->insert([
                'id' => $permissionId, 'slug' => $slug,
                'display_name' => Str::headline(str_replace('.', ' ', $slug)),
                'description' => 'Local workflow permission fixture.',
                'module' => Str::before($slug, '.'), 'is_system_permission' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);

            return $permissionId;
        }
        if ($permission->deleted_at !== null) {
            throw new \RuntimeException('Required permission is soft-deleted: '.$slug);
        }

        return (string) $permission->id;
    }

    private function ensureUser($identity, string $email, string $roleId, string $password): string
    {
        $userId = $identity->table('identity.users')->where('email', $email)->value('id');
        $userId = $userId === null ? $this->stableId('user/'.$email) : (string) $userId;
        $identity->table('identity.users')->updateOrInsert(['id' => $userId], [
            'mobile_number' => null, 'email' => $email, 'status' => 'active',
            'actor_type' => 'ADMIN', 'default_role_id' => $roleId,
            'lock_reason' => null, 'locked_at' => null, 'failed_attempt_count' => 0,
            'lockout_episode_count' => 0, 'updated_at' => now(),
        ] + ['created_at' => now()]);

        $identity->table('identity.credentials')->updateOrInsert(
            ['user_id' => $userId, 'credential_type' => 'password'],
            ['id' => $identity->table('identity.credentials')->where('user_id', $userId)->where('credential_type', 'password')->value('id')
                ?? $this->stableId('credential/'.$email), 'credential_hash' => Hash::make($password),
                'status' => 'active', 'failed_attempt_count' => 0, 'expires_at' => null,
                'updated_at' => now(), 'created_at' => now()],
        );

        $fingerprint = hash('sha256', 'admin-web');
        $deviceId = $identity->table('identity.devices')->where('user_id', $userId)
            ->where('device_fingerprint', $fingerprint)->value('id');
        $identity->table('identity.devices')->updateOrInsert(
            ['user_id' => $userId, 'device_fingerprint' => $fingerprint],
            ['id' => $deviceId ?? $this->stableId('device/'.$email), 'device_name' => 'Admin Web (local event fixture)',
                'platform' => 'web', 'status' => 'trusted', 'trusted_at' => now(), 'last_seen_at' => now(),
                'updated_at' => now(), 'created_at' => now()],
        );

        return $userId;
    }

    /** @param array<string,string> $users */
    private function ensureDemoOrganisation($identity, array $users): string
    {
        $reference = 'local-event-workflow-organisation';
        $existing = $identity->table('identity.organisations')->where('registry_reference', $reference)->first();
        $organisationId = $existing?->id ?? $this->stableId('organisation');
        $identity->table('identity.organisations')->updateOrInsert(['id' => $organisationId], [
            'registry_reference' => $reference, 'display_name' => 'LOCAL DEMO Event Workflow Organisation',
            'status' => 'active', 'evidence_reference' => 'local-demo://event-workflow-organisation',
            'requested_by' => $users['creator'], 'reviewed_by' => $users['reviewer'],
            'updated_at' => now(), 'created_at' => now(),
        ]);
        $this->authorityEvent($identity, 'organisation', $organisationId, 'requested', $users['creator'], null, 'pending_review');
        $this->authorityEvent($identity, 'organisation', $organisationId, 'reviewed', $users['reviewer'], 'pending_review', 'active');

        return (string) $organisationId;
    }

    /** @param array<string,string> $users */
    private function ensureMemberships($identity, string $organisationId, array $users): void
    {
        foreach ($users as $key => $userId) {
            $membershipId = $identity->table('identity.organisation_memberships')
                ->where('organisation_id', $organisationId)->where('user_id', $userId)->value('id');
            $membershipId = $membershipId ?? $this->stableId('membership/'.$key);
            $requestedBy = $key === 'creator' ? $users['creator'] : $users['creator'];
            $reviewedBy = $key === 'creator' ? $users['reviewer'] : ($key === 'reviewer' ? $users['approver'] : $users['reviewer']);
            $identity->table('identity.organisation_memberships')->updateOrInsert(['id' => $membershipId], [
                'organisation_id' => $organisationId, 'user_id' => $userId, 'status' => 'active',
                'evidence_reference' => 'local-demo://event-workflow-membership/'.$key,
                'requested_by' => $requestedBy, 'reviewed_by' => $reviewedBy,
                'updated_at' => now(), 'created_at' => now(),
            ]);
            $this->authorityEvent($identity, 'membership', $membershipId, 'requested', $requestedBy, null, 'pending_review');
            $this->authorityEvent($identity, 'membership', $membershipId, 'reviewed', $reviewedBy, 'pending_review', 'active');
        }
    }

    /** Creates an Events-owned local fixture organisation independently of Identity memberships. */
    private function ensureEventsOrganisation($events, string $organisationId, array $users): void
    {
        if (! $events->getSchemaBuilder()->hasTable('community_services.event_organisations')) return;
        $reference = 'local-event-workflow-organisation';
        $byId = $events->table('community_services.event_organisations')->where('id', $organisationId)->first(['id', 'created_at']);
        $byReference = $events->table('community_services.event_organisations')->where('registry_reference', $reference)->first(['id']);
        if ($byReference !== null && (string) $byReference->id !== $organisationId) {
            throw new \RuntimeException('POC Events organisation registry reference already belongs to a different ID. Review the collision before seeding.');
        }
        $events->table('community_services.event_organisations')->updateOrInsert(['id' => $organisationId], [
            'registry_reference' => $reference, 'display_name' => 'LOCAL DEMO Event Workflow Organisation',
            'status' => 'active', 'evidence_reference' => 'local-demo://event-workflow-organisation',
            'country_id' => null, 'organisation_type' => 'event_organiser',
            'requested_by' => $users['creator'], 'reviewed_by' => $users['reviewer'],
            'reviewer_comments' => null, 'approved_by' => $users['approver'], 'approver_comments' => null,
            'created_at' => $byId?->created_at ?? now(), 'updated_at' => now(),
        ]);
        foreach ([
            ['requested', $users['creator'], null, 'pending_review'],
            ['reviewed', $users['reviewer'], 'pending_review', 'pending_approval'],
            ['approved', $users['approver'], 'pending_approval', 'active'],
        ] as [$action, $actorId, $previous, $next]) {
            $events->table('community_services.event_organisation_authority_events')->insertOrIgnore([
                'id' => $this->stableId('events-org-authority/'.$action), 'subject_type' => 'organisation',
                'subject_id' => $organisationId, 'action' => $action, 'actor_id' => $actorId,
                'previous_status' => $previous, 'new_status' => $next, 'created_at' => now(),
            ]);
        }
    }

    private function authorityEvent($identity, string $type, string $subjectId, string $action, string $actorId, ?string $previous, string $next): void
    {
        $eventId = $this->stableId('authority-event/'.$type.'/'.$subjectId.'/'.$action);
        $identity->table('identity.organisation_authority_events')->insertOrIgnore([
            'id' => $eventId, 'subject_type' => $type, 'subject_id' => $subjectId,
            'action' => $action, 'actor_id' => $actorId, 'previous_status' => $previous,
            'new_status' => $next, 'created_at' => now(),
        ]);
    }

    private function ensureOrganisationCreatorAssignment($events, string $organisationId, string $actorId): void
    {
        $this->ensureEventAssignment($events, 'organisation', $organisationId, $organisationId, null, null, $actorId,
            EventPermissions::CREATE, $actorId);
        $this->ensureEventAssignment($events, 'organisation', $organisationId, $organisationId, null, null, $actorId,
            EventPermissions::READ, $actorId);
        $this->ensureEventAssignment($events, 'organisation', $organisationId, $organisationId, null, null, $actorId,
            EventPermissions::UPDATE, $actorId);
    }

    /** Adds the local operational accounts to the Events-owned organisation staff roster. */
    private function ensureEventStaffAffiliations($events, string $organisationId, array $users): void
    {
        if (! $events->getSchemaBuilder()->hasTable('community_services.event_organisations')
            || ! $events->getSchemaBuilder()->hasTable('community_services.event_organisation_staff_affiliations')) {
            return;
        }
        $organisation = $events->table('community_services.event_organisations')
            ->where('id', $organisationId)->where('status', 'active')->first(['id']);
        if ($organisation === null) return;
        $grantorId = DB::connection('identity')->table('identity.users')->where('email', 'admin@olekard.local')->value('id')
            ?? $users['creator'];
        foreach ($users as $key => $userId) {
            $existing = $events->table('community_services.event_organisation_staff_affiliations')
                ->where('organisation_id', $organisationId)->where('user_id', $userId)->first(['id', 'created_at']);
            $affiliationId = $existing?->id ?? $this->stableId('event-staff-affiliation/'.$key);
            $events->table('community_services.event_organisation_staff_affiliations')->updateOrInsert(
                ['organisation_id' => $organisationId, 'user_id' => $userId],
                ['id' => $affiliationId, 'status' => 'active',
                    'evidence_reference' => 'POC-LOCAL-EVENT-STAFF-'.$key,
                    'requested_by' => $grantorId, 'reviewed_by' => $grantorId,
                    'created_at' => $existing?->created_at ?? now(), 'updated_at' => now()],
            );
            $events->table('community_services.event_organisation_authority_events')->insertOrIgnore([
                'id' => $this->stableId('event-staff-affiliation-audit/'.$affiliationId),
                'subject_type' => 'staff_affiliation', 'subject_id' => $affiliationId,
                'action' => 'local_poc_staff_activated', 'actor_id' => $grantorId,
                'previous_status' => null, 'new_status' => 'active', 'created_at' => now(),
            ]);
        }
    }

    private function ensureDemoEvent($events, string $organisationId, string $creatorId): string
    {
        $eventId = $this->stableId('draft-event');
        if ($events->table('community_services.event_drafts')->where('id', $eventId)->exists()) {
            return $eventId;
        }
        $zone = new \DateTimeZone('Africa/Gaborone');
        $startsAt = now($zone)->addDays(7)->startOfHour();
        $endsAt = $startsAt->copy()->addHours(3);
        $salesStart = now($zone)->subHour();
        $salesEnd = $startsAt->copy()->subHour();
        $events->table('community_services.event_drafts')->insert([
            'id' => $eventId, 'organisation_id' => $organisationId, 'created_by' => $creatorId,
            'title' => 'LOCAL DEMO Event Workflow Draft', 'organiser_name' => 'OleKard Local Demo Organiser',
            'sponsors' => json_encode([], JSON_THROW_ON_ERROR), 'capacity' => 50, 'currency_code' => null,
            'timezone' => 'Africa/Gaborone', 'starts_at' => $startsAt, 'ends_at' => $endsAt,
            'sales_start_at' => $salesStart, 'sales_end_at' => $salesEnd,
            'cancellation_policy' => 'Local demonstration policy.', 'transfer_policy' => 'Ticket transfer is not available in this demo.',
            'entry_policy' => 'Present the ticket QR code at the event gate.', 'max_tickets_per_order' => 4,
            'event_format' => 'physical', 'venue_country_code' => 'BW',
            'workflow_state' => 'draft', 'sales_state' => 'not_published', 'lifecycle_state' => 'active',
            'event_reviewer_id' => null, 'reviewed_version' => null, 'price_approver_id' => null,
            'price_approved_version' => null, 'published_version' => null, 'published_snapshot' => null,
            'version' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $categoryId = $this->stableId('draft-event-free-category');
        $events->table('community_services.event_draft_categories')->insert([
            'id' => $categoryId, 'event_id' => $eventId, 'name' => 'Local demo free ticket',
            'capacity' => 50, 'price_minor' => 0, 'allocation_type' => 'free',
            'complimentary_quota' => null, 'max_per_person' => 2, 'issued_quantity' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $events->table('community_services.event_draft_version_contributors')->insertOrIgnore([
            'id' => $this->stableId('draft-event-v1-contributor'), 'event_id' => $eventId,
            'version' => 1, 'actor_id' => $creatorId, 'created_at' => now(),
        ]);
        $events->table('community_services.event_draft_audit')->insertOrIgnore([
            'id' => $this->stableId('draft-event-created-audit'), 'event_id' => $eventId,
            'actor_id' => $creatorId, 'action' => 'created', 'version' => 1, 'created_at' => now(),
        ]);

        return $eventId;
    }

    /** @param array{creator:string,reviewer:string,approver:string} $users */
    private function ensureEventAssignments($events, string $organisationId, string $eventId, array $users): void
    {
        $assignments = [
            ['creator', EventPermissions::READ], ['creator', EventPermissions::SUBMIT],
            ['creator', EventPermissions::CANCEL_REQUEST],
            ['reviewer', EventPermissions::READ], ['reviewer', EventPermissions::REVIEW],
            ['approver', EventPermissions::READ], ['approver', EventPermissions::REVIEW],
            ['approver', EventPermissions::PUBLISH],
            ['sales_operator', EventPermissions::READ], ['sales_operator', EventPermissions::SALES_PAUSE],
            ['sales_operator', EventPermissions::SALES_RESUME],
            ['gate_manager', EventPermissions::READ], ['gate_manager', EventPermissions::GATE_ASSIGNMENT_MANAGE],
            ['gate_manager', EventPermissions::ATTENDANCE_READ],
        ];
        foreach ($assignments as [$key, $permission]) {
            $this->ensureEventAssignment($events, 'event', $eventId, $organisationId, $eventId, null,
                $users[$key], $permission, $users['creator']);
        }
    }

    private function ensurePocSponsor($events, string $organisationId, string $eventId, string $creatorId, string $reportActorId): void
    {
        if (! config('events.poc_enabled') || ! config('events.poc_demo_sponsor_enabled')
            || ! $events->getSchemaBuilder()->hasTable('community_services.event_sponsors')) {
            return;
        }
        $id = $this->stableId('poc-sponsor');
        $events->table('community_services.event_sponsors')->updateOrInsert(['id' => $id], [
            'organisation_id' => $organisationId, 'name' => 'LOCAL POC Community Sponsor',
            'description' => 'Local demonstration sponsor profile. This is not a BTC integration or commercial sponsorship.',
            'logo_url' => null, 'report_actor_id' => $reportActorId, 'active' => true,
            'created_by' => $creatorId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $events->table('community_services.event_sponsor_links')->insertOrIgnore([
            'event_id' => $eventId, 'sponsor_id' => $id, 'created_at' => now(),
        ]);
        $events->table('community_services.event_sponsor_audit')->insertOrIgnore([
            'id' => $this->stableId('poc-sponsor-audit-created'), 'sponsor_id' => $id,
            'event_id' => null, 'actor_id' => $creatorId, 'action' => 'sponsor_created', 'created_at' => now(),
        ]);
        $events->table('community_services.event_sponsor_audit')->insertOrIgnore([
            'id' => $this->stableId('poc-sponsor-audit-linked'), 'sponsor_id' => $id,
            'event_id' => $eventId, 'actor_id' => $creatorId, 'action' => 'sponsor_linked', 'created_at' => now(),
        ]);
    }

    private function ensureEventAssignment($events, string $scopeType, string $scopeId, string $organisationId,
        ?string $eventId, ?string $gateId, string $actorId, string $permission, string $grantorId): void
    {
        $existing = $events->table('community_services.event_authority_assignments')
            ->where('scope_type', $scopeType)->where('scope_id', $scopeId)
            ->where('actor_id', $actorId)->where('permission_slug', $permission)->whereNull('revoked_at')->first();
        if ($existing !== null) {
            return;
        }
        $assignmentId = $this->stableId('assignment/'.$scopeType.'/'.$scopeId.'/'.$actorId.'/'.$permission);
        $events->table('community_services.event_authority_assignments')->insert([
            'id' => $assignmentId, 'scope_type' => $scopeType, 'scope_id' => $scopeId,
            'organisation_id' => $organisationId, 'event_id' => $eventId, 'gate_id' => $gateId,
            'actor_id' => $actorId, 'permission_slug' => $permission, 'granted_by_actor_id' => $grantorId,
            'granted_at' => now(), 'revoked_by_actor_id' => null, 'revoked_at' => null,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $events->table('community_services.event_authority_assignment_audit')->insertOrIgnore([
            'id' => $this->stableId('assignment-audit/'.$scopeType.'/'.$scopeId.'/'.$actorId.'/'.$permission),
            'assignment_id' => $assignmentId, 'action' => 'granted', 'actor_id' => $grantorId,
            'target_actor_id' => $actorId, 'scope_type' => $scopeType, 'scope_id' => $scopeId,
            'permission_slug' => $permission, 'reason_code' => 'local_demo_seed',
            'correlation_id' => $this->stableId('correlation/'.$scopeType.'/'.$scopeId.'/'.$actorId.'/'.$permission),
            'created_at' => now(),
        ]);
    }
}
