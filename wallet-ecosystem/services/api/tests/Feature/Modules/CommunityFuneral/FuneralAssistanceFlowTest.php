<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\CommunityFuneral;

use App\Modules\CommunityFuneral\Application\FuneralAssistanceService;
use App\Modules\CommunityFuneral\Application\FuneralCaseService;
use App\Modules\CommunityFuneral\Application\FuneralObligationResolver;
use App\Modules\CommunityFuneral\Application\Jobs\DispatchFuneralPrivateNotice;
use App\Modules\CommunityFuneral\Domain\Contracts\OrganisationMembershipVerifier;
use App\Modules\Ledger\Domain\Contracts\LedgerModuleContract;
use App\Modules\Ledger\Domain\ValueObjects\PostedJournalEvidence;
use App\Modules\Payment\Infrastructure\Models\PayoutBeneficiaryModel;
use App\Modules\Wallet\Domain\Contracts\WalletModuleContract;
use App\Modules\Notification\Application\Services\NotificationTemplateService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;
use Tests\Feature\Modules\Integration\IntegrationTestCase;

final class FuneralAssistanceFlowTest extends IntegrationTestCase
{
    protected $connectionsToTransact = [null, 'identity', 'platform', 'payment', 'community_services', 'notification'];

    protected function setUp(): void
    {
        parent::setUp();
        config(['community_funeral.http_enabled' => true, 'queue.default' => 'sync']);
        DB::connection('platform')->table('platform.configuration_values')
            ->where('config_key', 'community_funeral.http_enabled')->where('status', 'active')
            ->update(['config_value' => 'true', 'updated_at' => now()]);
        Cache::forget('platform:config:community_funeral.http_enabled');
        $this->app->instance(OrganisationMembershipVerifier::class, new class implements OrganisationMembershipVerifier {
            public function assertActiveMembership(string $actorId, string $organisationId): void {}
            public function assertActiveStaffAffiliation(string $actorId, string $organisationId): void {}
        });
    }

    public function test_p18_beneficiary_schema_and_permission_contract_exist(): void
    {
        $this->assertTrue(Schema::connection('payment')->hasTable('payment.payout_beneficiaries'));
        $columns = Schema::connection('payment')->getColumnListing('payment.payout_beneficiaries');
        foreach (['id', 'organisation_id', 'account_number', 'status', 'verification_reference'] as $column) {
            $this->assertContains($column, $columns);
        }
        $this->assertTrue(DB::connection('identity')->table('identity.permissions')
            ->where('slug', 'payment.payout.manage_beneficiaries')->exists());
    }

