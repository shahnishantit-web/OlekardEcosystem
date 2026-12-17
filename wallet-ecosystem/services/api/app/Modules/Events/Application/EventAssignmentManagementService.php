<?php

declare(strict_types=1);

namespace App\Modules\Events\Application;

use App\Modules\Events\Domain\Contracts\EventOrganisationMembershipAuthority;
use App\Modules\Events\Domain\Permissions\EventPermissions;
use App\Modules\Events\Domain\Permissions\EventOrganisationPermissions;
use App\Modules\Identity\Domain\Contracts\IdentityModuleContract;
use App\Modules\Identity\Domain\Services\PermissionResolverService;
use App\Modules\Platform\Domain\Contracts\AuditServiceInterface;
use App\Modules\Platform\Domain\ValueObjects\AuditEventData;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

/** Writes scoped authority atomically; no default authority or role grant is created. */
final class EventAssignmentManagementService
{
    private const TEAM_ROLES = [
        'event_creator' => ['label' => 'Event Creator', 'slug' => 'events-organisation-creator', 'authority' => 'organisation', 'permissions' => [EventPermissions::CREATE, EventPermissions::READ, EventPermissions::UPDATE, EventPermissions::SUBMIT]],
        'event_reviewer' => ['label' => 'Event Reviewer', 'slug' => 'events-organisation-reviewer', 'authority' => 'organisation', 'permissions' => [EventPermissions::READ, EventPermissions::REVIEW]],
        'event_publisher' => ['label' => 'Event Publisher', 'slug' => 'events-organisation-publisher', 'authority' => 'organisation', 'permissions' => [EventPermissions::READ, EventPermissions::REVIEW, EventPermissions::PUBLISH]],
        'event_sales' => ['label' => 'Sales Operations', 'slug' => 'events-organisation-sales', 'authority' => 'organisation', 'permissions' => [EventPermissions::READ, EventPermissions::SALES_PAUSE, EventPermissions::SALES_RESUME]],
        'event_gate_manager' => ['label' => 'Gate Manager', 'slug' => 'events-organisation-gate-manager', 'authority' => 'organisation', 'permissions' => [EventPermissions::READ, EventPermissions::GATE_ASSIGNMENT_MANAGE, EventPermissions::ATTENDANCE_READ]],
        'event_finance' => ['label' => 'Finance', 'slug' => 'events-organisation-finance', 'authority' => 'finance', 'permissions' => [EventPermissions::READ, EventPermissions::PRICE_APPROVE, EventPermissions::CURRENCY_ASSIGN]],
    ];
    private const FINANCE_PERMISSIONS = [
        EventPermissions::PRICE_APPROVE,
        EventPermissions::CURRENCY_ASSIGN,
        EventPermissions::REFUND_EXCEPTION_REVIEW,
    ];

    public function __construct(
        private readonly IdentityModuleContract $identity,
        private readonly EventOrganisationMembershipAuthority $membership,
        private readonly ScopedEventAuthorization $authorization,
    ) {}

    private function db(): Connection
    {
        return DB::connection('community_services');
    }

    /** @return array<string, mixed> */
    public function grantOrganisationAssignment(
        string $organisationId,
        string $targetActorId,
        string $permission,
        string $actorId,
        string $reasonCode,
        string $correlationId,
    ): array {
        if (! in_array($permission, [
            EventPermissions::CREATE,
            EventPermissions::READ,
            EventPermissions::UPDATE,
            EventPermissions::COMPLIMENTARY_APPROVE,
        ], true)) {
            throw ValidationException::withMessages(['permission_slug' => 'Only event creation, reading, updating, and complimentary approval authority can be assigned at organisation scope.']);
        }

        return $this->grant('organisation', $organisationId, $organisationId, null, null, $targetActorId, $permission, $actorId, $reasonCode, $correlationId);
    }

    /** @return list<array{key:string,label:string,permissions:list<string>}> */
    public function teamRoleOptions(): array
    {
        return array_map(static fn (string $key, array $role): array => [
            'key' => $key, 'label' => $role['label'], 'permissions' => $role['permissions'],
        ], array_keys(self::TEAM_ROLES), array_values(self::TEAM_ROLES));
    }

