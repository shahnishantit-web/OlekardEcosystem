<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Identity\Domain\Services\PermissionResolverService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Ramsey\Uuid\Uuid;

/** Local-only Admin logins for Events organisation onboarding and staff management. */
final class DevEventsOrganisationGovernanceUsersSeeder extends Seeder
{
    private const ACCOUNTS = [
        'requester' => [
            'email' => 'org.creator@olekard.local',
            'password' => 'LocalOrgCreator2026!',
            'role' => 'events-org-onboarding-requester',
        ],
        'reviewer' => [
            'email' => 'org.reviewer@olekard.local',
            'password' => 'LocalOrgReviewer2026!',
            'role' => 'events-org-onboarding-reviewer',
        ],
        'approver' => [
            'email' => 'org.approver@olekard.local',
            'password' => 'LocalOrgApprover2026!',
            'role' => 'events-org-onboarding-approver',
        ],
    ];

    private function stableId(string $purpose): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, 'olekard.local/events-organisation-governance/'.$purpose)->toString();
    }

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new \RuntimeException('DevEventsOrganisationGovernanceUsersSeeder only runs in local/testing.');
        }

        $identity = DB::connection('identity');
        foreach (self::ACCOUNTS as $key => $account) {
            $roleId = $identity->table('identity.roles')->where('slug', $account['role'])->whereNull('deleted_at')->value('id');
            if ($roleId === null) {
                throw new \RuntimeException('Run the Events organisation governance migration before seeding the Admin accounts.');
            }
            $userId = $identity->table('identity.users')->where('email', $account['email'])->value('id')
                ?? $this->stableId('user/'.$key);
            $identity->table('identity.users')->updateOrInsert(['id' => $userId], [
                'email' => $account['email'], 'mobile_number' => null, 'actor_type' => 'ADMIN',
                'status' => 'active', 'default_role_id' => $roleId, 'lock_reason' => null, 'locked_at' => null,
                'failed_attempt_count' => 0, 'lockout_episode_count' => 0,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $admin = $identity->table('identity.admin_users')->where('identity_user_id', $userId)->first(['id', 'created_at']);
            $identity->table('identity.admin_users')->updateOrInsert(['identity_user_id' => $userId], [
                'id' => $admin?->id ?? $this->stableId('admin-account/'.$key),
                'status' => 'active', 'provisioning_source' => 'local_events_organisation_seed',
                'provisioned_by_identity_user_id' => null, 'created_at' => $admin?->created_at ?? now(), 'updated_at' => now(),
            ]);
            $credential = $identity->table('identity.credentials')
                ->where('user_id', $userId)->where('credential_type', 'password')->first(['id', 'created_at']);
            $identity->table('identity.credentials')->updateOrInsert(
                ['user_id' => $userId, 'credential_type' => 'password'],
                [
                    'id' => $credential?->id ?? $this->stableId('credential/'.$key),
                    'credential_hash' => Hash::make($account['password']), 'status' => 'active',
                    'failed_attempt_count' => 0, 'expires_at' => null,
                    'created_at' => $credential?->created_at ?? now(), 'updated_at' => now(),
                ],
            );
            $fingerprint = hash('sha256', 'admin-web');
            $device = $identity->table('identity.devices')->where('user_id', $userId)
                ->where('device_fingerprint', $fingerprint)->first(['id', 'created_at']);
            $identity->table('identity.devices')->updateOrInsert(
                ['user_id' => $userId, 'device_fingerprint' => $fingerprint],
                [
                    'id' => $device?->id ?? $this->stableId('device/'.$key),
                    'device_name' => 'Admin Web (local organisation governance)',
                    'platform' => 'web', 'status' => 'trusted', 'trusted_at' => now(),
                    'last_seen_at' => now(), 'created_at' => $device?->created_at ?? now(), 'updated_at' => now(),
                ],
            );
            $identity->table('identity.user_roles')->insertOrIgnore([
                'id' => $this->stableId('user-role/'.$key), 'user_id' => $userId,
                'role_id' => $roleId, 'actor_context' => 'ADMIN',
                'created_by_actor_id' => null, 'created_at' => now(),
            ]);
            app(PermissionResolverService::class)->invalidateCache((string) $userId);
        }

        $this->command?->table(
            ['Actor', 'Admin login', 'Password', 'Permissions'],
            [
                ['Requester and staff manager', self::ACCOUNTS['requester']['email'], self::ACCOUNTS['requester']['password'], 'events.organisation.request, read, staff.manage'],
                ['Reviewer', self::ACCOUNTS['reviewer']['email'], self::ACCOUNTS['reviewer']['password'], 'events.organisation.read, review'],
                ['Approver', self::ACCOUNTS['approver']['email'], self::ACCOUNTS['approver']['password'], 'events.organisation.read, approve'],
            ],
        );
        $this->command?->warn('Local/testing credentials only. These accounts have no Events event-creation, review, finance, publishing, sales, or gate permissions.');
    }
}
