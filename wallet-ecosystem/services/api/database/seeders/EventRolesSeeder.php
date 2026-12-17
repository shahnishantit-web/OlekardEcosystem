<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Events\Domain\Permissions\EventPermissions;
use App\Modules\Identity\Domain\Services\PermissionResolverService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

/** Local/testing Events role catalogue and least-privilege actor fixtures. */
final class EventRolesSeeder extends Seeder
{
    /** @var array<string, array{label:string, description:string, permissions:list<string>}> */
    private const ROLES = [
        'local-event-creator' => [
            'label' => 'Event Creator',
            'description' => 'Creates, edits, and submits event drafts for assigned organisations.',
            'permissions' => ['organisation.registry.read', 'organisation.registry.request', EventPermissions::CREATE, EventPermissions::READ, EventPermissions::UPDATE, EventPermissions::SUBMIT, EventPermissions::CANCEL_REQUEST],
        ],
        'local-event-reviewer' => [
            'label' => 'Event Reviewer',
            'description' => 'Reads and reviews assigned events; cannot edit or publish them.',
            'permissions' => ['organisation.registry.read', 'organisation.registry.review', EventPermissions::READ, EventPermissions::REVIEW],
        ],
        'local-event-approver' => [
            'label' => 'Event Publisher',
            'description' => 'Approves publication and publishes assigned events after separate review.',
            'permissions' => ['organisation.registry.read', 'organisation.registry.approve', EventPermissions::READ, EventPermissions::REVIEW, EventPermissions::PUBLISH],
        ],
        'local-event-finance' => [
            'label' => 'Event Finance',
            'description' => 'Assigns event currency and approves ticket prices for assigned events.',
            'permissions' => [EventPermissions::READ, EventPermissions::PRICE_APPROVE, EventPermissions::CURRENCY_ASSIGN],
        ],
        'local-event-sales-operations' => [
            'label' => 'Event Sales Operations',
            'description' => 'Pauses and resumes sales for assigned events.',
            'permissions' => [EventPermissions::READ, EventPermissions::SALES_PAUSE, EventPermissions::SALES_RESUME],
        ],
        'local-event-gate-manager' => [
            'label' => 'Event Gate Manager',
            'description' => 'Creates gates and assigns gate validation staff for assigned events.',
            'permissions' => [EventPermissions::READ, EventPermissions::GATE_ASSIGNMENT_MANAGE, EventPermissions::ATTENDANCE_READ],
        ],
        'local-event-gate-attendant' => [
            'label' => 'Event Gate Attendant',
            'description' => 'Validates tickets at explicitly assigned gates; requires an active Agent profile.',
            'permissions' => [EventPermissions::GATE_VALIDATE],
        ],
        'local-event-attendance-viewer' => [
            'label' => 'Event Attendance Viewer',
            'description' => 'Reads aggregate attendance for assigned events.',
            'permissions' => [EventPermissions::READ, EventPermissions::ATTENDANCE_READ],
        ],
        'local-event-cancellation-requester' => [
            'label' => 'Event Cancellation Requester',
            'description' => 'Requests cancellation of assigned events with a reason.',
            'permissions' => [EventPermissions::READ, EventPermissions::CANCEL_REQUEST],
        ],
        'local-event-cancellation-approver' => [
            'label' => 'Event Cancellation Approver',
            'description' => 'Reviews cancellation requests for assigned events.',
            'permissions' => [EventPermissions::READ, EventPermissions::CANCEL_APPROVE],
        ],
        'local-event-complimentary-approver' => [
            'label' => 'Complimentary Ticket Approver',
            'description' => 'Approves eligible complimentary ticket allocations for assigned events.',
            'permissions' => [EventPermissions::READ, EventPermissions::COMPLIMENTARY_APPROVE],
        ],
        'local-event-refund-requester' => [
            'label' => 'Event Refund Requester',
            'description' => 'Requests ticket refunds under the applicable event refund policy.',
            'permissions' => [EventPermissions::READ, EventPermissions::REFUND_REQUEST],
        ],
        'local-event-refund-exception-reviewer' => [
            'label' => 'Event Refund Exception Reviewer',
            'description' => 'Reviews ticket refund requests that require a policy exception.',
            'permissions' => [EventPermissions::READ, EventPermissions::REFUND_EXCEPTION_REVIEW],
        ],
        'local-event-payout-requester' => [
            'label' => 'Event Payout Requester',
            'description' => 'Requests settlement for eligible event proceeds.',
            'permissions' => [EventPermissions::READ, EventPermissions::PAYOUT_REQUEST],
        ],
        'local-event-payout-approver' => [
            'label' => 'Event Payout Approver',
            'description' => 'Approves eligible event settlements under separation-of-duties controls.',
            'permissions' => [EventPermissions::READ, EventPermissions::PAYOUT_APPROVE],
        ],
    ];

