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
        Schema::connection('identity')->table('identity.organisation_membership_rule_reviews', function (Blueprint $table): void {
            $table->string('resolution_comment', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection('identity')->table('identity.organisation_membership_rule_reviews', function (Blueprint $table): void {
            $table->dropColumn('resolution_comment');
        });
    }
};
