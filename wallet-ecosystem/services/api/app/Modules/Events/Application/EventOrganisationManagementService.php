<?php

declare(strict_types=1);

namespace App\Modules\Events\Application;

use App\Modules\Identity\Domain\Contracts\IdentityModuleContract;
use App\Modules\Identity\Domain\Services\PermissionResolverService;
use App\Modules\Events\Domain\Permissions\EventOrganisationPermissions;
use App\Modules\Platform\Domain\Contracts\AuditServiceInterface;
use App\Modules\Platform\Domain\ValueObjects\AuditEventData;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

/** Event-only organisation governance. It never writes to Identity organisation or membership tables. */
final class EventOrganisationManagementService
{
    public function __construct(
        private readonly IdentityModuleContract $identity,
        private readonly ?PermissionResolverService $permissionResolver = null,
        private readonly ?AuditServiceInterface $audit = null,
    ) {}

    public function index(string $actorId, string $stage = 'all'): array
    {
        $this->requirePermission($actorId, match ($stage) {
            'mine' => EventOrganisationPermissions::REQUEST, 'pending_review' => EventOrganisationPermissions::REVIEW,
            'pending_approval' => EventOrganisationPermissions::APPROVE, default => EventOrganisationPermissions::READ,
        });
        $query = DB::connection('community_services')->table('community_services.event_organisations as organisation')
            ->select('organisation.*');
        if (in_array($stage, ['pending_review', 'pending_approval', 'active', 'rejected', 'suspended'], true)) {
            $query->where('organisation.status', $stage);
        }
        if ($stage === 'mine') {
            $query->where('organisation.requested_by', $actorId);
        }
        $organisations = $query->orderByDesc('organisation.created_at')->get();
        $actorIds = $organisations->flatMap(static fn ($organisation): array => array_filter([
            $organisation->requested_by,
            $organisation->reviewed_by,
            $organisation->approved_by,
        ]))->unique()->values();
        $users = DB::connection('identity')->table('identity.users')->whereIn('id', $actorIds)
            ->get(['id', 'email'])->keyBy('id');

        return $organisations->map(static function ($organisation) use ($users): array {
            $row = (array) $organisation;
            $row['creator_email'] = $users->get((string) $organisation->requested_by)?->email;
            $row['reviewer_email'] = $organisation->reviewed_by === null
                ? null : $users->get((string) $organisation->reviewed_by)?->email;
            $row['approver_email'] = $organisation->approved_by === null
                ? null : $users->get((string) $organisation->approved_by)?->email;

            return $row;
        })->all();
    }

    public function requireStaffAssignmentPermission(string $actorId): void
    {
        $this->requirePermission($actorId, EventOrganisationPermissions::STAFF_MANAGE);
    }

