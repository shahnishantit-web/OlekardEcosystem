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
        Schema::connection('identity')->table('identity.users', function (Blueprint $table): void {
            $table->string('onboarding_channel', 40)->nullable();
            $table->uuid('onboarding_initiated_by')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection('identity')->table('identity.users', function (Blueprint $table): void {
            $table->dropColumn(['onboarding_channel', 'onboarding_initiated_by']);
        });
    }
};
