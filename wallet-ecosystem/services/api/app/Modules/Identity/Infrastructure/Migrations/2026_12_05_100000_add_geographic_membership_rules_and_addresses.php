<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    protected $connection = 'identity';

    public function up(): void
    {
        Schema::connection('identity')->create('identity.geographic_locations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('parent_id')->nullable();
            $table->string('level', 16);
            $table->string('code', 32);
            $table->string('display_name', 120);
            $table->boolean('active')->default(true);
            $table->timestampsTz();
            $table->unique(['parent_id', 'level', 'code'], 'identity_geographic_location_code_unique');
            $table->index(['parent_id', 'level', 'active'], 'identity_geographic_location_children_idx');
        });
        // Add the self-reference after Laravel has emitted the table's primary key.
        Schema::connection('identity')->table('identity.geographic_locations', function (Blueprint $table): void {
            $table->foreign('parent_id')->references('id')->on('identity.geographic_locations')->restrictOnDelete();
        });
        DB::connection('identity')->statement('CREATE UNIQUE INDEX identity_geographic_location_root_code_unique ON identity.geographic_locations(level, code) WHERE parent_id IS NULL');

        Schema::connection('identity')->table('identity.organisations', function (Blueprint $table): void {
            $table->uuid('country_id')->nullable()->index();
            $table->foreign('country_id', 'identity_org_country_location_fk')->references('id')->on('identity.geographic_locations')->nullOnDelete();
        });

        Schema::connection('kyc')->table('kyc.kyc_personal_info', function (Blueprint $table): void {
            $table->uuid('country_id')->nullable();
            $table->uuid('state_province_id')->nullable();
            $table->uuid('district_id')->nullable();
            $table->uuid('city_id')->nullable();
        });

        Schema::connection('identity')->table('identity.organisation_memberships', function (Blueprint $table): void {
            $table->string('membership_source', 32)->default('legacy_unknown');
            $table->uuid('source_reference')->nullable();
        });

        Schema::connection('identity')->create('identity.user_addresses', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('user_id')->unique();
            $table->string('line_1', 255);
            $table->string('line_2', 255)->nullable();
            $table->string('postal_code', 32)->nullable();
            $table->uuid('country_id');
            $table->uuid('state_province_id');
            $table->uuid('district_id');
            $table->uuid('city_id');
            $table->string('source', 32);
            $table->uuid('captured_by')->nullable();
            $table->timestampsTz();
            $table->index(['city_id', 'country_id', 'state_province_id', 'district_id'], 'identity_user_address_location_idx');
            $table->foreign('user_id', 'identity_user_address_user_fk')->references('id')->on('identity.users')->restrictOnDelete();
            $table->foreign('country_id', 'identity_user_address_country_fk')->references('id')->on('identity.geographic_locations')->restrictOnDelete();
            $table->foreign('state_province_id', 'identity_user_address_state_fk')->references('id')->on('identity.geographic_locations')->restrictOnDelete();
            $table->foreign('district_id', 'identity_user_address_district_fk')->references('id')->on('identity.geographic_locations')->restrictOnDelete();
            $table->foreign('city_id', 'identity_user_address_city_fk')->references('id')->on('identity.geographic_locations')->restrictOnDelete();
        });

        Schema::connection('identity')->create('identity.organisation_membership_rules', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('organisation_id')->unique();
            $table->uuid('country_id');
            $table->uuid('state_province_id');
            $table->uuid('district_id');
            $table->uuid('city_id');
            $table->string('status', 16)->default('active');
            $table->uuid('configured_by');
            $table->uuid('updated_by');
            $table->unsignedInteger('last_match_count')->default(0);
            $table->unsignedInteger('last_enrolled_count')->default(0);
            $table->timestampsTz();
            $table->index(['status', 'city_id'], 'identity_membership_rule_city_idx');
            $table->foreign('organisation_id', 'identity_membership_rule_org_fk')->references('id')->on('identity.organisations')->cascadeOnDelete();
            $table->foreign('country_id', 'identity_membership_rule_country_fk')->references('id')->on('identity.geographic_locations')->restrictOnDelete();
            $table->foreign('state_province_id', 'identity_membership_rule_state_fk')->references('id')->on('identity.geographic_locations')->restrictOnDelete();
            $table->foreign('district_id', 'identity_membership_rule_district_fk')->references('id')->on('identity.geographic_locations')->restrictOnDelete();
            $table->foreign('city_id', 'identity_membership_rule_city_fk')->references('id')->on('identity.geographic_locations')->restrictOnDelete();
        });

        Schema::connection('identity')->create('identity.organisation_membership_rule_reviews', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('organisation_id');
            $table->uuid('user_id');
            $table->uuid('membership_id');
            $table->uuid('previous_city_id');
            $table->uuid('current_city_id')->nullable();
            $table->string('reason', 40);
            $table->string('status', 16)->default('open');
            $table->timestampTz('created_at');
            $table->timestampTz('resolved_at')->nullable();
            $table->uuid('resolved_by')->nullable();
            $table->unique(['organisation_id', 'user_id', 'previous_city_id', 'reason', 'status'], 'identity_membership_rule_review_open_unique');
        });
    }

    public function down(): void
    {
        Schema::connection('identity')->dropIfExists('identity.organisation_membership_rule_reviews');
        Schema::connection('identity')->dropIfExists('identity.organisation_membership_rules');
        Schema::connection('identity')->dropIfExists('identity.user_addresses');
        Schema::connection('identity')->table('identity.organisation_memberships', function (Blueprint $table): void {
            $table->dropColumn(['membership_source', 'source_reference']);
        });
        Schema::connection('identity')->table('identity.organisations', function (Blueprint $table): void {
            $table->dropForeign('identity_org_country_location_fk');
            $table->dropColumn('country_id');
        });
        Schema::connection('kyc')->table('kyc.kyc_personal_info', function (Blueprint $table): void {
            $table->dropColumn(['country_id', 'state_province_id', 'district_id', 'city_id']);
        });
        Schema::connection('identity')->dropIfExists('identity.geographic_locations');
    }
};
