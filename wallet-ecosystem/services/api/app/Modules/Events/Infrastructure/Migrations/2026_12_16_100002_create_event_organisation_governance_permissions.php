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
        $permissions = [
            'events.organisation.request' => ['Request Events Organisation', 'Request and edit Events-owned organisation onboarding.', 'events'],
            'events.organisation.read' => ['Read Events Organisations', 'View Events-owned organisation records and staff.', 'events'],
            'events.organisation.review' => ['Review Events Organisations', 'Review and forward Events-owned organisation requests.', 'events'],
            'events.organisation.approve' => ['Approve Events Organisations', 'Approve Events-owned organisation requests.', 'events'],
            'events.organisation.staff.manage' => ['Manage Events Organisation Staff', 'Affiliate or revoke Admin and Agent staff on an approved Events organisation.', 'events'],
        ];
        $identity = DB::connection('identity');
        foreach ($permissions as $slug => [$label, $description, $module]) {
            $permissionId = $identity->table('identity.permissions')->where('slug', $slug)->value('id');
            $values = [
                'display_name' => $label, 'description' => $description, 'module' => $module,
                'is_system_permission' => true, 'deleted_at' => null, 'updated_at' => now(),
            ];
            if ($permissionId === null) {
                $identity->table('identity.permissions')->insert($values + [
                    'id' => (string) Uuid::uuid5(Uuid::NAMESPACE_URL, 'olekard/system-permission/'.$slug),
                    'slug' => $slug, 'created_at' => now(),
                ]);
            } else {
                $identity->table('identity.permissions')->where('id', $permissionId)->update($values);
            }
        }

        $roles = [
            'events-org-onboarding-requester' => [
                'Events Organisation Requester',
                'Requests Events organisation onboarding and manages its staff affiliations.',
                ['events.organisation.request', 'events.organisation.read', 'events.organisation.staff.manage'],
            ],
            'events-org-onboarding-reviewer' => [
                'Events Organisation Reviewer',
                'Reviews and forwards Events organisation onboarding requests.',
                ['events.organisation.read', 'events.organisation.review'],
            ],
            'events-org-onboarding-approver' => [
                'Events Organisation Approver',
                'Approves Events organisation onboarding requests.',
                ['events.organisation.read', 'events.organisation.approve'],
            ],
        ];
        foreach ($roles as $slug => [$label, $description, $permissionSlugs]) {
            $existingRoleId = $identity->table('identity.roles')->where('slug', $slug)->value('id');
            $roleValues = [
                'display_name' => $label, 'description' => $description,
                'is_system_role' => true, 'deleted_at' => null, 'updated_at' => now(),
            ];
            if ($existingRoleId === null) {
                $identity->table('identity.roles')->insert($roleValues + [
                    'id' => (string) Uuid::uuid5(Uuid::NAMESPACE_URL, 'olekard/system-role/'.$slug),
                    'slug' => $slug, 'created_at' => now(),
                ]);
            } else {
                $identity->table('identity.roles')->where('id', $existingRoleId)->update($roleValues);
            }
            $roleId = (string) $identity->table('identity.roles')->where('slug', $slug)->value('id');
            $identity->table('identity.role_permissions')->where('role_id', $roleId)->delete();
            foreach ($permissionSlugs as $permissionSlug) {
                $permissionId = $identity->table('identity.permissions')->where('slug', $permissionSlug)->value('id');
                $identity->table('identity.role_permissions')->insertOrIgnore([
                    'id' => (string) Uuid::uuid5(Uuid::NAMESPACE_URL, 'olekard/system-role-permission/'.$slug.'/'.$permissionSlug),
                    'role_id' => $roleId, 'permission_id' => $permissionId, 'created_by_actor_id' => null, 'created_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Events organisation governance permissions are forward-only; preserve role and assignment history.');
    }
};
