<?php

declare(strict_types=1);

namespace App\Modules\Events\Application;

use App\Modules\Events\Domain\Permissions\EventPermissions;
use App\Modules\Identity\Domain\Contracts\IdentityModuleContract;
use App\Modules\Events\Domain\Contracts\EventOrganisationMembershipAuthority;
use Illuminate\Support\Facades\DB;

/** Combines Identity's coarse permission with an exact, live Events-owned assignment. */
final class ScopedEventAuthorization
{
    public function __construct(
        private readonly IdentityModuleContract $identity,
        private readonly EventOrganisationMembershipAuthority $membership,
    ) {}

    public function assertOrganisation(string $actorId, string $organisationId, string $permission): void
    {
        $this->assertPermission($actorId, $permission);
        $this->membership->assertActiveStaffAffiliation($actorId, $organisationId);
        $assigned = DB::connection('community_services')->table('community_services.event_authority_assignments')
            ->where('scope_type', 'organisation')->where('scope_id', $organisationId)
            ->where('organisation_id', $organisationId)->where('actor_id', $actorId)
            ->where('permission_slug', $permission)->whereNull('revoked_at')->exists();
        abort_unless($assigned, 403, 'An active organisation-scoped Events assignment is required.');
    }

    public function assertEvent(string $actorId, string $organisationId, string $eventId, string $permission): void
    {
        $this->assertPermission($actorId, $permission);
        $db = DB::connection('community_services');
        $event = $db->table('community_services.event_drafts')
            ->where('id', $eventId)->where('organisation_id', $organisationId)->first(['created_by']);
        abort_if($event === null, 404, 'Event was not found in the requested organisation.');
        $this->assertCreatorBoundary($actorId, (string) $event->created_by);
        $this->membership->assertActiveStaffAffiliation($actorId, $organisationId);
        // A creator can continue to read and edit their own event under the
        // organisation assignment. Other staff can receive either event-wide
        // or organisation-wide team-role assignments.
        if ((string) $event->created_by === $actorId
            && $this->isCreatorScopedActor($actorId)
            && in_array($permission, [EventPermissions::READ, EventPermissions::UPDATE, EventPermissions::ATTENDANCE_READ], true)) {
            return;
        }
        $assigned = $db->table('community_services.event_authority_assignments')
            ->where('organisation_id', $organisationId)->where('actor_id', $actorId)
            ->where('permission_slug', $permission)->whereNull('revoked_at')
            ->where(static function ($scope) use ($eventId, $organisationId): void {
                $scope->where(static function ($eventScope) use ($eventId): void {
                    $eventScope->where('scope_type', 'event')->where('scope_id', $eventId)->where('event_id', $eventId);
                })->orWhere(static function ($organisationScope) use ($organisationId): void {
                    $organisationScope->where('scope_type', 'organisation')->where('scope_id', $organisationId)->whereNull('event_id');
                });
            })->exists();
        abort_unless($assigned, 403, 'An active assignment to this event is required.');
    }

    /** Serializes privileged writes against grant revocation in the same Events transaction. */
    public function lockEventAssignment(string $actorId, string $organisationId, string $eventId, string $permission): void
    {
        $this->assertPermission($actorId, $permission);
        $db = DB::connection('community_services');
        if ($db->transactionLevel() < 1) {
            throw new \LogicException('Event assignment locking must share the protected write transaction.');
        }
        $this->membership->assertActiveStaffAffiliation($actorId, $organisationId);
        $event = $db->table('community_services.event_drafts')
            ->where('id', $eventId)->where('organisation_id', $organisationId)->first(['created_by']);
        abort_if($event === null, 404, 'Event was not found.');
        $this->assertCreatorBoundary($actorId, (string) $event->created_by);
        // Creators can update their own event using their organisation-scoped
        // update assignment. Lock it in this transaction so revocation cannot
        // race a sponsor or other event update.
        if ((string) $event->created_by === $actorId
            && $this->isCreatorScopedActor($actorId)
            && $permission === EventPermissions::UPDATE) {
            $this->lockOrganisationAssignment($actorId, $organisationId, $permission);

            return;
        }
        $assignment = $db->table('community_services.event_authority_assignments')
            ->where('organisation_id', $organisationId)->where('actor_id', $actorId)
            ->where('permission_slug', $permission)->whereNull('revoked_at')
            ->where(static function ($scope) use ($eventId, $organisationId): void {
                $scope->where(static function ($eventScope) use ($eventId): void {
                    $eventScope->where('scope_type', 'event')->where('scope_id', $eventId)->where('event_id', $eventId);
                })->orWhere(static function ($organisationScope) use ($organisationId): void {
                    $organisationScope->where('scope_type', 'organisation')->where('scope_id', $organisationId)->whereNull('event_id');
                });
            })->lockForUpdate()->first();
        abort_unless($assignment !== null, 403, 'An active assignment to this event is required.');
    }

