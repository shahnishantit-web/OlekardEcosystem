<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'identity';

    public function up(): void
    {
        $definitions = [
            'countries' => ['country'],
            'states' => ['state_province'],
            'districts' => ['district'],
            'cities' => ['city'],
        ];

        foreach ($definitions as $tableName => $levels) {
            Schema::connection('identity')->create("identity.geographic_{$tableName}", static function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->uuid('parent_id')->nullable()->index();
                $table->string('code', 32);
                $table->string('display_name', 120);
                $table->string('location_type', 40)->nullable();
                $table->string('iso_alpha3', 3)->nullable();
                $table->boolean('active')->default(true);
                $table->timestampsTz();
                $table->foreign('id')->references('id')->on('identity.geographic_locations')->cascadeOnDelete();
                $table->foreign('parent_id')->references('id')->on('identity.geographic_locations')->restrictOnDelete();
                $table->unique(['parent_id', 'code']);
            });

            $rows = DB::connection('identity')->table('identity.geographic_locations')->whereIn('level', $levels)->get([
                'id', 'parent_id', 'code', 'display_name', 'location_type', 'iso_alpha3', 'active', 'created_at', 'updated_at',
            ]);
            foreach ($rows as $row) {
                DB::connection('identity')->table("identity.geographic_{$tableName}")->insert((array) $row);
            }
        }
        DB::connection('identity')->statement('CREATE UNIQUE INDEX identity_geographic_country_code_unique ON identity.geographic_countries(code)');
    }

    public function down(): void
    {
        foreach (['cities', 'districts', 'states', 'countries'] as $tableName) {
            Schema::connection('identity')->dropIfExists("identity.geographic_{$tableName}");
        }
    }
};
