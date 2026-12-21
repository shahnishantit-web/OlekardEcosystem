<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    protected $connection = 'identity';

    public function up(): void
    {
        $permissionId = DB::connection('identity')->table('identity.permissions')
            ->where('slug', 'notifications.mailpit.read')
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

    public function down(): void
    {
        // The retired inbox permission is intentionally not restored on rollback.
    }
};