    /** Assign a fixed Events role bundle without granting access to the global Roles module. */
    public function assignTeamRole(string $organisationId, string $targetActorId, string $roleKey, string $scopeType, ?string $eventId, string $actorId, string $reasonCode, string $correlationId): array
    {
        $role = self::TEAM_ROLES[$roleKey] ?? null;
        abort_if($role === null, 422, 'Choose one of the available Events team roles.');
        abort_unless(in_array($scopeType, ['organisation', 'event'], true), 422, 'Choose organisation or event scope.');
        if ($scopeType === 'event') {
            abort_if($eventId === null, 422, 'Select an event for this role scope.');
            $this->event($eventId, $organisationId);
        } else {
            abort_if($eventId !== null, 422, 'An organisation role cannot include an event identifier.');
        }
        abort_if($actorId === $targetActorId, 403, 'Self-assignment is prohibited.');
        $this->membership->assertActiveStaffAffiliation($actorId, $organisationId);
        $this->membership->assertActiveStaffAffiliation($targetActorId, $organisationId);
        $this->requireOrganisationStaffManager($actorId, $organisationId);
        $target = DB::connection('identity')->table('identity.users as user')
            ->join('identity.admin_users as account', 'account.identity_user_id', '=', 'user.id')
            ->where('user.id', $targetActorId)->where('user.actor_type', 'ADMIN')
            ->where('user.status', 'active')->where('account.status', 'active')->exists();
        abort_unless($target, 422, 'Events team roles can only be assigned to an active Admin account. Use gate assignment for Agent attendants.');

        $insertedUserRoleId = null;
        try {
            $result = $this->db()->transaction(function () use ($organisationId, $targetActorId, $roleKey, $scopeType, $eventId, $role, $actorId, $reasonCode, $correlationId, &$insertedUserRoleId): array {
            $active = $this->db()->table('community_services.event_team_role_assignments')
                ->where('organisation_id', $organisationId)->where('actor_id', $targetActorId)
                ->where('role_key', $roleKey)->where('scope_type', $scopeType)->where('event_id', $eventId)->whereNull('revoked_at')->first();
            if ($active !== null) return (array) $active;

            $identityDb = DB::connection('identity');
            $identityRole = $identityDb->table('identity.roles')->where('slug', $role['slug'])->whereNull('deleted_at')->first(['id']);
            abort_if($identityRole === null, 409, 'The Events role catalogue is not installed. Run the Events team-role migration first.');
            $existingUserRole = $identityDb->table('identity.user_roles')->where('user_id', $targetActorId)
                ->where('role_id', $identityRole->id)->where('actor_context', 'ADMIN')->first(['id']);
            $globalUserRoleId = $existingUserRole === null ? (string) Uuid::uuid7() : null;
            if ($existingUserRole === null) {
                $insertedUserRoleId = $globalUserRoleId;
                $identityDb->table('identity.user_roles')->insert([
                    'id' => $globalUserRoleId, 'user_id' => $targetActorId, 'role_id' => $identityRole->id,
                    'actor_context' => 'ADMIN', 'created_by_actor_id' => $actorId, 'created_at' => now(),
                ]);
            }

            $roleAssignmentId = (string) Uuid::uuid7();
            $now = now();
            $this->db()->table('community_services.event_team_role_assignments')->insert([
                'id' => $roleAssignmentId, 'organisation_id' => $organisationId, 'scope_type' => $scopeType,
                'event_id' => $eventId, 'actor_id' => $targetActorId,
                'role_key' => $roleKey, 'granted_by_actor_id' => $actorId, 'global_user_role_id' => $globalUserRoleId,
                'reason_code' => $reasonCode, 'granted_at' => $now, 'created_at' => $now, 'updated_at' => $now,
            ]);
            $permissions = $scopeType === 'event'
                ? array_values(array_filter($role['permissions'], static fn (string $permission): bool => $permission !== EventPermissions::CREATE))
                : $role['permissions'];
            foreach ($permissions as $permission) {
                $scopeId = $scopeType === 'event' ? (string) $eventId : $organisationId;
                $assignment = $this->grant($scopeType, $scopeId, $organisationId, $eventId, null,
                    $targetActorId, $permission, $actorId, $reasonCode, $correlationId, $roleAssignmentId, $role['authority']);
            }
            $this->afterAudit('events.team_role.granted', 'event_team_role_assignment', $roleAssignmentId, $actorId, $correlationId, $roleKey.':'.$reasonCode);

            return (array) $this->db()->table('community_services.event_team_role_assignments')->where('id', $roleAssignmentId)->first();
            });
        } catch (\Throwable $exception) {
            if ($insertedUserRoleId !== null) {
                DB::connection('identity')->table('identity.user_roles')->where('id', $insertedUserRoleId)->delete();
            }
            throw $exception;
        }
        app(PermissionResolverService::class)->invalidateCache($targetActorId);
        return $result;
    }

    /** @return list<array<string, mixed>> */
    public function listTeamRoles(string $organisationId, string $actorId): array
    {
        $this->membership->assertActiveStaffAffiliation($actorId, $organisationId);
        $this->requireOrganisationStaffManager($actorId, $organisationId);
        $rows = $this->db()->table('community_services.event_team_role_assignments as assignment')
            ->join('identity.users as user', 'user.id', '=', 'assignment.actor_id')
            ->where('assignment.organisation_id', $organisationId)->whereNull('assignment.revoked_at')
            ->orderBy('user.email')->orderBy('assignment.role_key')
            ->get(['assignment.id', 'assignment.actor_id', 'assignment.role_key', 'assignment.scope_type', 'assignment.event_id', 'assignment.reason_code', 'assignment.granted_at', 'user.email']);
        return $rows->map(static fn (object $row): array => (array) $row)->all();
    }