    /** Serializes organisation authority use against grant/revocation in the same transaction. */
    public function lockOrganisationAssignment(string $actorId, string $organisationId, string $permission): object
    {
        $this->assertPermission($actorId, $permission);
        $db = DB::connection('community_services');
        if ($db->transactionLevel() < 1) {
            throw new \LogicException('Organisation assignment locking must share the protected write transaction.');
        }
        $this->membership->assertActiveStaffAffiliation($actorId, $organisationId);
        $assignment = $db->table('community_services.event_authority_assignments')
            ->where('scope_type', 'organisation')->where('scope_id', $organisationId)
            ->where('organisation_id', $organisationId)->where('actor_id', $actorId)
            ->where('permission_slug', $permission)->whereNull('revoked_at')->lockForUpdate()->first();
        abort_unless($assignment !== null, 403, 'An active organisation-scoped assignment is required.');

        return $assignment;
    }

    public function assertGate(string $actorId, string $organisationId, string $eventId, string $gateId, string $permission): void
    {
        $this->assertPermission($actorId, $permission);
        abort_unless($permission === 'events.gate.validate', 403, 'Gate assignments authorize validation only.');
        $db = DB::connection('community_services');
        $eventExists = $db->table('community_services.event_drafts')
            ->where('id', $eventId)->where('organisation_id', $organisationId)->exists();
        abort_unless($eventExists, 404, 'Event was not found in the requested organisation.');
        $this->membership->assertActiveStaffAffiliation($actorId, $organisationId);
        if ($db->transactionLevel() < 1) {
            throw new \LogicException('Gate validation authorization must share the admission transaction.');
        }
        $assignment = $db->table('community_services.event_authority_assignments')
            ->where('scope_type', 'gate')->where('scope_id', $gateId)
            ->where('gate_id', $gateId)->where('event_id', $eventId)
            ->where('organisation_id', $organisationId)->where('actor_id', $actorId)
            ->where('permission_slug', 'events.gate.validate')->whereNull('revoked_at')
            ->lockForUpdate()->first();
        abort_unless($assignment !== null, 403, 'An active assignment to this gate is required.');
    }

    /** Gate managers can delegate validation only, and never assign themselves. */
    public function assertCanDelegateGateValidation(
        string $managerId,
        string $targetActorId,
        string $organisationId,
        string $eventId,
        string $permission,
    ): void {
        abort_unless($targetActorId !== $managerId, 403, 'Self-assignment is prohibited.');
        abort_unless($permission === 'events.gate.validate', 403, 'Gate managers may delegate validation only.');
        $this->assertEvent($managerId, $organisationId, $eventId, 'events.gate.assignment.manage');
    }

    public function assertPermission(string $actorId, string $permission): void
    {
        abort_unless($this->identity->hasPermission($actorId, $permission), 403, 'Events permission is required.');
        $identityUser = DB::connection('identity')->table('identity.users')
            ->where('id', $actorId)->where('status', 'active')->first(['actor_type']);
        abort_unless($identityUser !== null, 403, 'An active identity is required for this Events operation.');
        if ((string) $identityUser->actor_type === 'ADMIN') {
            $adminAccountActive = DB::connection('identity')->table('identity.users as identity_user')
                ->join('identity.admin_users as account', 'account.identity_user_id', '=', 'identity_user.id')
                ->where('identity_user.id', $actorId)->where('identity_user.actor_type', 'ADMIN')->where('identity_user.status', 'active')
                ->where('account.status', 'active')->exists();
            abort_unless($adminAccountActive, 403, 'An active Admin account is required for this Events operation.');
            return;
        }
        abort_unless(
            (string) $identityUser->actor_type === 'AGENT'
                && in_array($permission, [EventPermissions::GATE_VALIDATE, EventPermissions::ATTENDANCE_READ], true)
                && DB::connection('platform')->table('agent.agents')->where('user_id', $actorId)->where('status', 'active')->exists(),
            403,
            'An approved active Agent account is required for this Events operation.',
        );
    }

    private function assertCreatorBoundary(string $actorId, string $creatorId): void
    {
        if ($creatorId === $actorId || ! $this->isCreatorScopedActor($actorId)) {
            return;
        }

        // Keep resource existence private to a creator who is not an assigned
        // reviewer/admin; review-capable actors continue through normal scope checks.
        abort(404, 'Event was not found.');
    }

    private function isCreatorScopedActor(string $actorId): bool
    {
        return $this->identity->hasPermission($actorId, EventPermissions::CREATE)
            && ! $this->identity->hasPermission($actorId, EventPermissions::REVIEW)
            && ! $this->identity->hasPermission($actorId, EventPermissions::PRICE_APPROVE)
            && ! $this->identity->hasPermission($actorId, EventPermissions::PUBLISH);
    }
}
