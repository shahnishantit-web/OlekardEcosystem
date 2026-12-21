<?php

declare(strict_types=1);

namespace App\Modules\CommunityFuneral\Application;

use App\Modules\CommunityFuneral\Domain\Permissions\FuneralOrganisationPermissions as P;
use App\Modules\Identity\Domain\Contracts\IdentityModuleContract;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

/** Community Support organisation governance, isolated from Events and Identity registries. */
final class FuneralOrganisationManagementService
{
    public function __construct(private readonly IdentityModuleContract $identity) {}

    public function index(string $actorId, string $stage): array
    {
        $permission = match ($stage) {
            'mine' => P::REQUEST,
            'pending_review' => P::REVIEW,
            'pending_approval' => P::APPROVE,
            default => P::READ,
        };
        $this->requirePermission($actorId, $permission);
        $query = DB::connection('community_services')->table('community_services.funeral_organisations as organisation')
            ->select('organisation.*');
        if (in_array($stage, ['pending_review', 'pending_approval', 'active', 'rejected', 'suspended'], true)) {
            $query->where('organisation.status', $stage);
        } elseif ($stage === 'mine') {
            $query->where('organisation.requested_by', $actorId);
        }
        $rows = $query->orderByDesc('organisation.created_at')->get();
        $actorIds = $rows->flatMap(static fn (object $row): array => array_filter([$row->requested_by, $row->reviewed_by, $row->approved_by]))->unique();
        $users = DB::connection('identity')->table('identity.users')->whereIn('id', $actorIds)->get(['id', 'email'])->keyBy('id');
        return $rows->map(static function (object $row) use ($users): array {
            $value = (array) $row;
            $value['creator_email'] = $users->get((string) $row->requested_by)?->email;
            $value['reviewer_email'] = $row->reviewed_by === null ? null : $users->get((string) $row->reviewed_by)?->email;
            $value['approver_email'] = $row->approved_by === null ? null : $users->get((string) $row->approved_by)?->email;
            return $value;
        })->all();
    }

