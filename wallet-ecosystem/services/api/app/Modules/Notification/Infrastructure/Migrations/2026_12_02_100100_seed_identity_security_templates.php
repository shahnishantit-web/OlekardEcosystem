<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    protected $connection = 'notification';

    public function up(): void
    {
        $now = now();
        foreach ([
            ['security.pin_created', 'PIN set up', 'A new PIN was set for your OleKard account on {{occurred_at}}. If this was not you, contact support.'],
            ['security.pin_reset', 'PIN reset', 'Your OleKard account PIN was reset on {{occurred_at}}. If this was not you, contact support.'],
        ] as [$key, $subject, $body]) {
            DB::connection('notification')->table('notification.notification_templates')->insertOrIgnore([
                'id' => (string) Str::uuid(),
                'key' => $key,
                'category' => 'security',
                'subject_template' => $subject,
                'body_template' => $body,
                'supported_channels' => json_encode(['in_app', 'push', 'sms', 'email'], JSON_THROW_ON_ERROR),
                'variables' => json_encode(['occurred_at' => 'PIN lifecycle event timestamp'], JSON_THROW_ON_ERROR),
                'active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        DB::connection('notification')->table('notification.notification_templates')
            ->whereIn('key', ['security.pin_created', 'security.pin_reset'])
            ->delete();
    }
};
