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
        $rows = [
            ['payment.mock_bank.default_outcome', 'success', 'string', 'POC simulator outcome: success, failed, pending, unknown, or timeout. Used only by the mock_bank provider; mock provider is blocked in production.'],
            ['payment.mock_bank.auto_confirm_seconds', '0', 'number', 'POC simulator auto-confirm delay in seconds; zero leaves outcome handling to the configured scenario.'],
        ];
        foreach ($rows as [$key, $value, $type, $description]) {
            DB::connection('platform')->table('platform.configuration_values')->insertOrIgnore([
                'id' => (string) Str::uuid(), 'config_key' => $key, 'config_value' => $value,
                'value_type' => $type, 'status' => 'active', 'version' => 1, 'is_tbd' => false,
                'description' => $description, 'effective_from' => null, 'effective_until' => null,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::connection('platform')->table('platform.configuration_values')
            ->whereIn('config_key', ['payment.mock_bank.default_outcome', 'payment.mock_bank.auto_confirm_seconds'])
            ->where('version', 1)->delete();
    }
};
