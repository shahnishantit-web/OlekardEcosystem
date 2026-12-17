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
        $schema = Schema::connection('community_services');
        if ($schema->hasTable('community_services.event_draft_revisions')) {
            return;
        }
        $schema->create('community_services.event_draft_revisions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('event_id')->unique();
            $table->unsignedInteger('version');
            $table->jsonb('content');
            $table->jsonb('categories');
            $table->jsonb('scheduled_days');
            $table->string('workflow_state', 30)->default('change_pending');
            $table->string('approval_workflow', 24)->default('standard');
            $table->unsignedInteger('submitted_version')->nullable();
            $table->uuid('event_reviewer_id')->nullable();
            $table->unsignedInteger('reviewed_version')->nullable();
            $table->uuid('approver_id')->nullable();
            $table->unsignedInteger('approved_version')->nullable();
            $table->uuid('price_approver_id')->nullable();
            $table->unsignedInteger('price_approved_version')->nullable();
            $table->string('rejection_reason', 1000)->nullable();
            $table->timestampsTz();
            $table->foreign('event_id')->references('id')->on('community_services.event_drafts')->cascadeOnDelete();
            $table->unique(['event_id', 'version'], 'event_draft_revisions_event_version_unique');
        });
    }

    public function down(): void
    {
        Schema::connection('community_services')->dropIfExists('community_services.event_draft_revisions');
    }
};
