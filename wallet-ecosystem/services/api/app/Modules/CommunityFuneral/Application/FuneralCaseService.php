<?php

declare(strict_types=1);

namespace App\Modules\CommunityFuneral\Application;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use App\Modules\CommunityFuneral\Application\Jobs\DispatchFuneralCaseNotice;
use App\Modules\Ledger\Domain\Contracts\LedgerModuleContract;
use App\Modules\Wallet\Domain\Contracts\WalletModuleContract;
use App\Modules\Payment\Infrastructure\Models\PayoutBeneficiaryModel;
use App\Modules\Payment\Domain\Enums\PayoutBeneficiaryStatus;
use App\Modules\CommunityFuneral\Domain\Contracts\OrganisationMembershipVerifier;
use App\Modules\CommunityFuneral\Domain\Permissions\FuneralCasePermissions;
use App\Modules\Identity\Domain\Contracts\IdentityModuleContract;
use Ramsey\Uuid\Uuid;

final class FuneralCaseService
{
    private const SYSTEM_ACTOR = '00000000-0000-0000-0000-000000000000';

    public function __construct(private readonly LedgerModuleContract $ledger, private readonly WalletModuleContract $wallet, private readonly OrganisationMembershipVerifier $organisationMembership, private readonly IdentityModuleContract $identity) {}

    private function db() { return DB::connection('community_services'); }

    public function closeExpiredCases(): int
    {
        $ids = $this->db()->table('community_services.funeral_cases')->where('status', 'open_for_contributions')
            ->whereNotNull('contribution_deadline')->where('contribution_deadline', '<=', now())->pluck('id');
        $closed = 0;
        foreach ($ids as $id) {
            $didClose = $this->db()->transaction(function () use ($id): bool {
                $case = $this->db()->table('community_services.funeral_cases')->where('id', $id)->lockForUpdate()->first();
                if ($case === null || $case->status !== 'open_for_contributions' || $case->contribution_deadline === null || now()->lt($case->contribution_deadline)) return false;
                $this->db()->table('community_services.funeral_cases')->where('id', $id)->update(['status' => 'closed', 'closed_at' => now(), 'updated_at' => now()]);
                $this->audit((string) $id, (int) $case->version, self::SYSTEM_ACTOR, 'deadline_closed', 'open_for_contributions', 'closed');
                return true;
            });
            if ($didClose) $closed++;
        }
        return $closed;
    }

    /** @return list<array<string,mixed>> */
    public function publicCases(string $actorId): array
    {
        $this->assertActiveCustomer($actorId);
        $identity = DB::connection('identity');
        $city = $identity->table('identity.user_addresses')
            ->where('user_id', $actorId)->whereNotNull('verified_at')->value('city_id');
        if (! $city) return [];
        $organisationIds = $this->db()->table('community_services.funeral_organisation_memberships as membership')
            ->join('community_services.funeral_organisations as organisation', 'organisation.id', '=', 'membership.organisation_id')
            ->where('membership.user_id', $actorId)->where('membership.membership_type', 'member')->where('membership.status', 'active')
            ->where('organisation.status', 'active')->pluck('membership.organisation_id');
        if ($organisationIds->isEmpty()) return [];
        return $this->db()->table('community_services.funeral_cases as c')
            ->join('community_services.funeral_communities as m', 'm.id', '=', 'c.community_id')
            ->where('m.city_id', $city)->where('m.status', 'active')->whereIn('m.organisation_id', $organisationIds)
            ->where('c.status', 'open_for_contributions')->whereNotNull('c.published_at')
            ->where(function ($query): void {
                $query->where('c.is_demo', true)->orWhere(function ($recipient): void {
                    $recipient->whereNotNull('c.payout_recipient_actor_id')->whereColumn('c.payout_recipient_approved_version', 'c.payout_recipient_version');
                });
            })
            ->where(function ($q): void { $q->whereNull('c.contribution_deadline')->orWhere('c.contribution_deadline', '>', now()); })
            ->orderByDesc('c.published_at')->get([
                'c.id','c.community_id','m.display_name as community_name','c.summary','c.public_description',
                'c.target_amount_minor','c.currency_code','c.contribution_deadline','c.created_at','m.organisation_id','c.is_demo',
            ])->map(function ($row): array {
                if (! (bool) ($row->is_demo ?? false)) $this->reconcileCasePayments((string) $row->id);
                return [...(array) $row, ...$this->contributionTotals((string) $row->id)];
            })->all();
    }

    /** @return array<string,mixed> */
    public function publicCase(string $caseId, string $actorId): array
    {
        $case = collect($this->publicCases($actorId))->firstWhere('id', $caseId);
        abort_if($case === null, 404, 'Funeral Assistance case is not available for your verified community.');
        return $case;
    }

    /** @return array<string,mixed> */
    public function create(string $communityId, string $actorId, ?string $applicantId, ?string $beneficiaryId,
        string $summary, string $description, string $evidence, string $familyContact, bool $consent,
        ?int $target, string $currency, ?string $deadline, bool $separateReview, bool $demoWorkflow = false): array
    {
        if ($demoWorkflow) $this->assertDemoWorkflowAllowed($actorId);
        if (! $consent) throw ValidationException::withMessages(['consent' => 'Consent is required before family information can be shared.']);
        $community = $this->db()->table('community_services.funeral_communities')->where('id', $communityId)->where('status','active')->first();
        abort_if($community === null, 404);
        $type = strtoupper((string) DB::connection('identity')->table('identity.users')->where('id',$actorId)->value('actor_type'));
        $isCustomerSelf = $type === 'CUSTOMER' && ($applicantId === null || $applicantId === $actorId);
        if ($isCustomerSelf) {
            $this->assertCityEligible($actorId, (string) $community->city_id, (string) $community->organisation_id);
        } else {
            abort_unless($type === 'ADMIN' || $type === 'AGENT', 403, 'Only a customer, authorized Agent, or Admin can submit a case.');
            $staff = $this->db()->table('community_services.funeral_community_staff')->where('community_id',$communityId)->where('actor_id',$actorId)->where('status','active')->exists();
            abort_unless($type === 'ADMIN' || $staff, 403, 'Agent is not assigned to this community.');
            abort_unless($applicantId !== null,422,'Assisted intake requires a customer applicant.');
            $this->assertCityEligible($applicantId,(string)$community->city_id,(string)$community->organisation_id);
        }
        $id = (string) Str::uuid(); $now = now();
        $this->db()->table('community_services.funeral_cases')->insert([
            'id'=>$id,'community_id'=>$communityId,'status'=>'submitted','summary'=>$summary,'public_description'=>$description,
            'family_contact_encrypted'=>Crypt::encryptString($familyContact),'applicant_actor_id'=>$applicantId ?: $actorId,
            'beneficiary_actor_id'=>$beneficiaryId ?: $applicantId ?: $actorId,'submitted_by_operator_id'=>$actorId,'evidence_reference'=>$evidence,
            'consent_at'=>$now,'target_amount_minor'=>$target,'currency_code'=>$currency,'contribution_deadline'=>$deadline,
            'approval_workflow'=>$demoWorkflow?'admin_demo':($separateReview?'separate_review':'standard'),'is_demo'=>$demoWorkflow,'version'=>1,'submitted_version'=>1,
            'created_by'=>$actorId,'created_at'=>$now,'updated_at'=>$now,
        ]);
        $this->audit($id,1,$actorId,'submitted',null,'submitted');
        return $this->adminCase($id);
    }