    private function stableId(string $purpose): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, 'olekard.local/event-roles/'.$purpose)->toString();
    }

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new \RuntimeException('EventRolesSeeder only runs in local/testing.');
        }

        $identity = DB::connection('identity');
        $rolePermissionSlugs = array_values(array_unique(array_merge(
            EventPermissions::all(), EventPermissions::management(),
            ...array_values(array_map(static fn (array $role): array => $role['permissions'], self::ROLES)),
        )));
        $permissionIds = $identity->table('identity.permissions')->whereIn('slug', $rolePermissionSlugs)
            ->whereNull('deleted_at')->pluck('id', 'slug')->map(static fn ($id): string => (string) $id)->all();
        $missing = array_values(array_diff($rolePermissionSlugs, array_keys($permissionIds)));
        if ($missing !== []) {
            throw new \RuntimeException('Events permissions must be migrated before seeding roles: '.implode(', ', $missing));
        }

        foreach (self::ROLES as $slug => $definition) {
            $existing = $identity->table('identity.roles')->where('slug', $slug)->first(['id', 'created_at']);
            $roleId = (string) ($existing?->id ?? $this->stableId('role/'.$slug));
            $identity->table('identity.roles')->updateOrInsert(['slug' => $slug], [
                'id' => $roleId,
                'display_name' => $definition['label'],
                'description' => $definition['description'],
                'is_system_role' => false,
                'deleted_at' => null,
                'updated_at' => now(),
                'created_at' => $existing?->created_at ?? now(),
            ]);
            $roleId = (string) $identity->table('identity.roles')->where('slug', $slug)->value('id');

            // These local role slugs are dedicated to this role; replace any stale grants from earlier fixtures.
            $identity->table('identity.role_permissions')->where('role_id', $roleId)->delete();
            foreach ($definition['permissions'] as $permission) {
                $identity->table('identity.role_permissions')->insertOrIgnore([
                    'id' => $this->stableId('role-permission/'.$slug.'/'.$permission),
                    'role_id' => $roleId,
                    'permission_id' => $permissionIds[$permission],
                    'created_by_actor_id' => null,
                    'created_at' => now(),
                ]);
            }
        }

        $this->ensureFixtureRoleAssignments($identity);
        $this->syncFixtureEventAssignments($identity);
        $this->ensureFinanceCurrencyAssignment($identity);

        $userIds = $identity->table('identity.users')
            ->whereIn('email', ['event.creator@olekard.local', 'event.reviewer@olekard.local', 'event.approver@olekard.local', 'event.finance@olekard.local'])
            ->pluck('id')->map(static fn ($id): string => (string) $id)->all();
        foreach ($userIds as $userId) {
            app(PermissionResolverService::class)->invalidateCache($userId);
        }

        $this->command?->info('Least-privilege Events roles and actor permissions are synchronized.');
        $this->command?->table(['Role', 'Assigned permissions'], collect(self::ROLES)->map(
            static fn (array $role, string $slug): array => [$slug, implode(', ', $role['permissions'])],
        )->values()->all());
    }

    private function ensureFixtureRoleAssignments($identity): void
    {
        $masterId = $identity->table('identity.users')->where('email', 'admin@olekard.local')->value('id');
        foreach ([
            'event.creator@olekard.local' => 'local-event-creator',
            'event.reviewer@olekard.local' => 'local-event-reviewer',
            'event.approver@olekard.local' => 'local-event-approver',
            'event.finance@olekard.local' => 'local-event-finance',
            'event.sales@olekard.local' => 'local-event-sales-operations',
            'event.gate.manager@olekard.local' => 'local-event-gate-manager',
        ] as $email => $roleSlug) {
            $userId = $identity->table('identity.users')->where('email', $email)->value('id');
            $roleId = $identity->table('identity.roles')->where('slug', $roleSlug)->value('id');
            if ($userId === null || $roleId === null) {
                continue;
            }
            $identity->table('identity.user_roles')->insertOrIgnore([
                'id' => $this->stableId('user-role/'.$email.'/'.$roleSlug),
                'user_id' => $userId,
                'role_id' => $roleId,
                'created_by_actor_id' => $masterId,
                'created_at' => now(),
            ]);
        }
    }

    private function ensureFinanceCurrencyAssignment($identity): void
    {
        $eventId = '01a27427-6fc7-72e4-a563-4a9e8ac316a9';
        $organisationId = '01a2739c-14f3-72bb-8867-fe72c2c9954c';
        $events = DB::connection('community_services');
        if (! $events->table('community_services.event_drafts')->where('id', $eventId)->where('organisation_id', $organisationId)->exists()) {
            return;
        }
        $actorId = $identity->table('identity.users')->where('email', 'event.finance@olekard.local')->value('id');
        $grantorId = $identity->table('identity.users')->where('email', 'admin@olekard.local')->value('id');
        if ($actorId === null || $grantorId === null) {
            return;
        }
        $permission = EventPermissions::CURRENCY_ASSIGN;
        $existing = $events->table('community_services.event_authority_assignments')
            ->where('scope_type', 'event')->where('scope_id', $eventId)->where('actor_id', $actorId)
            ->where('permission_slug', $permission)->whereNull('revoked_at')->first(['id']);
        if ($existing !== null) {
            return;
        }

        $assignmentId = $this->stableId('musical-finance-assignment/'.$permission);
        $correlationId = $this->stableId('musical-finance-assignment-correlation/'.$permission);
        $events->table('community_services.event_authority_assignments')->insert([
            'id' => $assignmentId, 'scope_type' => 'event', 'scope_id' => $eventId,
            'organisation_id' => $organisationId, 'event_id' => $eventId, 'gate_id' => null,
            'actor_id' => $actorId, 'permission_slug' => $permission,
            'granted_by_actor_id' => $grantorId, 'granted_at' => now(), 'revoked_by_actor_id' => null,
            'revoked_at' => null, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $events->table('community_services.event_authority_assignment_audit')->insertOrIgnore([
            'id' => $this->stableId('musical-finance-assignment-audit/'.$permission),
            'assignment_id' => $assignmentId, 'action' => 'granted', 'actor_id' => $grantorId,
            'target_actor_id' => $actorId, 'scope_type' => 'event', 'scope_id' => $eventId,
            'permission_slug' => $permission, 'reason_code' => 'local_event_role_setup',
            'correlation_id' => $correlationId, 'created_at' => now(),
        ]);
    }

    private function syncFixtureEventAssignments($identity): void
    {
        $eventId = '01a27427-6fc7-72e4-a563-4a9e8ac316a9';
        $organisationId = '01a2739c-14f3-72bb-8867-fe72c2c9954c';
        $events = DB::connection('community_services');
        if (! $events->table('community_services.event_drafts')->where('id', $eventId)->where('organisation_id', $organisationId)->exists()) {
            return;
        }
        $grantorId = $identity->table('identity.users')->where('email', 'admin@olekard.local')->value('id');
        if ($grantorId === null) {
            return;
        }
        $actorPermissions = [
            'event.creator@olekard.local' => [EventPermissions::READ, EventPermissions::SUBMIT, EventPermissions::CANCEL_REQUEST],
            'event.reviewer@olekard.local' => [EventPermissions::READ, EventPermissions::REVIEW],
            'event.approver@olekard.local' => [EventPermissions::READ, EventPermissions::REVIEW, EventPermissions::PUBLISH],
            'event.finance@olekard.local' => [EventPermissions::READ, EventPermissions::PRICE_APPROVE, EventPermissions::CURRENCY_ASSIGN],
        ];

        foreach ($actorPermissions as $email => $allowed) {
            $actorId = $identity->table('identity.users')->where('email', $email)->value('id');
            if ($actorId === null) {
                continue;
            }
            $active = $events->table('community_services.event_authority_assignments')
                ->where('scope_type', 'event')->where('scope_id', $eventId)->where('actor_id', $actorId)
                ->whereNull('revoked_at')->get(['id', 'permission_slug']);
            foreach ($active as $assignment) {
                if (in_array((string) $assignment->permission_slug, $allowed, true)) {
                    continue;
                }
                $events->table('community_services.event_authority_assignments')->where('id', $assignment->id)->update([
                    'revoked_by_actor_id' => $grantorId, 'revoked_at' => now(), 'updated_at' => now(),
                ]);
                $correlationId = $this->stableId('fixture-revoke-correlation/'.$assignment->id);
                $events->table('community_services.event_authority_assignment_audit')->insertOrIgnore([
                    'id' => $this->stableId('fixture-revoke-audit/'.$assignment->id),
                    'assignment_id' => $assignment->id, 'action' => 'revoked', 'actor_id' => $grantorId,
                    'target_actor_id' => $actorId, 'scope_type' => 'event', 'scope_id' => $eventId,
                    'permission_slug' => $assignment->permission_slug, 'reason_code' => 'local_event_role_setup',
                    'correlation_id' => $correlationId, 'created_at' => now(),
                ]);
            }
        }
    }
}
