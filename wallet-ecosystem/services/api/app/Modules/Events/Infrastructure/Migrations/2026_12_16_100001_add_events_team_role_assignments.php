<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Ramsey\Uuid\Uuid;

return new class extends Migration
{
    protected $connection = 'community_services';

    public function up(): void
    {
        Schema::connection('community_services')->table('community_services.event_authority_assignments', function (Blueprint $table): void {
            $table->uuid('team_role_assignment_id')->nullable()->index();
        });

        Schema::connection('community_services')->create('community_services.event_team_role_assignments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('organisation_id')->index();
            $table->string('scope_type', 20)->default('organisation');
            $table->uuid('event_id')->nullable();
            $table->uuid('actor_id')->index();
            $table->string('role_key', 50);
            $table->uuid('granted_by_actor_id');
            $table->uuid('global_user_role_id')->nullable();
            $table->string('reason_code', 80);
            $table->timestampTz('granted_at');
            $table->uuid('revoked_by_actor_id')->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampsTz();
            $table->index(['organisation_id', 'event_id', 'actor_id', 'revoked_at'], 'event_team_role_actor_idx');
        });

        DB::connection('community_services')->statement(
            "ALTER TABLE community_services.event_team_role_assignments ADD CONSTRAINT event_team_role_scope_check CHECK ((scope_type = 'organisation' AND event_id IS NULL) OR (scope_type = 'event' AND event_id IS NOT NULL))"
        );
        DB::connection('community_services')->statement(
            "CREATE UNIQUE INDEX event_team_role_active_unique ON community_services.event_team_role_assignments (organisation_id, actor_id, role_key, scope_type, COALESCE(event_id, '00000000-0000-0000-0000-000000000000'::uuid)) WHERE revoked_at IS NULL"
        );

        $roles = [
            'events-organisation-creator' => ['Event Creator', 'Creates, edits and submits events within delegated Events scope.', ['events.event.create', 'events.event.read', 'events.event.update', 'events.event.submit']],
            'events-organisation-reviewer' => ['Event Reviewer', 'Reviews and forwards events within delegated Events scope.', ['events.event.read', 'events.event.review']],
            'events-organisation-publisher' => ['Event Publisher', 'Approves and publishes events after review within delegated scope.', ['events.event.read', 'events.event.review', 'events.event.publish']],
            'events-organisation-finance' => ['Event Finance', 'Assigns event currency and approves ticket prices within delegated scope.', ['events.event.read', 'events.price.approve', 'events.currency.assign']],
            'events-organisation-sales' => ['Sales Operations', 'Pauses and resumes ticket sales within delegated scope.', ['events.event.read', 'events.sales.pause', 'events.sales.resume']],
            'events-organisation-gate-manager' => ['Gate Manager', 'Manages gates and views attendance within delegated scope.', ['events.event.read', 'events.gate.assignment.manage', 'events.attendance.read']],
            'events-gate-attendant' => ['Event Gate Attendant', 'Validates tickets only at explicitly assigned gates.', ['events.gate.validate']],
        ];
        $permissions = DB::connection('identity')->table('identity.permissions')->whereIn('slug', collect($roles)->flatMap(static fn (array $role): array => $role[2])->unique()->all())->whereNull('deleted_at')->pluck('id', 'slug');
        foreach ($roles as $slug => [$label, $description, $slugs]) {
            $roleId = (string) Uuid::uuid5(Uuid::NAMESPACE_URL, 'olekard/events/team-role/'.$slug);
            DB::connection('identity')->table('identity.roles')->updateOrInsert(['slug' => $slug], [
                'id' => $roleId, 'display_name' => $label, 'description' => $description,
                'is_system_role' => true, 'deleted_at' => null, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $roleId = (string) DB::connection('identity')->table('identity.roles')->where('slug', $slug)->value('id');
            DB::connection('identity')->table('identity.role_permissions')->where('role_id', $roleId)->delete();
            foreach ($slugs as $permissionSlug) {
                $permissionId = $permissions->get($permissionSlug);
                if ($permissionId === null) {
                    throw new RuntimeException('Events permission is missing before team-role installation: '.$permissionSlug);
                }
                DB::connection('identity')->table('identity.role_permissions')->insertOrIgnore([
                    'id' => (string) Uuid::uuid5(Uuid::NAMESPACE_URL, 'olekard/events/team-role-permission/'.$slug.'/'.$permissionSlug),
                    'role_id' => $roleId, 'permission_id' => $permissionId, 'created_by_actor_id' => null, 'created_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Events staff-role history is forward-only; revoke assignments through the audited workflow.');
    }
};
