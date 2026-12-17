<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Events\Domain\Permissions\EventPermissions;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Ramsey\Uuid\Uuid;

/** Local-only, least-privilege Finance login for the Musical event POC. */
final class DevEventFinanceSeeder extends Seeder
{
    private const EMAIL = 'event.finance@olekard.local';
    private const PASSWORD = 'LocalEventFinance2026!';
    private const EVENT_ID = '01a27427-6fc7-72e4-a563-4a9e8ac316a9';
    private const ORGANISATION_ID = '01a2739c-14f3-72bb-8867-fe72c2c9954c';

    private function id(string $purpose): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, 'olekard.local/event-finance/'.$purpose)->toString();
    }

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new \RuntimeException('DevEventFinanceSeeder only runs in local/testing.');
        }

        $events = DB::connection('community_services');
        $event = $events->table('community_services.event_drafts')
            ->where('id', self::EVENT_ID)->where('organisation_id', self::ORGANISATION_ID)
            ->first(['id', 'title', 'created_by']);
        if ($event === null) {
            throw new \RuntimeException('The configured Musical POC event was not found; no finance account was provisioned.');
        }

        $identity = DB::connection('identity');
        DB::connection('platform')->transaction(function () use ($identity, $events, $event): void {
            $grantor = $identity->table('identity.users')->where('email', 'admin@olekard.local')->value('id');
            if ($grantor === null) {
                throw new \RuntimeException('Active local master admin was not found.');
            }

            $existingRole = $identity->table('identity.roles')->where('slug', 'local-event-finance')
                ->first(['id', 'created_at']);
            $roleId = (string) ($existingRole?->id ?? $this->id('role'));
            $identity->table('identity.roles')->updateOrInsert(['slug' => 'local-event-finance'], [
                'id' => $roleId, 'display_name' => 'Finance (Local Events)',
                'description' => 'Local POC finance review; read and ticket-price approval only.',
                'is_system_role' => false, 'updated_at' => now(), 'created_at' => $existingRole?->created_at ?? now(),
            ]);
            $roleId = (string) $identity->table('identity.roles')->where('slug', 'local-event-finance')->value('id');

            $existingUser = $identity->table('identity.users')->where('email', self::EMAIL)->first(['id', 'created_at']);
            $userId = (string) ($existingUser?->id ?? $this->id('user'));
            $identity->table('identity.users')->updateOrInsert(['id' => $userId], [
                'mobile_number' => null, 'email' => self::EMAIL, 'status' => 'active',
                'actor_type' => 'ADMIN', 'default_role_id' => $roleId,
                'lock_reason' => null, 'locked_at' => null, 'failed_attempt_count' => 0,
                'lockout_episode_count' => 0, 'updated_at' => now(), 'created_at' => $existingUser?->created_at ?? now(),
            ]);
            $existingCredential = $identity->table('identity.credentials')->where('user_id', $userId)
                ->where('credential_type', 'password')->first(['id', 'created_at']);
            $identity->table('identity.credentials')->updateOrInsert(
                ['user_id' => $userId, 'credential_type' => 'password'],
                ['id' => $existingCredential?->id ?? $this->id('password-credential'),
                    'credential_hash' => Hash::make(self::PASSWORD), 'status' => 'active',
                    'failed_attempt_count' => 0, 'expires_at' => null, 'updated_at' => now(),
                    'created_at' => $existingCredential?->created_at ?? now()],
            );
            $admin = $identity->table('identity.admin_users')->where('identity_user_id', $userId)->first(['id','created_at']);
            $identity->table('identity.admin_users')->updateOrInsert(['identity_user_id' => $userId], [
                'id' => $admin?->id ?? $this->id('admin-account'), 'status' => 'active',
                'provisioning_source' => 'local_event_finance_seed',
                'provisioned_by_identity_user_id' => $grantor,
                'created_at' => $admin?->created_at ?? now(), 'updated_at' => now(),
            ]);
            $fingerprint = hash('sha256', 'admin-web');
            $device = $identity->table('identity.devices')->where('user_id', $userId)
                ->where('device_fingerprint', $fingerprint)->value('id');
            $identity->table('identity.devices')->updateOrInsert(
                ['user_id' => $userId, 'device_fingerprint' => $fingerprint],
                ['id' => $device ?? $this->id('trusted-admin-device'), 'device_name' => 'Admin Web (local finance POC)',
                    'platform' => 'web', 'status' => 'trusted', 'trusted_at' => now(), 'last_seen_at' => now(),
                    'created_at' => now(), 'updated_at' => now()],
            );

            foreach ([EventPermissions::READ, EventPermissions::PRICE_APPROVE, EventPermissions::CURRENCY_ASSIGN] as $permission) {
                $permissionId = $identity->table('identity.permissions')->where('slug', $permission)->value('id');
                if ($permissionId === null) {
                    throw new \RuntimeException('Events permission is not registered: '.$permission);
                }
                $identity->table('identity.role_permissions')->insertOrIgnore([
                    'id' => $this->id('role-permission/'.$permission), 'role_id' => $roleId,
                    'permission_id' => $permissionId, 'created_by_actor_id' => $grantor, 'created_at' => now(),
                ]);
            }
            $identity->table('identity.user_roles')->insertOrIgnore([
                'id' => $this->id('user-role'), 'user_id' => $userId, 'role_id' => $roleId,
                'created_by_actor_id' => $grantor, 'created_at' => now(),
            ]);

            $affiliation = $events->table('community_services.event_organisation_staff_affiliations')
                ->where('organisation_id', self::ORGANISATION_ID)->where('user_id', $userId)->first(['id','created_at']);
            $affiliationId = $affiliation?->id ?? $this->id('staff-affiliation');
            $events->table('community_services.event_organisation_staff_affiliations')->updateOrInsert(
                ['organisation_id' => self::ORGANISATION_ID, 'user_id' => $userId],
                ['id' => $affiliationId, 'status' => 'active',
                    'evidence_reference' => 'POC-LOCAL-FINANCE-MUSICAL', 'requested_by' => $grantor,
                    'reviewed_by' => $grantor, 'created_at' => $affiliation?->created_at ?? now(), 'updated_at' => now()],
            );
            $events->table('community_services.event_organisation_authority_events')->insertOrIgnore([
                'id' => $this->id('staff-affiliation-activated'), 'subject_type' => 'staff_affiliation',
                'subject_id' => $affiliationId, 'action' => 'local_poc_finance_staff_activated',
                'actor_id' => $grantor, 'previous_status' => null, 'new_status' => 'active', 'created_at' => now(),
            ]);

            foreach ([EventPermissions::READ, EventPermissions::PRICE_APPROVE] as $permission) {
                $assignment = $events->table('community_services.event_authority_assignments')
                    ->where('scope_type', 'event')->where('scope_id', self::EVENT_ID)
                    ->where('actor_id', $userId)->where('permission_slug', $permission)
                    ->whereNull('revoked_at')->first(['id']);
                if ($assignment !== null) {
                    continue;
                }
                $assignmentId = $this->id('musical-assignment/'.$permission);
                $events->table('community_services.event_authority_assignments')->insert([
                    'id' => $assignmentId, 'scope_type' => 'event', 'scope_id' => self::EVENT_ID,
                    'organisation_id' => self::ORGANISATION_ID, 'event_id' => self::EVENT_ID, 'gate_id' => null,
                    'actor_id' => $userId, 'permission_slug' => $permission,
                    'granted_by_actor_id' => $grantor, 'granted_at' => now(), 'revoked_by_actor_id' => null,
                    'revoked_at' => null, 'created_at' => now(), 'updated_at' => now(),
                ]);
                $events->table('community_services.event_authority_assignment_audit')->insert([
                    'id' => $this->id('musical-assignment-audit/'.$permission), 'assignment_id' => $assignmentId,
                    'action' => 'granted', 'actor_id' => $grantor, 'target_actor_id' => $userId,
                    'scope_type' => 'event', 'scope_id' => self::EVENT_ID,
                    'permission_slug' => $permission,
                    'reason_code' => 'local_poc_finance_fixture', 'correlation_id' => null, 'created_at' => now(),
                ]);
            }

            app(\App\Modules\Identity\Domain\Services\PermissionResolverService::class)->invalidateCache($userId);
            $this->command?->info('Local Finance account is ready for event price approval.');
            $this->command?->line('Login: '.self::EMAIL);
            $this->command?->line('Event: '.$event->title.' ('.self::EVENT_ID.')');
        });
        $this->call(EventRolesSeeder::class);
    }
}
