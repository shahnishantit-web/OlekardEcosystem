<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'identity';

    public function up(): void
    {
        Schema::connection('identity')->table('identity.user_roles', function (Blueprint $table): void {
            $table->string('actor_context', 20)->nullable();
        });

        DB::connection('identity')->statement(<<<'SQL'
            UPDATE identity.user_roles AS ur
               SET actor_context = CASE
                   WHEN u.actor_type = 'ADMIN' THEN 'ADMIN'
                   WHEN u.actor_type = 'AGENT' OR r.slug LIKE 'agent%' THEN 'AGENT'
                   ELSE 'CUSTOMER'
               END
              FROM identity.users AS u, identity.roles AS r
             WHERE u.id = ur.user_id
               AND r.id = ur.role_id
            SQL);

        DB::connection('identity')->table('identity.user_roles')
            ->whereNull('actor_context')->update(['actor_context' => 'CUSTOMER']);

        DB::connection('identity')->statement('ALTER TABLE identity.user_roles DROP CONSTRAINT IF EXISTS identity_user_roles_unique');
        DB::connection('identity')->statement('CREATE UNIQUE INDEX identity_user_roles_context_unique ON identity.user_roles (user_id, role_id, actor_context)');
        DB::connection('identity')->statement('ALTER TABLE identity.user_roles ALTER COLUMN actor_context SET NOT NULL');
        DB::connection('identity')->statement("ALTER TABLE identity.user_roles ADD CONSTRAINT identity_user_roles_actor_context_check CHECK (actor_context IN ('ADMIN', 'CUSTOMER', 'AGENT'))");
        DB::connection('identity')->unprepared(<<<'SQL'
            CREATE FUNCTION identity.assign_user_role_context() RETURNS trigger AS $$
            DECLARE current_actor_type text; current_role_slug text;
            BEGIN
                IF NEW.actor_context IS NOT NULL THEN RETURN NEW; END IF;
                SELECT actor_type INTO current_actor_type FROM identity.users WHERE id = NEW.user_id;
                SELECT slug INTO current_role_slug FROM identity.roles WHERE id = NEW.role_id;
                NEW.actor_context := CASE
                    WHEN current_actor_type = 'ADMIN' THEN 'ADMIN'
                    WHEN current_actor_type = 'AGENT' OR current_role_slug LIKE 'agent%' THEN 'AGENT'
                    ELSE 'CUSTOMER'
                END;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER identity_user_roles_context_default
            BEFORE INSERT ON identity.user_roles
            FOR EACH ROW EXECUTE FUNCTION identity.assign_user_role_context();
            SQL);
    }

    public function down(): void
    {
        $duplicates = DB::connection('identity')->table('identity.user_roles')
            ->select('user_id', 'role_id')->groupBy('user_id', 'role_id')->havingRaw('COUNT(*) > 1')->exists();
        if ($duplicates) {
            throw new RuntimeException('Cannot remove actor-scoped roles while one identity has the same role in multiple contexts. Resolve those assignments first.');
        }

        DB::connection('identity')->statement('ALTER TABLE identity.user_roles DROP CONSTRAINT IF EXISTS identity_user_roles_actor_context_check');
        DB::connection('identity')->statement('DROP TRIGGER IF EXISTS identity_user_roles_context_default ON identity.user_roles');
        DB::connection('identity')->statement('DROP FUNCTION IF EXISTS identity.assign_user_role_context()');
        DB::connection('identity')->statement('DROP INDEX IF EXISTS identity.identity_user_roles_context_unique');
        DB::connection('identity')->statement('ALTER TABLE identity.user_roles ADD CONSTRAINT identity_user_roles_unique UNIQUE (user_id, role_id)');
        Schema::connection('identity')->table('identity.user_roles', function (Blueprint $table): void {
            $table->dropColumn('actor_context');
        });
    }
};
