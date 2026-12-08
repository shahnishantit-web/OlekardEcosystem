<?php

declare(strict_types=1);

use Database\Seeders\BotswanaCensus2022LocationSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    protected $connection = 'identity';

    public function up(): void
    {
        // The seeder is idempotent and preserves existing IDs and administrator
        // edits. Run it as a data migration so a normal API deployment also
        // makes the approved Botswana catalogue available to mobile selectors.
        app(BotswanaCensus2022LocationSeeder::class)->run();
    }

    public function down(): void
    {
        // Location rows may already be referenced by user addresses and
        // organisation membership rules. Keep them when rolling back code.
    }
};