    public function create(string $actorId, array $input): array
    {
        $this->requirePermission($actorId, P::REQUEST);
        $data = Validator::make($input, [
            'registry_reference' => ['required', 'string', 'max:120'],
            'display_name' => ['required', 'string', 'max:200'],
            'evidence_reference' => ['required', 'string', 'max:255'],
            'country_id' => ['nullable', 'uuid'],
            'organisation_type' => ['nullable', 'string', 'max:40'],
        ])->validate();
        $data['registry_reference'] = trim($data['registry_reference']);
        $data['display_name'] = trim($data['display_name']);
        $db = DB::connection('community_services');
        $id = (string) Uuid::uuid7();
        $db->transaction(function () use ($db, $id, $actorId, $data): void {
            $db->select('SELECT pg_advisory_xact_lock(hashtext(?))', ['funeral:organisation:registry-reference']);
            if (($data['country_id'] ?? null) !== null && ! DB::connection('identity')->table('identity.geographic_locations')
                ->where('id', $data['country_id'])->where('level', 'country')->where('active', true)->exists()) {
                throw ValidationException::withMessages(['country_id' => 'Choose an active country.']);
            }
            abort_if($db->table('community_services.funeral_organisations')
                ->whereRaw('lower(registry_reference) = lower(?)', [$data['registry_reference']])->exists(), 409,
                'A Community Support organisation with this registry reference already exists.');
            $db->table('community_services.funeral_organisations')->insert([
                'id' => $id, 'registry_reference' => $data['registry_reference'], 'display_name' => $data['display_name'],
                'status' => 'pending_review', 'evidence_reference' => trim($data['evidence_reference']),
                'country_id' => $data['country_id'] ?? null,
                'organisation_type' => trim((string) ($data['organisation_type'] ?? 'community_support')) ?: 'community_support',
                'requested_by' => $actorId, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->record('organisation', $id, 'requested', $actorId, null, 'pending_review');
        });
        return ['id' => $id, 'status' => 'pending_review'];
    }

    public function review(string $id, string $decision, ?string $comments, string $actorId): void
    {
        $this->requirePermission($actorId, P::REVIEW);
        abort_unless(in_array($decision, ['pending_approval', 'rejected'], true), 422, 'Choose forward for approval or reject.');
        $db = DB::connection('community_services');
        $db->transaction(function () use ($db, $id, $decision, $comments, $actorId): void {
            $row = $db->table('community_services.funeral_organisations')->where('id', $id)->lockForUpdate()->first();
            abort_if($row === null || $row->status !== 'pending_review', 409, 'Community Support organisation is not awaiting review.');
            abort_unless($row->requested_by !== $actorId, 403, 'The requester cannot review their own organisation.');
            $db->table('community_services.funeral_organisations')->where('id', $id)->update([
                'status' => $decision, 'reviewed_by' => $actorId, 'reviewer_comments' => $comments, 'updated_at' => now(),
            ]);
            $this->record('organisation', $id, 'reviewed', $actorId, 'pending_review', $decision);
        });
    }

    public function approve(string $id, string $decision, ?string $comments, string $actorId): void
    {
        $this->requirePermission($actorId, P::APPROVE);
        abort_unless(in_array($decision, ['active', 'rejected'], true), 422, 'Choose approve or reject.');
        $db = DB::connection('community_services');
        $db->transaction(function () use ($db, $id, $decision, $comments, $actorId): void {
            $row = $db->table('community_services.funeral_organisations')->where('id', $id)->lockForUpdate()->first();
            abort_if($row === null || $row->status !== 'pending_approval', 409, 'Community Support organisation is not awaiting approval.');
            abort_if($row->requested_by === $actorId || $row->reviewed_by === $actorId, 403, 'A separate approver is required.');
            $db->table('community_services.funeral_organisations')->where('id', $id)->update([
                'status' => $decision, 'approved_by' => $actorId, 'approver_comments' => $comments, 'updated_at' => now(),
            ]);
            $this->record('organisation', $id, 'approved', $actorId, 'pending_approval', $decision);
        });
    }

    public function members(string $organisationId, string $actorId): array
    {
        $this->requireAny($actorId, [P::READ, P::STAFF_MANAGE]);
        $rows = DB::connection('community_services')->table('community_services.funeral_organisation_memberships as membership')
            ->where('membership.organisation_id', $organisationId)->orderBy('membership.created_at')->get();
        $users = DB::connection('identity')->table('identity.users')->whereIn('id', $rows->pluck('user_id'))
            ->get(['id', 'email', 'mobile_number', 'actor_type'])->keyBy('id');
        return $rows->map(static function (object $row) use ($users): array {
            $user = $users->get((string) $row->user_id);
            return [...(array) $row, 'email' => $user?->email, 'mobile_number' => $user?->mobile_number, 'actor_type' => $user?->actor_type];
        })->all();
    }

    public function candidates(string $actorId, ?string $term): array
    {
        $this->requirePermission($actorId, P::STAFF_MANAGE);
        $query = DB::connection('identity')->table('identity.users as user')->where('user.status', 'active');
        $query->where(function ($q): void {
            $q->where(function ($admin): void {
                $admin->where('user.actor_type', 'ADMIN')->whereExists(fn ($exists) => $exists->selectRaw('1')
                    ->from('identity.admin_users')->whereColumn('identity.admin_users.identity_user_id', 'user.id')->where('identity.admin_users.status', 'active'));
            })->orWhere(fn ($customer) => $customer->where('user.actor_type', 'CUSTOMER')->whereExists(fn ($exists) => $exists->selectRaw('1')
                ->from('identity.customer_users')->whereColumn('identity.customer_users.identity_user_id', 'user.id')->where('identity.customer_users.status', 'active')));
        });
        $needle = trim((string) $term);
        if ($needle !== '') $query->where(fn ($q) => $q->where('user.email', 'ilike', '%'.$needle.'%')->orWhere('user.mobile_number', 'ilike', '%'.$needle.'%'));
        return $query->orderBy('user.email')->limit(100)->get(['user.id', 'user.email', 'user.mobile_number', 'user.actor_type'])
            ->map(static fn (object $row): array => (array) $row)->all();
    }

    public function requestMembership(string $organisationId, string $userId, string $membershipType, string $evidence, string $actorId): array
    {
        $this->requirePermission($actorId, P::STAFF_MANAGE);
        abort_unless(in_array($membershipType, ['staff', 'member'], true), 422, 'Choose staff or member access.');
        $db = DB::connection('community_services');
        return $db->transaction(function () use ($db, $organisationId, $userId, $membershipType, $evidence, $actorId): array {
            $org = $db->table('community_services.funeral_organisations')->where('id', $organisationId)->lockForUpdate()->first();
            abort_if($org === null || $org->status !== 'active', 409, 'Memberships can be requested only for an active Community Support organisation.');
            $target = DB::connection('identity')->table('identity.users')->where('id', $userId)->where('status', 'active')->first(['id', 'actor_type']);
            abort_if($target === null || ! in_array($target->actor_type, ['ADMIN', 'CUSTOMER'], true), 422, 'Choose an active Admin or Customer account.');
            if ($target->actor_type === 'ADMIN') {
                abort_unless(DB::connection('identity')->table('identity.admin_users')->where('identity_user_id', $userId)->where('status', 'active')->exists(), 422, 'Choose an active Admin account.');
            } else {
                abort_unless(DB::connection('identity')->table('identity.customer_users')->where('identity_user_id', $userId)->where('status', 'active')->exists(), 422, 'Choose an active Customer account.');
            }
            $existing = $db->table('community_services.funeral_organisation_memberships')->where('organisation_id', $organisationId)->where('user_id', $userId)->lockForUpdate()->first();
            abort_if($existing !== null && $existing->status === 'active', 409, 'This account is already active in the organisation.');
            $membershipId = (string) ($existing->id ?? Uuid::uuid7());
            $values = ['membership_type' => $membershipType, 'status' => 'pending_review', 'evidence_reference' => trim($evidence), 'requested_by' => $actorId, 'reviewed_by' => null, 'updated_at' => now()];
            if ($existing === null) $db->table('community_services.funeral_organisation_memberships')->insert($values + ['id' => $membershipId, 'organisation_id' => $organisationId, 'user_id' => $userId, 'created_at' => now()]);
            else $db->table('community_services.funeral_organisation_memberships')->where('id', $membershipId)->update($values);
            $this->record('membership', $membershipId, 'requested', $actorId, $existing?->status, 'pending_review');
            return ['id' => $membershipId, 'organisation_id' => $organisationId, 'user_id' => $userId, 'status' => 'pending_review'];
        });
    }

    public function reviewMembership(string $membershipId, string $decision, string $actorId): void
    {
        $this->requirePermission($actorId, P::REVIEW);
        abort_unless(in_array($decision, ['active', 'rejected'], true), 422, 'Choose approve or reject for this membership.');
        $db = DB::connection('community_services');
        $db->transaction(function () use ($db, $membershipId, $decision, $actorId): void {
            $row = $db->table('community_services.funeral_organisation_memberships')->where('id', $membershipId)->lockForUpdate()->first();
            abort_if($row === null || $row->status !== 'pending_review', 409, 'Membership is not awaiting review.');
            abort_unless($row->requested_by !== $actorId, 403, 'The membership requester cannot approve their own request.');
            $db->table('community_services.funeral_organisation_memberships')->where('id', $membershipId)->update(['status' => $decision, 'reviewed_by' => $actorId, 'updated_at' => now()]);
            $this->record('membership', $membershipId, 'reviewed', $actorId, 'pending_review', $decision);
        });
    }

    public function revokeMembership(string $membershipId, string $actorId): void
    {
        $this->requirePermission($actorId, P::STAFF_MANAGE);
        $db = DB::connection('community_services');
        $db->transaction(function () use ($db, $membershipId, $actorId): void {
            $row = $db->table('community_services.funeral_organisation_memberships')->where('id', $membershipId)->lockForUpdate()->first();
            abort_if($row === null || $row->status !== 'active', 404, 'Active Community Support membership was not found.');
            $db->table('community_services.funeral_organisation_memberships')->where('id', $membershipId)->update(['status' => 'revoked', 'updated_at' => now()]);
            $this->record('membership', $membershipId, 'revoked', $actorId, 'active', 'revoked');
        });
    }

    private function requirePermission(string $actorId, string $permission): void
    {
        abort_unless($this->identity->hasPermission($actorId, $permission), 403, 'Community Support organisation permission is required.');
        $active = DB::connection('identity')->table('identity.users as user')->join('identity.admin_users as admin', 'admin.identity_user_id', '=', 'user.id')
            ->where('user.id', $actorId)->where('user.actor_type', 'ADMIN')->where('user.status', 'active')->where('admin.status', 'active')->exists();
        abort_unless($active, 403, 'An active Admin account is required to manage Community Support organisations.');
    }

    private function requireAny(string $actorId, array $permissions): void
    {
        foreach ($permissions as $permission) if ($this->identity->hasPermission($actorId, $permission)) { $this->requirePermission($actorId, $permission); return; }
        abort(403, 'Community Support organisation permission is required.');
    }

    private function record(string $type, string $id, string $action, string $actorId, ?string $previous, string $next): void
    {
        DB::connection('community_services')->table('community_services.funeral_organisation_authority_events')->insert([
            'id' => (string) Uuid::uuid7(), 'subject_type' => $type, 'subject_id' => $id, 'action' => $action,
            'actor_id' => $actorId, 'previous_status' => $previous, 'new_status' => $next, 'created_at' => now(),
        ]);
    }
}