    public function revokeTeamRole(string $organisationId, string $roleAssignmentId, string $actorId, string $reasonCode, string $correlationId): array
    {
        return $this->db()->transaction(function () use ($organisationId, $roleAssignmentId, $actorId, $reasonCode, $correlationId): array {
            $roleAssignment = $this->db()->table('community_services.event_team_role_assignments')->where('id', $roleAssignmentId)
                ->where('organisation_id', $organisationId)->lockForUpdate()->first();
            abort_if($roleAssignment === null || $roleAssignment->revoked_at !== null, 404, 'Active team role assignment was not found.');
            abort_if($actorId === (string) $roleAssignment->actor_id, 403, 'You cannot revoke your own team role. Ask another organisation staff manager.');
            $role = self::TEAM_ROLES[(string) $roleAssignment->role_key] ?? null;
            abort_if($role === null, 409, 'Team role definition is no longer available.');
            $this->requireOrganisationStaffManager($actorId, $organisationId);
            $assignments = $this->db()->table('community_services.event_authority_assignments')
                ->where('team_role_assignment_id', $roleAssignmentId)->whereNull('revoked_at')->get();
            foreach ($assignments as $assignment) {
                $replacementRoleId = null;
                $otherRoles = $this->db()->table('community_services.event_team_role_assignments')
                    ->where('organisation_id', $organisationId)->where('actor_id', $roleAssignment->actor_id)
                    ->where('id', '<>', $roleAssignmentId)->whereNull('revoked_at')->get();
                foreach ($otherRoles as $otherRoleAssignment) {
                    $otherRole = self::TEAM_ROLES[(string) $otherRoleAssignment->role_key] ?? null;
                    if ($otherRole === null || ! in_array((string) $assignment->permission_slug, $otherRole['permissions'], true)) {
                        continue;
                    }
                    $coversAssignment = $assignment->scope_type === 'organisation'
                        ? $otherRoleAssignment->scope_type === 'organisation'
                        : ($otherRoleAssignment->scope_type === 'organisation'
                            || ($otherRoleAssignment->scope_type === 'event' && $otherRoleAssignment->event_id === $assignment->event_id));
                    if ($coversAssignment) {
                        $replacementRoleId = (string) $otherRoleAssignment->id;
                        break;
                    }
                }
                if ($replacementRoleId !== null) {
                    $this->db()->table('community_services.event_authority_assignments')->where('id', $assignment->id)
                        ->update(['team_role_assignment_id' => $replacementRoleId, 'updated_at' => now()]);
                    continue;
                }
                $now = now();
                $this->db()->table('community_services.event_authority_assignments')->where('id', $assignment->id)->update([
                    'revoked_by_actor_id' => $actorId, 'revoked_at' => $now, 'updated_at' => $now,
                ]);
                $this->assignmentAudit($assignment, 'revoked', $actorId, $reasonCode, $correlationId);
                $this->afterAudit('events.assignment.revoked', 'event_authority_assignment', (string) $assignment->id, $actorId, $correlationId, $reasonCode);
            }
            $now = now();
            $this->db()->table('community_services.event_team_role_assignments')->where('id', $roleAssignmentId)->update([
                'revoked_by_actor_id' => $actorId, 'revoked_at' => $now, 'reason_code' => $reasonCode, 'updated_at' => $now,
            ]);
            $roleSlug = $role['slug'];
            $hasOtherRoleAssignment = $this->db()->table('community_services.event_team_role_assignments')
                ->where('actor_id', $roleAssignment->actor_id)->where('role_key', $roleAssignment->role_key)->whereNull('revoked_at')->exists();
            if (! $hasOtherRoleAssignment) {
                $ownedUserRoleId = $this->db()->table('community_services.event_team_role_assignments')
                    ->where('actor_id', $roleAssignment->actor_id)->where('role_key', $roleAssignment->role_key)
                    ->whereNotNull('global_user_role_id')->value('global_user_role_id');
                if ($ownedUserRoleId !== null) {
                    DB::connection('identity')->table('identity.user_roles')->where('id', $ownedUserRoleId)->delete();
                }
            }
            app(PermissionResolverService::class)->invalidateCache((string) $roleAssignment->actor_id);
            $this->afterAudit('events.team_role.revoked', 'event_team_role_assignment', $roleAssignmentId, $actorId, $correlationId, $roleSlug.':'.$reasonCode);
            return ['id' => $roleAssignmentId, 'role_key' => $roleSlug, 'revoked_at' => $now->toISOString()];
        });
    }

    /** @return list<array{id: string, display_name: string, email: ?string, mobile_number: ?string}> */
    public function listOrganisationMembers(string $organisationId, string $actorId): array
    {
        $this->membership->assertActiveStaffAffiliation($actorId, $organisationId);
        $this->requireOrganisationStaffManager($actorId, $organisationId);
        $staffIds = $this->db()->table('community_services.event_organisation_staff_affiliations')
            ->where('organisation_id', $organisationId)->where('status', 'active')->pluck('user_id')->all();
        $users = DB::connection('identity')->table('identity.users as user')
            ->join('identity.admin_users as account', 'account.identity_user_id', '=', 'user.id')
            ->where('user.actor_type', 'ADMIN')->where('user.status', 'active')->where('account.status', 'active')
            ->whereIn('user.id', $staffIds)->orderBy('user.email')
            ->get(['user.id', 'user.email', 'user.mobile_number']);
        return $this->presentActorOptions($users->all());
    }

