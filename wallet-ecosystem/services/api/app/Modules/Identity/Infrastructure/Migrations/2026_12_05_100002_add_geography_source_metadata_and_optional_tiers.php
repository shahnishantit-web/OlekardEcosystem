<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;

return new class extends Migration
{
    protected $connection = 'identity';

    public function up(): void
    {
        $schema = Schema::connection('identity');
        $schema->table('identity.geographic_locations', static function (Blueprint $table) use ($schema): void {
            if (! $schema->hasColumn('identity.geographic_locations', 'location_type')) $table->string('location_type', 40)->nullable();
            if (! $schema->hasColumn('identity.geographic_locations', 'source_version')) $table->string('source_version', 80)->nullable();
            if (! $schema->hasColumn('identity.geographic_locations', 'source_url')) $table->string('source_url', 500)->nullable();
            if (! $schema->hasColumn('identity.geographic_locations', 'source_parent_code')) $table->string('source_parent_code', 80)->nullable();
            if (! $schema->hasColumn('identity.geographic_locations', 'iso_alpha3')) $table->string('iso_alpha3', 3)->nullable();
        });
        DB::connection('identity')->statement('ALTER TABLE identity.user_addresses ALTER COLUMN state_province_id DROP NOT NULL');
        DB::connection('identity')->statement('ALTER TABLE identity.user_addresses ALTER COLUMN district_id DROP NOT NULL');
        DB::connection('identity')->statement('ALTER TABLE identity.organisation_membership_rules ALTER COLUMN state_province_id DROP NOT NULL');
        DB::connection('identity')->statement('ALTER TABLE identity.organisation_membership_rules ALTER COLUMN district_id DROP NOT NULL');
    }

    public function down(): void
    {
        DB::connection('identity')->statement('ALTER TABLE identity.user_addresses ALTER COLUMN state_province_id SET NOT NULL');
        DB::connection('identity')->statement('ALTER TABLE identity.user_addresses ALTER COLUMN district_id SET NOT NULL');
        DB::connection('identity')->statement('ALTER TABLE identity.organisation_membership_rules ALTER COLUMN state_province_id SET NOT NULL');
        DB::connection('identity')->statement('ALTER TABLE identity.organisation_membership_rules ALTER COLUMN district_id SET NOT NULL');
        Schema::connection('identity')->table('identity.geographic_locations', static fn (Blueprint $table) => $table->dropColumn(['location_type', 'source_version', 'source_url', 'source_parent_code', 'iso_alpha3']));
    }
};