    /** @return array<string,mixed> */
    public function decide(string $caseId, string $actorId, string $action, ?string $reason): array
    {
        return $this->db()->transaction(function () use ($caseId,$actorId,$action,$reason): array {
            $case=$this->db()->table('community_services.funeral_cases')->where('id',$caseId)->lockForUpdate()->first();
            abort_if($case===null,404);
            if ((bool) ($case->is_demo ?? false)) $this->assertDemoWorkflowAllowed($actorId);
            else $this->assertCommunityStaff((string)$case->community_id,$actorId);
            if (in_array($action,['return','reject'],true) && trim((string)$reason)==='') throw ValidationException::withMessages(['reason'=>'A reason is required.']);
            $from=(string)$case->status; $updates=['updated_at'=>now(),'decision_reason'=>$reason];
            if ($action==='forward') {
                abort_unless($case->status==='submitted' && $case->approval_workflow==='separate_review' && $case->created_by!==$actorId,409,'Only a separately reviewed case can be forwarded.');
                $updates += ['status'=>'under_review','reviewer_id'=>$actorId,'reviewed_version'=>$case->version];
                $to='under_review';
            } elseif ($action==='approve') {
                $standardDirect = in_array($case->approval_workflow, ['standard', 'admin_demo'], true) && $case->status === 'submitted';
                abort_unless(($standardDirect || $case->status==='under_review') && ((bool) ($case->is_demo ?? false) || $case->created_by!==$actorId),409,'Independent approval is required.');
                if ($case->approval_workflow==='separate_review') abort_unless($case->status==='under_review' && $case->reviewer_id && $case->reviewer_id!==$actorId && $case->reviewer_id!==$case->created_by,409,'Submitter, reviewer, and approver must be distinct.');
                $updates += ['status'=>'approved','approver_id'=>$actorId,'approved_version'=>$case->version]; $to='approved';
            } elseif ($action==='return') {
                abort_unless(in_array($case->status,['submitted','under_review'],true) && $case->created_by!==$actorId,409,'This case cannot be returned by this actor.');
                $updates['status']='returned_for_changes'; $to='returned_for_changes';
            } elseif ($action==='reject') {
                abort_unless(in_array($case->status,['submitted','under_review'],true) && $case->created_by!==$actorId,409,'This case cannot be rejected by this actor.');
                $updates['status']='rejected'; $to='rejected';
            } elseif ($action==='publish') {
                abort_unless($case->status==='approved' && (int)$case->approved_version===(int)$case->version,409,'Only the approved case version can be published.');
                abort_unless((bool) ($case->is_demo ?? false) || ($case->payout_recipient_actor_id && $case->payout_recipient_approved_version === $case->payout_recipient_version),409,'An independently verified payout recipient and destination are required before contributions can open.');
                $updates += ['status'=>'open_for_contributions','published_at'=>now()]; $to='open_for_contributions';
            } elseif ($action==='close') {
                abort_unless($case->status==='open_for_contributions',409,'Case is not open for contributions.');
                $updates += ['status'=>'closed','closed_at'=>now()]; $to='closed';
            } else throw ValidationException::withMessages(['action'=>'Unsupported case decision.']);
            $this->db()->table('community_services.funeral_cases')->where('id',$caseId)->update($updates);
            $this->audit($caseId,(int)$case->version,$actorId,$action,$from,$to,$reason);
            if($action==='publish'){
                $cityId=$this->db()->table('community_services.funeral_communities')->where('id',$case->community_id)->value('city_id');
                $organisationId=(string)$this->db()->table('community_services.funeral_communities')->where('id',$case->community_id)->value('organisation_id');
                $memberIds=$this->db()->table('community_services.funeral_organisation_memberships as membership')
                    ->join('community_services.funeral_organisations as organisation','organisation.id','=','membership.organisation_id')
                    ->where('membership.organisation_id',$organisationId)->where('membership.membership_type','member')->where('membership.status','active')->where('organisation.status','active')->pluck('membership.user_id');
                $recipients=DB::connection('identity')->table('identity.user_addresses as address')->join('identity.users as user','user.id','=','address.user_id')
                    ->whereIn('user.id',$memberIds)->where('address.city_id',$cityId)->whereNotNull('address.verified_at')->where('user.actor_type','CUSTOMER')->where('user.status','active')->pluck('user.id');
                foreach($recipients as $recipient){$this->db()->table('community_services.funeral_case_notification_deliveries')->insertOrIgnore(['id'=>(string)Str::uuid(),'case_id'=>$caseId,'recipient_actor_id'=>$recipient,'status'=>'pending','attempts'=>0,'created_at'=>now(),'updated_at'=>now()]);}
                $this->db()->afterCommit(function()use($caseId):void{$ids=$this->db()->table('community_services.funeral_case_notification_deliveries')->where('case_id',$caseId)->where('status','pending')->pluck('id');foreach($ids as $id)DispatchFuneralCaseNotice::dispatch((string)$id);});
            }
            return $this->adminCase($caseId);
        });
    }

    /** @return array<string,mixed> */
    public function reserveContribution(string $caseId,string $actorId,int $amount,string $idempotencyKey): array
    {
        $this->publicCase($caseId,$actorId);
        abort_unless(! (bool) $this->db()->table('community_services.funeral_cases')->where('id', $caseId)->value('is_demo'), 409,
            'Contributions are disabled for local demo Funeral Assistance cases.');
        abort_unless($amount>0,422,'Contribution amount must be greater than zero.');
        $existing=$this->db()->table('community_services.funeral_case_contributions')->where('contributor_actor_id',$actorId)->where('idempotency_key',$idempotencyKey)->first();
        if ($existing) {
            abort_unless($existing->case_id===$caseId && (int)$existing->amount_minor===$amount,409,'Idempotency key was already used for a different contribution.');
            return (array)$existing;
        }
        $id=(string)Str::uuid();$currency=(string)$this->db()->table('community_services.funeral_cases')->where('id',$caseId)->value('currency_code');
        $this->db()->table('community_services.funeral_case_contributions')->insertOrIgnore(['id'=>$id,'case_id'=>$caseId,'contributor_actor_id'=>$actorId,'amount_minor'=>$amount,'currency_code'=>$currency,'status'=>'pending','idempotency_key'=>$idempotencyKey,'created_at'=>now(),'updated_at'=>now()]);
        $contribution = $this->db()->table('community_services.funeral_case_contributions')->where('contributor_actor_id',$actorId)->where('idempotency_key',$idempotencyKey)->first();
        abort_if($contribution === null, 500, 'Contribution could not be reserved.');
        abort_unless($contribution->case_id === $caseId && (int)$contribution->amount_minor === $amount, 409, 'Idempotency key was already used for a different contribution.');
        return (array)$contribution;
    }

    public function recordPaymentConfirmation(array $payload): void
    {
        $row=$this->db()->table('community_services.funeral_case_contributions')->where('id',$payload['purpose_reference']??'')->first();
        if (!$row) return;
        $this->db()->transaction(function () use($row,$payload):void {
            $this->db()->table('community_services.funeral_case_contributions')->where('id',$row->id)->where('status','pending')->update(['status'=>'confirmed','payment_intent_id'=>$payload['payment_intent_id'],'updated_at'=>now()]);
            $this->db()->table('community_services.funeral_case_contributions')->where('id',$row->id)->whereNull('payment_intent_id')->update(['payment_intent_id'=>$payload['payment_intent_id'],'updated_at'=>now()]);
        });
    }

