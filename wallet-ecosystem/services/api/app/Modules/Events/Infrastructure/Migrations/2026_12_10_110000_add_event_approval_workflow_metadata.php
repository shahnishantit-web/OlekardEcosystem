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
        foreach ([
            'approval_workflow' => fn (Blueprint $table) => $table->string('approval_workflow', 24)->default('standard'),
            'submitted_version' => fn (Blueprint $table) => $table->unsignedInteger('submitted_version')->nullable(),
            'approver_id' => fn (Blueprint $table) => $table->uuid('approver_id')->nullable(),
            'approved_version' => fn (Blueprint $table) => $table->unsignedInteger('approved_version')->nullable(),
        ] as $column => $definition) {
            if (! $schema->hasColumn('community_services.event_drafts', $column)) {
                $schema->table('community_services.event_drafts', $definition);
            }
        }
        if (! $schema->hasColumn('community_services.event_draft_audit', 'comment')) {
            $schema->table('community_services.event_draft_audit', fn (Blueprint $table) => $table->string('comment', 1000)->nullable());
        }
        if (! $schema->hasColumn('community_services.event_draft_audit', 'admin_account_id')) {
            $schema->table('community_services.event_draft_audit', fn (Blueprint $table) => $table->uuid('admin_account_id')->nullable());
        }

        $events = DB::connection('community_services')->table('community_services.event_drafts');
        $events->where('workflow_state', 'pending_review')->update([
            'workflow_state' => 'pending_approval',
            'approval_workflow' => 'standard',
            'submitted_version' => DB::raw('version'),
            'event_reviewer_id' => null,
            'reviewed_version' => null,
        ]);
        $events->where('workflow_state', 'approved')->whereNotNull('event_reviewer_id')->update([
            'submitted_version' => DB::raw('version'),
            'approved_version' => DB::raw('version'),
            'approver_id' => DB::raw('event_reviewer_id'),
        ]);
    }

    public function down(): void
    {
        $schema = Schema::connection('community_services');
        foreach (['approval_workflow', 'submitted_version', 'approver_id', 'approved_version'] as $column) {
            if ($schema->hasColumn('community_services.event_drafts', $column)) {
                $schema->table('community_services.event_drafts', fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
        if ($schema->hasColumn('community_services.event_draft_audit', 'comment')) {
            $schema->table('community_services.event_draft_audit', fn (Blueprint $table) => $table->dropColumn('comment'));
        }
        if ($schema->hasColumn('community_services.event_draft_audit', 'admin_account_id')) {
            $schema->table('community_services.event_draft_audit', fn (Blueprint $table) => $table->dropColumn('admin_account_id'));
        }
    }
};
