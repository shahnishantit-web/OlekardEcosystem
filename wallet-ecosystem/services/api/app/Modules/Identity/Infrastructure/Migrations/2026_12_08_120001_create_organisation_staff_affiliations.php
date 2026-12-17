<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Ramsey\Uuid\Uuid;

return new class extends Migration
{
    protected $connection = 'identity';

    public function up(): void
    {
        Schema::connection('identity')->create('identity.organisation_staff_affiliations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('organisation_id');
            $table->uuid('user_id');
            $table->string('status', 20)->default('pending_review');
            $table->string('evidence_reference', 255);
            $table->uuid('requested_by');
            $table->uuid('reviewed_by')->nullable();
            $table->uuid('legacy_membership_id')->nullable()->unique();
            $table->unique(['organisation_id', 'user_id'], 'identity_org_staff_affiliation_unique');
            $table->foreign('organisation_id')->references('id')->on('identity.organisations')->restrictOnDelete();
            $table->foreign('user_id')->references('id')->on('identity.users')->restrictOnDelete();
            $table->timestampsTz();
        });

        DB::connection('identity')->table('identity.organisation_memberships as membership')
            ->join('identity.organisations as organisation', 'organisation.id', '=', 'membership.organisation_id')
            ->where('membership.status', 'active')
            ->whereIn('membership.membership_source', ['manual', 'legacy_unknown'])
            ->orderBy('membership.id')->select([
                'membership.id', 'membership.organisation_id', 'membership.user_id',
                'membership.evidence_reference', 'membership.requested_by', 'membership.reviewed_by',
                'membership.created_at', 'membership.updated_at',
            ])->chunk(500, static function ($memberships): void {
                foreach ($memberships as $membership) {
                    DB::connection('identity')->table('identity.organisation_staff_affiliations')->insertOrIgnore([
                        'id' => (string) Uuid::uuid7(), 'organisation_id' => $membership->organisation_id,
                        'user_id' => $membership->user_id, 'status' => 'active',
                        'evidence_reference' => $membership->evidence_reference ?? 'legacy-reviewed-membership',
                        'requested_by' => $membership->requested_by, 'reviewed_by' => $membership->reviewed_by,
                        'legacy_membership_id' => $membership->id,
                        'created_at' => $membership->created_at, 'updated_at' => $membership->updated_at,
                    ]);
                }
            });
    }

    public function down(): void
    {
        Schema::connection('identity')->dropIfExists('identity.organisation_staff_affiliations');
    }
};