    /** @return list<array{id: string, display_name: string, email: ?string, mobile_number: ?string}> */
    public function listInvitationCustomers(string $eventId, string $actorId, ?string $search = null): array
    {
        $event = $this->event($eventId);
        $organisationId = (string) $event->organisation_id;
        $this->membership->assertActiveStaffAffiliation($actorId, $organisationId);
        $this->authorization->assertEvent($actorId, $organisationId, $eventId, EventPermissions::UPDATE);
        $query = DB::connection('identity')->table('identity.users')->where('actor_type', 'CUSTOMER')->where('status', 'active');
        $search = trim((string) $search);
        if ($search !== '') {
            $query->where(static function ($builder) use ($search): void {
                $builder->where('email', 'ilike', '%'.$search.'%')->orWhere('mobile_number', 'ilike', '%'.$search.'%');
            });
        }
        $users = $query->orderBy('email')->limit(100)->get(['id', 'email', 'mobile_number']);
        return $this->presentActorOptions($users->all());
    }

    /** @param array<int, object> $users @return list<array{id: string, display_name: string, email: ?string, mobile_number: ?string}> */
    private function presentActorOptions(array $users): array
    {
        if ($users === []) return [];
        $ids = array_map(static fn (object $user): string => (string) $user->id, $users);
        $profiles = DB::connection('profile')->table('profile.user_profiles')->whereIn('user_id', $ids)
            ->get(['user_id', 'first_name', 'last_name'])->keyBy('user_id');
        return array_map(static function (object $user) use ($profiles): array {
            $profile = $profiles->get((string) $user->id);
            $name = trim(implode(' ', array_filter([$profile?->first_name, $profile?->last_name])));
            return [
                'id' => (string) $user->id,
                'display_name' => $name !== '' ? $name : (string) ($user->email ?: $user->mobile_number ?: 'Unnamed user'),
                'email' => $user->email === null ? null : (string) $user->email,
                'mobile_number' => $user->mobile_number === null ? null : (string) $user->mobile_number,
            ];
        }, $users);
    }

    /** @return array<string, mixed> */
    public function grantEventAssignment(
        string $eventId,
        string $targetActorId,
        string $permission,
        string $actorId,
        string $reasonCode,
        string $correlationId,
    ): array {
        $event = $this->event($eventId);
        if ($permission === EventPermissions::CREATE || ! in_array($permission, EventPermissions::all(), true)) {
            throw ValidationException::withMessages(['permission_slug' => 'This permission cannot be assigned at event scope.']);
        }
        if ($permission === EventPermissions::GATE_VALIDATE) {
            throw ValidationException::withMessages(['permission_slug' => 'Gate assignment requires a registered gate resource.']);
        }

        return $this->grant('event', $eventId, (string) $event->organisation_id, $eventId, null, $targetActorId, $permission, $actorId, $reasonCode, $correlationId);
    }

    /** @return array<string, mixed> */
    public function createGate(string $eventId, string $name, string $actorId, string $correlationId): array
    {
        $event = $this->event($eventId);
        $organisationId = (string) $event->organisation_id;
        $this->membership->assertActiveStaffAffiliation($actorId, $organisationId);
        $this->authorization->assertEvent($actorId, $organisationId, $eventId, EventPermissions::GATE_ASSIGNMENT_MANAGE);
        $name = trim($name);
        abort_if($name === '', 422, 'Gate name is required.');

        return $this->db()->transaction(function () use ($eventId, $organisationId, $name, $actorId, $correlationId): array {
            $this->membership->assertActiveStaffAffiliation($actorId, $organisationId);
            $this->authorization->lockEventAssignment($actorId, $organisationId, $eventId, EventPermissions::GATE_ASSIGNMENT_MANAGE);
            $lockedEvent = $this->db()->table('community_services.event_drafts')
                ->where('id', $eventId)->where('organisation_id', $organisationId)->lockForUpdate()->first();
            abort_if($lockedEvent === null, 404, 'Event was not found in the requested organisation.');
            abort_if($this->db()->table('community_services.event_gates')->where('event_id', $eventId)->where('name', $name)->exists(), 409, 'A gate with this name already exists for the event.');
            $now = now();
            /** @var array<string, mixed> $gate */
            $gate = [
                'id' => (string) Uuid::uuid7(), 'organisation_id' => $organisationId,
                'event_id' => $eventId, 'name' => $name, 'status' => 'active',
                'created_by_actor_id' => $actorId, 'created_at' => $now, 'updated_at' => $now,
            ];
            $this->db()->table('community_services.event_gates')->insert($gate);
            $this->db()->table('community_services.event_gate_audit')->insert([
                'id' => (string) Uuid::uuid7(), 'gate_id' => $gate['id'], 'event_id' => $eventId,
                'actor_id' => $actorId, 'action' => 'created', 'correlation_id' => $correlationId, 'created_at' => $now,
            ]);
            $this->afterAudit('events.gate.created', 'event_gate', $gate['id'], $actorId, $correlationId, null);

            return $gate;
        });
    }

