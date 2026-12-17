<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Identity;

use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;
use Tests\Support\LedgerTestCase;

final class OrganisationRegistryHttpTest extends LedgerTestCase
{
    protected $connectionsToTransact = ['identity'];

    private function makeRegistryAdmin(string ...$permissions): object
    {
        $admin = $this->makeAdminWithPermission(...$permissions);
        DB::connection('identity')->table('identity.admin_users')->insert([
            'id' => (string) Uuid::uuid7(), 'identity_user_id' => $admin->id, 'status' => 'active',
            'provisioning_source' => 'test_fixture', 'created_at' => now(), 'updated_at' => now(),
        ]);
        return $admin;
    }

    public function test_admin_request_is_pending_and_cannot_self_approve(): void
    {
        $maker = $this->makeRegistryAdmin('organisation.registry.request', 'organisation.registry.read');
        $reviewer = $this->makeRegistryAdmin('organisation.registry.review', 'organisation.registry.read');
        $approver = $this->makeRegistryAdmin('organisation.registry.approve', 'organisation.registry.read');
        $this->withActorToken($maker);
        $this->withHeader('Idempotency-Key', (string) Uuid::uuid7());
        $response = $this->postJson('/v1/identity/organisations', [
            'registry_reference' => 'http-test-'.Uuid::uuid7(),
            'display_name' => 'Restricted test organisation',
            'organisation_type' => 'community_organisation',
            'evidence_reference' => 'restricted-test-evidence',
        ]);
        $response->assertCreated()->assertJsonPath('data.status', 'pending_review');
        $id = $response->json('data.id');
        $this->assertSame('pending_review', DB::connection('identity')->table('identity.organisations')->where('id', $id)->value('status'));
        $this->withHeader('Idempotency-Key', (string) Uuid::uuid7())
            ->postJson('/v1/identity/organisations/'.$id.'/review', ['decision' => 'pending_approval'])
            ->assertForbidden();
        $this->withActorToken($reviewer)->withHeader('Idempotency-Key', (string) Uuid::uuid7())
            ->getJson('/v1/identity/organisations?stage=review')->assertOk()->assertJsonPath('data.0.id', $id);
        $this->withHeader('Idempotency-Key', (string) Uuid::uuid7())
            ->postJson('/v1/identity/organisations/'.$id.'/review', ['decision' => 'pending_approval', 'comments' => 'Identity checked'])
            ->assertOk()->assertJsonPath('data.status', 'pending_approval');
        $reviewEventCount = DB::connection('identity')->table('identity.organisation_authority_events')
            ->where('subject_type', 'organisation')->where('subject_id', $id)->where('action', 'reviewed')->count();
        $this->withHeader('Idempotency-Key', (string) Uuid::uuid7())
            ->postJson('/v1/identity/organisations/'.$id.'/review', ['decision' => 'pending_approval', 'comments' => 'Identity checked'])
            ->assertOk()->assertJsonPath('data.status', 'pending_approval');
        $this->assertSame($reviewEventCount, DB::connection('identity')->table('identity.organisation_authority_events')
            ->where('subject_type', 'organisation')->where('subject_id', $id)->where('action', 'reviewed')->count());
        $this->assertSame('Identity checked', DB::connection('identity')->table('identity.organisations')->where('id', $id)->value('reviewer_comments'));
        $this->withActorToken($approver)->withHeader('Idempotency-Key', (string) Uuid::uuid7())
            ->getJson('/v1/identity/organisations?stage=approval')->assertOk()->assertJsonPath('data.0.reviewer_comments', 'Identity checked');
        $this->withHeader('Idempotency-Key', (string) Uuid::uuid7())
            ->postJson('/v1/identity/organisations/'.$id.'/approve', ['decision' => 'active'])
            ->assertOk()->assertJsonPath('data.status', 'active');
    }