    /** @return list<array<string,mixed>> */
    public function myCases(string $actorId): array
    {
        return $this->db()->table('community_services.funeral_cases')->where('applicant_actor_id',$actorId)->orderByDesc('created_at')->get()->map(function($case):array {$row=(array)$case;unset($row['family_contact_encrypted'],$row['payout_recipient_actor_id'],$row['payout_recipient_authority_basis'],$row['payout_destination_type'],$row['payout_destination_reference'],$row['payout_recipient_version'],$row['payout_recipient_approved_version'],$row['payout_recipient_approved_by'],$row['payout_recipient_approved_at']);$payout=$this->db()->table('community_services.funeral_case_payouts')->where('case_id',$case->id)->first(['status']);$row['payout_status']=$this->customerPayoutStatus($payout?->status);return $row;})->all();
    }

    /** @return list<array<string,mixed>> */
    public function operatorCases(string $actorId):array
    {
        return $this->db()->table('community_services.funeral_cases')->where('submitted_by_operator_id',$actorId)->orderByDesc('created_at')->get()->map(function($case):array{$row=(array)$case;$row['family_contact']=$row['family_contact_encrypted']?Crypt::decryptString($row['family_contact_encrypted']):null;unset($row['family_contact_encrypted'],$row['payout_recipient_actor_id'],$row['payout_recipient_authority_basis'],$row['payout_destination_type'],$row['payout_destination_reference'],$row['payout_recipient_version'],$row['payout_recipient_approved_version'],$row['payout_recipient_approved_by'],$row['payout_recipient_approved_at']);$payout=$this->db()->table('community_services.funeral_case_payouts')->where('case_id',$case->id)->first(['status']);$row['payout_status']=$this->customerPayoutStatus($payout?->status);return $row;})->all();
    }

    /** @param array<string,mixed> $data @return array<string,mixed> */
    public function resubmit(string $caseId,string $actorId,array $data):array
    {
        return $this->db()->transaction(function()use($caseId,$actorId,$data):array{
            $case=$this->db()->table('community_services.funeral_cases')->where('id',$caseId)->lockForUpdate()->first();abort_if(!$case,404);
            abort_unless($case->status==='returned_for_changes' && ($case->submitted_by_operator_id===$actorId||$case->applicant_actor_id===$actorId),403,'Only the case applicant or submitting operator can correct a returned case.');
            abort_unless((bool)($data['consent']??false),422,'Current consent is required before resubmission.');
            $version=(int)$case->version+1;$now=now();
            $this->db()->table('community_services.funeral_cases')->where('id',$caseId)->update(['summary'=>$data['summary'],'public_description'=>$data['public_description'],'family_contact_encrypted'=>Crypt::encryptString($data['family_contact']),'evidence_reference'=>$data['evidence_reference'],'consent_at'=>$now,'target_amount_minor'=>$data['target_amount_minor']??$case->target_amount_minor,'contribution_deadline'=>$data['contribution_deadline']??$case->contribution_deadline,'version'=>$version,'submitted_version'=>$version,'reviewed_version'=>null,'approved_version'=>null,'reviewer_id'=>null,'approver_id'=>null,'status'=>'submitted','decision_reason'=>null,'updated_at'=>$now]);
            $this->audit($caseId,$version,$actorId,'resubmitted','returned_for_changes','submitted');return $this->myCases($actorId)[0]??$this->adminCase($caseId);
        });
    }

    /** @return array<string,mixed> */
    public function locationEligibility(string $actorId):array
    {
        $row=DB::connection('identity')->table('identity.user_addresses')->where('user_id',$actorId)->first(['city_id','verified_at','verification_method']);
        return ['eligible_location_configured'=>$row!==null,'location_verified'=>$row?->verified_at!==null,'city_id'=>$row?->city_id,
            'message'=>$row===null?'Add a City/Town to your profile.':($row->verified_at===null?'Your City/Town is awaiting Admin verification.':null)];
    }

    /** @return list<array<string,mixed>> */
    public function eligibleCommunities(string $actorId):array
    {
        $identity = DB::connection('identity');
        $address=$identity->table('identity.user_addresses')->where('user_id',$actorId)->whereNotNull('verified_at')->first(['city_id']);
        if(!$address)return [];
        $organisationIds = $this->db()->table('community_services.funeral_organisation_memberships as membership')
            ->join('community_services.funeral_organisations as organisation', 'organisation.id', '=', 'membership.organisation_id')
            ->where('membership.user_id', $actorId)->where('membership.membership_type', 'member')->where('membership.status', 'active')
            ->where('organisation.status', 'active')->pluck('membership.organisation_id');
        if ($organisationIds->isEmpty()) return [];
        return $this->db()->table('community_services.funeral_communities')->where('city_id',$address->city_id)->where('status','active')->whereIn('organisation_id',$organisationIds)->orderBy('display_name')->get(['id','display_name','city_id'])->map(fn($row):array=>(array)$row)->all();
    }

    /** @return list<array<string,mixed>> */
    public function myContributions(string $actorId):array
    {
        return $this->db()->table('community_services.funeral_case_contributions as p')
            ->join('community_services.funeral_cases as c','c.id','=','p.case_id')
            ->join('community_services.funeral_communities as m','m.id','=','c.community_id')
            ->where('p.contributor_actor_id',$actorId)->orderByDesc('p.created_at')
            ->get(['p.id','p.case_id','p.amount_minor','p.currency_code','p.status','p.payment_intent_id','p.receipt_id','p.created_at','c.summary','m.display_name as community_name'])
            ->map(fn($row):array=>(array)$row)->all();
    }

    /** @return list<array<string,mixed>> */
    public function communityCases(string $communityId,string $actorId):array
    {
        $this->assertCommunityStaff($communityId,$actorId);
        $rows=$this->db()->table('community_services.funeral_cases')->where('community_id',$communityId)->orderByDesc('created_at')->get();
        return $rows->map(function($case):array{if(! (bool)($case->is_demo??false))$this->reconcileCasePayments((string)$case->id);$row=(array)$case;$row['family_contact']=$row['family_contact_encrypted']?Crypt::decryptString($row['family_contact_encrypted']):null;unset($row['family_contact_encrypted']);$row['audit_history']=$this->caseHistory((string)$case->id);$row['payout']=$this->db()->table('community_services.funeral_case_payouts')->where('case_id',$case->id)->first();$row['latest_payout_reconciliation']=$this->db()->table('community_services.funeral_case_reconciliations')->where('case_id',$case->id)->orderByDesc('created_at')->first();$row['payout_hold_resolution']=$this->db()->table('community_services.funeral_case_payout_hold_resolutions')->where('case_id',$case->id)->orderByDesc('created_at')->first();$row['payout_destination_masked']=$this->maskedCaseDestination($row);return array_merge($row,$this->contributionTotals((string)$case->id));})->all();
    }

