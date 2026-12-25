<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Connection;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use App\Modules\Identity\Domain\Services\PermissionResolverService;
use Ramsey\Uuid\Uuid;

/** Local-only, least-privilege admin accounts for exercising Funeral Assistance. */
final class DevFuneralAssistanceUsersSeeder extends Seeder
{
    private const USERS = [
        'manager' => [
            'email' => 'funeral.manager@olekard.local',
            'password' => 'LocalFuneralManager2026!',
            'role' => 'local-funeral-manager',
            'permissions' => [
                'community.funeral.manage',
                'community.funeral.household.read',
                'community.funeral.report',
                'payment.payout.view',
                'payment.payout.manage_beneficiaries',
            ],
        ],
        'reviewer' => [
            'email' => 'funeral.reviewer@olekard.local',
            'password' => 'LocalFuneralReviewer2026!',
            'role' => 'local-funeral-reviewer',
            'permissions' => ['community.funeral.review', 'community.funeral.household.read'],
        ],
        'reporter' => [
            'email' => 'funeral.reports@olekard.local',
            'password' => 'LocalFuneralReports2026!',
            'role' => 'local-funeral-report-viewer',
            'permissions' => ['community.funeral.household.read', 'community.funeral.report'],
        ],
        'payout_requester' => [
            'email' => 'funeral.payout.request@olekard.local',
            'password' => 'LocalFuneralPayoutRequest2026!',
            'role' => 'local-funeral-payout-requester',
            'permissions' => ['community.funeral.payout.request', 'community.funeral.report'],
        ],
        'payout_approver' => [
            'email' => 'funeral.payout.approver@olekard.local',
            'password' => 'LocalFuneralPayoutApprove2026!',
            'role' => 'local-funeral-payout-approver',
            'permissions' => ['community.funeral.payout.approve', 'community.funeral.report'],
        ],
    ];

    private function id(string $name): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, 'olekard.local/funeral-assistance/'.$name)->toString();
    }

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new \RuntimeException('DevFuneralAssistanceUsersSeeder only runs in local/testing.');
        }

        $this->call(CommunityFuneralPermissionSeeder::class);
        $identity = DB::connection('identity');
        $now = now();
        $userIds = [];

        foreach (self::USERS as $key => $definition) {
            $roleId = $this->ensureRole($identity, $key, $definition['role']);
            $email = $definition['email'];
            $userId = (string) ($identity->table('identity.users')->where('email', $email)->value('id')
                ?? $this->id('user/'.$key));

            $identity->table('identity.users')->updateOrInsert(['id' => $userId], [
                'mobile_number' => null,
                'email' => $email,
                'status' => 'active',
                'default_role_id' => $roleId,
                'actor_type' => 'ADMIN',
                'lock_reason' => null,
                'locked_at' => null,
                'failed_attempt_count' => 0,
                'lockout_episode_count' => 0,
                'updated_at' => $now,
                'created_at' => $now,
            ]);

            $identity->table('identity.credentials')->updateOrInsert(
                ['user_id' => $userId, 'credential_type' => 'password'],
                [
                    'id' => $identity->table('identity.credentials')->where('user_id', $userId)
                        ->where('credential_type', 'password')->value('id') ?? $this->id('credential/'.$key),
                    'credential_hash' => Hash::make($definition['password']),
                    'status' => 'active',
                    'failed_attempt_count' => 0,
                    'expires_at' => null,
                    'updated_at' => $now,
                    'created_at' => $now,
                ],
            );

            $adminId = $identity->table('identity.admin_users')->where('identity_user_id', $userId)->value('id');
            $identity->table('identity.admin_users')->updateOrInsert(['identity_user_id' => $userId], [
                'id' => $adminId ?? $this->id('admin-account/'.$key),
                'status' => 'active',
                'provisioning_source' => 'local_funeral_workflow_seed',
                'provisioned_by_identity_user_id' => null,
                'updated_at' => $now,
                'created_at' => $now,
            ]);

            // The Admin web client currently identifies its browser with this
            // fixed local fingerprint. Seed exactly that trusted device so
            // these local demo accounts can sign in without an unavailable OTP.
            $fingerprint = hash('sha256', 'admin-web');
            $deviceId = $identity->table('identity.devices')->where('user_id', $userId)
                ->where('device_fingerprint', $fingerprint)->value('id');
            $identity->table('identity.devices')->updateOrInsert(
                ['user_id' => $userId, 'device_fingerprint' => $fingerprint],
                [
                    'id' => $deviceId ?? $this->id('device/admin-web/'.$key),
                    'device_name' => 'Admin Web (local Funeral Assistance)',
                    'platform' => 'web',
                    'status' => 'trusted',
                    'trusted_at' => $now,
                    'last_seen_at' => $now,
                    'updated_at' => $now,
                    'created_at' => $now,
                ],
            );

            foreach ($definition['permissions'] as $slug) {
                $permissionId = $identity->table('identity.permissions')->where('slug', $slug)->value('id');
                if ($permissionId === null) {
                    throw new \RuntimeException('Funeral permission was not registered: '.$slug);
                }
                $identity->table('identity.role_permissions')->insertOrIgnore([
                    'id' => $this->id('role-permission/'.$key.'/'.$slug),
                    'role_id' => $roleId,
                    'permission_id' => $permissionId,
                    'created_by_actor_id' => null,
                    'created_at' => $now,
                ]);
            }

            $allowedPermissionIds = $identity->table('identity.permissions')
                ->whereIn('slug', $definition['permissions'])->pluck('id')->all();
            $identity->table('identity.role_permissions')->where('role_id', $roleId)
                ->whereNotIn('permission_id', $allowedPermissionIds)->delete();

            $identity->table('identity.user_roles')->insertOrIgnore([
                'id' => $this->id('user-role/'.$key),
                'user_id' => $userId,
                'role_id' => $roleId,
                'created_by_actor_id' => null,
                'actor_context' => 'ADMIN',
                'created_at' => $now,
            ]);
            app(PermissionResolverService::class)->invalidateCache($userId);
            $userIds[$key] = $userId;
        }

        $this->command?->info('Local Funeral Assistance admin accounts provisioned (local/testing only).');
        foreach ($userIds as $key => $userId) {
            $effective = app(PermissionResolverService::class)->resolveAllForActor($userId, 'ADMIN');
            $expected = self::USERS[$key]['permissions'];
            sort($effective);
            sort($expected);
            if ($effective !== $expected) {
                throw new \RuntimeException('Effective permission verification failed for '.self::USERS[$key]['email']);
            }
        }
        $this->command?->info('Verified exact effective Funeral Assistance permissions for all five accounts.');
        $this->command?->table(
            ['Actor', 'Login', 'Password', 'Permissions'],
            collect(self::USERS)->map(fn (array $user, string $key): array => [
                Str::headline($key), $user['email'], $user['password'], implode(', ', $user['permissions']),
            ])->values()->all(),
        );
    }

    private function ensureRole(Connection $identity, string $key, string $slug): string
    {
        $roleId = $identity->table('identity.roles')->where('slug', $slug)->whereNull('deleted_at')->value('id');
        if ($roleId !== null) return (string) $roleId;

        $roleId = $this->id('role/'.$key);
        $identity->table('identity.roles')->insert([
            'id' => $roleId,
            'slug' => $slug,
            'display_name' => Str::headline(str_replace('-', ' ', $key)).' (Local Funeral Assistance)',
            'description' => 'Local least-privilege Funeral Assistance workflow role.',
            'is_system_role' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $roleId;
    }
}