    public function test_staff_affiliation_is_active_immediately_for_an_approved_organisation(): void
    {
        $maker = $this->makeRegistryAdmin('organisation.registry.request', 'organisation.registry.read');
        $reviewer = $this->makeRegistryAdmin('organisation.registry.review', 'organisation.registry.read');
        $approver = $this->makeRegistryAdmin('organisation.registry.approve', 'organisation.registry.read');
        $staff = $this->makeActorWithPermission('CUSTOMER');
        $this->withActorToken($maker)->withHeader('Idempotency-Key', (string) Uuid::uuid7());
        $organisation = $this->postJson('/v1/identity/organisations', [
            'registry_reference' => 'staff-http-'.Uuid::uuid7(), 'display_name' => 'Staff HTTP organisation',
            'organisation_type' => 'sports_club', 'evidence_reference' => 'organisation-evidence',
        ])->assertCreated()->json('data.id');
        $this->withActorToken($reviewer)->withHeader('Idempotency-Key', (string) Uuid::uuid7())
            ->postJson('/v1/identity/organisations/'.$organisation.'/review', ['decision' => 'pending_approval'])->assertOk();
        $this->withActorToken($approver)->withHeader('Idempotency-Key', (string) Uuid::uuid7())
            ->postJson('/v1/identity/organisations/'.$organisation.'/approve', ['decision' => 'active'])->assertOk();

        $this->withActorToken($maker)->withHeader('Idempotency-Key', (string) Uuid::uuid7())
            ->postJson('/v1/identity/organisations/'.$organisation.'/staff-affiliations', [
                'user_id' => $staff->id, 'evidence_reference' => 'board-resolution-9',
            ])->assertCreated()->assertJsonPath('data.status', 'active');
        $pending = DB::connection('identity')->table('identity.organisation_staff_affiliations')->where('organisation_id', $organisation)->where('user_id', $staff->id)->first();
        $this->assertNotNull($pending);
        $this->withActorToken($maker)->withHeader('Idempotency-Key', (string) Uuid::uuid7())
            ->getJson('/v1/identity/organisations/staff-affiliations?stage=mine')->assertOk()->assertJsonPath('data.0.id', $pending->id);
        $this->assertSame('active', DB::connection('identity')->table('identity.organisation_staff_affiliations')->where('id', $pending->id)->value('status'));
        app(\App\Modules\Identity\Application\Services\ReviewedOrganisationMembershipService::class)
            ->assertActiveStaffAffiliation($staff->id, $organisation);
        $this->assertSame('active', DB::connection('identity')->table('identity.organisation_staff_affiliations')->where('id', $pending->id)->value('status'));
        $this->assertDatabaseMissing('identity.organisation_memberships', ['organisation_id' => $organisation, 'user_id' => $staff->id], 'identity');
    }

    public function test_staff_candidate_search_includes_active_customer_admin_and_agent_accounts(): void
    {
        $maker = $this->makeRegistryAdmin('organisation.registry.request', 'organisation.registry.read');
        $reviewer = $this->makeRegistryAdmin('organisation.registry.review', 'organisation.registry.read');
        $approver = $this->makeRegistryAdmin('organisation.registry.approve', 'organisation.registry.read');
        $this->withActorToken($maker)->withHeader('Idempotency-Key', (string) Uuid::uuid7());
        $organisation = $this->postJson('/v1/identity/organisations', [
            'registry_reference' => 'staff-search-'.Uuid::uuid7(), 'display_name' => 'Staff search organisation',
            'organisation_type' => 'sports_club', 'evidence_reference' => 'organisation-evidence',
        ])->assertCreated()->json('data.id');
        $this->withActorToken($reviewer)->withHeader('Idempotency-Key', (string) Uuid::uuid7())
            ->postJson('/v1/identity/organisations/'.$organisation.'/review', ['decision' => 'pending_approval'])->assertOk();
        $this->withActorToken($approver)->withHeader('Idempotency-Key', (string) Uuid::uuid7())
            ->postJson('/v1/identity/organisations/'.$organisation.'/approve', ['decision' => 'active'])->assertOk();

        $customer = $this->makeActorWithPermission('CUSTOMER');
        $admin = $this->makeActorWithPermission('ADMIN');
        $agent = $this->makeActorWithPermission('AGENT');
        $service = $this->makeActorWithPermission('SERVICE');
        $response = $this->withActorToken($maker)->withHeader('Idempotency-Key', (string) Uuid::uuid7())
            ->getJson('/v1/identity/organisations/staff-candidates?organisation_id='.$organisation.'&q=ledger-test-&per_page=50')
            ->assertOk();
        $types = collect($response->json('data'))->pluck('actor_type')->all();
        $ids = collect($response->json('data'))->pluck('id')->all();
        $this->assertContains('CUSTOMER', $types);
        $this->assertContains('ADMIN', $types);
        $this->assertContains('AGENT', $types);
        $this->assertNotContains('SERVICE', $types);
        $this->assertContains($customer->id, $ids);
        $this->assertContains($admin->id, $ids);
        $this->assertContains($agent->id, $ids);
        $this->assertNotContains($service->id, $ids);
    }