    /** @return list<array{id: string, event_id: string, name: string, status: string}> */
    public function listGates(string $eventId, string $actorId): array
    {
        $event = $this->event($eventId);
        $organisationId = (string) $event->organisation_id;
        $this->membership->assertActiveStaffAffiliation($actorId, $organisationId);
        $this->authorization->assertEvent($actorId, $organisationId, $eventId, EventPermissions::GATE_ASSIGNMENT_MANAGE);

        $gates = $this->db()->table('community_services.event_gates')->where('event_id', $eventId)
            ->where('organisation_id', $organisationId)->orderBy('name')->get(['id', 'event_id', 'name', 'status'])
            ->map(static fn (object $gate): array => [
                'id' => (string) $gate->id, 'event_id' => (string) $gate->event_id,
                'name' => (string) $gate->name, 'status' => (string) $gate->status,
                'assignments' => [],
            ]);
        $gateIds = $gates->pluck('id')->all();
        if ($gateIds === []) return [];
        $assignments = $this->db()->table('community_services.event_authority_assignments')
            ->where('scope_type', 'gate')->whereIn('gate_id', $gateIds)->orderBy('granted_at')->get()
            ->groupBy('gate_id');
        $actorIds = $assignments->flatten(1)->pluck('actor_id')->unique()->values()->all();
        $users = DB::connection('identity')->table('identity.users')->whereIn('id', $actorIds)
            ->get(['id', 'email', 'mobile_number'])->keyBy('id');
        return $gates->map(static function (array $gate) use ($assignments, $users): array {
            $gate['assignments'] = ($assignments->get($gate['id']) ?? collect())->map(static function (object $assignment) use ($users): array {
                $user = $users->get((string) $assignment->actor_id);
                return [
                    'id' => (string) $assignment->id, 'actor_id' => (string) $assignment->actor_id,
                    'email' => $user?->email, 'mobile_number' => $user?->mobile_number,
                    'permission_slug' => (string) $assignment->permission_slug,
                    'revoked_at' => $assignment->revoked_at,
                ];
            })->all();
            return $gate;
        })->all();
    }

    /** Active, affiliated Agents who already hold the global gate validation permission. */
    public function listGateAttendants(string $eventId, string $actorId): array
    {
        $event = $this->event($eventId);
        $organisationId = (string) $event->organisation_id;
        $this->membership->assertActiveStaffAffiliation($actorId, $organisationId);
        $this->authorization->assertEvent($actorId, $organisationId, $eventId, EventPermissions::GATE_ASSIGNMENT_MANAGE);
        $staffIds = $this->db()->table('community_services.event_organisation_staff_affiliations')
            ->where('organisation_id', $organisationId)->where('status', 'active')->pluck('user_id')->all();
        $activeAgentIds = DB::connection('platform')->table('agent.agents')->where('status', 'active')
            ->whereIn('user_id', $staffIds)->pluck('user_id')->all();
        $agents = DB::connection('identity')->table('identity.users as user')
            ->whereIn('user.id', $activeAgentIds)->where('user.actor_type', 'AGENT')
            ->where('user.status', 'active')
            ->orderBy('user.email')->get(['user.id', 'user.email', 'user.mobile_number']);
        return $agents->filter(fn (object $user): bool => $this->identity->hasPermission((string) $user->id, EventPermissions::GATE_VALIDATE))
            ->map(static fn (object $user): array => [
                'id' => (string) $user->id, 'display_name' => (string) ($user->email ?: $user->mobile_number ?: 'Agent'),
                'email' => $user->email, 'mobile_number' => $user->mobile_number,
            ])->values()->all();
    }

    /** @return array<string, mixed> */
    public function grantGateValidation(string $gateId, string $targetActorId, string $actorId, string $reasonCode, string $correlationId): array
    {
        abort_if($actorId === $targetActorId, 403, 'Gate managers cannot assign validation authority to themselves.');
        $gate = $this->gate($gateId);
        $target = DB::connection('identity')->table('identity.users')
            ->where('id', $targetActorId)->where('actor_type', 'AGENT')->where('status', 'active')->exists()
            && DB::connection('platform')->table('agent.agents')->where('user_id', $targetActorId)->where('status', 'active')->exists();
        abort_unless($target, 422, 'Gate validation can only be assigned to an approved, active Agent.');
        abort_unless($this->identity->hasPermission($targetActorId, EventPermissions::GATE_VALIDATE), 422,
            'The Agent must first receive the global Events Gate Validate permission.');

        return $this->grant('gate', $gateId, (string) $gate->organisation_id, (string) $gate->event_id, $gateId,
            $targetActorId, EventPermissions::GATE_VALIDATE, $actorId, $reasonCode, $correlationId);
    }

    /** @return array<string, mixed> */
    public function revokeAssignment(string $assignmentId, string $actorId, string $reasonCode, string $correlationId): array
    {
        return $this->db()->transaction(function () use ($assignmentId, $actorId, $reasonCode, $correlationId): array {
            $assignment = $this->db()->table('community_services.event_authority_assignments')
                ->where('id', $assignmentId)->lockForUpdate()->first();
            abort_if($assignment === null, 404, 'Events assignment not found.');
            if ($assignment->scope_type === 'gate') {
                $this->membership->assertActiveStaffAffiliation($actorId, (string) $assignment->organisation_id);
                $this->authorization->lockEventAssignment(
                    $actorId, (string) $assignment->organisation_id, (string) $assignment->event_id,
                    EventPermissions::GATE_ASSIGNMENT_MANAGE,
                );
            } else {
                $authorityType = $this->authorityType((string) $assignment->permission_slug);
                $this->requireAssignmentAdministrator($actorId, (string) $assignment->organisation_id, $authorityType, 'revoke');
            }
            if ($assignment->revoked_at !== null) {
                return (array) $assignment;
            }

            $now = now();
            $this->db()->table('community_services.event_authority_assignments')->where('id', $assignmentId)->update([
                'revoked_by_actor_id' => $actorId, 'revoked_at' => $now, 'updated_at' => $now,
            ]);
            $this->assignmentAudit($assignment, 'revoked', $actorId, $reasonCode, $correlationId);
            $result = (array) $assignment;
            $result['revoked_by_actor_id'] = $actorId;
            $result['revoked_at'] = $now->toISOString();
            $this->afterAudit('events.assignment.revoked', 'event_authority_assignment', $assignmentId, $actorId, $correlationId, $reasonCode);

            return $result;
        });
    }

