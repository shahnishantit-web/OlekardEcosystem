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
        Schema::connection('platform')->table('agent.agent_applications', function (Blueprint $table): void {
            $table->uuid('initiated_by')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection('platform')->table('agent.agent_applications', function (Blueprint $table): void {
            $table->dropColumn('initiated_by');
        });
    }
};