    public function test_staff_invitation_becomes_active_after_customer_registration_without_a_second_review(): void
    {
        $maker = $this->makeRegistryAdmin('organisation.registry.request', 'organisation.registry.read');
        $reviewer = $this->makeRegistryAdmin('organisation.registry.review', 'organisation.registry.read');
        $approver = $this->makeRegistryAdmin('organisation.registry.approve', 'organisation.registry.read');
        $this->withActorToken($maker)->withHeader('Idempotency-Key', (string) Uuid::uuid7());
        $organisation = $this->postJson('/v1/identity/organisations', [
            'registry_reference' => 'staff-invite-'.Uuid::uuid7(), 'display_name' => 'Staff invitation organisation',
            'organisation_type' => 'sports_club', 'evidence_reference' => 'organisation-evidence',
        ])->assertCreated()->json('data.id');
        $this->withActorToken($reviewer)->withHeader('Idempotency-Key', (string) Uuid::uuid7())
            ->postJson('/v1/identity/organisations/'.$organisation.'/review', ['decision' => 'pending_approval'])->assertOk();
        $this->withActorToken($approver)->withHeader('Idempotency-Key', (string) Uuid::uuid7())
            ->postJson('/v1/identity/organisations/'.$organisation.'/approve', ['decision' => 'active'])->assertOk();

        $invitedUserId = (string) Uuid::uuid7();
        DB::connection('identity')->table('identity.users')->insert([
            'id' => $invitedUserId, 'status' => 'pending_verification', 'actor_type' => 'CUSTOMER',
            'mobile_number' => '+267'.random_int(70000000, 79999999), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->withActorToken($maker)->withHeader('Idempotency-Key', (string) Uuid::uuid7())
            ->postJson('/v1/identity/organisations/'.$organisation.'/staff-affiliations', [
                'user_id' => $invitedUserId, 'evidence_reference' => 'club-board-approval',
            ])->assertCreated()->assertJsonPath('data.status', 'pending_registration');
        $affiliationId = DB::connection('identity')->table('identity.organisation_staff_affiliations')
            ->where('organisation_id', $organisation)->where('user_id', $invitedUserId)->value('id');
        $this->assertSame('pending_registration', DB::connection('identity')->table('identity.organisation_staff_affiliations')
            ->where('id', $affiliationId)->value('status'));

        DB::connection('identity')->table('identity.users')->where('id', $invitedUserId)
            ->update(['status' => 'active', 'updated_at' => now()]);
        $this->assertSame(1, app(\App\Modules\Identity\Application\Services\ReviewedOrganisationMembershipService::class)
            ->completePendingStaffInvitations($invitedUserId));
        $this->assertSame('active', DB::connection('identity')->table('identity.organisation_staff_affiliations')
            ->where('id', $affiliationId)->value('status'));
        $this->assertDatabaseHas('identity.organisation_authority_events', [
            'subject_type' => 'staff_affiliation', 'subject_id' => $affiliationId,
            'action' => 'registration_completed', 'actor_id' => $invitedUserId,
            'previous_status' => 'pending_registration', 'new_status' => 'active',
        ], 'identity');
        app(\App\Modules\Identity\Application\Services\ReviewedOrganisationMembershipService::class)
            ->assertActiveStaffAffiliation($invitedUserId, $organisation);
    }
}