    /** @return list<array<string, mixed>> */
    public function listAssignmentsIssuedBy(string $organisationId, string $authorityType, string $issuerActorId, string $actorId, string $correlationId): array
    {
        return $this->db()->transaction(function () use ($organisationId, $authorityType, $issuerActorId, $actorId, $correlationId): array {
            $this->validateAuthorityType($authorityType);
            $this->requireAssignmentAdministrator($actorId, $organisationId, $authorityType, 'revoke');
            $query = $this->db()->table('community_services.event_authority_assignments')
                ->where('organisation_id', $organisationId)->where('granted_by_actor_id', $issuerActorId)
                ->orderBy('granted_at')->orderBy('id');
            if ($authorityType === 'finance') {
                $query->whereIn('permission_slug', self::FINANCE_PERMISSIONS);
            } else {
                $query->whereNotIn('permission_slug', self::FINANCE_PERMISSIONS);
            }
            $rows = $query->get()->map(static fn (object $row): array => (array) $row)->all();
            $this->db()->table('community_services.event_assignment_access_audit')->insert([
                'id' => (string) Uuid::uuid7(), 'actor_id' => $actorId,
                'organisation_id' => $organisationId, 'issuer_actor_id' => $issuerActorId,
                'authority_type' => $authorityType, 'correlation_id' => $correlationId, 'created_at' => now(),
            ]);
            $this->afterAudit('events.assignment.issuer_history_viewed', 'organisation', $organisationId, $actorId, $correlationId, $issuerActorId);

            return $rows;
        });
    }

    /** @return array<string, mixed> */
    public function delegateAdministrator(
        string $organisationId,
        string $targetActorId,
        string $authorityType,
        string $approvalReference,
        string $actorId,
        string $correlationId,
    ): array {
        $this->validateAuthorityType($authorityType);
        abort_unless($actorId !== $targetActorId, 403, 'Self-assignment is prohibited.');

        return $this->db()->transaction(function () use ($organisationId, $targetActorId, $authorityType, $approvalReference, $actorId, $correlationId): array {
            $this->requireAssignmentAdministrator($actorId, $organisationId, $authorityType, 'grant');
            $this->membership->assertActiveStaffAffiliation($targetActorId, $organisationId);
            foreach ([EventPermissions::ASSIGNMENT_GRANT, EventPermissions::ASSIGNMENT_REVOKE] as $requiredPermission) {
                abort_unless($this->identity->hasPermission($targetActorId, $requiredPermission), 403, 'Target lacks the required assignment-administration permission.');
            }
            $existing = $this->db()->table('community_services.event_assignment_administrators')
                ->where('organisation_id', $organisationId)->where('actor_id', $targetActorId)
                ->where('authority_type', $authorityType)->whereNull('revoked_at')->first();
            if ($existing !== null) {
                abort_unless(
                    $existing->granted_by_actor_id === $actorId && $existing->approval_reference === $approvalReference,
                    409,
                    'An active administrator already exists with different approval evidence.',
                );

                return (array) $existing;
            }
            $record = $this->administratorRecord($organisationId, $targetActorId, $authorityType, 'delegated', $actorId, null, null, $approvalReference);
            $this->db()->table('community_services.event_assignment_administrators')->insert($record);
            $this->administratorAudit($record, 'delegated', $actorId, $correlationId, null);
            $this->afterAudit('events.assignment_administrator.delegated', 'event_assignment_administrator', $record['id'], $actorId, $correlationId, $approvalReference);

            return $record;
        });
    }

    /** @return array<string, mixed> */
    public function revokeAdministrator(string $administratorId, string $actorId, string $reasonCode, string $correlationId): array
    {
        return $this->db()->transaction(function () use ($administratorId, $actorId, $reasonCode, $correlationId): array {
            $record = $this->db()->table('community_services.event_assignment_administrators')
                ->where('id', $administratorId)->lockForUpdate()->first();
            abort_if($record === null, 404, 'Assignment administrator not found.');
            $this->requireAssignmentAdministrator($actorId, (string) $record->organisation_id, (string) $record->authority_type, 'revoke');
            if ($record->revoked_at !== null) {
                return (array) $record;
            }
            $now = now();
            $this->db()->table('community_services.event_assignment_administrators')->where('id', $administratorId)->update([
                'revoked_by_actor_id' => $actorId, 'revoked_at' => $now, 'updated_at' => $now,
            ]);
            $updated = (array) $record;
            $updated['revoked_by_actor_id'] = $actorId;
            $updated['revoked_at'] = $now->toISOString();
            $this->administratorAudit($updated, 'revoked', $actorId, $correlationId, $reasonCode);
            $this->afterAudit('events.assignment_administrator.revoked', 'event_assignment_administrator', $administratorId, $actorId, $correlationId, $reasonCode);

            return $updated;
        });
    }

