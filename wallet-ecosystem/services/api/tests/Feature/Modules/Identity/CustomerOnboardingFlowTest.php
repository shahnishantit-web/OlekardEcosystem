<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Identity;

use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;
use Tests\Support\IdentityTestCase;

/** Exercises the Customer app's complete phone-registration and first-login flow. */
final class CustomerOnboardingFlowTest extends IdentityTestCase
{
    protected $connectionsToTransact = [
        'platform',
        'identity',
        'profile',
        'kyc',
        'notification',
    ];

    public function test_customer_can_complete_three_step_registration_and_sign_in(): void
    {
        $phone = '7'.random_int(1000000, 9999999);
        $initiate = $this->postJson('/v1/customer/auth/register/initiate', ['phone' => $phone]);
        $initiate->assertStatus(202)->assertJsonStructure(['otp_reference', 'expires_at']);
        $otpReference = $initiate->json('otp_reference');

        $verify = $this->postJson('/v1/customer/auth/register/verify', [
            'otp_reference' => $otpReference,
            'otp_code' => (string) config('identity_poc.registration_otp'),
        ]);
        $verify->assertOk()->assertJsonStructure(['registration_token', 'next_action', 'prefill'])
            ->assertJsonPath('next_action', 'finish_setup');
        $registrationToken = $verify->json('registration_token');
        $this->assertNotEmpty($registrationToken);

        $complete = $this->withHeader('Authorization', 'Bearer '.$registrationToken)
            ->postJson('/v1/customer/auth/register/complete', [
                'first_name' => 'Synthetic',
                'last_name' => 'Customer',
                'pin' => '739204',
                'pin_confirmation' => '739204',
                'terms_accepted' => true,
            ]);
        $complete->assertOk()->assertJsonPath('must_change_pin', false)->assertJsonPath('status', 'active');
        $accessToken = $complete->json('access_token');
        $this->assertNotEmpty($accessToken);

        $this->withToken($accessToken)
            ->getJson('/v1/identity/profile/address')
            ->assertOk();

        $userId = $complete->json('customer.id');
        $credential = DB::connection('identity')->table('identity.credentials')
            ->where('user_id', $userId)->where('credential_type', 'pin')->first();
        $this->assertNotNull($credential);
        $this->assertSame('active', $credential->status);
        $this->assertNotSame('739204', $credential->credential_hash);

        $phone = '+267'.$phone;
        $login = $this->postJson('/v1/customer/auth/login', [
            'phone' => $phone,
            'method' => 'pin',
        ])->assertOk();
        $login->assertJsonStructure(['challenge_token']);
        $this->postJson('/v1/customer/auth/login/verify', [
            'challenge_token' => $login->json('challenge_token'),
            'pin' => '739204',
        ])->assertOk()->assertJsonPath('must_change_pin', false);

        $this->assertDatabaseHas('profile.user_profiles', [
            'user_id' => $userId,
            'first_name' => 'Synthetic',
            'last_name' => 'Customer',
        ], 'profile');
        $this->assertDatabaseHas('identity.customer_users', [
            'identity_user_id' => $userId,
            'status' => 'active',
            'provisioning_source' => 'identity_auth_flow',
        ], 'identity');
        $this->assertDatabaseMissing('identity.admin_users', ['identity_user_id' => $userId], 'identity');
    }

