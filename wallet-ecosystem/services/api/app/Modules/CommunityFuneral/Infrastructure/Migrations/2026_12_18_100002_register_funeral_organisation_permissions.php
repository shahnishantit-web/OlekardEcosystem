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
        $db = DB::connection('identity');
        foreach ([
            'community.funeral.organisation.request' => 'Request Community Support organisation onboarding',
            'community.funeral.organisation.read' => 'Read Community Support organisations',
            'community.funeral.organisation.review' => 'Review Community Support organisations and memberships',
            'community.funeral.organisation.approve' => 'Approve Community Support organisations',
            'community.funeral.organisation.staff.manage' => 'Manage Community Support organisation memberships',
        ] as $slug => $name) {
            $db->table('identity.permissions')->insertOrIgnore([
                'id' => (string) Str::uuid(), 'slug' => $slug, 'display_name' => $name,
                'module' => 'community', 'is_system_permission' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $adminRoleId = $db->table('identity.roles')->where('slug', 'admin')->whereNull('deleted_at')->value('id');
            $permissionId = $db->table('identity.permissions')->where('slug', $slug)->value('id');
            if ($adminRoleId !== null && $permissionId !== null) {
                $db->table('identity.role_permissions')->insertOrIgnore([
                    'id' => (string) Str::uuid(), 'role_id' => $adminRoleId, 'permission_id' => $permissionId,
                    'created_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        $db = DB::connection('identity');
        // Retain permission catalogue and role bindings on rollback, matching other
        // Community Support permission migrations and avoiding access drift.
    }
};