    /** @return array<string, mixed> */
    /** @return array<string, mixed> */
    private function grant(string $scopeType, string $scopeId, string $organisationId, ?string $eventId, ?string $gateId, string $targetActorId, string $permission, string $actorId, string $reasonCode, string $correlationId, ?string $teamRoleAssignmentId = null, ?string $authorityTypeOverride = null): array
    {
        return $this->db()->transaction(function () use ($scopeType, $scopeId, $organisationId, $eventId, $gateId, $targetActorId, $permission, $actorId, $reasonCode, $correlationId, $teamRoleAssignmentId, $authorityTypeOverride): array {
            if ($scopeType === 'gate') {
                abort_unless($permission === EventPermissions::GATE_VALIDATE && $eventId !== null && $gateId !== null, 403, 'Gate managers may delegate gate validation only.');
                $gate = $this->db()->table('community_services.event_gates')->where('id', $gateId)
                    ->where('event_id', $eventId)->where('organisation_id', $organisationId)
                    ->where('status', 'active')->lockForUpdate()->first();
                abort_if($gate === null, 404, 'Active gate does not belong to the requested event.');
                $this->membership->assertActiveStaffAffiliation($actorId, $organisationId);
                $this->authorization->lockEventAssignment($actorId, $organisationId, $eventId, EventPermissions::GATE_ASSIGNMENT_MANAGE);
            } else {
                if ($teamRoleAssignmentId !== null) {
                    $this->requireOrganisationStaffManager($actorId, $organisationId);
                } else {
                    $authorityType = $authorityTypeOverride ?? $this->authorityType($permission);
                    $this->requireAssignmentAdministrator($actorId, $organisationId, $authorityType, 'grant');
                }
            }
            $this->membership->assertActiveStaffAffiliation($targetActorId, $organisationId);
            if ($scopeType === 'event') {
                $this->event((string) $eventId, $organisationId);
            }
            $existing = $this->db()->table('community_services.event_authority_assignments')
                ->where('scope_type', $scopeType)->where('scope_id', $scopeId)->where('actor_id', $targetActorId)
                ->where('permission_slug', $permission)->whereNull('revoked_at')->first();
            if ($existing !== null) {
                return (array) $existing;
            }
            $now = now();
            $assignment = [
                'id' => (string) Uuid::uuid7(), 'scope_type' => $scopeType, 'scope_id' => $scopeId,
                'organisation_id' => $organisationId, 'event_id' => $eventId, 'gate_id' => $gateId,
                'actor_id' => $targetActorId, 'permission_slug' => $permission,
                'granted_by_actor_id' => $actorId, 'granted_at' => $now,
                'team_role_assignment_id' => $teamRoleAssignmentId,
                'revoked_by_actor_id' => null, 'revoked_at' => null,
                'created_at' => $now, 'updated_at' => $now,
            ];
            $inserted = $this->db()->table('community_services.event_authority_assignments')->insertOrIgnore($assignment);
            if ($inserted === 0) {
                $duplicate = $this->db()->table('community_services.event_authority_assignments')
                    ->where('scope_type', $scopeType)->where('scope_id', $scopeId)->where('actor_id', $targetActorId)
                    ->where('permission_slug', $permission)->whereNull('revoked_at')->first();
                abort_if($duplicate === null, 409, 'Assignment conflicts with an existing authority record.');

                return (array) $duplicate;
            }
            $this->assignmentAudit((object) $assignment, 'granted', $actorId, $reasonCode, $correlationId);
            $this->afterAudit('events.assignment.granted', 'event_authority_assignment', $assignment['id'], $actorId, $correlationId, $reasonCode);

            return $assignment;
        });
    }

    private function requireAssignmentAdministrator(string $actorId, string $organisationId, string $authorityType, string $action): object
    {
        if ($this->identity->hasPermission($actorId, EventOrganisationPermissions::STAFF_MANAGE)) {
            $this->requireOrganisationStaffManager($actorId, $organisationId);
            return (object) ['organisation_id' => $organisationId, 'actor_id' => $actorId, 'authority_type' => $authorityType];
        }
        $permission = $action === 'grant' ? EventPermissions::ASSIGNMENT_GRANT : EventPermissions::ASSIGNMENT_REVOKE;
        abort_unless($this->identity->hasPermission($actorId, $permission), 403, 'Assignment administration permission is required.');
        $this->membership->assertActiveStaffAffiliation($actorId, $organisationId);
        $record = $this->db()->table('community_services.event_assignment_administrators')
            ->where('organisation_id', $organisationId)->where('actor_id', $actorId)
            ->where('authority_type', $authorityType)->whereNull('revoked_at')->lockForUpdate()->first();
        abort_unless($record !== null, 403, 'An active organisation-scoped assignment-administrator designation is required.');

        return $record;
    }

