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
        if (! $schema->hasColumn('community_services.funeral_case_contributions', 'fee_amount_minor')) {
            $schema->table('community_services.funeral_case_contributions', function (Blueprint $table): void {
                $table->bigInteger('fee_amount_minor')->default(0);
            });
        }
    }

    public function down(): void
    {
        $schema = Schema::connection('community_services');
        if ($schema->hasColumn('community_services.funeral_case_contributions', 'fee_amount_minor')) {
            $schema->table('community_services.funeral_case_contributions', fn (Blueprint $table) => $table->dropColumn('fee_amount_minor'));
        }
    }
};
