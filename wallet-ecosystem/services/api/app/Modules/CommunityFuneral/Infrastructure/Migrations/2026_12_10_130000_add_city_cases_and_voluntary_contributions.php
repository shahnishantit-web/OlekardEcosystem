<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'platform';

    public function up(): void
    {
        $community = Schema::connection('community_services');
        if (! $community->hasColumn('community_services.funeral_communities', 'city_id')) {
            $community->table('community_services.funeral_communities', function (Blueprint $table): void {
                $table->uuid('city_id')->nullable()->index();
            });
        }

        $identity = Schema::connection('identity');
        foreach (['verified_at' => fn (Blueprint $table) => $table->timestampTz('verified_at')->nullable(),
            'verified_by' => fn (Blueprint $table) => $table->uuid('verified_by')->nullable(),
            'verification_method' => fn (Blueprint $table) => $table->string('verification_method', 40)->nullable()] as $column => $definition) {
            if (! $identity->hasColumn('identity.user_addresses', $column)) {
                $identity->table('identity.user_addresses', $definition);
            }
        }

        if (! $community->hasTable('community_services.funeral_cases')) {
            $community->create('funeral_cases', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->uuid('community_id')->index();
                $table->string('status', 32)->default('draft')->index();
                $table->string('summary', 240);
                $table->text('public_description');
                $table->text('family_contact_encrypted')->nullable();
                $table->uuid('applicant_actor_id')->nullable()->index();
                $table->uuid('beneficiary_actor_id')->nullable()->index();
                $table->uuid('submitted_by_operator_id')->nullable()->index();
                $table->string('evidence_reference', 500)->nullable();
                $table->timestampTz('consent_at')->nullable();
                $table->bigInteger('target_amount_minor')->nullable();
                $table->char('currency_code', 3)->default('BWP');
                $table->timestampTz('contribution_deadline')->nullable();
                $table->boolean('close_at_target')->default(false);
                $table->string('approval_workflow', 24)->default('standard');
                $table->unsignedInteger('version')->default(1);
                $table->unsignedInteger('submitted_version')->nullable();
                $table->unsignedInteger('reviewed_version')->nullable();
                $table->unsignedInteger('approved_version')->nullable();
                $table->uuid('reviewer_id')->nullable();
                $table->uuid('approver_id')->nullable();
                $table->text('decision_reason')->nullable();
                $table->timestampTz('published_at')->nullable();
                $table->timestampTz('closed_at')->nullable();
                $table->string('settlement_reference', 200)->nullable();
                $table->uuid('settlement_verified_by')->nullable();
                $table->timestampTz('settlement_verified_at')->nullable();
                $table->uuid('created_by')->index();
                $table->timestampsTz();
            });
        }

        if (! $community->hasTable('community_services.funeral_case_contributions')) {
            $community->create('funeral_case_contributions', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->uuid('case_id')->index();
                $table->uuid('contributor_actor_id')->index();
                $table->bigInteger('amount_minor');
                $table->bigInteger('refunded_amount_minor')->default(0);
                $table->char('currency_code', 3);
                $table->string('status', 24)->default('pending')->index();
                $table->uuid('payment_intent_id')->nullable()->unique();
                $table->uuid('receipt_id')->nullable();
                $table->string('idempotency_key', 120);
                $table->timestampsTz();
                $table->unique(['contributor_actor_id', 'idempotency_key'], 'funeral_case_contribution_idempotency_uq');
            });
        }

        if (! $community->hasTable('community_services.funeral_case_audit_events')) {
            $community->create('funeral_case_audit_events', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->uuid('case_id')->index();
                $table->unsignedInteger('case_version');
                $table->uuid('actor_id');
                $table->string('action', 40);
                $table->string('from_status', 32)->nullable();
                $table->string('to_status', 32);
                $table->text('reason')->nullable();
                $table->timestampTz('created_at');
            });
        }

        if (! $community->hasTable('community_services.funeral_case_notification_deliveries')) {
            $community->create('funeral_case_notification_deliveries', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->uuid('case_id')->index();
                $table->uuid('recipient_actor_id')->index();
                $table->string('status', 20)->default('pending')->index();
                $table->unsignedSmallInteger('attempts')->default(0);
                $table->timestampTz('delivered_at')->nullable();
                $table->timestampsTz();
                $table->unique(['case_id','recipient_actor_id'],'funeral_case_notice_recipient_uq');
            });
        }
    }

    public function down(): void
    {
        $community = Schema::connection('community_services');
        $community->dropIfExists('community_services.funeral_case_audit_events');
        $community->dropIfExists('community_services.funeral_case_notification_deliveries');
        $community->dropIfExists('community_services.funeral_case_contributions');
        $community->dropIfExists('community_services.funeral_cases');
        $identity = Schema::connection('identity');
        foreach (['verified_at', 'verified_by', 'verification_method'] as $column) {
            if ($identity->hasColumn('identity.user_addresses', $column)) {
                $identity->table('identity.user_addresses', fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
        if ($community->hasColumn('community_services.funeral_communities', 'city_id')) {
            $community->table('community_services.funeral_communities', fn (Blueprint $table) => $table->dropColumn('city_id'));
        }
    }
};
