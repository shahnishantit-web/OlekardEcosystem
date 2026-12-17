<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Identity;

use App\Modules\CommunityFuneral\Domain\Contracts\OrganisationMembershipVerifier;
use App\Modules\Identity\Application\Services\ReviewedOrganisationMembershipService;
use App\Modules\Identity\Domain\Contracts\IdentityModuleContract;
use Illuminate\Support\Facades\DB;
use Mockery;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\IdentityTestCase;

final class ReviewedOrganisationMembershipTest extends IdentityTestCase
{
    protected $connectionsToTransact = ['identity', 'community_services'];

    private string $maker;
    private string $reviewer;
    private string $approver;
    private string $target;
    private ReviewedOrganisationMembershipService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->maker = $this->user('ADMIN');
        $this->reviewer = $this->user('ADMIN');
        $this->approver = $this->user('ADMIN');
        $this->target = $this->user('CUSTOMER');
        $identity = Mockery::mock(IdentityModuleContract::class);
        $identity->shouldReceive('hasPermission')->andReturnUsing(
            fn (string $actorId, string $permission): bool => in_array($actorId, [$this->maker, $this->reviewer, $this->approver], true)
                && in_array($permission, ['organisation.registry.request', 'organisation.registry.review', 'organisation.registry.approve', 'organisation.registry.read', 'organisation.registry.revoke'], true),
        );
        $this->service = new ReviewedOrganisationMembershipService($identity);
    }

    public function test_reviewed_membership_is_required_and_revocation_is_immediate(): void
    {
        $org = $this->service->requestOrganisation('test-registry-'.Uuid::uuid7(), 'Test community', 'restricted-evidence-1', $this->maker);
        $this->assertDenied($org['id']);
        $this->assertHttp(403, fn () => $this->service->reviewOrganisation($org['id'], 'pending_approval', $this->maker));
        $this->service->reviewOrganisation($org['id'], 'pending_approval', $this->reviewer, 'Documents checked');
        $this->service->approveOrganisation($org['id'], 'active', null, $this->approver);
        $membership = $this->service->requestMembership($org['id'], $this->target, 'restricted-evidence-2', $this->maker);
        $this->assertDenied($org['id']);
        $this->assertHttp(403, fn () => $this->service->reviewMembership($membership['id'], 'active', $this->maker));
        $this->service->reviewMembership($membership['id'], 'active', $this->reviewer);
        $this->service->assertActiveMembership($this->target, $org['id']);
        app(OrganisationMembershipVerifier::class)->assertActiveMembership($this->target, $org['id']);
        $this->assertHttp(409, fn () => $this->service->reviewMembership($membership['id'], 'active', $this->reviewer));

        $this->service->revokeMembership($membership['id'], $this->reviewer);
        $this->assertDenied($org['id']);
        $this->assertSame(['pending_review', 'active', 'revoked'], DB::connection('identity')
            ->table('identity.organisation_authority_events')->where('subject_id', $membership['id'])
            ->orderBy('created_at')->orderBy('id')->pluck('new_status')->all());
    }

    public function test_cross_organisation_inactive_user_and_suspended_org_fail_closed(): void
    {
        $org = $this->service->requestOrganisation('test-registry-'.Uuid::uuid7(), 'Test community', 'restricted-evidence', $this->maker);
        $this->service->reviewOrganisation($org['id'], 'pending_approval', $this->reviewer);
        $this->service->approveOrganisation($org['id'], 'active', null, $this->approver);
        $membership = $this->service->requestMembership($org['id'], $this->target, 'restricted-evidence', $this->maker);
        $this->service->reviewMembership($membership['id'], 'active', $this->reviewer);
        $this->assertHttp(403, fn () => $this->service->assertActiveMembership($this->target, (string) Uuid::uuid7()));
        DB::connection('identity')->table('identity.users')->where('id', $this->target)->update(['status' => 'locked']);
        $this->assertDenied($org['id']);
        DB::connection('identity')->table('identity.users')->where('id', $this->target)->update(['status' => 'active']);
        $this->service->suspendOrganisation($org['id'], $this->reviewer);
        $this->assertDenied($org['id']);
    }

    public function test_regrant_requires_new_review_and_customer_cannot_request(): void
    {
        $org = $this->service->requestOrganisation('test-registry-'.Uuid::uuid7(), 'Test community', 'restricted-evidence', $this->maker);
        $this->service->reviewOrganisation($org['id'], 'pending_approval', $this->reviewer);
        $this->service->approveOrganisation($org['id'], 'active', null, $this->approver);
        $this->assertHttp(403, fn () => $this->service->requestMembership($org['id'], $this->target, 'evidence', $this->target));
        $membership = $this->service->requestMembership($org['id'], $this->target, 'evidence', $this->maker);
        $this->service->reviewMembership($membership['id'], 'active', $this->reviewer);
        $this->service->revokeMembership($membership['id'], $this->reviewer);
        $second = $this->service->requestMembership($org['id'], $this->target, 'new-restricted-evidence', $this->maker);
        $this->assertSame($membership['id'], $second['id']);
        $this->assertDenied($org['id']);
        $this->service->reviewMembership($second['id'], 'active', $this->reviewer);
        $this->service->assertActiveMembership($this->target, $org['id']);
        $this->addToAssertionCount(1);
    }

    public function test_city_membership_is_not_staff_affiliation_and_staff_affiliation_is_independent(): void
    {
        $org = $this->service->requestOrganisation('staff-registry-'.Uuid::uuid7(), 'Staff access community', 'org-evidence', $this->maker);
        $this->service->reviewOrganisation($org['id'], 'pending_approval', $this->reviewer);
        $this->service->approveOrganisation($org['id'], 'active', null, $this->approver);

        DB::connection('identity')->table('identity.organisation_memberships')->insert([
            'id' => (string) Uuid::uuid7(), 'organisation_id' => $org['id'], 'user_id' => $this->target,
            'status' => 'active', 'evidence_reference' => 'city-rule', 'requested_by' => $this->maker,
            'membership_source' => 'geographic_city', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->service->assertActiveMembership($this->target, $org['id']);
        $this->assertHttp(403, fn () => $this->service->assertActiveStaffAffiliation($this->target, $org['id']));

        $affiliation = $this->service->requestStaffAffiliation($org['id'], $this->target, 'board-resolution-42', $this->maker);
        $this->assertSame('active', $affiliation['status']);
        $this->service->assertActiveStaffAffiliation($this->target, $org['id']);
        $communityId = (string) Uuid::uuid7();
        DB::connection('community_services')->table('community_services.funeral_communities')->insert([
            'id' => $communityId, 'organisation_id' => $org['id'], 'display_name' => 'Staff revoke test '.$communityId,
            'status' => 'active', 'created_by' => $this->maker, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::connection('community_services')->table('community_services.funeral_community_staff')->insert([
            'id' => (string) Uuid::uuid7(), 'community_id' => $communityId, 'actor_id' => $this->target,
            'role' => 'manager', 'status' => 'active', 'granted_by' => $this->maker, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::connection('community_services')->table('community_services.event_authority_assignments')->insert([
            'id' => (string) Uuid::uuid7(), 'scope_type' => 'organisation', 'scope_id' => $org['id'],
            'organisation_id' => $org['id'], 'actor_id' => $this->target, 'permission_slug' => 'events.event.create',
            'granted_by_actor_id' => $this->maker, 'granted_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->assertDatabaseHas('identity.organisation_memberships', [
            'organisation_id' => $org['id'], 'user_id' => $this->target, 'membership_source' => 'geographic_city',
        ], 'identity');
        $this->service->revokeStaffAffiliation($affiliation['id'], $this->reviewer);
        $this->assertHttp(403, fn () => $this->service->assertActiveStaffAffiliation($this->target, $org['id']));
        $this->assertDatabaseHas('identity.organisation_authority_events', [
            'subject_type' => 'staff_affiliation', 'subject_id' => $affiliation['id'], 'action' => 'revoked',
        ], 'identity');
        $this->assertDatabaseHas('community_services.event_authority_assignments', [
            'organisation_id' => $org['id'], 'actor_id' => $this->target, 'permission_slug' => 'events.event.create',
        ], 'community_services');
        $this->assertNotNull(DB::connection('community_services')->table('community_services.event_authority_assignments')
            ->where('organisation_id', $org['id'])->where('actor_id', $this->target)->value('revoked_at'));
        $this->assertDatabaseHas('community_services.funeral_community_staff', [
            'community_id' => $communityId, 'actor_id' => $this->target, 'status' => 'revoked',
        ], 'community_services');
        $renewed = $this->service->requestStaffAffiliation($org['id'], $this->target, 'new-board-resolution-43', $this->maker);
        $this->assertSame('active', $renewed['status']);
        $this->service->assertActiveStaffAffiliation($this->target, $org['id']);
        $this->assertNotNull(DB::connection('community_services')->table('community_services.event_authority_assignments')
            ->where('organisation_id', $org['id'])->where('actor_id', $this->target)->value('revoked_at'));
    }

    public function test_identical_pending_organisation_submission_returns_existing_request(): void
    {
        $reference = 'retry-registry-'.Uuid::uuid7();
        $first = $this->service->requestOrganisation($reference, 'Retry organisation', 'same-evidence', $this->maker);
        $retry = $this->service->requestOrganisation($reference, 'Retry organisation', 'same-evidence', $this->maker);
        $this->assertSame($first['id'], $retry['id']);
        $this->assertTrue($retry['reused']);
        $this->assertHttp(409, fn () => $this->service->requestOrganisation($reference, 'Different name', 'same-evidence', $this->maker));
    }

    private function assertDenied(string $orgId): void
    {
        $this->assertHttp(403, fn () => $this->service->assertActiveMembership($this->target, $orgId));
    }

    private function assertHttp(int $status, callable $action): void
    {
        try {
            $action();
            $this->fail('Expected HTTP '.$status);
        } catch (HttpException $exception) {
            $this->assertSame($status, $exception->getStatusCode());
        }
    }

    private function user(string $type): string
    {
        $id = (string) Uuid::uuid7();
        DB::connection('identity')->table('identity.users')->insert([
            'id' => $id, 'status' => 'active', 'actor_type' => $type,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        return $id;
    }
}