    public function test_admin_started_application_resumes_in_customer_app_and_prefills_only_after_otp(): void
    {
        $phone = '+2677'.random_int(1000000, 9999999);
        $adminId = (string) Uuid::uuid7();
        $roleId = (string) Uuid::uuid7();
        DB::connection('identity')->table('identity.roles')->insert([
            'id' => $roleId, 'slug' => 'test-admin-'.substr(str_replace('-', '', $roleId), 0, 12),
            'display_name' => 'Onboarding test admin', 'is_system_role' => false,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::connection('identity')->table('identity.permissions')->insertOrIgnore([
            'id' => (string) Uuid::uuid7(), 'slug' => 'adminapp.users.write',
            'display_name' => 'Admin user write', 'module' => 'adminapp',
            'is_system_permission' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $permissionId = DB::connection('identity')->table('identity.permissions')
            ->where('slug', 'adminapp.users.write')->value('id');
        DB::connection('identity')->table('identity.role_permissions')->insert([
            'id' => (string) Uuid::uuid7(), 'role_id' => $roleId,
            'permission_id' => $permissionId, 'created_at' => now(),
        ]);
        DB::connection('identity')->table('identity.users')->insert([
            'id' => $adminId, 'email' => 'onboarding-admin-'.$adminId.'@test.local',
            'mobile_number' => '+9'.random_int(100000000, 999999999), 'status' => 'active',
            'actor_type' => 'ADMIN', 'default_role_id' => $roleId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::connection('identity')->table('identity.admin_users')->insert([
            'id' => (string) Uuid::uuid7(), 'identity_user_id' => $adminId, 'status' => 'active',
            'provisioning_source' => 'test_fixture', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->app['router']->aliasMiddleware('identity.auth', \Tests\Support\FakeIdentityAuthMiddleware::class);
        $this->withHeaders([
            'X-Test-User-Id' => $adminId,
            'X-Test-Actor-Type' => 'ADMIN',
            'X-Test-Permissions' => 'adminapp.users.write',
        ])->withHeader('Idempotency-Key', (string) Uuid::uuid7())
            ->postJson('/v1/admin/customers/onboarding', [
                'phone' => $phone,
                'first_name' => 'Admin',
                'last_name' => 'Initiated',
            ])
            ->assertAccepted()
            ->assertJsonPath('data.status', 'pending_verification')
            ->assertJsonPath('data.verification', 'pending_customer_verification')
            ->assertJsonMissingPath('data.registration_token')
            ->assertJsonMissingPath('data.otp');

        $user = DB::connection('identity')->table('identity.users')->where('mobile_number', $phone)->first();
        $this->assertNotNull($user);
        $this->assertSame('admin', $user->onboarding_channel);
        $this->assertSame($adminId, $user->onboarding_initiated_by);
        $organisationId = (string) Uuid::uuid7();
        DB::connection('identity')->table('identity.organisations')->insert([
            'id' => $organisationId, 'registry_reference' => 'staff-invite-'.$organisationId,
            'display_name' => 'Staff registration invitation test', 'status' => 'active',
            'evidence_reference' => 'organisation-evidence', 'requested_by' => $adminId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $affiliationId = (string) Uuid::uuid7();
        DB::connection('identity')->table('identity.organisation_staff_affiliations')->insert([
            'id' => $affiliationId, 'organisation_id' => $organisationId, 'user_id' => $user->id,
            'status' => 'pending_registration', 'evidence_reference' => 'staff-evidence',
            'requested_by' => $adminId, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->withHeader('Idempotency-Key', (string) Uuid::uuid7())
            ->postJson('/v1/admin/customers/onboarding', [
                'phone' => $phone, 'first_name' => 'Admin', 'last_name' => 'Initiated',
            ])
            ->assertAccepted()
            ->assertJsonPath('data.user_id', $user->id);
        $this->assertSame(1, DB::connection('identity')->table('identity.users')->where('mobile_number', $phone)->count());

        $initiate = $this->postJson('/v1/customer/auth/register/initiate', ['phone' => $phone])
            ->assertStatus(202);
        $challenge = $initiate->json('otp_reference');
        $verify = $this->postJson('/v1/customer/auth/register/verify', [
            'otp_reference' => $challenge,
            'otp_code' => (string) config('identity_poc.registration_otp'),
        ])->assertOk()->assertJsonPath('next_action', 'finish_setup')
            ->assertJsonPath('prefill.first_name', 'Admin')
            ->assertJsonPath('prefill.last_name', 'Initiated');

        $this->withHeader('Authorization', 'Bearer '.$verify->json('registration_token'))
            ->postJson('/v1/customer/auth/register/complete', [
                'first_name' => 'Admin', 'last_name' => 'Initiated',
                'pin' => '739204', 'pin_confirmation' => '739204', 'terms_accepted' => true,
            ])->assertOk()->assertJsonPath('status', 'active');

        $this->assertSame(1, DB::connection('identity')->table('identity.users')->where('mobile_number', $phone)->count());
        $this->assertSame('active', DB::connection('identity')->table('identity.users')->where('id', $user->id)->value('status'));
        $this->assertDatabaseHas('identity.customer_users', [
            'identity_user_id' => $user->id, 'status' => 'active', 'provisioning_source' => 'admin_assisted',
        ], 'identity');
        $this->assertDatabaseMissing('identity.admin_users', ['identity_user_id' => $user->id], 'identity');
        $this->assertSame('pending_review', DB::connection('identity')->table('identity.organisation_staff_affiliations')
            ->where('id', $affiliationId)->value('status'));
        $this->assertDatabaseHas('identity.organisation_authority_events', [
            'subject_type' => 'staff_affiliation', 'subject_id' => $affiliationId,
            'action' => 'registration_completed', 'actor_id' => $user->id,
            'previous_status' => 'pending_registration', 'new_status' => 'pending_review',
        ], 'identity');
    }

    public function test_existing_account_is_not_disclosed_until_phone_verification(): void
    {
        $phone = '+2677'.random_int(1000000, 9999999);
        $userId = (string) Uuid::uuid7();
        DB::connection('identity')->table('identity.users')->insert([
            'id' => $userId, 'mobile_number' => $phone, 'status' => 'active', 'actor_type' => 'CUSTOMER',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $initiate = $this->postJson('/v1/customer/auth/register/initiate', ['phone' => $phone])
            ->assertStatus(202)
            ->assertJsonMissingPath('account_status')
            ->assertJsonMissingPath('next_action');
        $verify = $this->postJson('/v1/customer/auth/register/verify', [
            'otp_reference' => $initiate->json('otp_reference'),
            'otp_code' => (string) config('identity_poc.registration_otp'),
        ])->assertOk()->assertJsonPath('next_action', 'sign_in')
            ->assertJsonMissingPath('registration_token');

        $this->assertSame(1, DB::connection('identity')->table('identity.users')->where('mobile_number', $phone)->count());
    }
}
