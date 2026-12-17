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
        $roleIds = $identity->table('identity.roles')->where('slug', 'local-event-assignment-administrator')->pluck('id')->all();
        if ($roleIds === []) {
            return;
        }

        $actorIds = $identity->table('identity.user_roles')->whereIn('role_id', $roleIds)
            ->distinct()->pluck('user_id')->map(static fn ($id): string => (string) $id)->all();
        $identity->table('identity.role_permissions')->whereIn('role_id', $roleIds)->delete();
        $identity->table('identity.roles')->whereIn('id', $roleIds)->update(['deleted_at' => now(), 'updated_at' => now()]);

        foreach ($actorIds as $actorId) {
            app(\App\Modules\Identity\Domain\Services\PermissionResolverService::class)->invalidateCache($actorId);
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Organisation staff managers now grant Events team roles directly; do not restore the assignment-administrator role.');
    }
};