    /** @return array<string,mixed> */
    public function verifySettlementAndComplete(string $caseId,string $actorId,string $reference,string $evidenceReference):array
    {
        $this->assertNotDemoFinancialAction($caseId);
        return $this->db()->transaction(function()use($caseId,$actorId,$reference,$evidenceReference):array{
            $this->reconcileCasePayments($caseId);
            $case=$this->db()->table('community_services.funeral_cases')->where('id',$caseId)->lockForUpdate()->first();abort_if(!$case,404);
            $admin=DB::connection('identity')->table('identity.admin_users')->where('identity_user_id',$actorId)->where('status','active')->exists();
            abort_unless($admin,403,'Active Admin account is required to verify external settlement.');
            $this->assertCommunityStaff((string)$case->community_id,$actorId);
            abort_unless($case->status==='closed',409,'Only a closed case can be completed.');
            $totals = $this->contributionTotals($caseId);
            abort_unless($totals['pending_contribution_count'] === 0 && $totals['pending_refund_count'] === 0,409,'Pending contributions and refunds must be reconciled before completion.');
            $payout = $this->db()->table('community_services.funeral_case_payouts')->where('case_id',$caseId)->lockForUpdate()->first();
            abort_unless($payout && $payout->status === 'approved' && $payout->prepared_by !== $actorId && (int)$payout->recipient_version === (int)$case->payout_recipient_approved_version,409,'An approved, current case payout prepared by another Admin is required before recording external settlement.');
            abort_unless($case->payout_recipient_version === $case->payout_recipient_approved_version && trim($reference) !== '' && trim($evidenceReference) !== '',409,'Recipient approval or settlement evidence is missing or stale.');
            $reconciliation=$this->reconcileCasePayout($caseId,$actorId);
            $this->assertPayoutReconciliationUnchanged($payout,$reconciliation);
            $from=(string)$case->status;$now=now();
            $this->db()->table('community_services.funeral_case_payouts')->where('id',$payout->id)->update(['status'=>'settled','settlement_reference'=>$reference,'settlement_evidence_reference'=>trim($evidenceReference),'settled_by'=>$actorId,'settled_at'=>$now,'updated_at'=>$now]);
            $this->db()->table('community_services.funeral_cases')->where('id',$caseId)->update(['status'=>'completed','settlement_reference'=>$reference,'settlement_verified_by'=>$actorId,'settlement_verified_at'=>$now,'updated_at'=>$now]);
            $this->audit($caseId,(int)$case->version,$actorId,'settlement_verified',$from,'completed',$reference);
            return $this->adminCase($caseId);
        });
    }

    /** Verify a case-specific recipient and destination; every change creates a new approval version. */
    public function approvePayoutRecipient(string $caseId, string $actorId, string $recipientActorId, string $authorityBasis, string $destinationType, ?string $beneficiaryId = null): array
    {
        return $this->db()->transaction(function () use ($caseId,$actorId,$recipientActorId,$authorityBasis,$destinationType,$beneficiaryId): array {
            $case=$this->db()->table('community_services.funeral_cases')->where('id',$caseId)->lockForUpdate()->first(); abort_if(!$case,404);
            $this->assertCommunityStaff((string)$case->community_id,$actorId);
            abort_unless($actorId !== $case->created_by,403,'The case submitter cannot verify its payout recipient.');
            abort_unless(trim($authorityBasis)!=='',422,'Record the case-specific basis for the recipient’s authority.');
            abort_unless(in_array($destinationType,['wallet','bank_transfer'],true),422,'Unsupported payout destination.');
            $activeCustomer=DB::connection('identity')->table('identity.customer_users as account')->join('identity.users as user','user.id','=','account.identity_user_id')->where('account.identity_user_id',$recipientActorId)->where('account.status','active')->where('user.status','active')->exists();
            $kycVerified=DB::connection('kyc')->table('kyc.kyc_cases')->where('user_id',$recipientActorId)->where('status','approved')->where(fn($q)=>$q->whereNull('expires_at')->orWhere('expires_at','>',now()))->exists();
            $verifiedRepresentative=$this->db()->table('community_services.funeral_representatives as representative')->join('community_services.funeral_households as household','household.id','=','representative.household_id')->where('household.community_id',$case->community_id)->where('representative.actor_id',$recipientActorId)->where('representative.status','verified')->exists();
            abort_unless($activeCustomer && ($kycVerified || $verifiedRepresentative),422,'Recipient must have an active customer account and verified identity or a verified household representative record.');
            if ($destinationType === 'bank_transfer') {
                $destination=PayoutBeneficiaryModel::query()->where('id',$beneficiaryId)->first();
                abort_unless($destination && $destination->status === PayoutBeneficiaryStatus::Verified
                    && $destination->organisation_id === (string)$this->db()->table('community_services.funeral_communities')->where('id',$case->community_id)->value('organisation_id')
                    && strtoupper($destination->currency_code) === strtoupper($case->currency_code),422,'Choose a verified organisation destination in the case currency.');
                $destinationReference=$destination->id;
            } else {
                abort_unless($this->wallet->findPrimaryWalletId($recipientActorId)!==null,422,'Recipient has no active OleKard wallet destination.');
                $destinationReference=null;
            }
            $version=(int)$case->payout_recipient_version+1;
            $this->db()->table('community_services.funeral_cases')->where('id',$caseId)->update([
                'payout_recipient_actor_id'=>$recipientActorId,'payout_recipient_authority_basis'=>trim($authorityBasis),
                'payout_destination_type'=>$destinationType,'payout_destination_reference'=>$destinationReference,
                'payout_recipient_version'=>$version,'payout_recipient_approved_version'=>$version,
                'payout_recipient_approved_by'=>$actorId,'payout_recipient_approved_at'=>now(),'updated_at'=>now(),
            ]);
            $this->db()->table('community_services.funeral_case_payouts')->where('case_id',$caseId)->whereIn('status',['awaiting_approval','prepared'])->update(['status'=>'invalidated','decision_reason'=>'Recipient or destination approval was superseded.','updated_at'=>now()]);
            $this->audit($caseId,(int)$case->version,$actorId,'payout_recipient_approved',(string)$case->status,(string)$case->status,'Recipient authority and destination version '.$version.' approved.');
            return $this->adminCase($caseId);
        });
    }

