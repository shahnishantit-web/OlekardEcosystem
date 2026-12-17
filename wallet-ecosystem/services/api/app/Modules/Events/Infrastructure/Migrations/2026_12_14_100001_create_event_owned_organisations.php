<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'community_services';

    public function up(): void
    {
        if (! Schema::connection('community_services')->hasTable('community_services.event_organisations')) {
        Schema::connection('community_services')->create('community_services.event_organisations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('registry_reference', 120)->unique();
            $table->string('display_name', 200);
            $table->string('status', 20)->default('pending_review');
            $table->string('evidence_reference', 255);
            $table->uuid('country_id')->nullable();
            $table->string('organisation_type', 40)->default('other');
            $table->uuid('requested_by');
            $table->uuid('reviewed_by')->nullable();
            $table->text('reviewer_comments')->nullable();
            $table->uuid('approved_by')->nullable();
            $table->text('approver_comments')->nullable();
            $table->timestampsTz();
        });
        }
        if (! Schema::connection('community_services')->hasTable('community_services.event_organisation_staff_affiliations')) {
        Schema::connection('community_services')->create('community_services.event_organisation_staff_affiliations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('organisation_id')->index();
            $table->uuid('user_id')->index();
            $table->string('status', 20)->default('active');
            $table->string('evidence_reference', 255)->nullable();
            $table->uuid('requested_by');
            $table->uuid('reviewed_by')->nullable();
            $table->timestampsTz();
            $table->unique(['organisation_id', 'user_id'], 'event_org_staff_unique');
        });
        }
        if (! Schema::connection('community_services')->hasTable('community_services.event_organisation_authority_events')) {
        Schema::connection('community_services')->create('community_services.event_organisation_authority_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('subject_type', 30);
            $table->uuid('subject_id');
            $table->string('action', 40);
            $table->uuid('actor_id');
            $table->string('previous_status', 20)->nullable();
            $table->string('new_status', 20);
            $table->timestampTz('created_at');
            $table->index(['subject_type', 'subject_id'], 'event_org_authority_subject_idx');
        });
        }

        // One-time compatibility backfill: retain IDs so existing event references remain stable.
        if (Schema::connection('identity')->hasTable('identity.organisations')) {
            $duplicates = DB::connection('identity')->select("SELECT lower(registry_reference) AS normalized_reference, array_agg(id::text ORDER BY id) AS ids FROM identity.organisations GROUP BY lower(registry_reference) HAVING count(*) > 1");
            foreach ($duplicates as $duplicate) {
                Log::warning('events.organisation_backfill_casefold_conflict', [
                    'normalized_reference' => $duplicate->normalized_reference,
                    'organisation_ids' => $duplicate->ids,
                ]);
            }
            DB::connection('identity')->table('identity.organisations')->orderBy('id')->chunk(500, static function ($rows): void {
                foreach ($rows as $row) {
                    $target = DB::connection('community_services')->table('community_services.event_organisations')
                        ->where('id', $row->id)->orWhere('registry_reference', $row->registry_reference)->first();
                    if ($target !== null) {
                        if ((string) $target->id !== (string) $row->id
                            || (string) $target->registry_reference !== (string) $row->registry_reference
                            || (string) $target->status !== (string) $row->status) {
                            Log::warning('events.organisation_backfill_conflict', [
                                'source_id' => (string) $row->id, 'target_id' => (string) $target->id,
                                'registry_reference' => (string) $row->registry_reference,
                                'source_status' => (string) $row->status, 'target_status' => (string) $target->status,
                            ]);
                        }
                        continue;
                    }
                    DB::connection('community_services')->table('community_services.event_organisations')->insert([
                        'id' => $row->id, 'registry_reference' => $row->registry_reference, 'display_name' => $row->display_name,
                        'status' => $row->status, 'evidence_reference' => $row->evidence_reference,
                        'country_id' => $row->country_id ?? null, 'organisation_type' => $row->organisation_type ?? 'other',
                        'requested_by' => $row->requested_by, 'reviewed_by' => $row->reviewed_by ?? null,
                        'reviewer_comments' => $row->reviewer_comments ?? null, 'approved_by' => $row->approved_by ?? null,
                        'approver_comments' => $row->approver_comments ?? null, 'created_at' => $row->created_at,
                        'updated_at' => $row->updated_at,
                    ]);
                }
            });
        }
        if (Schema::connection('identity')->hasTable('identity.organisation_staff_affiliations')) {
            DB::connection('identity')->table('identity.organisation_staff_affiliations')->orderBy('id')->chunk(500, static function ($rows): void {
                foreach ($rows as $row) {
                    $target = DB::connection('community_services')->table('community_services.event_organisation_staff_affiliations')
                        ->where('id', $row->id)->orWhere(static function ($query) use ($row): void {
                            $query->where('organisation_id', $row->organisation_id)->where('user_id', $row->user_id);
                        })->first();
                    if ($target !== null) {
                        if ((string) $target->organisation_id !== (string) $row->organisation_id
                            || (string) $target->user_id !== (string) $row->user_id
                            || (string) $target->status !== (string) $row->status) {
                            Log::warning('events.staff_backfill_conflict', [
                                'source_id' => (string) $row->id, 'target_id' => (string) $target->id,
                                'organisation_id' => (string) $row->organisation_id, 'user_id' => (string) $row->user_id,
                                'source_status' => (string) $row->status, 'target_status' => (string) $target->status,
                            ]);
                        }
                        continue;
                    }
                    DB::connection('community_services')->table('community_services.event_organisation_staff_affiliations')->insert([
                        'id' => $row->id, 'organisation_id' => $row->organisation_id, 'user_id' => $row->user_id,
                        'status' => $row->status, 'evidence_reference' => $row->evidence_reference ?? null,
                        'requested_by' => $row->requested_by, 'reviewed_by' => $row->reviewed_by ?? null,
                        'created_at' => $row->created_at, 'updated_at' => $row->updated_at,
                    ]);
                }
            });
        }
        // Older authoring treated active manual/legacy organisation memberships as staff.
        // Preserve that access when Events takes ownership, without carrying geographic
        // customer memberships into the event staff registry.
        if (Schema::connection('identity')->hasTable('identity.organisation_memberships')) {
            DB::connection('identity')->table('identity.organisation_memberships')
                ->where('status', 'active')
                ->whereIn('membership_source', ['manual', 'legacy_unknown'])
                ->orderBy('id')->chunk(500, static function ($rows): void {
                    foreach ($rows as $row) {
                        $target = DB::connection('community_services')->table('community_services.event_organisation_staff_affiliations')
                            ->where('id', $row->id)->orWhere(static function ($query) use ($row): void {
                                $query->where('organisation_id', $row->organisation_id)->where('user_id', $row->user_id);
                            })->first();
                        if ($target !== null) {
                            if ((string) $target->organisation_id !== (string) $row->organisation_id
                                || (string) $target->user_id !== (string) $row->user_id
                                || (string) $target->status !== 'active') {
                                Log::warning('events.legacy_membership_backfill_conflict', [
                                    'source_id' => (string) $row->id, 'target_id' => (string) $target->id,
                                    'organisation_id' => (string) $row->organisation_id, 'user_id' => (string) $row->user_id,
                                ]);
                            }
                            continue;
                        }
                        DB::connection('community_services')->table('community_services.event_organisation_staff_affiliations')->insert([
                            'id' => $row->id, 'organisation_id' => $row->organisation_id, 'user_id' => $row->user_id,
                            'status' => 'active', 'evidence_reference' => $row->evidence_reference ?? null,
                            'requested_by' => $row->requested_by, 'reviewed_by' => $row->reviewed_by ?? null,
                            'created_at' => $row->created_at, 'updated_at' => $row->updated_at,
                        ]);
                    }
                });
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Events organisation data is forward-only. Use a reviewed data-retention migration; this migration will not delete organisation or affiliation history.');
    }
};
