<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'community_services';

    public function up(): void
    {
        $db = DB::connection('community_services');
        Schema::connection('community_services')->create('funeral_organisations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('registry_reference', 120)->unique();
            $table->string('display_name', 200);
            $table->string('status', 24)->default('pending_review');
            $table->string('evidence_reference', 255);
            $table->uuid('country_id')->nullable();
            $table->string('organisation_type', 40)->default('community_support');
            $table->uuid('requested_by');
            $table->uuid('reviewed_by')->nullable();
            $table->text('reviewer_comments')->nullable();
            $table->uuid('approved_by')->nullable();
            $table->text('approver_comments')->nullable();
            $table->timestampsTz();
        });
        Schema::connection('community_services')->create('funeral_organisation_memberships', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('organisation_id')->index();
            $table->uuid('user_id')->index();
            $table->string('membership_type', 16)->default('member');
            $table->string('status', 20)->default('pending_review');
            $table->string('evidence_reference', 255)->nullable();
            $table->uuid('requested_by');
            $table->uuid('reviewed_by')->nullable();
            $table->timestampsTz();
            $table->unique(['organisation_id', 'user_id'], 'funeral_org_membership_unique');
        });
        Schema::connection('community_services')->create('funeral_organisation_authority_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('subject_type', 24);
            $table->uuid('subject_id');
            $table->string('action', 40);
            $table->uuid('actor_id');
            $table->string('previous_status', 24)->nullable();
            $table->string('new_status', 24);
            $table->timestampTz('created_at');
            $table->index(['subject_type', 'subject_id'], 'funeral_org_authority_subject_idx');
        });

        // Backfill only organisations already used by Funeral Assistance, preserving
        // identifiers referenced by communities and payout-beneficiary records.
        if (Schema::connection('identity')->hasTable('identity.organisations')) {
            $ids = $db->table('community_services.funeral_communities')->distinct()->pluck('organisation_id')->all();
            if ($ids !== []) {
                $source = DB::connection('identity')->table('identity.organisations')->whereIn('id', $ids)->get();
                foreach ($source as $row) {
                    $db->table('community_services.funeral_organisations')->insertOrIgnore([
                        'id' => $row->id,
                        'registry_reference' => $row->registry_reference,
                        'display_name' => $row->display_name,
                        'status' => $row->status,
                        'evidence_reference' => $row->evidence_reference,
                        'country_id' => property_exists($row, 'country_id') ? $row->country_id : null,
                        'organisation_type' => property_exists($row, 'organisation_type') ? $row->organisation_type : 'community_support',
                        'requested_by' => $row->requested_by,
                        'reviewed_by' => $row->reviewed_by ?? null,
                        'created_at' => $row->created_at,
                        'updated_at' => $row->updated_at,
                    ]);
                }
                $memberships = DB::connection('identity')->table('identity.organisation_memberships as membership')
                    ->join('identity.users as user', 'user.id', '=', 'membership.user_id')
                    ->whereIn('membership.organisation_id', $ids)
                    ->get(['membership.*', 'user.actor_type']);
                foreach ($memberships as $row) {
                    $db->table('community_services.funeral_organisation_memberships')->insertOrIgnore([
                        'id' => $row->id,
                        'organisation_id' => $row->organisation_id,
                        'user_id' => $row->user_id,
                        'membership_type' => in_array(strtoupper((string) $row->actor_type), ['ADMIN', 'AGENT'], true) ? 'staff' : 'member',
                        'status' => $row->status,
                        'evidence_reference' => $row->evidence_reference,
                        'requested_by' => $row->requested_by,
                        'reviewed_by' => $row->reviewed_by,
                        'created_at' => $row->created_at,
                        'updated_at' => $row->updated_at,
                    ]);
                }
            }
        }

        // Communities are owned by this registry. Add the FK only after the legacy
        // organisations have been copied, so existing IDs remain valid.
        Schema::connection('community_services')->table('funeral_communities', function (Blueprint $table): void {
            $table->foreign('organisation_id', 'funeral_communities_org_fk')
                ->references('id')->on('funeral_organisations')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::connection('community_services')->table('funeral_communities', function (Blueprint $table): void {
            $table->dropForeign('funeral_communities_org_fk');
        });
        Schema::connection('community_services')->dropIfExists('funeral_organisation_authority_events');
        Schema::connection('community_services')->dropIfExists('funeral_organisation_memberships');
        Schema::connection('community_services')->dropIfExists('funeral_organisations');
    }
};
