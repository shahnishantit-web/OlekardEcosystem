<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Identity;

use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;
use Tests\Support\IdentityTestCase;

final class CustomerRegistrationLocationValidationTest extends IdentityTestCase
{
    public function test_registration_accepts_a_country_path_without_state_or_province(): void
    {
        $countryId = (string) Uuid::uuid7();
        $districtId = (string) Uuid::uuid7();
        $cityId = (string) Uuid::uuid7();
        $suffix = strtoupper(substr(str_replace('-', '', (string) Uuid::uuid7()), 0, 8));
        $locations = DB::connection('identity')->table('identity.geographic_locations');
        $now = now();

        $locations->insert([
            ['id' => $countryId, 'parent_id' => null, 'level' => 'country', 'code' => 'T'.$suffix, 'display_name' => 'Test Country '.$suffix, 'active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['id' => $districtId, 'parent_id' => $countryId, 'level' => 'district', 'code' => 'D'.$suffix, 'display_name' => 'Test District '.$suffix, 'active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['id' => $cityId, 'parent_id' => $districtId, 'level' => 'city', 'code' => 'C'.$suffix, 'display_name' => 'Test City '.$suffix, 'active' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);

        // An empty phone is rejected after address validation, proving that a
        // valid country → district → city path does not require a state tier.
        $response = $this->postJson('/v1/customer/auth/register/initiate', [
            'phone' => '',
            'first_name' => 'Synthetic',
            'last_name' => 'Test',
            'address' => [
                'line_1' => '1 Test Road',
                'country_id' => $countryId,
                'state_province_id' => null,
                'district_id' => $districtId,
                'city_id' => $cityId,
            ],
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION')
            ->assertJsonPath('error.message', 'phone is required.');
    }
}
