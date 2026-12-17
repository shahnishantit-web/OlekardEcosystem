<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Identity;

use App\Modules\Identity\Application\Services\GeographicMembershipService;
use App\Modules\Identity\Domain\Contracts\IdentityModuleContract;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Mockery;
use Ramsey\Uuid\Uuid;
use Tests\Support\IdentityTestCase;

final class GeographicMembershipRulesTest extends IdentityTestCase
{
    protected $connectionsToTransact = ['identity'];

    private string $adminId;
    private string $organisationId;
    private GeographicMembershipService $service;
    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (! DB::connection('identity')->getSchemaBuilder()->hasTable('identity.geographic_locations')) {
            $this->markTestSkipped('Apply the geographic identity migration to the isolated test database first.');
        }

        $this->adminId = $this->createUser('ADMIN');
        $contract = Mockery::mock(IdentityModuleContract::class);
        $contract->shouldReceive('hasPermission')->andReturnUsing(
            fn (string $actorId, string $permission): bool => $actorId === $this->adminId
                && in_array($permission, ['configuration.policy.update', 'organisation.registry.read', 'organisation.registry.request', 'organisation.registry.review'], true),
        );
        $this->service = new GeographicMembershipService($contract);
        $this->ids = $this->importLocations();
        $this->organisationId = (string) Uuid::uuid7();
        DB::connection('identity')->table('identity.organisations')->insert([
            'id' => $this->organisationId,
            'registry_reference' => 'geo-test-'.str_replace('-', '', $this->organisationId),
            'display_name' => 'Geographic test organisation',
            'status' => 'active', 'evidence_reference' => 'test-only', 'country_id' => $this->ids['country'],
            'requested_by' => $this->adminId, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_hierarchy_rejects_wrong_parent_and_same_city_names_use_distinct_ids(): void
    {
        try {
            $this->service->assertHierarchy($this->ids['country'], $this->ids['state'], $this->ids['other_district'], $this->ids['city']);
            $this->fail('A city from a different district must not validate.');
        } catch (ValidationException) {
            $this->addToAssertionCount(1);
        }

        $sameName = $this->service->locations($this->ids['other_district']);
        $this->assertCount(1, $sameName);
        $this->assertSame('Central City', $sameName[0]['display_name']);
        $this->assertNotSame($this->ids['city'], $sameName[0]['id']);
    }

    public function test_rule_enrols_only_matching_customers_and_is_idempotent(): void
    {
        $customer = $this->createUser('CUSTOMER');
        $existingMember = $this->createUser('CUSTOMER');
        $otherCityCustomer = $this->createUser('CUSTOMER');
        $legacyCustomer = $this->createUser('CUSTOMER'); // no canonical location at rule activation
        $agent = $this->createUser('AGENT');
        $admin = $this->createUser('ADMIN');
        $this->saveAddress($customer, $this->ids['city']);
        $this->saveAddress($existingMember, $this->ids['city']);
        $this->saveAddress($otherCityCustomer, $this->ids['other_city']);
        $this->saveAddress($agent, $this->ids['city']);
        $this->saveAddress($admin, $this->ids['city']);
        DB::connection('identity')->table('identity.organisation_memberships')->insert([
            'id' => (string) Uuid::uuid7(), 'organisation_id' => $this->organisationId, 'user_id' => $existingMember,
            'status' => 'active', 'evidence_reference' => 'legacy-membership-record', 'requested_by' => $this->adminId,
            'membership_source' => 'legacy_unknown', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $preview = $this->service->preview($this->organisationId, $this->ids['country'], $this->ids['state'], $this->ids['district'], $this->ids['city'], $this->adminId);
        $this->assertSame(2, $preview['matching_customer_count']);
        $this->assertSame(1, $preview['eligible_to_enrol_count']);

        $first = $this->service->configureRule($this->organisationId, $this->ids['country'], $this->ids['state'], $this->ids['district'], $this->ids['city'], $this->adminId);
        $second = $this->service->configureRule($this->organisationId, $this->ids['country'], $this->ids['state'], $this->ids['district'], $this->ids['city'], $this->adminId);
        $this->assertSame(1, $first['enrolled_count']);
        $this->assertSame(0, $second['enrolled_count']);
        $this->assertDatabaseHas('identity.organisation_memberships', [
            'organisation_id' => $this->organisationId, 'user_id' => $existingMember,
            'status' => 'active', 'membership_source' => 'legacy_unknown', 'evidence_reference' => 'legacy-membership-record',
        ], 'identity');
        $this->assertDatabaseHas('identity.organisation_memberships', [
            'organisation_id' => $this->organisationId, 'user_id' => $customer,
            'status' => 'active', 'membership_source' => 'geographic_city',
        ], 'identity');
        $this->assertDatabaseMissing('identity.organisation_memberships', ['organisation_id' => $this->organisationId, 'user_id' => $otherCityCustomer], 'identity');
        $this->assertDatabaseMissing('identity.organisation_memberships', ['organisation_id' => $this->organisationId, 'user_id' => $agent], 'identity');
        $this->assertDatabaseMissing('identity.organisation_memberships', ['organisation_id' => $this->organisationId, 'user_id' => $admin], 'identity');

        // A legacy active customer with no canonical city becomes eligible after
        // an authorised address completion, without changing their old records.
        $this->saveAddress($legacyCustomer, $this->ids['city']);
        $this->assertDatabaseHas('identity.organisation_memberships', [
            'organisation_id' => $this->organisationId, 'user_id' => $legacyCustomer,
            'status' => 'active', 'membership_source' => 'geographic_city',
        ], 'identity');

        $future = $this->createUser('CUSTOMER');
        $this->saveAddress($future, $this->ids['city']);
        $this->assertDatabaseHas('identity.organisation_memberships', ['organisation_id' => $this->organisationId, 'user_id' => $future, 'membership_source' => 'geographic_city'], 'identity');
    }

    public function test_changed_customer_city_suspends_access_until_new_verified_rule_matches(): void
    {
        $customer = $this->createUser('CUSTOMER');
        $this->saveAddress($customer, $this->ids['city']);
        $this->service->configureRule($this->organisationId, $this->ids['country'], $this->ids['state'], $this->ids['district'], $this->ids['city'], $this->adminId);
        $this->saveAddress($customer, $this->ids['other_city'], false);

        $this->assertDatabaseHas('identity.organisation_memberships', [
            'organisation_id' => $this->organisationId, 'user_id' => $customer, 'status' => 'suspended',
        ], 'identity');
        $this->assertDatabaseHas('identity.organisation_membership_rule_reviews', [
            'organisation_id' => $this->organisationId, 'user_id' => $customer,
            'previous_city_id' => $this->ids['city'], 'current_city_id' => $this->ids['other_city'], 'status' => 'open',
        ], 'identity');

        DB::connection('identity')->table('identity.user_addresses')->where('user_id', $customer)->update([
            'verified_at' => now(), 'verified_by' => $this->adminId, 'verification_method' => 'test_review',
        ]);
        $this->service->enrollActiveRulesForUser($customer);
        $this->assertDatabaseHas('identity.organisation_memberships', [
            'organisation_id' => $this->organisationId, 'user_id' => $customer, 'status' => 'suspended',
        ], 'identity');

        $this->service->configureRule($this->organisationId, $this->ids['country'], $this->ids['state'], $this->ids['other_district'], $this->ids['other_city'], $this->adminId);
        $this->assertDatabaseHas('identity.organisation_memberships', [
            'organisation_id' => $this->organisationId, 'user_id' => $customer, 'status' => 'active',
            'membership_source' => 'geographic_city',
        ], 'identity');
    }

    public function test_deactivating_city_rule_suspends_current_members_and_requires_review_record(): void
    {
        $customer = $this->createUser('CUSTOMER');
        $this->saveAddress($customer, $this->ids['city']);
        $this->service->configureRule($this->organisationId, $this->ids['country'], $this->ids['state'], $this->ids['district'], $this->ids['city'], $this->adminId);

        $result = $this->service->deactivateRule($this->organisationId, $this->adminId, 'Service rules are being reviewed');
        $this->assertSame(1, $result['suspended_memberships_count']);
        $this->assertDatabaseHas('identity.organisation_memberships', [
            'organisation_id' => $this->organisationId, 'user_id' => $customer, 'status' => 'suspended',
        ], 'identity');
        $review = DB::connection('identity')->table('identity.organisation_membership_rule_reviews')
            ->where('organisation_id', $this->organisationId)->where('user_id', $customer)->where('status', 'open')->first();
        $this->assertNotNull($review);
        $this->assertSame('city_rule_deactivated', $review->reason);

        $resolved = $this->service->resolveRuleReview((string) $review->id, $this->adminId, 'Verified current access and rule closure');
        $this->assertSame('resolved', $resolved['status']);
        $this->assertDatabaseHas('identity.organisation_membership_rule_reviews', [
            'id' => $review->id, 'status' => 'resolved', 'resolved_by' => $this->adminId,
            'resolution_comment' => 'Verified current access and rule closure',
        ], 'identity');
    }

    public function test_unauthorized_actor_cannot_import_or_configure_rules(): void
    {
        $contract = Mockery::mock(IdentityModuleContract::class);
        $contract->shouldReceive('hasPermission')->andReturn(false);
        $service = new GeographicMembershipService($contract);
        try {
            $service->configureRule($this->organisationId, $this->ids['country'], $this->ids['state'], $this->ids['district'], $this->ids['city'], $this->adminId);
            $this->fail('An actor without registry request permission must be rejected.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
    }

    private function importLocations(): array
    {
        $result = $this->service->importLocations([
            ['ref' => 'country', 'level' => 'country', 'code' => 'ZZ', 'display_name' => 'Test Country'],
            ['ref' => 'state', 'parent_ref' => 'country', 'level' => 'state_province', 'code' => 'TEST-STATE', 'display_name' => 'Test State'],
            ['ref' => 'district-a', 'parent_ref' => 'state', 'level' => 'district', 'code' => 'DIST-A', 'display_name' => 'District A'],
            ['ref' => 'district-b', 'parent_ref' => 'state', 'level' => 'district', 'code' => 'DIST-B', 'display_name' => 'District B'],
            ['ref' => 'city-a', 'parent_ref' => 'district-a', 'level' => 'city', 'code' => 'CITY-A', 'display_name' => 'Central City'],
            ['ref' => 'city-b', 'parent_ref' => 'district-b', 'level' => 'city', 'code' => 'CITY-B', 'display_name' => 'Central City'],
        ], $this->adminId);
        $ids = [];
        foreach ($result['locations'] as $row) $ids[$row['ref']] = $row['id'];
        return [
            'country' => $ids['country'], 'state' => $ids['state'], 'district' => $ids['district-a'],
            'other_district' => $ids['district-b'], 'city' => $ids['city-a'], 'other_city' => $ids['city-b'],
        ];
    }

    private function createUser(string $actorType): string
    {
        $id = (string) Uuid::uuid7();
        DB::connection('identity')->table('identity.users')->insert([
            'id' => $id, 'status' => 'active', 'actor_type' => $actorType,
            'email' => strtolower($actorType).'-'.str_replace('-', '', $id).'@geo.test',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        return $id;
    }

    private function saveAddress(string $userId, string $cityId, bool $verified = true): void
    {
        $hierarchy = $cityId === $this->ids['city'] ? $this->ids : [
            'country' => $this->ids['country'], 'state' => $this->ids['state'],
            'district' => $this->ids['other_district'], 'city' => $this->ids['other_city'],
        ];
        $this->service->upsertAddress($userId, [
            'line_1' => '1 Test Street', 'country_id' => $hierarchy['country'],
            'state_province_id' => $hierarchy['state'], 'district_id' => $hierarchy['district'], 'city_id' => $cityId,
        ], 'customer_self_service', $userId);
        if ($verified) {
            DB::connection('identity')->table('identity.user_addresses')->where('user_id', $userId)->update([
                'verified_at' => now(), 'verified_by' => $this->adminId, 'verification_method' => 'test_review',
            ]);
        }
    }
}
