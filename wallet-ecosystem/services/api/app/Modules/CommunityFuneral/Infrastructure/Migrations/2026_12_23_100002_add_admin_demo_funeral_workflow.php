<?php

declare(strict_types=1);

use App\Modules\CommunityFuneral\Domain\Permissions\FuneralCasePermissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    protected $connection = 'platform';

    public function up(): void
    {
        $schema = Schema::connection('community_services');
        if (! $schema->hasColumn('community_services.funeral_cases', 'is_demo')) {
            $schema->table('community_services.funeral_cases', static function (Blueprint $table): void {
                $table->boolean('is_demo')->default(false);
            });
        }

        $identity = DB::connection('identity');
        $identity->table('identity.permissions')->insertOrIgnore([
            'id' => (string) Str::uuid7(), 'slug' => FuneralCasePermissions::DEMO_WORKFLOW_MANAGE,
            'display_name' => 'Manage local demo Funeral Assistance workflows', 'module' => 'community',
            'is_system_permission' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        if (app()->environment(['local', 'testing'])) {
            $roleId = $identity->table('identity.roles')->where('slug', 'admin')->whereNull('deleted_at')->value('id');
            $permissionId = $identity->table('identity.permissions')->where('slug', FuneralCasePermissions::DEMO_WORKFLOW_MANAGE)->value('id');
            if ($roleId !== null && $permissionId !== null) {
                $identity->table('identity.role_permissions')->insertOrIgnore([
                    'id' => (string) Str::uuid7(), 'role_id' => $roleId, 'permission_id' => $permissionId,
                    'created_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        $schema = Schema::connection('community_services');
        if ($schema->hasColumn('community_services.funeral_cases', 'is_demo')) {
            $schema->table('community_services.funeral_cases', static function (Blueprint $table): void {
                $table->dropColumn('is_demo');
            });
        }
        // Keep permission catalogue and role bindings on rollback to avoid access drift.
    }
};
