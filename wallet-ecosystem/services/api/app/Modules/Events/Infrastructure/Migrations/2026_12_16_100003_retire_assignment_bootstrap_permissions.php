<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    protected $connection = 'identity';

    public function up(): void
    {
        $identity = DB::connection('identity');
        $now = now();
        $retiredRoleSlugs = [
            'local-event-assignment-administrator',
            'local-event-assignment-bootstrap-approver',
            'local-event-assignment-bootstrap-executor',
        ];
        $roleIds = $identity->table('identity.roles')->whereIn('slug', $retiredRoleSlugs)->pluck('id')->all();
        $permissionIds = $identity->table('identity.permissions')->whereIn('slug', [
            'events.assignment.bootstrap.approve', 'events.assignment.bootstrap.execute',
        ])->pluck('id')->all();
        $permissionRoleIds = $permissionIds === [] ? [] : $identity->table('identity.role_permissions')
            ->whereIn('permission_id', $permissionIds)->pluck('role_id')->all();
        $affectedRoleIds = array_values(array_unique(array_merge($roleIds, $permissionRoleIds)));
        $affectedActors = $affectedRoleIds === [] ? [] : $identity->table('identity.user_roles')
            ->whereIn('role_id', $affectedRoleIds)->distinct()->pluck('user_id')->map(static fn ($id): string => (string) $id)->all();

        if ($roleIds !== []) {
            $identity->table('identity.role_permissions')->whereIn('role_id', $roleIds)->delete();
            $identity->table('identity.roles')->whereIn('id', $roleIds)->update(['deleted_at' => $now, 'updated_at' => $now]);
        }

        $identity->table('identity.permissions')->whereIn('slug', [
            'events.assignment.bootstrap.approve',
            'events.assignment.bootstrap.execute',
        ])->whereNull('deleted_at')->update(['deleted_at' => $now, 'updated_at' => $now]);

        $localEventRoles = $identity->table('identity.roles')->where('slug', 'like', 'local-event-%')
            ->whereNull('deleted_at')->get(['id', 'display_name']);
        foreach ($localEventRoles as $role) {
            $label = preg_replace('/ \(Local POC\)$/', '', (string) $role->display_name);
            if ($label !== $role->display_name) {
                $identity->table('identity.roles')->where('id', $role->id)->update(['display_name' => $label, 'updated_at' => $now]);
            }
        }

        foreach ($affectedActors as $actorId) {
            app(\App\Modules\Identity\Domain\Services\PermissionResolverService::class)->invalidateCache($actorId);
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Retired assignment-bootstrap permissions must not be restored.');
    }
};
