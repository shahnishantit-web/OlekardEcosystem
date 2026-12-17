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
        Schema::connection('identity')->create('identity.admin_users', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('identity_user_id')->unique();
            $table->foreign('identity_user_id')->references('id')->on('identity.users')->cascadeOnDelete();
            $table->string('status', 30)->default('pending_activation');
            $table->string('provisioning_source', 40)->default('legacy_backfill');
            $table->uuid('provisioned_by_identity_user_id')->nullable();
            $table->foreign('provisioned_by_identity_user_id')->references('id')->on('identity.users')->nullOnDelete();
            $table->timestampsTz();
            $table->index(['status', 'identity_user_id'], 'identity_admin_users_status_idx');
        });

        Schema::connection('identity')->create('identity.customer_users', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('identity_user_id')->unique();
            $table->foreign('identity_user_id')->references('id')->on('identity.users')->cascadeOnDelete();
            $table->string('status', 30)->default('pending_verification');
            $table->string('provisioning_source', 40)->default('self_registration');
            $table->uuid('provisioned_by_identity_user_id')->nullable();
            $table->foreign('provisioned_by_identity_user_id')->references('id')->on('identity.users')->nullOnDelete();
            $table->timestampsTz();
            $table->index(['status', 'identity_user_id'], 'identity_customer_users_status_idx');
        });

        $db = DB::connection('identity');
        $now = now();
        $db->table('identity.users')->where('actor_type', 'ADMIN')->orderBy('id')->chunk(500, function ($users) use ($db, $now): void {
            foreach ($users as $user) {
                $db->table('identity.admin_users')->insertOrIgnore([
                    'id' => (string) \Illuminate\Support\Str::uuid(),
                    'identity_user_id' => $user->id,
                    // Actor type is not enough to restore Admin access. A separate, verified
                    // provisioning action must activate these legacy accounts.
                    'status' => 'pending_verification',
                    'provisioning_source' => 'legacy_unverified_actor_type',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        });
        $db->table('identity.users')->where('actor_type', 'CUSTOMER')->orderBy('id')->chunk(500, function ($users) use ($db, $now): void {
            foreach ($users as $user) {
                $db->table('identity.customer_users')->insertOrIgnore([
                    'id' => (string) \Illuminate\Support\Str::uuid(),
                    'identity_user_id' => $user->id,
                    'status' => (string) $user->status,
                    'provisioning_source' => 'legacy_actor_classification',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        });
        $ambiguous = $db->table('identity.users')->whereNotIn('actor_type', ['ADMIN', 'CUSTOMER', 'AGENT'])->count();
        if ($ambiguous > 0) {
            logger()->warning('Account entity backfill skipped identities without a verified ADMIN/CUSTOMER classification.', [
                'skipped_identity_count' => $ambiguous,
            ]);
        }
    }

    public function down(): void
    {
        Schema::connection('identity')->dropIfExists('identity.customer_users');
        Schema::connection('identity')->dropIfExists('identity.admin_users');
    }
};
