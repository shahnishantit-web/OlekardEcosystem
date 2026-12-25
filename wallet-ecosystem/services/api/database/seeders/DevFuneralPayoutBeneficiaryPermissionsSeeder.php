<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Identity\Domain\Services\PermissionResolverService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Local-only settlement-account permissions for the assigned Funeral Assistance manager. */
final class DevFuneralPayoutBeneficiaryPermissionsSeeder extends Seeder
{
    private const EMAIL = 'funeral.manager@olekard.local';
    private const ROLE = 'local-funeral-manager';
    private const PAYOUT_REQUESTER_EMAIL = 'funeral.payout.request@olekard.local';
    private const PAYOUT_REQUESTER_ROLE = 'local-funeral-payout-requester';
    private const PERMISSIONS = [
        'payment.payout.view',
        'payment.payout.manage_beneficiaries',
    ];

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new \RuntimeException('DevFuneralPayoutBeneficiaryPermissionsSeeder only runs in local/testing.');
        }

        $identity = DB::connection('identity');
        $user = $identity->table('identity.users')->where('email', self::EMAIL)->first(['id']);
        $roleId = $identity->table('identity.roles')->where('slug', self::ROLE)->whereNull('deleted_at')->value('id');
        $payoutRequester = $identity->table('identity.users')->where('email', self::PAYOUT_REQUESTER_EMAIL)->first(['id']);
        $payoutRequesterRoleId = $identity->table('identity.roles')->where('slug', self::PAYOUT_REQUESTER_ROLE)->whereNull('deleted_at')->value('id');

        if ($user === null || $roleId === null || $payoutRequester === null || $payoutRequesterRoleId === null) {
            throw new \RuntimeException('Seed the Funeral Assistance demo users before granting payout beneficiary permissions.');
        }

        $roleUserIds = $identity->table('identity.user_roles')
            ->where('role_id', $roleId)->where('actor_context', 'ADMIN')->pluck('user_id')->all();
        if (count($roleUserIds) !== 1 || (string) $roleUserIds[0] !== (string) $user->id) {
            throw new \RuntimeException('The local Funeral manager role must belong only to the assigned Funeral manager account.');
        }
        $requesterUserIds = $identity->table('identity.user_roles')
            ->where('role_id', $payoutRequesterRoleId)->where('actor_context', 'ADMIN')->pluck('user_id')->all();
        if (count($requesterUserIds) !== 1 || (string) $requesterUserIds[0] !== (string) $payoutRequester->id) {
            throw new \RuntimeException('The local payout requester role must belong only to its dedicated payout requester account.');
        }

        $permissionIds = $identity->table('identity.permissions')->whereIn('slug', self::PERMISSIONS)
            ->pluck('id', 'slug');
        if ($permissionIds->count() !== count(self::PERMISSIONS)) {
            throw new \RuntimeException('Payment payout permissions are missing; run the applicable Payment migrations first.');
        }

        $identity->transaction(function () use ($identity, $roleId, $payoutRequesterRoleId, $permissionIds): void {
            foreach (self::PERMISSIONS as $slug) {
                $identity->table('identity.role_permissions')->insertOrIgnore([
                    'id' => (string) Str::uuid7(),
                    'role_id' => $roleId,
                    'permission_id' => $permissionIds[$slug],
                    'created_by_actor_id' => null,
                    'created_at' => now(),
                ]);
            }
            $identity->table('identity.role_permissions')->where('role_id', $payoutRequesterRoleId)
                ->whereIn('permission_id', array_values($permissionIds->all()))->delete();
        });

        $resolver = app(PermissionResolverService::class);
        $resolver->invalidateCache((string) $user->id);
        $resolver->invalidateCache((string) $payoutRequester->id);
        $effectivePermissions = $resolver->resolveAllForActor((string) $user->id, 'ADMIN');
        foreach (self::PERMISSIONS as $permission) {
            if (! in_array($permission, $effectivePermissions, true)) {
                throw new \RuntimeException('Effective permission verification failed for the Funeral payout requester.');
            }
        }
        if (in_array('payment.payout.approve', $effectivePermissions, true)) {
            throw new \RuntimeException('The Funeral manager must not receive payout approval permission.');
        }
        $requesterPermissions = $resolver->resolveAllForActor((string) $payoutRequester->id, 'ADMIN');
        foreach (self::PERMISSIONS as $permission) {
            if (in_array($permission, $requesterPermissions, true)) {
                throw new \RuntimeException('Settlement-account permissions must not remain on the Funeral payout requester.');
            }
        }

        $this->command?->info('Granted settlement-account permissions to funeral.manager@olekard.local and removed them from funeral.payout.request@olekard.local. Payout approval remains separate.');
    }
}
