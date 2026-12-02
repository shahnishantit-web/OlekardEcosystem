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
            $table->uuid('recipient_id')->nullable()->change();
            $table->string('recipient_label', 255)->nullable();
            $table->boolean('audit_only')->default(false);
        });
    }

    public function down(): void
    {
        Schema::connection('notification')->table('notification.notifications', function (Blueprint $table): void {
            $table->dropColumn('recipient_label');
            $table->dropColumn('audit_only');
            // Keep recipient_id nullable because pre-account registration logs may have no user yet.
        });
    }
};
