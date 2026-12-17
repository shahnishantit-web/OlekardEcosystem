<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'identity';

    public function up(): void
    {
        if (! Schema::connection('identity')->hasColumn('identity.organisations', 'organisation_type')) {
            Schema::connection('identity')->table('identity.organisations', function (Blueprint $table): void {
                $table->string('organisation_type', 40)->default('other');
            });
        }
    }

    public function down(): void
    {
        if (Schema::connection('identity')->hasColumn('identity.organisations', 'organisation_type')) {
            Schema::connection('identity')->table('identity.organisations', function (Blueprint $table): void {
                $table->dropColumn('organisation_type');
            });
        }
    }
};