    private function requireOrganisationStaffManager(string $actorId, string $organisationId): void
    {
        abort_unless($this->identity->hasPermission($actorId, EventOrganisationPermissions::STAFF_MANAGE), 403,
            'Organisation staff management permission is required to assign Events team roles.');
        $activeAdmin = DB::connection('identity')->table('identity.users as user')
            ->join('identity.admin_users as account', 'account.identity_user_id', '=', 'user.id')
            ->where('user.id', $actorId)->where('user.actor_type', 'ADMIN')
            ->where('user.status', 'active')->where('account.status', 'active')->exists();
        abort_unless($activeAdmin, 403, 'An active Admin account is required to manage Events team roles.');
        $this->membership->assertActiveStaffAffiliation($actorId, $organisationId);
        $activeOrganisation = $this->db()->table('community_services.event_organisations')
            ->where('id', $organisationId)->where('status', 'active')->exists();
        abort_unless($activeOrganisation, 409, 'Events team roles can only be managed for an approved, active organisation.');
    }

    private function authorityType(string $permission): string
    {
        abort_unless(in_array($permission, EventPermissions::all(), true), 422, 'Unknown or non-assignable Events permission.');

        return in_array($permission, self::FINANCE_PERMISSIONS, true) ? 'finance' : 'organisation';
    }

    private function validateAuthorityType(string $authorityType): void
    {
        abort_unless(in_array($authorityType, ['organisation', 'finance'], true), 422, 'Authority type must be organisation or finance.');
    }

    private function event(string $eventId, ?string $organisationId = null): object
    {
        $query = $this->db()->table('community_services.event_drafts')->where('id', $eventId);
        if ($organisationId !== null) {
            $query->where('organisation_id', $organisationId);
        }
        $event = $query->first();
        abort_if($event === null, 404, 'Event was not found in the requested organisation.');

        return $event;
    }

    private function gate(string $gateId): object
    {
        $gate = $this->db()->table('community_services.event_gates')
            ->where('id', $gateId)->where('status', 'active')->first();
        abort_if($gate === null, 404, 'Active event gate was not found.');

        return $gate;
    }

    /** @return array<string, mixed> */
    private function administratorRecord(string $organisationId, string $actorId, string $authorityType, string $source, string $grantorId, ?string $approverOne, ?string $approverTwo, string $approvalReference): array
    {
        abort_if(trim($approvalReference) === '', 422, 'An approval reference is required.');
        $this->assertApprovalReferenceAvailable($approvalReference);

        return [
            'id' => (string) Uuid::uuid7(), 'organisation_id' => $organisationId,
            'actor_id' => $actorId, 'authority_type' => $authorityType, 'grant_source' => $source,
            'granted_by_actor_id' => $grantorId, 'approver_one_actor_id' => $approverOne,
            'approver_two_actor_id' => $approverTwo, 'approval_reference' => $approvalReference,
            'granted_at' => now(), 'revoked_by_actor_id' => null, 'revoked_at' => null,
            'created_at' => now(), 'updated_at' => now(),
        ];
    }

    private function assertApprovalReferenceAvailable(string $approvalReference): void
    {
        abort_if(trim($approvalReference) === '', 422, 'An approval reference is required.');
        abort_if(
            $this->db()->table('community_services.event_assignment_administrators')->where('approval_reference', $approvalReference)->exists(),
            409,
            'Approval reference has already been used.',
        );
    }

    private function assignmentAudit(object $assignment, string $action, string $actorId, ?string $reason, string $correlationId): void
    {
        $this->db()->table('community_services.event_authority_assignment_audit')->insert([
            'id' => (string) Uuid::uuid7(), 'assignment_id' => $assignment->id, 'action' => $action,
            'actor_id' => $actorId, 'target_actor_id' => $assignment->actor_id,
            'scope_type' => $assignment->scope_type, 'scope_id' => $assignment->scope_id,
            'permission_slug' => $assignment->permission_slug, 'reason_code' => $reason,
            'correlation_id' => $correlationId, 'created_at' => now(),
        ]);
    }

    private function administratorAudit(array $record, string $action, string $actorId, string $correlationId, ?string $reason): void
    {
        $this->db()->table('community_services.event_assignment_administrator_audit')->insert([
            'id' => (string) Uuid::uuid7(), 'administrator_record_id' => $record['id'], 'action' => $action,
            'actor_id' => $actorId, 'target_actor_id' => $record['actor_id'],
            'organisation_id' => $record['organisation_id'], 'authority_type' => $record['authority_type'],
            'approver_one_actor_id' => $record['approver_one_actor_id'],
            'approver_two_actor_id' => $record['approver_two_actor_id'],
            'approval_reference' => $record['approval_reference'], 'reason_code' => $reason,
            'correlation_id' => $correlationId, 'created_at' => now(),
        ]);
    }

    private function afterAudit(string $action, string $resourceType, string $resourceId, string $actorId, string $correlationId, ?string $reason): void
    {
        $this->db()->afterCommit(static function () use ($action, $resourceType, $resourceId, $actorId, $correlationId, $reason): void {
            app(AuditServiceInterface::class)->record(new AuditEventData(
                action: $action, actorType: 'user', resourceType: $resourceType,
                correlationId: $correlationId, outcome: 'success', actorId: $actorId,
                resourceId: $resourceId, afterState: ['reason_code' => $reason],
            ));
        });
    }
}
