<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    protected $connection = 'identity';

    private const PERMISSION = 'notifications.mailpit.read';

    public function up(): void
    {
        $now = now()->toDateTimeString();
        DB::connection('identity')->table('identity.permissions')->insertOrIgnore([
            'id' => (string) Str::orderedUuid(),
            'slug' => self::PERMISSION,
            'display_name' => 'Read Mailpit Inbox',
            'description' => 'View email messages captured by the local Mailpit development sink.',
            'module' => 'notification',
            'is_system_permission' => true,
            'deleted_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $adminRoleId = DB::connection('identity')->table('identity.roles')
            ->where('slug', 'admin')
            ->value('id');
        $permissionId = DB::connection('identity')->table('identity.permissions')
            ->where('slug', self::PERMISSION)
            ->value('id');

        if ($adminRoleId !== null && $permissionId !== null) {
            DB::connection('identity')->table('identity.role_permissions')->insertOrIgnore([
                'id' => (string) Str::orderedUuid(),
                'role_id' => $adminRoleId,
                'permission_id' => $permissionId,
                'created_by_actor_id' => null,
                'created_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        $permissionId = DB::connection('identity')->table('identity.permissions')
            ->where('slug', self::PERMISSION)
            ->value('id');

        if ($permissionId === null) {
            return;
        }

        DB::connection('identity')->table('identity.role_permissions')
            ->where('permission_id', $permissionId)
            ->delete();
        DB::connection('identity')->table('identity.permissions')
            ->where('id', $permissionId)
            ->delete();
    }
};
