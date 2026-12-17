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
        $schema=Schema::connection('community_services');
        if(!$schema->hasTable('community_services.funeral_case_payout_hold_resolutions')){
            $schema->create('funeral_case_payout_hold_resolutions',function(Blueprint $table):void{
                $table->uuid('id')->primary();$table->uuid('case_id')->index();$table->bigInteger('amount_minor');$table->char('currency_code',3);
                $table->string('evidence_reference',500);$table->uuid('requested_by');$table->uuid('approved_by')->nullable();
                $table->string('status',24)->default('awaiting_approval')->index();$table->string('idempotency_key',120)->unique();
                $table->string('ledger_journal_id',120)->nullable();$table->timestampsTz();
                $table->unique(['case_id','status'],'funeral_case_hold_resolution_case_status_uq');
            });
        }
    }

    public function down():void
    {
        Schema::connection('community_services')->dropIfExists('community_services.funeral_case_payout_hold_resolutions');
    }
};