    public function test_expired_case_is_closed_once_and_audited_by_system(): void
    {
        $actor = $this->actor('ADMIN');
        $community = app(FuneralAssistanceService::class)->createCommunity((string) Uuid::uuid7(), 'Deadline test '.substr((string) Uuid::uuid7(), -8), $actor->id);
        $caseId = (string) Uuid::uuid7();
        DB::connection('community_services')->table('community_services.funeral_cases')->insert([
            'id' => $caseId, 'community_id' => $community['id'], 'status' => 'open_for_contributions',
            'summary' => 'Deadline test case', 'public_description' => 'Test only',
            'contribution_deadline' => now()->subMinute(), 'approval_workflow' => 'standard',
            'version' => 1, 'created_by' => $actor->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $cases = app(FuneralCaseService::class);
        $this->assertSame(1, $cases->closeExpiredCases());
        $this->assertSame(0, $cases->closeExpiredCases());
        $this->assertSame('closed', DB::connection('community_services')->table('community_services.funeral_cases')->where('id', $caseId)->value('status'));
        $audit = DB::connection('community_services')->table('community_services.funeral_case_audit_events')->where('case_id', $caseId)->first();
        $this->assertSame('deadline_closed', $audit->action);
        $this->assertSame('00000000-0000-0000-0000-000000000000', $audit->actor_id);
    }

    public function test_public_cases_require_an_active_customer_account_entity(): void
    {
        $customer = $this->actor('CUSTOMER');
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(FuneralCaseService::class)->publicCases($customer->id);
    }

    public function test_case_cannot_open_for_contributions_without_approved_payout_recipient(): void
    {
        $manager=$this->actor('ADMIN');$reviewer=$this->actor('ADMIN');
        $community=app(FuneralAssistanceService::class)->createCommunity((string)Uuid::uuid7(),'Payout gate '.substr((string)Uuid::uuid7(),-8),$manager->id);
        app(FuneralAssistanceService::class)->addCommunityStaff($community['id'],$reviewer->id,'reviewer',$manager->id);
        $caseId=(string)Uuid::uuid7();
        DB::connection('community_services')->table('community_services.funeral_cases')->insert([
            'id'=>$caseId,'community_id'=>$community['id'],'status'=>'approved','summary'=>'Recipient gate test',
            'public_description'=>'Test only','approval_workflow'=>'standard','version'=>1,'submitted_version'=>1,
            'approved_version'=>1,'created_by'=>$manager->id,'created_at'=>now(),'updated_at'=>now(),
        ]);
        try {
            app(FuneralCaseService::class)->decide($caseId,$reviewer->id,'publish',null);
            $this->fail('A case with no approved payout recipient must remain closed to contributions.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            $this->assertSame(409,$exception->getStatusCode());
            $this->assertSame('approved',DB::connection('community_services')->table('community_services.funeral_cases')->where('id',$caseId)->value('status'));
        }
    }

    public function test_case_recipient_approval_is_versioned_and_requires_case_authority(): void
    {
        $manager=$this->actor('ADMIN');$reviewer=$this->actor('ADMIN');$recipient=$this->actor('CUSTOMER');
        $community=app(FuneralAssistanceService::class)->createCommunity((string)Uuid::uuid7(),'Recipient review '.substr((string)Uuid::uuid7(),-8),$manager->id);
        app(FuneralAssistanceService::class)->addCommunityStaff($community['id'],$reviewer->id,'reviewer',$manager->id);
        DB::connection('identity')->table('identity.customer_users')->insert(['id'=>(string)Uuid::uuid7(),'identity_user_id'=>$recipient->id,'status'=>'active','provisioning_source'=>'self_registration','created_at'=>now(),'updated_at'=>now()]);
        $householdId=(string)Uuid::uuid7();
        DB::connection('community_services')->table('community_services.funeral_households')->insert(['id'=>$householdId,'community_id'=>$community['id'],'private_reference'=>'RECIPIENT-'.substr((string)Uuid::uuid7(),-8),'status'=>'eligible','created_by'=>$manager->id,'created_at'=>now(),'updated_at'=>now()]);
        DB::connection('community_services')->table('community_services.funeral_representatives')->insert(['id'=>(string)Uuid::uuid7(),'household_id'=>$householdId,'actor_id'=>$recipient->id,'status'=>'verified','evidence_reference'=>'CASE-AUTHORITY-TEST','verified_by'=>$reviewer->id,'verified_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
        $caseId=(string)Uuid::uuid7();
        DB::connection('community_services')->table('community_services.funeral_cases')->insert(['id'=>$caseId,'community_id'=>$community['id'],'status'=>'submitted','summary'=>'Recipient version test','public_description'=>'Test only','beneficiary_actor_id'=>$recipient->id,'created_by'=>$manager->id,'currency_code'=>'BWP','version'=>1,'created_at'=>now(),'updated_at'=>now()]);
        $wallet=$this->createMock(WalletModuleContract::class);$wallet->method('findPrimaryWalletId')->with($recipient->id)->willReturn((string)Uuid::uuid7());$this->app->instance(WalletModuleContract::class,$wallet);
        $result=app(FuneralCaseService::class)->approvePayoutRecipient($caseId,$reviewer->id,$recipient->id,'Verified household representative authorized for this case','wallet');
        $this->assertSame(1,(int)$result['payout_recipient_version']);
        $this->assertSame(1,(int)$result['payout_recipient_approved_version']);
        $this->assertSame($reviewer->id,$result['payout_recipient_approved_by']);
    }

    public function test_case_payout_uses_dual_control_and_test_ledger_never_completes_case(): void
    {
        $maker=$this->actor('ADMIN');$checker=$this->actor('ADMIN');$recipient=$this->actor('CUSTOMER');
        foreach([$maker,$checker] as $admin){DB::connection('identity')->table('identity.admin_users')->insert(['id'=>(string)Uuid::uuid7(),'identity_user_id'=>$admin->id,'status'=>'active','provisioning_source'=>'test','created_at'=>now(),'updated_at'=>now()]);}
        DB::connection('identity')->table('identity.customer_users')->insert(['id'=>(string)Uuid::uuid7(),'identity_user_id'=>$recipient->id,'status'=>'active','provisioning_source'=>'test','created_at'=>now(),'updated_at'=>now()]);
        $community=app(FuneralAssistanceService::class)->createCommunity((string)Uuid::uuid7(),'Payout test '.substr((string)Uuid::uuid7(),-8),$maker->id);
        app(FuneralAssistanceService::class)->addCommunityStaff($community['id'],$checker->id,'reviewer',$maker->id);
        $household=(string)Uuid::uuid7();
        DB::connection('community_services')->table('community_services.funeral_households')->insert(['id'=>$household,'community_id'=>$community['id'],'private_reference'=>'PAYOUT-'.substr((string)Uuid::uuid7(),-8),'status'=>'eligible','created_by'=>$maker->id,'created_at'=>now(),'updated_at'=>now()]);
        DB::connection('community_services')->table('community_services.funeral_representatives')->insert(['id'=>(string)Uuid::uuid7(),'household_id'=>$household,'actor_id'=>$recipient->id,'status'=>'verified','evidence_reference'=>'AUTH-CASE-REF','verified_by'=>$checker->id,'verified_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
        $caseId=(string)Uuid::uuid7();
        DB::connection('community_services')->table('community_services.funeral_cases')->insert(['id'=>$caseId,'community_id'=>$community['id'],'status'=>'closed','summary'=>'Payout test','public_description'=>'Test only','beneficiary_actor_id'=>$recipient->id,'payout_recipient_actor_id'=>$recipient->id,'payout_recipient_authority_basis'=>'Verified for this case','payout_destination_type'=>'wallet','payout_recipient_version'=>1,'payout_recipient_approved_version'=>1,'payout_recipient_approved_by'=>$checker->id,'payout_recipient_approved_at'=>now(),'created_by'=>$maker->id,'currency_code'=>'BWP','version'=>1,'created_at'=>now(),'updated_at'=>now()]);
        DB::connection('community_services')->table('community_services.funeral_case_contributions')->insert(['id'=>(string)Uuid::uuid7(),'case_id'=>$caseId,'contributor_actor_id'=>$recipient->id,'amount_minor'=>1000,'fee_amount_minor'=>100,'refunded_amount_minor'=>0,'currency_code'=>'BWP','status'=>'confirmed','idempotency_key'=>'case-payout-test-contribution','created_at'=>now(),'updated_at'=>now()]);
        $ledger=$this->createMock(LedgerModuleContract::class);$ledger->method('getBalance')->willReturn(900);$journalId=(string)Uuid::uuid7();$ledger->method('postEntry')->willReturn($journalId);
        // The idempotency key is payout-specific, so return matching immutable evidence for the key supplied by the service.
        $ledger->method('findPostedJournalEvidence')->willReturnCallback(function(string $key)use($journalId,$caseId):PostedJournalEvidence{return new PostedJournalEvidence($journalId,'posted','debit',$caseId,$key,'BWP',[]);});
        $wallet=$this->createMock(WalletModuleContract::class);$wallet->method('findPrimaryWalletId')->willReturn((string)Uuid::uuid7());$wallet->method('getPocketLedgerAccountRef')->willReturn((string)Uuid::uuid7());
        $this->app->instance(LedgerModuleContract::class,$ledger);$this->app->instance(WalletModuleContract::class,$wallet);config(['payment.mock_bank.local_funeral_ledger_enabled'=>true]);
        $cases=app(FuneralCaseService::class);$payout=$cases->prepareCasePayout($caseId,$maker->id,'case-payout-prepare-'.$caseId);
        $this->assertSame(900,(int)$payout['amount_minor']);
        try{$cases->approveCasePayout($caseId,$maker->id);$this->fail('Payout maker cannot approve their own request.');}
        catch(\Symfony\Component\HttpKernel\Exception\HttpException $exception){$this->assertSame(409,$exception->getStatusCode());}
        $approved=$cases->approveCasePayout($caseId,$checker->id);
        $this->assertSame('test_settled',$approved['status']);
        $this->assertSame($journalId,$approved['ledger_journal_id']);
        try{$cases->verifySettlementAndComplete($caseId,$checker->id,(string)$approved['settlement_reference'],'verified test settlement evidence');$this->fail('A test adapter posting is not settlement evidence.');}
        catch(\Symfony\Component\HttpKernel\Exception\HttpException $exception){$this->assertSame(409,$exception->getStatusCode());}
        $this->assertSame('closed',DB::connection('community_services')->table('community_services.funeral_cases')->where('id',$caseId)->value('status'));
    }

    public function test_approved_external_case_payout_completes_only_after_reconciled_evidence(): void
    {
        $maker=$this->actor('ADMIN');$approver=$this->actor('ADMIN');$recipient=$this->actor('CUSTOMER');
        foreach([$maker,$approver] as $admin)DB::connection('identity')->table('identity.admin_users')->insert(['id'=>(string)Uuid::uuid7(),'identity_user_id'=>$admin->id,'status'=>'active','provisioning_source'=>'test','created_at'=>now(),'updated_at'=>now()]);
        DB::connection('identity')->table('identity.customer_users')->insert(['id'=>(string)Uuid::uuid7(),'identity_user_id'=>$recipient->id,'status'=>'active','provisioning_source'=>'test','created_at'=>now(),'updated_at'=>now()]);
        $community=app(FuneralAssistanceService::class)->createCommunity((string)Uuid::uuid7(),'External payout '.substr((string)Uuid::uuid7(),-8),$maker->id);
        $caseId=(string)Uuid::uuid7();
        DB::connection('community_services')->table('community_services.funeral_cases')->insert(['id'=>$caseId,'community_id'=>$community['id'],'status'=>'closed','summary'=>'External payout test','public_description'=>'Test only','beneficiary_actor_id'=>$recipient->id,'payout_recipient_actor_id'=>$recipient->id,'payout_recipient_authority_basis'=>'Verified case recipient','payout_destination_type'=>'wallet','payout_recipient_version'=>1,'payout_recipient_approved_version'=>1,'payout_recipient_approved_by'=>$approver->id,'payout_recipient_approved_at'=>now(),'created_by'=>$maker->id,'currency_code'=>'BWP','version'=>1,'created_at'=>now(),'updated_at'=>now()]);
        DB::connection('community_services')->table('community_services.funeral_case_contributions')->insert(['id'=>(string)Uuid::uuid7(),'case_id'=>$caseId,'contributor_actor_id'=>$recipient->id,'amount_minor'=>1000,'fee_amount_minor'=>100,'refunded_amount_minor'=>0,'currency_code'=>'BWP','status'=>'confirmed','idempotency_key'=>'external-case-settlement-'.$caseId,'created_at'=>now(),'updated_at'=>now()]);
        $ledger=$this->createMock(LedgerModuleContract::class);$ledger->method('getBalance')->willReturn(900);
        $wallet=$this->createMock(WalletModuleContract::class);$wallet->method('findPrimaryWalletId')->willReturn((string)Uuid::uuid7());$wallet->method('getPocketLedgerAccountRef')->willReturn((string)Uuid::uuid7());
        $this->app->instance(LedgerModuleContract::class,$ledger);$this->app->instance(WalletModuleContract::class,$wallet);config(['payment.mock_bank.local_funeral_ledger_enabled'=>false]);
        $cases=app(FuneralCaseService::class);$prepared=$cases->prepareCasePayout($caseId,$maker->id,'external-case-payout-'.$caseId);
        $this->assertSame(900,(int)$prepared['amount_minor']);
        $approved=$cases->approveCasePayout($caseId,$approver->id);
        $this->assertSame('approved',$approved['status']);
        $completed=$cases->verifySettlementAndComplete($caseId,$approver->id,'BANK-SETTLEMENT-REF','BANK-STATEMENT-ROW-88');
        $this->assertSame('completed',$completed['status']);
        $this->assertSame('settled',DB::connection('community_services')->table('community_services.funeral_case_payouts')->where('case_id',$caseId)->value('status'));
        $this->assertSame('BANK-STATEMENT-ROW-88',DB::connection('community_services')->table('community_services.funeral_case_payouts')->where('case_id',$caseId)->value('settlement_evidence_reference'));
    }

    public function test_activation_freezes_one_bwp20_obligation_and_restricts_its_resolver(): void
    {
        [$service, $context] = $this->approvedCollection();
        $outsider = $this->actor('CUSTOMER');
        $service->addRepresentative($context['household_id'], $outsider->id, 'restricted-test-only', $context['manager_id']);
        $first = $service->activateCollection($context['collection_id'], $context['reviewer_id']);

        $this->assertSame(1, $first['eligible_count']);
        $this->assertSame(0, $first['exempt_count']);
        $this->assertSame(1, $first['obligation_count']);
        $this->assertSame(1, DB::connection('community_services')->table('community_services.funeral_eligibility_snapshots')->where('collection_id', $context['collection_id'])->count());
        $obligation = $this->obligation($context['collection_id']);
        $this->assertSame(2000, (int) $obligation->amount_minor);
        $this->assertSame('BWP', $obligation->currency_code);
        $audit = DB::connection('community_services')->table('community_services.funeral_audit_events')
            ->where('resource_id', $context['collection_id'])->where('action', 'collection.activated')->first();
        $this->assertNotNull($audit);
        $this->assertSame($context['reviewer_id'], $audit->actor_id);
        $platformAudit = DB::connection('platform')->table('platform.audit_events')
            ->where('correlation_id', $audit->id)->first();
        $this->assertNotNull($platformAudit);
        $this->assertSame('community_funeral.collection_activated', $platformAudit->action);
        $notices = DB::connection('community_services')->table('community_services.funeral_private_notices as notice')
            ->join('community_services.funeral_snapshot_households as snapshot_household', 'snapshot_household.id', '=', 'notice.snapshot_household_id')
            ->join('community_services.funeral_eligibility_snapshots as snapshot', 'snapshot.id', '=', 'snapshot_household.snapshot_id')
            ->where('snapshot.collection_id', $context['collection_id'])
            ->select('notice.*')->get();
        $this->assertCount(1, $notices);
        $this->assertSame($context['customer_id'], $notices[0]->recipient_actor_id);
        $this->assertSame('delivered', $notices[0]->status);
        // The private notice id is the source event id; inbox notifications use their own id.
        $notification = DB::connection('notification')->table('notification.notifications')
            ->where('source_event_id', $notices[0]->id)->first();
        $this->assertNotNull($notification);
        $this->assertSame('/services/funeral?collection_id='.$context['collection_id'], $notification->deep_link);
        $this->assertStringContainsString('BWP 20.00', $notification->body);
        $this->assertSame([], $service->obligationsForActor($outsider->id));
        $inbox = DB::connection('notification')->table('notification.notifications')
            ->where('source_event_id', $notices[0]->id)->first();
        $this->assertNotNull($inbox);
        $this->assertSame($context['customer_id'], $inbox->recipient_id);
        $this->assertEqualsCanonicalizing(['push', 'sms', 'email', 'in_app'], json_decode((string) $inbox->rule_channels, true, 512, JSON_THROW_ON_ERROR));
        $deliveryChannels = DB::connection('notification')->table('notification.notification_deliveries')
            ->where('notification_id', $inbox->id)->pluck('channel')->all();
        $this->assertContains('in_app', $deliveryChannels);
        $this->assertContains('sms', $deliveryChannels);
        $this->assertContains('email', $deliveryChannels);
        $this->assertSame(1, DB::connection('notification')->table('notification.notifications')
            ->where('source_event_id', $notices[0]->id)->count());
        DB::connection('community_services')->table('community_services.funeral_private_notices')
            ->where('id', $notices[0]->id)->update(['status' => 'pending']);
        $this->artisan('funeral:notices-retry', ['--limit' => 1])->assertExitCode(0);
        $this->assertSame('delivered', DB::connection('community_services')
            ->table('community_services.funeral_private_notices')->where('id', $notices[0]->id)->value('status'));

        $resolved = app(FuneralObligationResolver::class)->resolve($obligation->id, $context['customer_id'], (string) Uuid::uuid7());
        $this->assertSame(2000, $resolved->amountMinor);
        $this->assertSame($context['organisation_id'], $resolved->organisationId);
        $this->expectException(\App\Modules\Payment\Domain\Exceptions\PurposeNotPayableException::class);
        app(FuneralObligationResolver::class)->resolve($obligation->id, $context['reviewer_id'], (string) Uuid::uuid7());
    }

    public function test_beneficiary_edit_invalidates_review_and_prevents_activation(): void
    {
        [$service, $context] = $this->approvedCollection();
        $service->changeBeneficiary($context['collection_id'], (string) Uuid::uuid7(), $context['manager_id']);
        $collection = DB::connection('community_services')->table('community_services.funeral_collections')->where('id', $context['collection_id'])->first();
        $this->assertSame('under_review', $collection->status);
        $this->assertNull($collection->reviewed_by);

        $this->expectException(ValidationException::class);
        $service->activateCollection($context['collection_id'], $context['reviewer_id']);
    }

    public function test_duplicate_confirmation_fulfils_once_and_extra_capture_becomes_open_liability(): void
    {
        [$service, $context] = $this->approvedCollection();
        $service->activateCollection($context['collection_id'], $context['reviewer_id']);
        $obligation = $this->obligation($context['collection_id']);

        $first = $this->confirmedPayment($obligation->id, $context['organisation_id'], $context['customer_id']);
        $service->recordPaymentConfirmation($first);
        $service->recordPaymentConfirmation($first);
        $this->assertSame(1, DB::connection('community_services')->table('community_services.funeral_payment_receipts')->where('obligation_id', $obligation->id)->count());
        $this->assertSame('fulfilled', $this->obligation($context['collection_id'])->fulfilment_status);

        $second = $this->confirmedPayment($obligation->id, $context['organisation_id'], $context['customer_id']);
        $service->recordPaymentConfirmation($second);
        $this->assertSame(2, DB::connection('community_services')->table('community_services.funeral_payment_receipts')->where('obligation_id', $obligation->id)->count());
        $this->assertSame(1, DB::connection('community_services')->table('community_services.funeral_late_reviews')->where('obligation_id', $obligation->id)->count());
        $this->assertSame('fulfilled', $this->obligation($context['collection_id'])->fulfilment_status);
    }

    public function test_after_close_capture_stays_under_review_and_archive_needs_independent_carry_forward(): void
    {
        [$service, $context] = $this->approvedCollection();
        $service->activateCollection($context['collection_id'], $context['reviewer_id']);
        $obligation = $this->obligation($context['collection_id']);
        $service->closeCollection($context['collection_id'], $context['manager_id']);
        $event = $this->confirmedPayment($obligation->id, $context['organisation_id'], $context['customer_id']);
        $service->recordPaymentConfirmation($event);

        $this->assertSame('late_review', $this->obligation($context['collection_id'])->status);
        $this->assertSame('held_for_review', $this->obligation($context['collection_id'])->fulfilment_status);
        $report = $service->aggregateReport($context['collection_id'], $context['manager_id']);
        $this->assertSame(0, $report['confirmed_gross_minor']);
        $this->assertSame(2000, $report['late_review_gross_minor']);
        $this->assertSame(0, $report['net_support_minor']);
        $this->assertGreaterThan(0, $report['unresolved_liability_count']);

        try {
            $service->archiveCollection($context['collection_id'], $context['manager_id']);
            $this->fail('Archival must fail while late liability is unresolved.');
        } catch (ValidationException) {
            // Expected: no carry-forward approval.
        }
        $service->requestCarryForward($context['collection_id'], 'FINANCE-REVIEW-TEST', $context['manager_id']);
        try {
            $service->approveCarryForward($context['collection_id'], $context['manager_id']);
            $this->fail('Maker must not approve their own carry-forward.');
        } catch (ValidationException) {
            // Expected: maker/checker separation.
        }
        $service->approveCarryForward($context['collection_id'], $context['reviewer_id']);
        $service->archiveCollection($context['collection_id'], $context['manager_id']);
        $this->assertSame('archived', DB::connection('community_services')->table('community_services.funeral_collections')->where('id', $context['collection_id'])->value('status'));
    }

    public function test_local_wallet_disbursement_requires_independent_approval_and_posts_receipt(): void
    {
        [$service, $context] = $this->approvedCollection();
        config(['payment.mock_bank.local_funeral_ledger_enabled' => true]);
        $walletId = (string) Uuid::uuid7();
        $service->activateCollection($context['collection_id'], $context['reviewer_id']);
        $obligation = $this->obligation($context['collection_id']);
        DB::connection('community_services')->table('community_services.funeral_payment_receipts')->insert([
            'id' => (string) Uuid::uuid7(), 'obligation_id' => $obligation->id, 'payment_intent_id' => (string) Uuid::uuid7(),
            'gross_amount_minor' => 2000, 'fee_amount_minor' => 0, 'currency_code' => 'BWP', 'domain_status' => 'confirmed',
            'correlation_id' => 'PAYOUT-TEST-RECEIPT', 'confirmed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $service->closeCollection($context['collection_id'], $context['manager_id']);

        $journalId = (string) Uuid::uuid7();
        $idempotencyKey = null;
        $ledger = \Mockery::mock(LedgerModuleContract::class);
        $ledger->shouldReceive('getBalance')->once()->andReturn(2000);
        $ledger->shouldReceive('postEntry')->once()->andReturnUsing(function (array $entry) use (&$idempotencyKey, $journalId): string {
            $idempotencyKey = $entry['idempotency_key'];
            return $journalId;
        });
        $ledger->shouldReceive('findPostedJournalEvidence')->once()->andReturnUsing(function (string $key) use (&$idempotencyKey, $journalId): PostedJournalEvidence {
            $this->assertSame($idempotencyKey, $key);
            return new PostedJournalEvidence($journalId, 'posted', 'debit', 'disbursement-ref', $key, 'BWP', []);
        });
        $this->app->instance(LedgerModuleContract::class, $ledger);
        $wallet = \Mockery::mock(WalletModuleContract::class);
        $wallet->shouldReceive('findPrimaryWalletId')->twice()->with($context['customer_id'])->andReturn($walletId);
        $wallet->shouldReceive('isActive')->twice()->with($walletId)->andReturn(true);
        $wallet->shouldReceive('pocketExists')->twice()->with($walletId, 'BWP')->andReturn(true);
        $wallet->shouldReceive('getPocketLedgerAccountRef')->once()->with($walletId, 'BWP')->andReturn('wallet-pocket-ledger-ref');
        $this->app->instance(WalletModuleContract::class, $wallet);
        $this->app->forgetInstance(FuneralAssistanceService::class);
        $service = app(FuneralAssistanceService::class);

        $requested = $service->requestDisbursement($context['collection_id'], $context['manager_id'], $context['customer_id']);
        $this->assertSame('awaiting_approval', $requested['status']);
        $this->assertSame(2000, (int) $requested['amount_minor']);
        try {
            $service->approveDisbursement($context['collection_id'], $context['manager_id']);
            $this->fail('The requester must not approve their own payout.');
        } catch (ValidationException) {
            $this->assertSame('awaiting_approval', DB::connection('community_services')->table('community_services.funeral_disbursements')->where('collection_id', $context['collection_id'])->value('status'));
        }
        $paid = $service->approveDisbursement($context['collection_id'], $context['reviewer_id']);
        $this->assertSame('paid', $paid['status']);
        $this->assertSame($journalId, $paid['ledger_journal_id']);
        $this->assertNotEmpty($paid['receipt_reference']);
        $this->assertSame('paid', $service->aggregateReport($context['collection_id'], $context['manager_id'])['payout_status']);
        $this->assertSame(1, DB::connection('community_services')->table('community_services.funeral_audit_events')
            ->where('resource_id', $paid['id'])->where('action', 'disbursement.paid')->count());
        $this->assertSame(0, DB::connection('community_services')->table('community_services.funeral_audit_events')
            ->where('resource_id', $paid['id'])->where('action', 'disbursement.failed')->count());
    }

    public function test_local_bank_transfer_uses_verified_separate_bank_beneficiary_and_independent_approval(): void
    {
        [$service, $context] = $this->approvedCollection();
        config(['payment.mock_bank.local_funeral_ledger_enabled' => true]);
        $bankBeneficiary = PayoutBeneficiaryModel::create([
            'id' => (string) Uuid::uuid7(), 'organisation_id' => $context['organisation_id'],
            'account_type' => 'bank_account', 'account_number' => 'SYNTHETIC-POC-ACCOUNT',
            'bank_name' => 'Local Demo Bank', 'account_holder_name' => 'Bereaved Household POC',
            'currency_code' => 'BWP', 'status' => 'verified', 'verified_at' => now(),
            'verification_reference' => 'POC-VERIFIED', 'created_by' => $context['manager_id'],
        ]);
        $service->activateCollection($context['collection_id'], $context['reviewer_id']);
        $obligation = $this->obligation($context['collection_id']);
        DB::connection('community_services')->table('community_services.funeral_payment_receipts')->insert([
            'id' => (string) Uuid::uuid7(), 'obligation_id' => $obligation->id, 'payment_intent_id' => (string) Uuid::uuid7(),
            'gross_amount_minor' => 2000, 'fee_amount_minor' => 0, 'currency_code' => 'BWP', 'domain_status' => 'confirmed',
            'correlation_id' => 'POC-BANK-PAYOUT-RECEIPT', 'confirmed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $service->closeCollection($context['collection_id'], $context['manager_id']);

        $journalId = (string) Uuid::uuid7();
        $ledger = \Mockery::mock(LedgerModuleContract::class);
        $ledger->shouldReceive('getBalance')->once()->andReturn(2000);
        $ledger->shouldReceive('postEntry')->once()->with(\Mockery::on(fn (array $entry): bool =>
            count($entry['lines']) === 2
            && str_contains($entry['description'], 'bank_transfer')
            && $entry['lines'][1]['direction'] === 'credit'
        ))->andReturn($journalId);
        $ledger->shouldReceive('findPostedJournalEvidence')->once()->andReturnUsing(fn (string $key): PostedJournalEvidence =>
            new PostedJournalEvidence($journalId, 'posted', 'debit', 'bank-transfer-ref', $key, 'BWP', []));
        $this->app->instance(LedgerModuleContract::class, $ledger);
        $this->app->forgetInstance(FuneralAssistanceService::class);
        $service = app(FuneralAssistanceService::class);

        $requested = $service->requestDisbursement($context['collection_id'], $context['manager_id'], $context['customer_id'], 'bank_transfer', $bankBeneficiary->id);
        $this->assertSame('bank_transfer', $requested['destination_type']);
        $this->assertSame($bankBeneficiary->id, $requested['beneficiary_id']);
        $this->assertSame('awaiting_approval', $requested['status']);
        $paid = $service->approveDisbursement($context['collection_id'], $context['reviewer_id']);
        $this->assertSame('paid', $paid['status']);
        $this->assertSame('bank_transfer', $paid['destination_type']);
        $this->assertSame($bankBeneficiary->id, $paid['beneficiary_id']);
        $this->assertStringStartsWith('MOCK-BANK-FUNERAL-', $paid['provider_reference']);
        $this->assertNotEmpty($paid['receipt_reference']);
        $this->assertSame($journalId, $paid['ledger_journal_id']);
        $this->assertSame('paid', $service->aggregateReport($context['collection_id'], $context['manager_id'])['payout_status']);
    }

    public function test_offline_contribution_is_audited_reviewed_and_reported_separately_from_ledger_funds(): void
    {
        [$service, $context] = $this->approvedCollection();
        $service->activateCollection($context['collection_id'], $context['reviewer_id']);
        $record = $service->recordOfflineContribution(
            $context['collection_id'], $context['household_id'], 2000, 'CASH-RECEIPT-001', 'signed-receipt-001', null, $context['manager_id'],
        );
        $this->assertSame('pending_review', $record['status']);
        $this->assertSame('offline', $service->transactionHistory($context['collection_id'], $context['manager_id'])[0]['channel']);
        $pending = $service->aggregateReport($context['collection_id'], $context['manager_id']);
        $this->assertSame(1, $pending['pending_offline_contribution_count']);
        $this->assertSame(0, $pending['offline_gross_minor']);

        $confirmed = $service->reviewOfflineContribution($record['id'], 'confirmed', null, $context['reviewer_id']);
        $this->assertSame('confirmed', $confirmed['status']);
        $this->assertSame('confirmed', $this->obligation($context['collection_id'])->status);
        $report = $service->aggregateReport($context['collection_id'], $context['manager_id']);
        $this->assertSame(2000, $report['offline_gross_minor']);
        $this->assertSame(1, $report['offline_contribution_count']);
        $this->assertSame(0, $report['digital_payout_available_minor']);
        $this->assertSame(1, DB::connection('community_services')->table('community_services.funeral_audit_events')
            ->where('resource_id', $record['id'])->where('action', 'offline_contribution.confirmed')->count());
    }

    public function test_transaction_history_classifies_failed_cancelled_full_partial_and_reversed_payments(): void
    {
        [$service, $context] = $this->approvedCollection();
        $service->activateCollection($context['collection_id'], $context['reviewer_id']);
        $obligation = $this->obligation($context['collection_id']);
        $expected = [];

        foreach (['failed', 'cancelled', 'refunded', 'partially_refunded', 'reversed'] as $state) {
            if (in_array($state, ['failed', 'cancelled'], true)) {
                $intentId = (string) Uuid::uuid7();
                DB::connection('community_services')->table('payment.payment_intents')->insert([
                    'id' => $intentId, 'reference' => 'FUNERAL-'.strtoupper(substr(str_replace('-', '', $intentId), -8)),
                    'purpose_type' => 'funeral_contribution', 'purpose_reference' => $obligation->id,
                    'organisation_id' => $context['organisation_id'], 'payer_actor_id' => $context['customer_id'],
                    'currency_code' => 'BWP', 'amount_minor' => 2000, 'status' => $state,
                    'idempotency_key' => 'history-'.$intentId, 'correlation_id' => (string) Uuid::uuid7(), 'metadata' => '{}',
                    'expires_at' => now()->addHour(), 'created_at' => now(), 'updated_at' => now(),
                ]);
                $expected[$intentId] = $state;
                continue;
            }
            $event = $this->confirmedPayment($obligation->id, $context['organisation_id'], $context['customer_id']);
            $intentId = (string) $event['payment_intent_id'];
            $attemptId = (string) $event['payment_attempt_id'];
            DB::connection('community_services')->table('community_services.funeral_payment_receipts')->insert([
                'id' => (string) Uuid::uuid7(), 'obligation_id' => $obligation->id, 'payment_intent_id' => $intentId,
                'gross_amount_minor' => 2000, 'fee_amount_minor' => 0, 'currency_code' => 'BWP', 'domain_status' => 'confirmed',
                'correlation_id' => 'HISTORY-'.$state, 'confirmed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            if ($state === 'refunded' || $state === 'partially_refunded') {
                DB::connection('payment')->table('payment.payment_intents')->where('id', $intentId)->update(['status' => $state]);
                DB::connection('payment')->table('payment.payment_refunds')->insert([
                    'id' => (string) Uuid::uuid7(), 'payment_intent_id' => $intentId, 'payment_attempt_id' => $attemptId,
                    'amount_minor' => $state === 'refunded' ? 2000 : 500, 'status' => 'succeeded',
                    'idempotency_key' => 'funeral-history-'.$intentId, 'requested_by' => $context['manager_id'],
                    'requested_at' => now(), 'confirmed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            if ($state === 'reversed') {
                DB::connection('payment')->table('payment.payment_dispute_cases')->insert([
                    'id' => (string) Uuid::uuid7(), 'payment_attempt_id' => $attemptId,
                    'provider_code' => 'reversal-test', 'provider_dispute_reference' => 'REV-'.$intentId,
                    'case_type' => 'reversal', 'status' => 'closed_reversed', 'disputed_amount_minor' => 2000,
                    'currency_code' => 'BWP', 'correlation_id' => 'REV-'.$intentId, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            $expected[$intentId] = $state;
        }

        $rows = $service->transactionHistory($context['collection_id'], $context['manager_id']);
        $actual = collect($rows)->keyBy('payment_intent_id');
        foreach ($expected as $intentId => $state) {
            $this->assertSame($state, $actual->get($intentId)['status'] ?? null, "Payment intent $intentId should be classified as $state. History: ".json_encode($rows));
        }
    }

    public function test_unaccounted_or_mismatched_payment_event_cannot_fulfil(): void
    {
        [$service, $context] = $this->approvedCollection();
        $service->activateCollection($context['collection_id'], $context['reviewer_id']);
        $obligation = $this->obligation($context['collection_id']);
        $event = $this->confirmedPayment($obligation->id, $context['organisation_id'], $context['customer_id']);
        $event['organisation_id'] = (string) Uuid::uuid7();

        try {
            $service->recordPaymentConfirmation($event);
            $this->fail('Mismatched organisation should be rejected.');
        } catch (\RuntimeException) {
            $this->assertSame(0, DB::connection('community_services')->table('community_services.funeral_payment_receipts')->where('obligation_id', $obligation->id)->count());
            $this->assertSame('pending', $this->obligation($context['collection_id'])->fulfilment_status);
        }
    }

    /** @return array{0:FuneralAssistanceService,1:array<string,string>} */
    private function approvedCollection(): array
    {
        $manager = $this->actor('ADMIN');
        $reviewer = $this->actor('ADMIN');
        $customer = $this->actor('CUSTOMER');
        $organisationId = (string) Uuid::uuid7();
        $beneficiary = PayoutBeneficiaryModel::create([
            'id' => (string) Uuid::uuid7(), 'organisation_id' => $organisationId,
            'account_type' => 'bank_account', 'account_number' => 'TEST-ONLY-ENCRYPTED',
            'account_holder_name' => 'Private Test Beneficiary', 'currency_code' => 'BWP',
            'status' => 'verified', 'verified_at' => now(), 'verification_reference' => 'TEST-VERIFY',
            'created_by' => $manager->id,
        ]);
        $service = app(FuneralAssistanceService::class);
        $community = $service->createCommunity($organisationId, 'Test Community '.substr((string) Uuid::uuid7(), -8), $manager->id);
        $service->addCommunityStaff($community['id'], $reviewer->id, 'reviewer', $manager->id);
        $household = $service->createHousehold($community['id'], 'HOUSEHOLD-'.substr((string) Uuid::uuid7(), -8), $manager->id);
        $service->reviewHousehold($household['id'], 'eligible', null, $reviewer->id);
        $rep = $service->addRepresentative($household['id'], $customer->id, 'restricted-evidence-test-only', $manager->id);
        $service->verifyRepresentative($household['id'], $rep['id'], $reviewer->id);
        $collection = $service->createCollection($community['id'], $beneficiary->id, $household['id'], 'restricted-request-test-only', $manager->id);
        $service->approveCollection($collection['id'], $reviewer->id);

        return [$service, ['collection_id' => $collection['id'], 'community_id' => $community['id'],
            'household_id' => $household['id'],
            'organisation_id' => $organisationId, 'manager_id' => $manager->id,
            'reviewer_id' => $reviewer->id, 'customer_id' => $customer->id]];
    }

    private function obligation(string $collectionId): object
    {
        return DB::connection('community_services')->table('community_services.funeral_obligations')->where('collection_id', $collectionId)->first();
    }

    private function actor(string $type): object
    {
        $id = (string) Uuid::uuid7();
        DB::connection('identity')->table('identity.users')->insert([
            'id' => $id, 'email' => 'funeral-'.str_replace('-', '', $id).'@test.local',
            'mobile_number' => '+9'.(string) random_int(100000000, 999999999),
            'status' => 'active', 'actor_type' => $type, 'default_role_id' => null,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return (object) ['id' => $id, 'actor_type' => $type];
    }

    /** @return array<string, int|string> */
    private function confirmedPayment(string $obligationId, string $organisationId, string $payerId): array
    {
        $intentId = (string) Uuid::uuid7();
        $attemptId = (string) Uuid::uuid7();
        $correlationId = (string) Uuid::uuid7();
        $providerId = (string) Uuid::uuid7();
        $accountId = (string) Uuid::uuid7();
        $providerCode = 'funeral_test_'.str_replace('-', '', $providerId);
        DB::connection('payment')->table('payment.payment_providers')->insert([
            'id' => $providerId, 'code' => $providerCode, 'display_name' => 'P24 test only',
            'adapter_identifier' => 'test_only', 'adapter_version' => '1.0.0',
            'environment' => 'mock', 'is_enabled' => false, 'is_suspended' => false,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::connection('payment')->table('payment.payment_provider_accounts')->insert([
            'id' => $accountId, 'provider_id' => $providerId,
            'merchant_account_reference' => 'P24-TEST-ONLY',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::connection('payment')->table('payment.payment_intents')->insert([
            'id' => $intentId, 'reference' => 'FUNERAL-TEST-'.substr($intentId, -8),
            'purpose_type' => 'funeral_contribution', 'purpose_reference' => $obligationId,
            'organisation_id' => $organisationId, 'payer_actor_id' => $payerId,
            'currency_code' => 'BWP', 'amount_minor' => 2000, 'status' => 'succeeded',
            'accounting_status' => 'ledger_posted', 'fulfilment_status' => 'pending',
            'version' => 1, 'idempotency_key' => 'intent-'.$intentId,
            'correlation_id' => $correlationId, 'metadata' => '{}',
            'expires_at' => now()->addHour(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::connection('payment')->table('payment.payment_attempts')->insert([
            'id' => $attemptId, 'payment_intent_id' => $intentId,
            'provider_code' => $providerCode, 'provider_account_id' => $accountId,
            'status' => 'succeeded', 'idempotency_key' => 'attempt-'.$intentId,
            'operation_id' => (string) Uuid::uuid7(), 'fee_minor' => 0,
            'initiated_at' => now(),
            'confirmed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return ['purpose_type' => 'funeral_contribution', 'purpose_reference' => $obligationId,
            'payment_intent_id' => $intentId, 'payment_attempt_id' => $attemptId,
            'organisation_id' => $organisationId, 'payer_actor_id' => $payerId,
            'amount_minor' => 2000, 'currency_code' => 'BWP', 'fee_minor' => 0,
            'correlation_id' => $correlationId, 'occurred_at' => now()->toIso8601String()];
    }
}
