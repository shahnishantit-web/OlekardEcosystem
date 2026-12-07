<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    protected $connection = 'identity';

    public function up(): void
    {
        $now = now();
        DB::connection('identity')->table('identity.roles')->insertOrIgnore([
            'id' => (string) Str::uuid(), 'slug' => 'agent_applicant',
            'display_name' => 'Agent Applicant',
            'description' => 'Restricted role for completing an Agent application before approval.',
            'is_system_role' => true, 'deleted_at' => null, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $roleId = DB::connection('identity')->table('identity.roles')->where('slug', 'agent_applicant')->value('id');
        $permissionIds = DB::connection('identity')->table('identity.permissions')
            ->whereIn('slug', ['agent.application.create', 'agent.application.read'])->pluck('id');
        foreach ($permissionIds as $permissionId) {
            DB::connection('identity')->table('identity.role_permissions')->insertOrIgnore([
                'id' => (string) Str::uuid(), 'role_id' => $roleId, 'permission_id' => $permissionId,
                'created_by_actor_id' => null, 'created_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        $roleId = DB::connection('identity')->table('identity.roles')->where('slug', 'agent_applicant')->value('id');
        if ($roleId === null) return;
        DB::connection('identity')->table('identity.role_permissions')->where('role_id', $roleId)->delete();
        DB::connection('identity')->table('identity.roles')->where('id', $roleId)->delete();
    }
};