    /** Calculate a case-only reconciliation snapshot from confirmed payment, refund, reversal and fee records. */
    public function reconcileCasePayout(string $caseId,string $actorId): array
    {
        $this->assertNotDemoFinancialAction($caseId);
        $case=$this->db()->table('community_services.funeral_cases')->where('id',$caseId)->first(); abort_if(!$case,404);
        $this->assertCommunityStaff((string)$case->community_id,$actorId);
        $this->reconcileCasePayments($caseId);
        $rows=$this->db()->table('community_services.funeral_case_contributions')->where('case_id',$caseId)->get(['id','amount_minor','fee_amount_minor','refunded_amount_minor','payment_intent_id','status']);
        $intentIds=$rows->pluck('payment_intent_id')->filter()->values();
        $attempts=$intentIds->isEmpty()?collect():DB::connection('payment')->table('payment.payment_attempts')->whereIn('payment_intent_id',$intentIds)->where('status','succeeded')->pluck('id');
        $reversals=$attempts->isEmpty()?0:(int)DB::connection('payment')->table('payment.payment_dispute_cases')->whereIn('payment_attempt_id',$attempts)->where('case_type','reversal')->where('status','closed_reversed')->sum('disputed_amount_minor');
        $confirmed=$refunds=$fees=$unresolved=0;
        foreach($rows as $row){ if($row->status==='confirmed'||$row->status==='refunded'){ $confirmed+=(int)$row->amount_minor; $refunds+=(int)$row->refunded_amount_minor; $fees+=(int)$row->fee_amount_minor; } elseif($row->status==='pending') $unresolved++; }
        $pendingRefunds=(int)$this->contributionTotals($caseId)['pending_refund_count']; $unresolved += $pendingRefunds;
        $settled=(int)$this->db()->table('community_services.funeral_case_payouts')->where('case_id',$caseId)->where('status','settled')->sum('amount_minor');
        $reserved=(int)$this->db()->table('community_services.funeral_case_payouts')->where('case_id',$caseId)->whereIn('status',['awaiting_approval','prepared','approved','processing','unknown'])->sum('amount_minor');
        $available=max(0,$confirmed-$refunds-$reversals-$fees-$settled-$reserved);
        $id=(string)Str::uuid(); $status=$case->payout_hold_reason?'held':($unresolved>0?'unresolved':($available>0?'reconciled':'no_funds'));
        $this->db()->table('community_services.funeral_case_reconciliations')->insert(['id'=>$id,'case_id'=>$caseId,'currency_code'=>$case->currency_code,'confirmed_minor'=>$confirmed,'refunds_minor'=>$refunds,'reversals_minor'=>$reversals,'fees_minor'=>$fees,'settled_minor'=>$settled,'reserved_minor'=>$reserved,'available_minor'=>$available,'unresolved_count'=>$unresolved,'status'=>$status,'created_by'=>$actorId,'created_at'=>now()]);
        $snapshot=['id'=>$id,'case_id'=>$caseId,'currency_code'=>$case->currency_code,'confirmed_minor'=>$confirmed,'refunds_minor'=>$refunds,'reversals_minor'=>$reversals,'fees_minor'=>$fees,'settled_minor'=>$settled,'reserved_minor'=>$reserved,'available_minor'=>$available,'unresolved_count'=>$unresolved,'status'=>$status,'payout_hold_reason'=>$case->payout_hold_reason];
        $this->audit($caseId,(int)$case->version,$actorId,'payout_reconciled',(string)$case->status,(string)$case->status,'Reconciliation '.$id.' status '.$status.'.');
        return $snapshot;
    }

    public function prepareCasePayout(string $caseId,string $actorId,string $idempotencyKey): array
    {
        $this->assertNotDemoFinancialAction($caseId);
        return $this->db()->transaction(function()use($caseId,$actorId,$idempotencyKey):array{
            $case=$this->db()->table('community_services.funeral_cases')->where('id',$caseId)->lockForUpdate()->first();abort_if(!$case,404);$this->assertCommunityStaff((string)$case->community_id,$actorId);
            abort_unless($case->status==='closed',409,'Close contributions before preparing a payout.');
            abort_unless($case->payout_recipient_actor_id && $case->payout_recipient_approved_version===$case->payout_recipient_version,409,'A current approved recipient and destination are required.');
            $this->assertCurrentApprovedDestination($case);
            $existing=$this->db()->table('community_services.funeral_case_payouts')->where('case_id',$caseId)->first();
            if($existing && in_array($existing->status,['awaiting_approval','prepared','processing','unknown','settled','test_settled'],true)) return (array)$existing;
            abort_unless($actorId!==$case->payout_recipient_approved_by,403,'Recipient verifier cannot prepare the payout.');
            $recon=$this->reconcileCasePayout($caseId,$actorId);
            abort_unless($recon['status']==='reconciled' && $recon['available_minor']>0,409,'Payout is held or has no positive reconciled available balance.');
            abort_unless((int)$recon['unresolved_count']===0,409,'Resolve pending payments or refunds before payout.');
            abort_unless($this->ledger->getBalance($this->caseLedgerAccountRef($caseId,(string)$case->currency_code)) >= (int)$recon['available_minor'],409,'Case-specific ledger custody is below the reconciled payout amount.');
            $id=(string)Str::uuid();$now=now();
            $this->db()->table('community_services.funeral_case_payouts')->insert(['id'=>$id,'case_id'=>$caseId,'reconciliation_id'=>$recon['id'],'amount_minor'=>$recon['available_minor'],'currency_code'=>$case->currency_code,'recipient_actor_id'=>$case->payout_recipient_actor_id,'destination_type'=>$case->payout_destination_type,'destination_reference'=>$case->payout_destination_reference,'recipient_version'=>$case->payout_recipient_version,'status'=>'awaiting_approval','prepared_by'=>$actorId,'idempotency_key'=>$idempotencyKey,'created_at'=>$now,'updated_at'=>$now]);
            $this->audit($caseId,(int)$case->version,$actorId,'payout_prepared','closed','closed','Prepared payout '.$id.' for reconciliation '.$recon['id'].'.');
            return (array)$this->db()->table('community_services.funeral_case_payouts')->where('id',$id)->first();
        });
    }

