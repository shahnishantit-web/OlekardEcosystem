<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'notification';

    public function up(): void
    {
        Schema::connection('notification')->table('notification.notifications', function (Blueprint $table): void {
            $table->text('poc_content_ciphertext')->nullable();
            $table->timestamp('poc_content_expires_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::connection('notification')->table('notification.notifications', function (Blueprint $table): void {
            $table->dropIndex(['poc_content_expires_at']);
            $table->dropColumn(['poc_content_ciphertext', 'poc_content_expires_at']);
        });
    }
};
