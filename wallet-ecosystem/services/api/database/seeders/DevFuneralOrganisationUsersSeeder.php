<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Identity\Domain\Services\PermissionResolverService;
use Illuminate\Database\Connection;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;

/** Local-only, separate organisation governance accounts for Community Support. */
final class DevFuneralOrganisationUsersSeeder extends Seeder
{
    private const USERS = [
        'creator' => ['email' => 'funeral.org.creator@olekard.local', 'password' => 'LocalFuneralOrgCreator2026!', 'role' => 'local-funeral-org-creator', 'permissions' => ['community.funeral.organisation.request', 'community.funeral.organisation.read', 'community.funeral.organisation.staff.manage']],
        'reviewer' => ['email' => 'funeral.org.reviewer@olekard.local', 'password' => 'LocalFuneralOrgReviewer2026!', 'role' => 'local-funeral-org-reviewer', 'permissions' => ['community.funeral.organisation.review', 'community.funeral.organisation.read']],
        'approver' => ['email' => 'funeral.org.approver@olekard.local', 'password' => 'LocalFuneralOrgApprover2026!', 'role' => 'local-funeral-org-approver', 'permissions' => ['community.funeral.organisation.approve', 'community.funeral.organisation.read']],
    ];

    private function id(string $name): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, 'olekard.local/funeral-organisation/'.$name)->toString();
    }

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) throw new \RuntimeException('DevFuneralOrganisationUsersSeeder only runs in local/testing.');
        $this->call(CommunityFuneralPermissionSeeder::class);
        $db = DB::connection('identity');
        $now = now();
        foreach (self::USERS as $key => $definition) {
            $roleId = $this->ensureRole($db, $key, $definition['role']);
            $userId = (string) ($db->table('identity.users')->where('email', $definition['email'])->value('id') ?? $this->id('user/'.$key));
            $db->table('identity.users')->updateOrInsert(['id' => $userId], [
                'mobile_number' => null, 'email' => $definition['email'], 'status' => 'active', 'default_role_id' => $roleId,
                'actor_type' => 'ADMIN', 'lock_reason' => null, 'locked_at' => null, 'failed_attempt_count' => 0,
                'lockout_episode_count' => 0, 'updated_at' => $now, 'created_at' => $now,
            ]);
            $db->table('identity.credentials')->updateOrInsert(['user_id' => $userId, 'credential_type' => 'password'], [
                'id' => $db->table('identity.credentials')->where('user_id', $userId)->where('credential_type', 'password')->value('id') ?? $this->id('credential/'.$key),
                'credential_hash' => Hash::make($definition['password']), 'status' => 'active', 'failed_attempt_count' => 0,
                'expires_at' => null, 'updated_at' => $now, 'created_at' => $now,
            ]);
            $adminId = $db->table('identity.admin_users')->where('identity_user_id', $userId)->value('id');
            $db->table('identity.admin_users')->updateOrInsert(['identity_user_id' => $userId], [
                'id' => $adminId ?? $this->id('admin-account/'.$key), 'status' => 'active',
                'provisioning_source' => 'local_funeral_organisation_seed', 'provisioned_by_identity_user_id' => null,
                'updated_at' => $now, 'created_at' => $now,
            ]);
            $fingerprint = hash('sha256', 'admin-web');
            $deviceId = $db->table('identity.devices')->where('user_id', $userId)->where('device_fingerprint', $fingerprint)->value('id');
            $db->table('identity.devices')->updateOrInsert(['user_id' => $userId, 'device_fingerprint' => $fingerprint], [
                'id' => $deviceId ?? $this->id('device/admin-web/'.$key), 'device_name' => 'Admin Web (local Community Support)',
                'platform' => 'web', 'status' => 'trusted', 'trusted_at' => $now, 'last_seen_at' => $now,
                'updated_at' => $now, 'created_at' => $now,
            ]);
            foreach ($definition['permissions'] as $slug) {
                $permissionId = $db->table('identity.permissions')->where('slug', $slug)->value('id');
                if ($permissionId === null) throw new \RuntimeException('Missing Community Support organisation permission: '.$slug);
                $db->table('identity.role_permissions')->insertOrIgnore([
                    'id' => $this->id('role-permission/'.$key.'/'.$slug), 'role_id' => $roleId,
                    'permission_id' => $permissionId, 'created_by_actor_id' => null, 'created_at' => $now,
                ]);
            }
            $allowed = $db->table('identity.permissions')->whereIn('slug', $definition['permissions'])->pluck('id')->all();
            $db->table('identity.role_permissions')->where('role_id', $roleId)->whereNotIn('permission_id', $allowed)->delete();
            $db->table('identity.user_roles')->insertOrIgnore([
                'id' => $this->id('user-role/'.$key), 'user_id' => $userId, 'role_id' => $roleId,
                'created_by_actor_id' => null, 'actor_context' => 'ADMIN', 'created_at' => $now,
            ]);
            app(PermissionResolverService::class)->invalidateCache($userId);
            $effective = app(PermissionResolverService::class)->resolveAllForActor($userId, 'ADMIN');
            $actual = array_values(array_unique($effective));
            sort($actual);
            $expected = $definition['permissions'];
            sort($expected);
            if ($actual !== $expected) throw new \RuntimeException('Effective Community Support organisation permission check failed for '.$definition['email']);
        }
        $this->command?->info('Local Community Support organisation accounts provisioned and permissions verified.');
        $this->command?->table(['Actor', 'Login', 'Password', 'Permissions'], collect(self::USERS)->map(fn (array $user, string $key): array => [Str::headline($key), $user['email'], $user['password'], implode(', ', $user['permissions'])])->values()->all());
    }

    private function ensureRole(Connection $db, string $key, string $slug): string
    {
        $existing = $db->table('identity.roles')->where('slug', $slug)->whereNull('deleted_at')->value('id');
        if ($existing !== null) return (string) $existing;
        $id = $this->id('role/'.$key);
        $db->table('identity.roles')->insert([
            'id' => $id, 'slug' => $slug, 'display_name' => Str::headline(str_replace('-', ' ', $key)).' (Local Funeral Organisation)',
            'description' => 'Local least-privilege Community Support organisation workflow role.',
            'is_system_role' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);
        return $id;
    }
}