    /** Local fake ledger release deliberately ends in test_settled, never live settled/completed. */
    public function approveCasePayout(string $caseId,string $actorId): array
    {
        $this->assertNotDemoFinancialAction($caseId);
        return $this->db()->transaction(function()use($caseId,$actorId):array{
            $case=$this->db()->table('community_services.funeral_cases')->where('id',$caseId)->lockForUpdate()->first();abort_if(!$case,404);$this->assertCommunityStaff((string)$case->community_id,$actorId);
            $payout=$this->db()->table('community_services.funeral_case_payouts')->where('case_id',$caseId)->lockForUpdate()->first();abort_if(!$payout,404);
            if($payout->status==='test_settled') return (array)$payout;
            abort_unless($payout->status==='awaiting_approval' && $payout->prepared_by!==$actorId,409,'A different authorised Admin must approve this prepared payout.');
            $admin=DB::connection('identity')->table('identity.admin_users')->where('identity_user_id',$actorId)->where('status','active')->exists();abort_unless($admin,403,'An active Admin account is required to approve payout.');
            abort_unless($payout->recipient_version===$case->payout_recipient_approved_version && $payout->recipient_actor_id===$case->payout_recipient_actor_id,409,'Payout recipient changed; prepare a new payout.');
            abort_unless($payout->destination_type===$case->payout_destination_type && $payout->destination_reference===$case->payout_destination_reference,409,'Payout destination changed; prepare a new payout.');
            $this->assertCurrentApprovedDestination($case);
            $recon=$this->reconcileCasePayout($caseId,$actorId);
            $currentNet=(int)$recon['confirmed_minor']-(int)$recon['refunds_minor']-(int)$recon['reversals_minor']-(int)$recon['fees_minor']-(int)$recon['settled_minor'];
            $this->assertPayoutReconciliationUnchanged($payout,$recon);
            abort_unless(in_array($recon['status'],['reconciled','no_funds'],true) && (int)$recon['unresolved_count']===0 && $currentNet===(int)$payout->amount_minor,409,'Case balance changed after preparation; reconcile and prepare again.');
            $source=$this->caseLedgerAccountRef($caseId,(string)$case->currency_code);
            abort_unless($this->ledger->getBalance($source)>=(int)$payout->amount_minor,409,'Case-specific ledger custody does not contain the reconciled funds.');
            if (!(app()->environment('local','testing') && config('payment.mock_bank.local_funeral_ledger_enabled')===true)) {
                $this->db()->table('community_services.funeral_case_payouts')->where('id',$payout->id)->update(['status'=>'approved','approved_by'=>$actorId,'approved_at'=>now(),'updated_at'=>now()]);
                $this->audit($caseId,(int)$case->version,$actorId,'payout_release_approved','closed','closed','Admin approved external release; record the provider or bank confirmation before completing this case.');
                return (array)$this->db()->table('community_services.funeral_case_payouts')->where('id',$payout->id)->first();
            }
            $lines=[['ledger_account_reference'=>$source,'direction'=>'debit','amount'=>(int)$payout->amount_minor]];
            if($payout->destination_type==='wallet'){$walletId=$this->wallet->findPrimaryWalletId((string)$payout->recipient_actor_id);$walletRef=$walletId?$this->wallet->getPocketLedgerAccountRef($walletId,(string)$payout->currency_code):null;abort_unless($walletRef,409,'Recipient wallet destination is unavailable.');$lines[]=['ledger_account_reference'=>$walletRef,'direction'=>'credit','amount'=>(int)$payout->amount_minor];}
            else{$dest=(string)Uuid::uuid5(Uuid::NAMESPACE_URL,'olekard.local/mock-bank/funeral-case-test-clearing/'.$payout->destination_reference.'/'.$payout->currency_code);$this->ledger->registerAccount($dest,'asset',(string)$payout->currency_code,(string)$payout->destination_reference,'system_float');$lines[]=['ledger_account_reference'=>$dest,'direction'=>'credit','amount'=>(int)$payout->amount_minor];}
            $key='funeral:case-payout:test:'.$payout->id;$journal=$this->ledger->postEntry(['idempotency_key'=>$key,'entry_type'=>'debit','currency_code'=>(string)$payout->currency_code,'transaction_reference'=>(string)$payout->id,'correlation_id'=>(string)$payout->id,'actor_id'=>$actorId,'description'=>'TEST ONLY Funeral Assistance case payout; no external transfer.','lines'=>$lines]);
            $evidence=$this->ledger->findPostedJournalEvidence($key);abort_unless($evidence && $evidence->journalId===$journal && $evidence->status==='posted' && $evidence->currencyCode===$payout->currency_code,503,'Test ledger evidence could not be verified.');
            $ref='TEST-ONLY-'.strtoupper(substr(str_replace('-','',(string)$payout->id),0,16));
            $this->db()->table('community_services.funeral_case_payouts')->where('id',$payout->id)->update(['status'=>'test_settled','approved_by'=>$actorId,'approved_at'=>now(),'settlement_reference'=>$ref,'ledger_journal_id'=>$journal,'updated_at'=>now()]);
            $this->audit($caseId,(int)$case->version,$actorId,'payout_test_adapter_posted','closed','closed','Test-only ledger posting '.$ref.'; this is not live settlement.');
            return (array)$this->db()->table('community_services.funeral_case_payouts')->where('id',$payout->id)->first();
        });
    }

    public function requestPayoutHoldResolution(string $caseId,string $actorId,int $amount,string $evidenceReference,string $idempotencyKey):array
    {
        $this->assertNotDemoFinancialAction($caseId);
        return $this->db()->transaction(function()use($caseId,$actorId,$amount,$evidenceReference,$idempotencyKey):array{
            $case=$this->db()->table('community_services.funeral_cases')->where('id',$caseId)->lockForUpdate()->first();abort_if(!$case,404);$this->assertCommunityStaff((string)$case->community_id,$actorId);
            $admin=DB::connection('identity')->table('identity.admin_users')->where('identity_user_id',$actorId)->where('status','active')->exists();abort_unless($admin,403,'An active Admin account is required to resolve a historical custody hold.');
            abort_unless($case->payout_hold_reason && $amount>0 && trim($evidenceReference)!=='',422,'A positive attributed amount and verification evidence are required.');
            $recon=$this->reconcileCasePayout($caseId,$actorId);$missingAmount=max(0,(int)$recon['available_minor']-$this->ledger->getBalance($this->caseLedgerAccountRef($caseId,(string)$case->currency_code)));abort_unless($amount===$missingAmount && $amount>0,409,'Attribution amount must exactly match the historical funds missing from case-specific ledger custody.');
            $org=(string)$this->db()->table('community_services.funeral_communities')->where('id',$case->community_id)->value('organisation_id');$source=(string)Uuid::uuid5(Uuid::NAMESPACE_URL,'olekard.local/mock-bank/funeral-contribution-suspense/'.$org.'/'.$case->currency_code);
            abort_unless($this->ledger->getBalance($source)>=$amount,409,'Shared legacy suspense does not contain the claimed amount.');
            $existing=$this->db()->table('community_services.funeral_case_payout_hold_resolutions')->where('idempotency_key',$idempotencyKey)->first();if($existing)return (array)$existing;
            $id=(string)Str::uuid();$this->db()->table('community_services.funeral_case_payout_hold_resolutions')->insert(['id'=>$id,'case_id'=>$caseId,'amount_minor'=>$amount,'currency_code'=>$case->currency_code,'evidence_reference'=>trim($evidenceReference),'requested_by'=>$actorId,'status'=>'awaiting_approval','idempotency_key'=>$idempotencyKey,'created_at'=>now(),'updated_at'=>now()]);
            $this->audit($caseId,(int)$case->version,$actorId,'payout_hold_resolution_requested','closed','closed','Historical shared custody attribution requested against evidence '.$evidenceReference.'.');return (array)$this->db()->table('community_services.funeral_case_payout_hold_resolutions')->where('id',$id)->first();
        });
    }

    public function approvePayoutHoldResolution(string $caseId,string $actorId):array
    {
        $this->assertNotDemoFinancialAction($caseId);
        return $this->db()->transaction(function()use($caseId,$actorId):array{
            $case=$this->db()->table('community_services.funeral_cases')->where('id',$caseId)->lockForUpdate()->first();abort_if(!$case,404);$this->assertCommunityStaff((string)$case->community_id,$actorId);
            $admin=DB::connection('identity')->table('identity.admin_users')->where('identity_user_id',$actorId)->where('status','active')->exists();abort_unless($admin,403,'An active Admin account is required.');
            $resolution=$this->db()->table('community_services.funeral_case_payout_hold_resolutions')->where('case_id',$caseId)->where('status','awaiting_approval')->lockForUpdate()->first();abort_if(!$resolution,404);
            abort_unless($resolution->requested_by!==$actorId && $case->payout_hold_reason,409,'A different Admin must approve an active custody hold resolution.');
            $recon=$this->reconcileCasePayout($caseId,$actorId);abort_unless((int)$resolution->amount_minor<=(int)$recon['available_minor'],409,'Case attribution changed; prepare a new hold resolution.');
            $org=(string)$this->db()->table('community_services.funeral_communities')->where('id',$case->community_id)->value('organisation_id');$source=(string)Uuid::uuid5(Uuid::NAMESPACE_URL,'olekard.local/mock-bank/funeral-contribution-suspense/'.$org.'/'.$case->currency_code);$target=(string)Uuid::uuid5(Uuid::NAMESPACE_URL,'olekard.local/mock-bank/funeral-case-suspense/'.$caseId.'/'.$case->currency_code);
            abort_unless($this->ledger->getBalance($source)>=(int)$resolution->amount_minor,409,'Legacy suspense balance changed; attribution cannot be posted.');
            $this->ledger->registerAccount($target,'liability',(string)$case->currency_code,$caseId,'system_suspense');$key='funeral:case-hold-resolution:'.$resolution->id;
            $journal=$this->ledger->postEntry(['idempotency_key'=>$key,'entry_type'=>'debit','currency_code'=>(string)$case->currency_code,'transaction_reference'=>(string)$resolution->id,'correlation_id'=>(string)$resolution->id,'actor_id'=>$actorId,'description'=>'Admin-approved attribution of historical Funeral Assistance case contributions from legacy shared suspense.','lines'=>[['ledger_account_reference'=>$source,'direction'=>'debit','amount'=>(int)$resolution->amount_minor],['ledger_account_reference'=>$target,'direction'=>'credit','amount'=>(int)$resolution->amount_minor]]]);
            $evidence=$this->ledger->findPostedJournalEvidence($key);abort_unless($evidence&&$evidence->journalId===$journal&&$evidence->status==='posted'&&$evidence->currencyCode===$case->currency_code,503,'Ledger attribution evidence could not be verified.');
            $this->db()->table('community_services.funeral_case_payout_hold_resolutions')->where('id',$resolution->id)->update(['status'=>'posted','approved_by'=>$actorId,'ledger_journal_id'=>$journal,'updated_at'=>now()]);$this->db()->table('community_services.funeral_cases')->where('id',$caseId)->update(['payout_hold_reason'=>null,'updated_at'=>now()]);
            $this->audit($caseId,(int)$case->version,$actorId,'payout_hold_resolution_posted','closed','closed','Attributed historical funds using verified ledger journal '.$journal.'.');return (array)$this->db()->table('community_services.funeral_case_payout_hold_resolutions')->where('id',$resolution->id)->first();
        });
    }

