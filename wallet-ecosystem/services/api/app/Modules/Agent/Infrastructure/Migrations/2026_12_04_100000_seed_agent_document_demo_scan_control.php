<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    protected $connection = 'platform';

    public function up(): void
    {
        DB::connection('platform')->table('platform.configuration_values')->insertOrIgnore([
            'id' => (string) Str::uuid(), 'config_key' => 'agent.document.demo_scan_result',
            'config_value' => 'clean', 'value_type' => 'string', 'status' => 'active',
            'version' => 1, 'is_tbd' => false,
            'description' => 'Non-production document scanner simulator result: clean or infected. Does not inspect document bytes; production blocks uploads until a real scanner is configured.',
            'effective_from' => null, 'effective_until' => null, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::connection('platform')->table('platform.configuration_values')->where('config_key', 'agent.document.demo_scan_result')->where('version', 1)->delete();
    }
};
