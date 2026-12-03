<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    protected $connection = 'notification';

    public function up(): void
    {
        DB::connection('notification')->table('notification.notifications')
            ->where('notification_type', 'like', 'identity.otp.%')
            ->update([
                'poc_content_ciphertext' => null,
                'poc_content_expires_at' => null,
            ]);
    }

    public function down(): void
    {
        // OTP message bodies and codes are intentionally irrecoverable after this migration.
    }
};
