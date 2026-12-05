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
        foreach ([
            ['kyc.demo.enabled', 'false', 'boolean', 'Enable the clearly labeled non-production identity-verification simulator. Never enables a real identity check.'],
            ['kyc.demo.outcome', 'manual_review_required', 'string', 'Demo identity result: pass, fail, manual_review_required, or error. Only read when kyc.provider is demo and the demo flag is enabled.'],
        ] as [$key, $value, $type, $description]) {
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
            ->whereIn('config_key', ['kyc.demo.enabled', 'kyc.demo.outcome'])->where('version', 1)->delete();
    }
};
