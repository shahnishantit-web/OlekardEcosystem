<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

return new class extends Migration
{
    protected $connection = 'identity';

    public function up(): void
    {
        $db = DB::connection('identity');
        $roleId = $db->table('identity.roles')->where('slug', 'customer')->whereNull('deleted_at')->value('id');
        $permissionId = $db->table('identity.permissions')->where('slug', 'payment.history.read')->value('id');

        if ($roleId === null || $permissionId === null) {
            return;
        }

        $db->table('identity.role_permissions')->insertOrIgnore([
            'id' => (string) Uuid::uuid7(),
            'role_id' => $roleId,
            'permission_id' => $permissionId,
            'created_by_actor_id' => null,
            'created_at' => now(),
        ]);
    }

    public function down(): void
    {
        $db = DB::connection('identity');
        $roleId = $db->table('identity.roles')->where('slug', 'customer')->whereNull('deleted_at')->value('id');
        $permissionId = $db->table('identity.permissions')->where('slug', 'payment.history.read')->value('id');

        if ($roleId !== null && $permissionId !== null) {
            $db->table('identity.role_permissions')
                ->where('role_id', $roleId)
                ->where('permission_id', $permissionId)
                ->delete();
        }
    }
};