    /** @return array<string,mixed> */
    public function adminCase(string $id): array
    {
        $this->reconcileCasePayments($id);
        $case=$this->db()->table('community_services.funeral_cases as c')->join('community_services.funeral_communities as m','m.id','=','c.community_id')->where('c.id',$id)->first(['c.*','m.display_name as community_name']);
        abort_if(!$case,404);$row=(array)$case;
        $row['family_contact']=$row['family_contact_encrypted']?Crypt::decryptString($row['family_contact_encrypted']):null;unset($row['family_contact_encrypted']);
        $row['audit_history'] = $this->caseHistory($id);
        $row['payout']=$this->db()->table('community_services.funeral_case_payouts')->where('case_id',$id)->first();
        $row['latest_payout_reconciliation']=$this->db()->table('community_services.funeral_case_reconciliations')->where('case_id',$id)->orderByDesc('created_at')->first();
        $row['payout_hold_resolution']=$this->db()->table('community_services.funeral_case_payout_hold_resolutions')->where('case_id',$id)->orderByDesc('created_at')->first();
        $row['payout_destination_masked']=$this->maskedCaseDestination($row);
        return array_merge($row,$this->contributionTotals($id));
    }

    private function maskedCaseDestination(array $case): ?string
    {
        if (($case['payout_destination_type'] ?? null) === 'wallet') return 'OleKard wallet';
        if (($case['payout_destination_type'] ?? null) !== 'bank_transfer' || empty($case['payout_destination_reference'])) return null;
        $beneficiary=PayoutBeneficiaryModel::query()->where('id',$case['payout_destination_reference'])->first();
        if (!$beneficiary) return 'Verified bank destination';
        $number=(string)$beneficiary->account_number;
        return trim(($beneficiary->bank_name ? $beneficiary->bank_name.' · ' : '').$beneficiary->account_holder_name.' · ••••'.substr($number,-4));
    }

    private function assertPayoutReconciliationUnchanged(object $payout,array $current):void
    {
        $approved=$this->db()->table('community_services.funeral_case_reconciliations')->where('id',$payout->reconciliation_id)->first();
        abort_unless($approved && $approved->currency_code===$current['currency_code'] && (int)$approved->available_minor===(int)$payout->amount_minor && (int)$approved->unresolved_count===0,409,'Approved payout reconciliation is missing or no longer eligible.');
        foreach(['confirmed_minor','refunds_minor','reversals_minor','fees_minor','settled_minor'] as $field){abort_unless((int)$approved->{$field}===(int)$current[$field],409,'Case funds changed after payout preparation. Reconcile and prepare a new payout.');}
        abort_unless((int)$current['unresolved_count']===0,409,'Unresolved case payment exceptions block payout settlement.');
    }

    private function customerPayoutStatus(?string $status): ?string
    {
        if ($status === null) return null;
        if ($status === 'settled') return 'settled';
        if (in_array($status,['failed','reversed','manual_review','unknown'],true)) return 'settlement_follow_up';
        return 'settlement_pending';
    }

    private function caseLedgerAccountRef(string $caseId,string $currencyCode):string
    {
        return (string)Uuid::uuid5(Uuid::NAMESPACE_URL,'olekard.local/mock-bank/funeral-case-suspense/'.$caseId.'/'.strtoupper($currencyCode));
    }

    private function assertCurrentApprovedDestination(object $case): void
    {
        $active=DB::connection('identity')->table('identity.customer_users as account')->join('identity.users as user','user.id','=','account.identity_user_id')->where('account.identity_user_id',$case->payout_recipient_actor_id)->where('account.status','active')->where('user.status','active')->exists();
        abort_unless($active,409,'Approved payout recipient account is no longer active. Reverify recipient details.');
        if($case->payout_destination_type==='wallet'){
            abort_unless($this->wallet->findPrimaryWalletId((string)$case->payout_recipient_actor_id)!==null,409,'Approved wallet destination is no longer available. Reverify the recipient.');
            return;
        }
        $destination=PayoutBeneficiaryModel::query()->where('id',$case->payout_destination_reference)->first();
        $organisation=(string)$this->db()->table('community_services.funeral_communities')->where('id',$case->community_id)->value('organisation_id');
        abort_unless($destination && $destination->status===PayoutBeneficiaryStatus::Verified && $destination->organisation_id===$organisation && strtoupper($destination->currency_code)===strtoupper($case->currency_code),409,'Approved bank destination is no longer verified for this organisation and currency. Reverify recipient details.');
    }

