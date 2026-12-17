<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Events;

use App\Modules\Events\Application\EventOrganisationManagementService;
use App\Modules\Events\Infrastructure\DatabaseEventOrganisationMembershipAuthority;
use App\Modules\Identity\Domain\Contracts\IdentityModuleContract;
use Illuminate\Support\Facades\DB;
use Mockery;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\LedgerTestCase;

final class EventOrganisationManagementTest extends LedgerTestCase
{
    protected $connectionsToTransact = ['identity', 'community_services'];

    private string $creator;

    private string $reviewer;

    private string $approver;

    private string $staff;

    private EventOrganisationManagementService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->creator = $this->admin();
        $this->reviewer = $this->admin();
        $this->approver = $this->admin();
        $this->staff = $this->admin();
        $identity = Mockery::mock(IdentityModuleContract::class);
        $identity->shouldReceive('hasPermission')->andReturnUsing(fn (string $actor, string $permission): bool => in_array($actor, [$this->creator, $this->reviewer, $this->approver], true)
                && in_array($permission, ['organisation.registry.request', 'organisation.registry.review', 'organisation.registry.approve', 'organisation.registry.read', 'organisation.registry.revoke'], true));
        $this->service = new EventOrganisationManagementService($identity);
    }

    public function test_events_organisation_is_independent_and_staff_assignment_is_immediate_and_revocable(): void
    {
        $org = $this->service->create($this->creator, [
            'registry_reference' => 'event-'.Uuid::uuid7(), 'display_name' => 'Events only organisation',
            'evidence_reference' => 'checked-record-1', 'organisation_type' => 'event_organiser',
        ]);
        self::assertSame('pending_review', $org['status']);
        self::assertDatabaseMissing('identity.organisations', ['id' => $org['id']], 'identity');

        $this->expectHttp(403, fn () => $this->service->review($org['id'], 'pending_approval', null, $this->creator));
        $this->service->review($org['id'], 'pending_approval', 'Evidence checked', $this->reviewer);
        $this->expectHttp(403, fn () => $this->service->approve($org['id'], 'active', null, $this->reviewer));
        $this->service->approve($org['id'], 'active', 'Approved for Events', $this->approver);

        $affiliation = $this->service->assignStaff($org['id'], $this->staff, $this->approver, 'admin-assignment');
        self::assertSame('active', $affiliation['status']);
        self::assertSame('active', DB::connection('community_services')->table('community_services.event_organisations')->where('id', $org['id'])->value('status'));
        self::assertSame('active', DB::connection('community_services')->table('community_services.event_organisation_staff_affiliations')->where('id', $affiliation['id'])->value('status'));
        self::assertSame('active', DB::connection('identity')->table('identity.users')->where('id', $this->staff)->value('status'));
        app(DatabaseEventOrganisationMembershipAuthority::class)->assertActiveStaffAffiliation($this->staff, $org['id']);
        self::assertDatabaseMissing('identity.organisation_staff_affiliations', ['organisation_id' => $org['id'], 'user_id' => $this->staff], 'identity');

        DB::connection('community_services')->table('community_services.event_authority_assignments')->insert([
            'id' => (string) Uuid::uuid7(), 'scope_type' => 'organisation', 'scope_id' => $org['id'],
            'organisation_id' => $org['id'], 'actor_id' => $this->staff, 'permission_slug' => 'events.event.create',
            'granted_by_actor_id' => $this->approver, 'granted_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->service->revokeStaff($affiliation['id'], $this->approver);
        $this->expectHttp(403, fn () => app(DatabaseEventOrganisationMembershipAuthority::class)->assertActiveStaffAffiliation($this->staff, $org['id']));
        self::assertNotNull(DB::connection('community_services')->table('community_services.event_authority_assignments')
            ->where('organisation_id', $org['id'])->where('actor_id', $this->staff)->value('revoked_at'));
        self::assertSame(5, DB::connection('community_services')->table('community_services.event_organisation_authority_events')
            ->whereIn('subject_id', [$org['id'], $affiliation['id']])->count());
    }

    public function test_organisation_reference_duplicate_is_rejected_without_writing_identity_registry(): void
    {
        $reference = 'CaseSensitive-'.Uuid::uuid7();
        $this->service->create($this->creator, [
            'registry_reference' => $reference, 'display_name' => 'Events A', 'evidence_reference' => 'evidence-A', 'organisation_type' => 'event_organiser',
        ]);
        try {
            $this->service->create($this->creator, [
                'registry_reference' => strtolower($reference), 'display_name' => 'Events B', 'evidence_reference' => 'evidence-B', 'organisation_type' => 'event_organiser',
            ]);
            self::fail('Expected case-insensitive duplicate reference to be rejected.');
        } catch (HttpException $exception) {
            self::assertSame(409, $exception->getStatusCode());
        }
        self::assertSame(1, DB::connection('community_services')->table('community_services.event_organisations')->whereRaw('lower(registry_reference) = lower(?)', [$reference])->count());
        self::assertSame(0, DB::connection('identity')->table('identity.organisations')->whereRaw('lower(registry_reference) = lower(?)', [$reference])->count());
    }

    public function test_index_returns_actor_labels_without_cross_schema_join(): void
    {
        DB::connection('identity')->table('identity.users')->where('id', $this->creator)->update(['email' => 'events.creator@example.test']);
        $organisation = $this->service->create($this->creator, [
            'registry_reference' => 'list-'.Uuid::uuid7(), 'display_name' => 'List fixture',
            'evidence_reference' => 'list-evidence', 'organisation_type' => 'event_organiser',
        ]);

        $rows = $this->service->index($this->creator, 'mine');
        $row = collect($rows)->firstWhere('id', $organisation['id']);

        self::assertNotNull($row);
        self::assertSame('events.creator@example.test', $row['creator_email']);
        self::assertNull($row['reviewer_email']);
        self::assertNull($row['approver_email']);
    }

    public function test_legacy_organisation_and_staff_backfill_preserves_ids_and_is_idempotent(): void
    {
        $organisationId = (string) Uuid::uuid7();
        $staffId = (string) Uuid::uuid7();
        $legacyMemberId = (string) Uuid::uuid7();
        $legacyMember = (string) Uuid::uuid7();
        DB::connection('identity')->table('identity.users')->insert([
            'id' => $legacyMember, 'status' => 'active', 'actor_type' => 'ADMIN', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::connection('identity')->table('identity.organisations')->insert([
            'id' => $organisationId, 'registry_reference' => 'backfill-'.Uuid::uuid7(), 'display_name' => 'Backfill fixture',
            'status' => 'active', 'evidence_reference' => 'migration-test', 'requested_by' => $this->creator,
            'reviewed_by' => $this->reviewer, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::connection('identity')->table('identity.organisation_staff_affiliations')->insert([
            'id' => $staffId, 'organisation_id' => $organisationId, 'user_id' => $this->staff, 'status' => 'active',
            'evidence_reference' => 'migration-staff', 'requested_by' => $this->creator, 'reviewed_by' => $this->reviewer,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::connection('identity')->table('identity.organisation_memberships')->insert([
            'id' => $legacyMemberId, 'organisation_id' => $organisationId, 'user_id' => $legacyMember,
            'status' => 'active', 'membership_source' => 'legacy_unknown', 'evidence_reference' => 'legacy-staff',
            'requested_by' => $this->creator, 'reviewed_by' => $this->reviewer, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $migration = require base_path('app/Modules/Events/Infrastructure/Migrations/2026_12_14_100001_create_event_owned_organisations.php');
        $migration->up();
        $countsAfterFirstRun = [
            DB::connection('community_services')->table('community_services.event_organisations')->count(),
            DB::connection('community_services')->table('community_services.event_organisation_staff_affiliations')->count(),
        ];
        $migration->up();

        self::assertSame($organisationId, DB::connection('community_services')->table('community_services.event_organisations')->where('id', $organisationId)->value('id'));
        self::assertSame($staffId, DB::connection('community_services')->table('community_services.event_organisation_staff_affiliations')->where('id', $staffId)->value('id'));
        self::assertSame($legacyMemberId, DB::connection('community_services')->table('community_services.event_organisation_staff_affiliations')
            ->where('organisation_id', $organisationId)->where('user_id', $legacyMember)->value('id'));
        self::assertSame($countsAfterFirstRun, [
            DB::connection('community_services')->table('community_services.event_organisations')->count(),
            DB::connection('community_services')->table('community_services.event_organisation_staff_affiliations')->count(),
        ]);
        self::assertSame($organisationId, DB::connection('identity')->table('identity.organisations')->where('id', $organisationId)->value('id'));
    }

    private function admin(): string
    {
        $id = (string) Uuid::uuid7();
        DB::connection('identity')->table('identity.users')->insert([
            'id' => $id, 'status' => 'active', 'actor_type' => 'ADMIN', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::connection('identity')->table('identity.admin_users')->insert([
            'id' => (string) Uuid::uuid7(), 'identity_user_id' => $id, 'status' => 'active',
            'provisioning_source' => 'test_fixture', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    private function expectHttp(int $status, callable $call): void
    {
        try {
            $call();
            self::fail('Expected HTTP '.$status);
        } catch (HttpException $exception) {
            self::assertSame($status, $exception->getStatusCode());
        }
    }
}
