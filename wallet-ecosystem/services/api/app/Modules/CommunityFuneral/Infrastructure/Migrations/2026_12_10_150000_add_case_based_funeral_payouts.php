<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'platform';

    public function up(): void
    {
        $schema = Schema::connection('community_services');
        $columns = [
            'payout_recipient_actor_id' => fn (Blueprint $table) => $table->uuid('payout_recipient_actor_id')->nullable(),
            'payout_recipient_authority_basis' => fn (Blueprint $table) => $table->text('payout_recipient_authority_basis')->nullable(),
            'payout_destination_type' => fn (Blueprint $table) => $table->string('payout_destination_type', 24)->nullable(),
            'payout_destination_reference' => fn (Blueprint $table) => $table->uuid('payout_destination_reference')->nullable(),
            'payout_recipient_version' => fn (Blueprint $table) => $table->unsignedInteger('payout_recipient_version')->default(0),
            'payout_recipient_approved_version' => fn (Blueprint $table) => $table->unsignedInteger('payout_recipient_approved_version')->nullable(),
            'payout_recipient_approved_by' => fn (Blueprint $table) => $table->uuid('payout_recipient_approved_by')->nullable(),
            'payout_recipient_approved_at' => fn (Blueprint $table) => $table->timestampTz('payout_recipient_approved_at')->nullable(),
            'payout_hold_reason' => fn (Blueprint $table) => $table->text('payout_hold_reason')->nullable(),
        ];
        foreach ($columns as $column => $definition) {
            if (! $schema->hasColumn('community_services.funeral_cases', $column)) {
                $schema->table('community_services.funeral_cases', $definition);
            }
        }

        if (! $schema->hasTable('community_services.funeral_case_payouts')) {
            $schema->create('funeral_case_payouts', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->uuid('case_id')->unique();
                $table->uuid('reconciliation_id');
                $table->bigInteger('amount_minor');
                $table->char('currency_code', 3);
                $table->uuid('recipient_actor_id');
                $table->string('destination_type', 24);
                $table->uuid('destination_reference')->nullable();
                $table->unsignedInteger('recipient_version');
                $table->string('status', 32)->default('awaiting_approval')->index();
                $table->uuid('prepared_by');
                $table->uuid('approved_by')->nullable();
                $table->timestampTz('approved_at')->nullable();
                $table->string('idempotency_key', 120)->unique();
                $table->string('settlement_reference', 200)->nullable();
                $table->string('settlement_evidence_reference', 500)->nullable();
                $table->uuid('settled_by')->nullable();
                $table->timestampTz('settled_at')->nullable();
                $table->string('ledger_journal_id', 120)->nullable();
                $table->text('decision_reason')->nullable();
                $table->timestampsTz();
            });
        }
        if (! $schema->hasTable('community_services.funeral_case_reconciliations')) {
            $schema->create('funeral_case_reconciliations', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->uuid('case_id')->index();
                $table->char('currency_code', 3);
                $table->bigInteger('confirmed_minor');
                $table->bigInteger('refunds_minor');
                $table->bigInteger('reversals_minor');
                $table->bigInteger('fees_minor');
                $table->bigInteger('settled_minor')->default(0);
                $table->bigInteger('reserved_minor')->default(0);
                $table->bigInteger('available_minor');
                $table->unsignedInteger('unresolved_count')->default(0);
                $table->string('status', 24)->index();
                $table->uuid('created_by');
                $table->timestampTz('created_at');
            });
        }
        if (! $schema->hasTable('community_services.funeral_case_payout_hold_resolutions')) {
            $schema->create('funeral_case_payout_hold_resolutions', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->uuid('case_id')->index();
                $table->bigInteger('amount_minor');
                $table->char('currency_code', 3);
                $table->string('evidence_reference', 500);
                $table->uuid('requested_by');
                $table->uuid('approved_by')->nullable();
                $table->string('status', 24)->default('awaiting_approval')->index();
                $table->string('idempotency_key', 120)->unique();
                $table->string('ledger_journal_id', 120)->nullable();
                $table->timestampsTz();
                $table->unique(['case_id','status'], 'funeral_case_hold_resolution_case_status_uq');
            });
        }

        // Funds captured before case-specific ledger custody existed are not
        // attributable to a particular case and must be resolved by an Admin.
        DB::connection('community_services')->statement("UPDATE community_services.funeral_cases c SET payout_hold_reason = 'Historical case contributions were posted to shared organisation suspense; reconcile and verify case attribution before payout.' WHERE EXISTS (SELECT 1 FROM community_services.funeral_case_contributions p WHERE p.case_id = c.id AND p.status IN ('confirmed','refunded'))");
    }

    public function down(): void
    {
        $schema = Schema::connection('community_services');
        $schema->dropIfExists('community_services.funeral_case_reconciliations');
        $schema->dropIfExists('community_services.funeral_case_payout_hold_resolutions');
        $schema->dropIfExists('community_services.funeral_case_payouts');
        foreach (['payout_recipient_actor_id','payout_recipient_authority_basis','payout_destination_type','payout_destination_reference','payout_recipient_version','payout_recipient_approved_version','payout_recipient_approved_by','payout_recipient_approved_at','payout_hold_reason'] as $column) {
            if ($schema->hasColumn('community_services.funeral_cases', $column)) {
                $schema->table('community_services.funeral_cases', fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
    }
};