    private function reconcileCasePayments(string $caseId):void
    {
        $rows = $this->db()->table('community_services.funeral_case_contributions')
            ->where('case_id', $caseId)->whereIn('status', ['pending', 'confirmed', 'refunded'])->get(['id']);
        if ($rows->isEmpty()) return;
        $intents = DB::connection('payment')->table('payment.payment_intents')
            ->where('purpose_type', 'funeral_case_contribution')->whereIn('purpose_reference', $rows->pluck('id'))
            ->get(['id', 'purpose_reference', 'status', 'fee_quote_minor'])->keyBy('purpose_reference');
        if ($intents->isEmpty()) return;
        $refunds = DB::connection('payment')->table('payment.payment_refunds')
            ->whereIn('payment_intent_id', $intents->pluck('id'))
            ->selectRaw("payment_intent_id, COALESCE(SUM(amount_minor) FILTER (WHERE status IN ('confirmed','succeeded')), 0) AS confirmed_minor, COALESCE(SUM(amount_minor) FILTER (WHERE status IN ('requested','pending_approval','processing','submitted','pending','unknown')), 0) AS pending_minor, COUNT(*) FILTER (WHERE status IN ('requested','pending_approval','processing','submitted','pending','unknown')) AS pending_count")
            ->groupBy('payment_intent_id')->get()->keyBy('payment_intent_id');
        foreach ($rows as $row) {
            $intent = $intents->get($row->id);
            if ($intent === null) continue;
            $paymentStatus = strtolower((string) $intent->status);
            $patch = ['payment_intent_id' => $intent->id, 'fee_amount_minor' => (int) $intent->fee_quote_minor, 'updated_at' => now()];
            if ($paymentStatus === 'succeeded') $patch['status'] = 'confirmed';
            elseif (in_array($paymentStatus, ['failed','cancelled','canceled','expired'], true) && $row->status === 'pending') $patch['status'] = 'failed';
            $refund = $refunds->get($intent->id);
            if ($refund !== null && (int) $refund->confirmed_minor > 0) {
                $amount = (int) $this->db()->table('community_services.funeral_case_contributions')->where('id', $row->id)->value('amount_minor');
                $refunded = min($amount, (int) $refund->confirmed_minor);
                $patch['refunded_amount_minor'] = $refunded;
                if (isset($patch['status']) && $patch['status'] !== 'failed') {
                    if ($refunded >= $amount) $patch['status'] = 'refunded';
                    else $patch['status'] = 'confirmed';
                }
            }
            $this->db()->table('community_services.funeral_case_contributions')->where('id', $row->id)->update($patch);
        }
    }
    /** @return array<string,int> */
    private function contributionTotals(string $caseId):array
    {
        $rows=$this->db()->table('community_services.funeral_case_contributions')->where('case_id',$caseId)->get(['status','amount_minor','fee_amount_minor','refunded_amount_minor','payment_intent_id']);
        $intentIds=$rows->pluck('payment_intent_id')->filter()->values();
        $refunds=$intentIds->isEmpty()?null:DB::connection('payment')->table('payment.payment_refunds')->whereIn('payment_intent_id',$intentIds)
            ->selectRaw("COALESCE(SUM(amount_minor) FILTER (WHERE status IN ('requested','pending_approval','processing','submitted','pending','unknown')),0) AS pending_amount, COUNT(*) FILTER (WHERE status IN ('requested','pending_approval','processing','submitted','pending','unknown')) AS pending_count")
            ->first();
        $totals=['confirmed_amount_minor'=>0,'pending_amount_minor'=>0,'failed_amount_minor'=>0,'refunded_amount_minor'=>0,'fee_amount_minor'=>0,'pending_refund_amount_minor'=>(int)($refunds->pending_amount??0),'pending_refund_count'=>(int)($refunds->pending_count??0),'confirmed_contribution_count'=>0,'pending_contribution_count'=>0,'failed_contribution_count'=>0,'refunded_contribution_count'=>0];
        foreach($rows as $row){$status=(string)$row->status;$amount=(int)$row->amount_minor;$refund=min($amount,(int)$row->refunded_amount_minor);if(in_array($status,['confirmed','refunded'],true)){$totals['fee_amount_minor']+=(int)$row->fee_amount_minor;$totals['refunded_amount_minor']+=$refund;if($refund>0)$totals['refunded_contribution_count']++;if($status==='confirmed'){$totals['confirmed_amount_minor']+=$amount-$refund;$totals['confirmed_contribution_count']++;}}if($status==='pending'){$totals['pending_amount_minor']+=$amount;$totals['pending_contribution_count']++;}if($status==='failed'){$totals['failed_amount_minor']+=$amount;$totals['failed_contribution_count']++;}}
        return $totals;
    }
    private function confirmedTotal(string $caseId): int { return $this->contributionTotals($caseId)['confirmed_amount_minor']; }
    private function caseHistory(string $caseId): array { return $this->db()->table('community_services.funeral_case_audit_events')->where('case_id',$caseId)->orderBy('created_at')->get(['case_version','actor_id','action','from_status','to_status','reason','created_at'])->map(fn($event):array=>(array)$event)->all(); }
    private function assertCityEligible(string $actorId,string $cityId,string $organisationId): void
    {
        $this->assertActiveCustomer($actorId);
        $identity = DB::connection('identity');
        $address = $identity->table('identity.user_addresses')
            ->where('user_id', $actorId)->whereNotNull('verified_at')->first();
        abort_unless($address && $address->city_id === $cityId, 403, 'A verified address in this community city is required.');
        $member = $this->db()->table('community_services.funeral_organisation_memberships as membership')
            ->join('community_services.funeral_organisations as organisation', 'organisation.id', '=', 'membership.organisation_id')
            ->where('membership.user_id', $actorId)->where('membership.organisation_id', $organisationId)
            ->where('membership.status', 'active')->where('organisation.status', 'active')->exists();
        abort_unless($member, 403, 'Active Funeral Assistance community membership is required for this organisation.');
    }
    private function assertActiveCustomer(string $actorId): void
    {
        $active = DB::connection('identity')->table('identity.customer_users as account')
            ->join('identity.users as user', 'user.id', '=', 'account.identity_user_id')
            ->where('account.identity_user_id', $actorId)->where('account.status', 'active')
            ->where('user.status', 'active')->where('user.actor_type', 'CUSTOMER')->exists();
        abort_unless($active, 403, 'An active customer account is required for community access.');
    }

    private function assertDemoWorkflowAllowed(string $actorId): void
    {
        $isAdmin = strtoupper((string) DB::connection('identity')->table('identity.users')->where('id', $actorId)->value('actor_type')) === 'ADMIN';
        abort_unless(app()->environment(['local', 'testing']) && $isAdmin
            && $this->identity->hasPermission($actorId, FuneralCasePermissions::DEMO_WORKFLOW_MANAGE), 403,
            'The local demo Funeral Assistance workflow is unavailable or the Admin is not authorized.');
    }

    private function assertNotDemoFinancialAction(string $caseId): void
    {
        abort_unless(! (bool) $this->db()->table('community_services.funeral_cases')->where('id', $caseId)->value('is_demo'), 409,
            'Payout, disbursement, and settlement actions are disabled for local demo Funeral Assistance cases.');
    }
    private function assertCommunityStaff(string $communityId,string $actorId): void
    {
        $community=$this->db()->table('community_services.funeral_communities')->where('id',$communityId)->first();abort_if(!$community,404);
        $admin=DB::connection('identity')->table('identity.admin_users')->where('identity_user_id',$actorId)->where('status','active')->exists();
        if($admin){$this->organisationMembership->assertActiveStaffAffiliation($actorId,(string)$community->organisation_id);return;}
        $assigned=$this->db()->table('community_services.funeral_community_staff')->where('community_id',$communityId)->where('actor_id',$actorId)->where('status','active')->whereIn('role',['reviewer','manager'])->exists();
        abort_unless($assigned,403,'An active Admin affiliated with this organisation or an assigned community reviewer is required.');
    }
    private function audit(string $caseId,int $version,string $actor,string $action,?string $from,string $to,?string $reason=null):void { $this->db()->table('community_services.funeral_case_audit_events')->insert(['id'=>(string)Str::uuid(),'case_id'=>$caseId,'case_version'=>$version,'actor_id'=>$actor,'action'=>$action,'from_status'=>$from,'to_status'=>$to,'reason'=>$reason,'created_at'=>now()]); }
}