    public function create(string $actorId, array $input): array
    {
        $this->requirePermission($actorId, EventOrganisationPermissions::REQUEST);
        $data = Validator::make($input, [
            'registry_reference' => ['required', 'string', 'max:120'], 'display_name' => ['required', 'string', 'max:200'],
            'evidence_reference' => ['required', 'string', 'max:255'], 'country_id' => ['nullable', 'uuid'],
            'organisation_type' => ['required', 'in:event_organiser,promoter,other'],
        ])->validate();
        $data['registry_reference'] = trim($data['registry_reference']);
        $data['display_name'] = trim($data['display_name']);
        $db = DB::connection('community_services');
        $id = (string) Uuid::uuid7();
        $db->transaction(function () use ($db, $id, $actorId, $data): void {
            $db->select('SELECT pg_advisory_xact_lock(hashtext(?))', ['events:organisation:registry-reference']);
            if (($data['country_id'] ?? null) !== null && ! DB::connection('identity')->table('identity.geographic_locations')
                ->where('id', $data['country_id'])->where('level', 'country')->where('active', true)->exists()) {
                throw ValidationException::withMessages(['country_id' => 'Choose an active country.']);
            }
            $existing = $db->table('community_services.event_organisations')->whereRaw('lower(registry_reference) = lower(?)', [$data['registry_reference']])->exists();
            abort_if($existing, 409, 'An Events organisation with this registry reference already exists.');
            $db->table('community_services.event_organisations')->insert($data + [
                'id' => $id, 'status' => 'pending_review', 'requested_by' => $actorId,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->record($db, 'organisation', $id, 'requested', $actorId, null, 'pending_review');
        });

        return ['id' => $id, 'status' => 'pending_review'];
    }

    public function review(string $id, string $decision, ?string $comments, string $actorId): void
    {
        $this->requirePermission($actorId, EventOrganisationPermissions::REVIEW);
        abort_unless(in_array($decision, ['pending_approval', 'rejected'], true), 422, 'Choose forward for approval or reject.');
        $db = DB::connection('community_services');
        $db->transaction(function () use ($db, $id, $decision, $comments, $actorId): void {
            $org = $db->table('community_services.event_organisations')->where('id', $id)->lockForUpdate()->first();
            abort_if($org === null || $org->status !== 'pending_review', 409, 'Events organisation is not awaiting review.');
            abort_if($org->requested_by === $actorId, 403, 'The organisation requester cannot review this request.');
            $db->table('community_services.event_organisations')->where('id', $id)->update([
                'status' => $decision, 'reviewed_by' => $actorId, 'reviewer_comments' => $comments, 'updated_at' => now(),
            ]);
            $this->record($db, 'organisation', $id, 'reviewed', $actorId, 'pending_review', $decision);
        });
    }

    public function approve(string $id, string $decision, ?string $comments, string $actorId): void
    {
        $this->requirePermission($actorId, EventOrganisationPermissions::APPROVE);
        abort_unless(in_array($decision, ['active', 'rejected'], true), 422, 'Choose approve or reject.');
        $db = DB::connection('community_services');
        $db->transaction(function () use ($db, $id, $decision, $comments, $actorId): void {
            $org = $db->table('community_services.event_organisations')->where('id', $id)->lockForUpdate()->first();
            abort_if($org === null || $org->status !== 'pending_approval', 409, 'Events organisation is not awaiting approval.');
            abort_if($org->requested_by === $actorId || $org->reviewed_by === $actorId, 403, 'A separate approver is required.');
            $db->table('community_services.event_organisations')->where('id', $id)->update([
                'status' => $decision, 'approved_by' => $actorId, 'approver_comments' => $comments, 'updated_at' => now(),
            ]);
            $this->record($db, 'organisation', $id, 'approved', $actorId, 'pending_approval', $decision);
            if ($decision === 'active') {
                $affiliation = $db->table('community_services.event_organisation_staff_affiliations')
                    ->where('organisation_id', $id)->where('user_id', $org->requested_by)->lockForUpdate()->first();
                $values = [
                    'status' => 'active', 'evidence_reference' => 'organisation-onboarding-requester',
                    'requested_by' => $org->requested_by, 'reviewed_by' => $actorId, 'updated_at' => now(),
                ];
                if ($affiliation === null) {
                    $affiliationId = (string) Uuid::uuid7();
                    $db->table('community_services.event_organisation_staff_affiliations')->insert($values + [
                        'id' => $affiliationId, 'organisation_id' => $id,
                        'user_id' => $org->requested_by, 'created_at' => now(),
                    ]);
                    $this->record($db, 'staff_affiliation', $affiliationId, 'initial_staff_assigned', $actorId, null, 'active');
                } elseif ($affiliation->status !== 'active') {
                    $db->table('community_services.event_organisation_staff_affiliations')
                        ->where('id', $affiliation->id)->update($values);
                    $this->record($db, 'staff_affiliation', (string) $affiliation->id, 'initial_staff_assigned', $actorId, (string) $affiliation->status, 'active');
                }
            }
        });
    }

    public function staff(string $organisationId, string $actorId): array
    {
        $this->requireAnyPermission($actorId, [EventOrganisationPermissions::READ, EventOrganisationPermissions::STAFF_MANAGE]);
        $affiliations = DB::connection('community_services')->table('community_services.event_organisation_staff_affiliations')
            ->where('organisation_id', $organisationId)->orderBy('created_at')->get();
        $users = DB::connection('identity')->table('identity.users')->whereIn('id', $affiliations->pluck('user_id')->all())
            ->get(['id', 'email', 'mobile_number', 'actor_type'])->keyBy('id');

        return $affiliations->map(function ($affiliation) use ($users): array {
            $user = $users->get((string) $affiliation->user_id);

            return [
                'id' => (string) $affiliation->id, 'user_id' => (string) $affiliation->user_id,
                'status' => (string) $affiliation->status, 'evidence_reference' => $affiliation->evidence_reference,
                'created_at' => $affiliation->created_at, 'email' => $user?->email,
                'mobile_number' => $user?->mobile_number, 'actor_type' => $user?->actor_type,
                'has_gate_validate_permission' => $user?->actor_type === 'AGENT'
                    && $this->identity->hasPermission((string) $affiliation->user_id, 'events.gate.validate'),
            ];
        })->all();
    }

    /** Grants only the local, gate-validation-only role to an affiliated active Agent. */
    public function grantGateAttendantRole(string $organisationId, string $agentUserId, string $actorId, string $correlationId): array
    {
        $this->requireEventsAssignmentAdministration($actorId, $organisationId);
        $db = DB::connection('community_services');
        $organisation = $db->table('community_services.event_organisations')->where('id', $organisationId)->where('status', 'active')->first(['id']);
        abort_if($organisation === null, 404, 'Active Events organisation was not found.');
        $affiliated = $db->table('community_services.event_organisation_staff_affiliations')
            ->where('organisation_id', $organisationId)->where('user_id', $agentUserId)->where('status', 'active')->exists();
        abort_unless($affiliated, 403, 'The Agent must have an active affiliation with this Events organisation.');
        $activeAgent = DB::connection('identity')->table('identity.users')->where('id', $agentUserId)
            ->where('actor_type', 'AGENT')->where('status', 'active')->exists()
            && DB::connection('platform')->table('agent.agents')->where('user_id', $agentUserId)->where('status', 'active')->exists();
        abort_unless($activeAgent, 422, 'Gate validation access can only be granted to an approved, active Agent.');

        $identityDb = DB::connection('identity');
        $role = $identityDb->table('identity.roles')->where('slug', 'events-gate-attendant')->whereNull('deleted_at')->first(['id', 'slug']);
        abort_if($role === null, 409, 'The Events role catalogue is not installed. Run the Events team-role migration first.');
        $rolePermissions = $identityDb->table('identity.role_permissions as assignment')
            ->join('identity.permissions as permission', 'permission.id', '=', 'assignment.permission_id')
            ->where('assignment.role_id', $role->id)->whereNull('permission.deleted_at')->pluck('permission.slug')->all();
        abort_unless($rolePermissions === ['events.gate.validate'] || (count($rolePermissions) === 1 && $rolePermissions[0] === 'events.gate.validate'),
            409, 'The gate attendant role must grant only events.gate.validate.');

        $existing = $identityDb->table('identity.user_roles')->where('user_id', $agentUserId)
            ->where('role_id', $role->id)->where('actor_context', 'AGENT')->exists();
        if (! $existing) {
            $identityDb->table('identity.user_roles')->insert([
                'id' => (string) Uuid::uuid7(), 'user_id' => $agentUserId, 'role_id' => $role->id,
                'actor_context' => 'AGENT', 'created_by_actor_id' => $actorId, 'created_at' => now(),
            ]);
            ($this->audit ?? app(AuditServiceInterface::class))->record(new AuditEventData(
                action: 'identity.user.role.assigned', actorType: 'ADMIN', resourceType: 'identity.user',
                correlationId: $correlationId, outcome: 'success', actorId: $actorId, resourceId: $agentUserId,
                afterState: ['role_id' => (string) $role->id, 'role_slug' => (string) $role->slug, 'actor_context' => 'AGENT'],
            ));
            ($this->permissionResolver ?? app(PermissionResolverService::class))->invalidateCache($agentUserId);
        }

        return ['user_id' => $agentUserId, 'role_slug' => (string) $role->slug, 'actor_context' => 'AGENT', 'permission' => 'events.gate.validate'];
    }

    /** Affiliation to an active Event organisation is effective immediately; it is not a second org approval lifecycle. */
    public function assignStaff(string $organisationId, string $targetUserId, string $actorId, ?string $evidence = null): array
    {
        return $this->assignStaffBatch($organisationId, [$targetUserId], $actorId, $evidence)[0];
    }

    /** @param list<string> $targetUserIds
     *  @return list<array{id:string,organisation_id:string,user_id:string,status:string}>
     */
    public function assignStaffBatch(string $organisationId, array $targetUserIds, string $actorId, ?string $evidence = null): array
    {
        $this->requirePermission($actorId, EventOrganisationPermissions::STAFF_MANAGE);
        abort_if($targetUserIds === [], 422, 'Choose at least one staff account.');
        $db = DB::connection('community_services');

        return $db->transaction(function () use ($db, $organisationId, $targetUserIds, $actorId, $evidence): array {
            $org = $db->table('community_services.event_organisations')->where('id', $organisationId)->lockForUpdate()->first();
            abort_if($org === null || $org->status !== 'active', 409, 'Staff can only be assigned to an active Events organisation.');
            $assigned = [];
            foreach ($targetUserIds as $targetUserId) {
                $validAdmin = DB::connection('identity')->table('identity.users as user')
                    ->join('identity.admin_users as admin', 'admin.identity_user_id', '=', 'user.id')
                    ->where('user.id', $targetUserId)->where('user.actor_type', 'ADMIN')->where('user.status', 'active')->where('admin.status', 'active')->exists();
                $validAgent = DB::connection('identity')->table('identity.users')->where('id', $targetUserId)
                    ->where('actor_type', 'AGENT')->where('status', 'active')->exists()
                    && DB::connection('platform')->table('agent.agents')->where('user_id', $targetUserId)->where('status', 'active')->exists();
                throw_unless($validAdmin || $validAgent, ValidationException::withMessages(['user_ids' => 'Choose only active Admin accounts or approved, active Agent accounts.']));
                $existing = $db->table('community_services.event_organisation_staff_affiliations')->where('organisation_id', $organisationId)->where('user_id', $targetUserId)->lockForUpdate()->first();
                abort_if($existing !== null && $existing->status === 'active', 409, 'A selected account is already assigned to the Events organisation. No staff were assigned.');
                $id = $existing?->id ?? (string) Uuid::uuid7();
                $values = ['status' => 'active', 'evidence_reference' => $evidence, 'requested_by' => $actorId, 'reviewed_by' => $actorId, 'updated_at' => now()];
                if ($existing === null) {
                    $db->table('community_services.event_organisation_staff_affiliations')->insert($values + ['id' => $id, 'organisation_id' => $organisationId, 'user_id' => $targetUserId, 'created_at' => now()]);
                } else {
                    $db->table('community_services.event_organisation_staff_affiliations')->where('id', $id)->update($values);
                }
                $this->record($db, 'staff_affiliation', (string) $id, 'assigned', $actorId, $existing?->status, 'active');
                $assigned[] = ['id' => (string) $id, 'organisation_id' => $organisationId, 'user_id' => $targetUserId, 'status' => 'active'];
            }

            return $assigned;
        });
    }

    public function revokeStaff(string $affiliationId, string $actorId): void
    {
        $this->requirePermission($actorId, EventOrganisationPermissions::STAFF_MANAGE);
        $db = DB::connection('community_services');
        $db->transaction(function () use ($db, $affiliationId, $actorId): void {
            $row = $db->table('community_services.event_organisation_staff_affiliations')->where('id', $affiliationId)->lockForUpdate()->first();
            abort_if($row === null || $row->status !== 'active', 404, 'Active Events staff affiliation was not found.');
            $db->table('community_services.event_organisation_staff_affiliations')->where('id', $affiliationId)->update(['status' => 'revoked', 'updated_at' => now()]);
            $db->table('community_services.event_authority_assignments')->where('organisation_id', $row->organisation_id)->where('actor_id', $row->user_id)->whereNull('revoked_at')->update(['revoked_at' => now(), 'revoked_by_actor_id' => $actorId]);
            $this->record($db, 'staff_affiliation', $affiliationId, 'revoked', $actorId, 'active', 'revoked');
        });
    }

    private function requirePermission(string $actorId, string $permission): void
    {
        abort_unless($this->identity->hasPermission($actorId, $permission), 403, 'Events organisation permission is required.');
        $active = DB::connection('identity')->table('identity.users as user')->join('identity.admin_users as admin', 'admin.identity_user_id', '=', 'user.id')
            ->where('user.id', $actorId)->where('user.actor_type', 'ADMIN')->where('user.status', 'active')->where('admin.status', 'active')->exists();
        abort_unless($active, 403, 'An active Admin account is required to manage Events organisation staff.');
    }

    private function requireEventsAssignmentAdministration(string $actorId, string $organisationId): void
    {
        $this->requirePermission($actorId, EventOrganisationPermissions::STAFF_MANAGE);
        $affiliated = DB::connection('community_services')->table('community_services.event_organisation_staff_affiliations')
            ->where('organisation_id', $organisationId)->where('user_id', $actorId)->where('status', 'active')->exists();
        abort_unless($affiliated, 403, 'An active organisation staff affiliation is required to manage Events team roles.');
        $activeOrganisation = DB::connection('community_services')->table('community_services.event_organisations')
            ->where('id', $organisationId)->where('status', 'active')->exists();
        abort_unless($activeOrganisation, 409, 'Events team roles can only be managed for an approved, active organisation.');
    }

    /** @param list<string> $permissions */
    private function requireAnyPermission(string $actorId, array $permissions): void
    {
        $allowed = false;
        foreach ($permissions as $permission) {
            $allowed = $allowed || $this->identity->hasPermission($actorId, $permission);
        }
        abort_unless($allowed, 403, 'Events organisation permission is required.');
        $active = DB::connection('identity')->table('identity.users as user')->join('identity.admin_users as admin', 'admin.identity_user_id', '=', 'user.id')
            ->where('user.id', $actorId)->where('user.actor_type', 'ADMIN')->where('user.status', 'active')->where('admin.status', 'active')->exists();
        abort_unless($active, 403, 'An active Admin account is required.');
    }

    private function record($db, string $type, string $id, string $action, string $actorId, ?string $previous, string $next): void
    {
        $db->table('community_services.event_organisation_authority_events')->insert([
            'id' => (string) Uuid::uuid7(), 'subject_type' => $type, 'subject_id' => $id, 'action' => $action,
            'actor_id' => $actorId, 'previous_status' => $previous, 'new_status' => $next, 'created_at' => now(),
        ]);
    }
}
