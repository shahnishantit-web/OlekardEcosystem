<?php

declare(strict_types=1);

namespace App\Modules\CommunityFuneral\Http\Controllers;

use App\Modules\CommunityFuneral\Application\FuneralAssistanceService;
use App\Modules\CommunityFuneral\Application\FuneralCaseService;
use App\Modules\CommunityFuneral\Application\FuneralFeatureReadiness;
use App\Modules\CommunityFuneral\Http\Requests\AddRepresentativeRequest;
use App\Modules\CommunityFuneral\Http\Requests\AddStaffRequest;
use App\Modules\CommunityFuneral\Http\Requests\CarryForwardRequest;
use App\Modules\CommunityFuneral\Http\Requests\ChangeBeneficiaryRequest;
use App\Modules\CommunityFuneral\Http\Requests\CreateCollectionRequest;
use App\Modules\CommunityFuneral\Http\Requests\CreateCommunityRequest;
use App\Modules\CommunityFuneral\Http\Requests\CreateHouseholdRequest;
use App\Modules\CommunityFuneral\Http\Requests\ClaimHouseholdInvitationRequest;
use App\Modules\CommunityFuneral\Http\Requests\ReviewHouseholdRequest;
use App\Modules\CommunityFuneral\Http\Requests\RecordOfflineContributionRequest;
use App\Modules\CommunityFuneral\Http\Requests\RequestFuneralDisbursement;
use App\Modules\CommunityFuneral\Http\Requests\RequestOfflineDisbursement;
use App\Modules\CommunityFuneral\Http\Resources\FuneralCollectionResource;
use App\Modules\CommunityFuneral\Http\Resources\FuneralCommunityResource;
use App\Modules\CommunityFuneral\Http\Resources\FuneralObligationResource;
use App\Modules\CommunityFuneral\Http\Resources\FuneralReportResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class FuneralAssistanceController
{
    public function __construct(
        private readonly FuneralAssistanceService $service,
        private readonly FuneralCaseService $cases,
        private readonly FuneralFeatureReadiness $readiness,
    ) {}

    public function readiness(): JsonResponse
    {
        $enabled = $this->readiness->isEnabled();

        return response()->json(['success' => true, 'data' => [
            'enabled' => $enabled,
            'code' => $enabled ? null : 'FUNERAL_ASSISTANCE_PREREQUISITES_UNRESOLVED',
            'message' => $enabled ? null : 'Funeral Assistance is unavailable pending tenant scope and shared payout readiness.',
        ]]);
    }

    public function organisations(Request $request): JsonResponse
    {
        $actorId = $this->actor($request);
        $rows = DB::connection('community_services')->table('community_services.funeral_organisation_memberships as membership')
            ->join('community_services.funeral_organisations as organisation', 'organisation.id', '=', 'membership.organisation_id')
            ->where('membership.user_id', $actorId)->where('membership.status', 'active')
            ->where('organisation.status', 'active')
            ->orderBy('organisation.display_name')
            ->get(['organisation.id', 'organisation.display_name as name']);

        return response()->json(['success' => true, 'data' => $rows]);
    }

    public function communities(Request $request): JsonResponse
    {
        $actorId = $this->actor($request);
        $rows = DB::connection('community_services')->table('community_services.funeral_communities as community')
            ->leftJoin('community_services.funeral_community_staff as staff', function ($join) use ($actorId): void {
                $join->on('staff.community_id', '=', 'community.id')->where('staff.actor_id', '=', $actorId)->where('staff.status', '=', 'active');
            })
            ->where(function ($query) use ($actorId): void {
                $query->where('community.created_by', $actorId)->orWhereNotNull('staff.id');
            })
            ->orderByDesc('community.created_at')
            ->get([
                'community.id', 'community.organisation_id', 'community.display_name', 'community.status',
                'community.city_id', 'community.policy_version', 'community.created_by', 'community.created_at',
            ]);
        $organisationNames = DB::connection('community_services')->table('community_services.funeral_organisations')
            ->whereIn('id', $rows->pluck('organisation_id'))->pluck('display_name', 'id');
        $rows = $rows->map(fn (object $row): array => array_merge((array) $row, [
            'organisation_name' => (string) ($organisationNames[$row->organisation_id] ?? 'Organisation'),
        ]));

        return response()->json(['success' => true, 'data' => $rows]);
    }

    public function workspace(Request $request, string $communityId): JsonResponse
    {
        $community = $this->accessibleCommunity($communityId, $this->actor($request));
        $db = DB::connection('community_services');
        $staff = $db->table('community_services.funeral_community_staff as staff')
            ->where('staff.community_id', $communityId)->where('staff.status', 'active')
            ->orderBy('staff.role')->get([
                'staff.id', 'staff.actor_id', 'staff.role', 'staff.status',
            ]);
        $households = $db->table('community_services.funeral_households as household')
            ->where('household.community_id', $communityId)->orderByDesc('household.created_at')
            ->get([
                'household.id', 'household.private_reference', 'household.status', 'household.exemption_reference',
                'household.reviewed_by', 'household.reviewed_at', 'household.created_by', 'household.created_at',
                'household.contact_phone_encrypted', 'household.contact_consent_at',
            ]);
        $representatives = $db->table('community_services.funeral_representatives as representative')
            ->join('community_services.funeral_households as household', 'household.id', '=', 'representative.household_id')
            ->where('household.community_id', $communityId)
            ->get([
                'representative.id', 'representative.household_id', 'representative.actor_id', 'representative.status',
                'representative.evidence_reference', 'representative.verified_by', 'representative.verified_at',
                'representative.verification_method',
            ])->groupBy('household_id');
        $collections = $db->table('community_services.funeral_collections as collection')
            ->leftJoin('community_services.funeral_closures as closure', 'closure.collection_id', '=', 'collection.id')
            ->where('collection.community_id', $communityId)->orderByDesc('collection.created_at')
            ->get([
                'collection.id', 'collection.status', 'collection.beneficiary_id',
                'collection.target_household_id',
                'collection.purpose', 'collection.evidence_reference', 'collection.amount_minor', 'collection.currency_code', 'collection.terms_version',
                'collection.created_by', 'collection.reviewed_by', 'collection.reviewed_at', 'collection.opened_at', 'collection.closed_at',
                'closure.net_support_minor', 'closure.unresolved_liability_count', 'closure.carry_forward_reference',
                'closure.carry_forward_requested_by', 'closure.carry_forward_approved_by', 'closure.payout_status', 'closure.settlement_status',
            ]);
        $payouts = $db->table('community_services.funeral_disbursements')->whereIn('collection_id', $collections->pluck('id'))
            ->get(['id', 'collection_id', 'beneficiary_id', 'recipient_actor_id', 'destination_type', 'amount_minor', 'currency_code', 'status', 'requested_by', 'requested_at', 'approved_by', 'approved_at', 'rejected_by', 'rejection_reason', 'provider_reference', 'receipt_reference', 'ledger_journal_id', 'paid_at'])->keyBy('collection_id');
        $identityIds = $staff->pluck('actor_id')
            ->merge($households->pluck('created_by'))->merge($households->pluck('reviewed_by'))
            ->merge($representatives->flatten(1)->pluck('actor_id'))->merge($representatives->flatten(1)->pluck('verified_by'))
            ->merge($payouts->pluck('recipient_actor_id'))
            ->filter()->unique()->values();
        $identityUsers = DB::connection('identity')->table('identity.users')->whereIn('id', $identityIds)
            ->get(['id', 'email', 'mobile_number'])->keyBy('id');
        $beneficiaries = DB::connection('payment')->table('payment.payout_beneficiaries')
            ->whereIn('id', $collections->pluck('beneficiary_id'))
            ->get(['id', 'account_holder_name'])->keyBy('id');
        $obligationCounts = $db->table('community_services.funeral_obligations')
            ->whereIn('collection_id', $collections->pluck('id'))
            ->selectRaw('collection_id, COUNT(*) AS total, COUNT(*) FILTER (WHERE status = ?) AS unpaid, COUNT(*) FILTER (WHERE fulfilment_status = ?) AS fulfilled', ['unpaid', 'fulfilled'])
            ->groupBy('collection_id')->get()->keyBy('collection_id');
        $householdById = $households->keyBy('id');
        $collectionRows = $collections->map(function (object $row) use ($obligationCounts, $beneficiaries, $householdById, $payouts, $identityUsers): array {
            $counts = $obligationCounts->get($row->id);
            $payout = $payouts->get($row->id);
            return array_merge((array) $row, [
                'beneficiary_name' => (string) ($beneficiaries->get($row->beneficiary_id)->account_holder_name ?? 'Verified beneficiary'),
                'target_household_reference' => $householdById->get($row->target_household_id)->private_reference ?? null,
                'obligation_count' => (int) ($counts->total ?? 0),
                'unpaid_count' => (int) ($counts->unpaid ?? 0),
                'fulfilled_count' => (int) ($counts->fulfilled ?? 0),
                'disbursement' => $payout === null ? null : array_merge((array) $payout, [
                    'recipient_email' => $identityUsers->get($payout->recipient_actor_id)->email ?? null,
                ]),
            ]);
        });
        $staff = $staff->map(fn (object $row): array => array_merge((array) $row, (array) ($identityUsers->get($row->actor_id) ?? [])));
        $invitations = $db->table('community_services.funeral_household_invitations')
            ->whereIn('household_id', $households->pluck('id'))->orderByDesc('created_at')
            ->get(['id', 'household_id', 'collection_id', 'status', 'sent_at', 'expires_at'])
            ->groupBy('household_id');
        $householdRows = $households->map(function (object $row) use ($identityUsers, $representatives, $invitations): array {
            $household = (array) $row;
            unset($household['contact_phone_encrypted']);
            return array_merge($household, [
            'creator_email' => $identityUsers->get($row->created_by)->email ?? null,
            'reviewer_email' => $identityUsers->get($row->reviewed_by)->email ?? null,
            'has_consented_contact' => $row->contact_consent_at !== null && $row->contact_phone_encrypted !== null,
            'invitation_status' => $invitations->get($row->id)?->first()?->status,
            'invitation_sent_at' => $invitations->get($row->id)?->first()?->sent_at,
            'representatives' => ($representatives->get($row->id) ?? collect())->map(fn (object $rep): array => array_merge((array) $rep, [
                'email' => $identityUsers->get($rep->actor_id)->email ?? null,
                'mobile_number' => $identityUsers->get($rep->actor_id)->mobile_number ?? null,
            ]))->values(),
        ]);
        });

        return response()->json(['success' => true, 'data' => [
            'community' => [
                'id' => (string) $community->id, 'organisation_id' => (string) $community->organisation_id,
                'organisation_name' => (string) $community->organisation_name, 'display_name' => (string) $community->display_name,
                'city_id' => $community->city_id ?? null,
                'status' => (string) $community->status, 'policy_version' => (string) $community->policy_version,
                'created_by' => (string) $community->created_by,
            ],
            'staff' => $staff,
            'households' => $householdRows,
            'collections' => $collectionRows,
        ]]);
    }

    public function directory(Request $request, string $communityId): JsonResponse
    {
        $community = $this->accessibleCommunity($communityId, $this->actor($request));
        $members = DB::connection('community_services')->table('community_services.funeral_organisation_memberships as membership')
            ->join('identity.users as user', 'user.id', '=', 'membership.user_id')
            ->where('membership.organisation_id', $community->organisation_id)
            ->where('membership.status', 'active')->where('membership.membership_type', 'member')->where('user.status', 'active')
            ->orderBy('user.email')->get([
                'user.id as actor_id', 'user.email', 'user.mobile_number', 'user.actor_type',
            ]);
        $staff = DB::connection('community_services')->table('community_services.funeral_organisation_memberships as membership')
            ->join('identity.users as user', 'user.id', '=', 'membership.user_id')
            ->where('membership.organisation_id', $community->organisation_id)
            ->where('membership.status', 'active')->where('membership.membership_type', 'staff')->where('user.status', 'active')
            ->orderBy('user.email')->get([
                'user.id as actor_id', 'user.email', 'user.mobile_number', 'user.actor_type',
            ]);
        $beneficiaries = DB::connection('payment')->table('payment.payout_beneficiaries')
            ->where('organisation_id', $community->organisation_id)->where('status', 'verified')
            ->orderBy('account_holder_name')->get([
                'id', 'account_holder_name', 'account_type', 'bank_name', 'currency_code',
            ]);

        return response()->json(['success' => true, 'data' => [
            'members' => $members,
            'staff' => $staff,
            'beneficiaries' => $beneficiaries,
        ]]);
    }

    public function createCommunity(CreateCommunityRequest $request): JsonResponse
    {
        $data = $request->validated();
        $community = $this->service->createCommunity($data['organisation_id'], $data['display_name'], $this->actor($request), $data['city_id']);
        return response()->json(['success' => true, 'data' => (new FuneralCommunityResource($community))->resolve()], 201);
    }

    public function publicCases(Request $request): JsonResponse { return response()->json(['success'=>true,'data'=>$this->cases->publicCases($this->actor($request))]); }
    public function publicCase(Request $request,string $caseId): JsonResponse { return response()->json(['success'=>true,'data'=>$this->cases->publicCase($caseId,$this->actor($request))]); }
    public function myCases(Request $request): JsonResponse { return response()->json(['success'=>true,'data'=>$this->cases->myCases($this->actor($request))]); }
    public function operatorCases(Request $request):JsonResponse { return response()->json(['success'=>true,'data'=>$this->cases->operatorCases($this->actor($request))]); }
    public function myLocationEligibility(Request $request):JsonResponse { return response()->json(['success'=>true,'data'=>$this->cases->locationEligibility($this->actor($request))]); }
    public function eligibleCommunities(Request $request):JsonResponse { return response()->json(['success'=>true,'data'=>$this->cases->eligibleCommunities($this->actor($request))]); }
    public function myCaseContributions(Request $request):JsonResponse { return response()->json(['success'=>true,'data'=>$this->cases->myContributions($this->actor($request))]); }
    public function communityCases(Request $request,string $communityId): JsonResponse { return response()->json(['success'=>true,'data'=>$this->cases->communityCases($communityId,$this->actor($request))]); }

    public function caseCustomerCandidates(Request $request, string $communityId): JsonResponse
    {
        $query = trim((string) $request->validate(['q' => ['required', 'string', 'min:2', 'max:120']])['q']);
        $community = DB::connection('community_services')->table('community_services.funeral_communities')
            ->where('id', $communityId)->where('status', 'active')->first(['id', 'city_id', 'organisation_id']);
        abort_if($community === null, 404);
        return response()->json(['success' => true, 'data' => $this->eligibleCustomerCandidates((string) $community->city_id, (string) $community->organisation_id, $query)]);
    }

    public function agentCaseCustomerCandidates(Request $request, string $communityId): JsonResponse
    {
        $query = trim((string) $request->validate(['q' => ['required', 'string', 'min:2', 'max:120']])['q']);
        $assigned = DB::connection('community_services')->table('community_services.funeral_community_staff')
            ->where('community_id', $communityId)->where('actor_id', $this->actor($request))->where('status', 'active')->exists();
        abort_unless($assigned, 403, 'Agent is not assigned to this community.');
        $community = DB::connection('community_services')->table('community_services.funeral_communities')
            ->where('id', $communityId)->where('status', 'active')->first(['id', 'city_id', 'organisation_id']);
        abort_if($community === null, 404);
        return response()->json(['success' => true, 'data' => $this->eligibleCustomerCandidates((string) $community->city_id, (string) $community->organisation_id, $query)]);
    }

    /** @return list<array{id:string,display_name:string,phone_masked:string}> */
    private function eligibleCustomerCandidates(string $cityId, string $organisationId, string $query): array
    {
        $identity = DB::connection('identity');
        $communityMemberIds = DB::connection('community_services')->table('community_services.funeral_organisation_memberships')
            ->where('organisation_id', $organisationId)->where('status', 'active')->where('membership_type', 'member')->pluck('user_id');
        $eligibleIds = $identity->table('identity.user_addresses')->whereIn('user_id', $communityMemberIds)
            ->where('city_id', $cityId)->whereNotNull('verified_at')->pluck('user_id');
        if ($eligibleIds->isEmpty()) return [];
        $profileIds = DB::connection('profile')->table('profile.user_profiles')
            ->where(function ($profile) use ($query): void {
                $profile->where('first_name', 'ilike', "%{$query}%")
                    ->orWhere('last_name', 'ilike', "%{$query}%")
                    ->orWhereRaw("concat_ws(' ', first_name, last_name) ilike ?", ["%{$query}%"]);
            })->pluck('user_id');
        $customers = $identity->table('identity.customer_users as account')
            ->join('identity.users as user', 'user.id', '=', 'account.identity_user_id')
            ->whereIn('user.id', $eligibleIds)->where('account.status', 'active')
            ->where('user.status', 'active')->where('user.actor_type', 'CUSTOMER')
            ->where(function ($filter) use ($query, $profileIds): void {
                $filter->where('user.email', 'ilike', "%{$query}%")
                    ->orWhere('user.mobile_number', 'ilike', "%{$query}%")
                    ->orWhereIn('user.id', $profileIds);
            })->orderBy('user.created_at')->limit(50)->get(['user.id', 'user.mobile_number']);
        $profiles = DB::connection('profile')->table('profile.user_profiles')->whereIn('user_id', $customers->pluck('id'))
            ->get(['user_id', 'first_name', 'last_name'])->keyBy('user_id');
        $data = $customers->map(function ($customer) use ($profiles): array {
            $profile = $profiles->get($customer->id);
            return [
                'id' => (string) $customer->id,
                'display_name' => trim((string) ($profile->first_name ?? '').' '.(string) ($profile->last_name ?? '')) ?: 'Customer',
                'phone_masked' => \App\Modules\Platform\Infrastructure\Security\PiiMasker::maskPhone((string) $customer->mobile_number),
            ];
        })->all();
        return $data;
    }

    public function createCase(Request $request): JsonResponse
    {
        $data=$request->validate(['community_id'=>['required','uuid'],'applicant_id'=>['nullable','uuid'],'beneficiary_id'=>['nullable','uuid'],
            'summary'=>['required','string','max:240'],'public_description'=>['required','string','max:5000'],'evidence_reference'=>['required','string','max:500'],
            'family_contact'=>['required','string','max:1000'],'consent'=>['required','accepted'],'target_amount_minor'=>['nullable','integer','min:1'],
            'currency_code'=>['required','string','size:3'],'contribution_deadline'=>['nullable','date','after:now'],'separate_review'=>['sometimes','boolean'],'demo_workflow'=>['sometimes','boolean']]);
        $row=$this->cases->create($data['community_id'],$this->actor($request),$data['applicant_id']??null,$data['beneficiary_id']??null,
            $data['summary'],$data['public_description'],$data['evidence_reference'],$data['family_contact'],(bool)$data['consent'],
            isset($data['target_amount_minor'])?(int)$data['target_amount_minor']:null,strtoupper($data['currency_code']),$data['contribution_deadline']??null,(bool)($data['separate_review']??false),(bool)($data['demo_workflow']??false));
        return response()->json(['success'=>true,'data'=>$row],201);
    }

    public function resubmitCase(Request $request,string $caseId):JsonResponse
    {
        $data=$request->validate(['summary'=>['required','string','max:240'],'public_description'=>['required','string','max:5000'],'evidence_reference'=>['required','string','max:500'],'family_contact'=>['required','string','max:1000'],'consent'=>['required','accepted'],'target_amount_minor'=>['nullable','integer','min:1'],'contribution_deadline'=>['nullable','date','after:now']]);
        return response()->json(['success'=>true,'data'=>$this->cases->resubmit($caseId,$this->actor($request),$data)]);
    }

    public function decideCase(Request $request,string $caseId,string $action): JsonResponse
    {
        $data=$request->validate(['reason'=>['nullable','string','min:3','max:1000']]);
        return response()->json(['success'=>true,'data'=>$this->cases->decide($caseId,$this->actor($request),$action,$data['reason']??null)]);
    }

    public function contributeToCase(Request $request,string $caseId):JsonResponse
    {
        $data=$request->validate(['amount_minor'=>['required','integer','min:1']]);
        $key=(string)($request->header('Idempotency-Key')??'');
        abort_unless($key!=='',422,'Idempotency-Key header is required.');
        return response()->json(['success'=>true,'data'=>$this->cases->reserveContribution($caseId,$this->actor($request),(int)$data['amount_minor'],$key)],201);
    }

    public function completeCase(Request $request,string $caseId):JsonResponse
    {
        $data=$request->validate(['settlement_reference'=>['required','string','min:3','max:200'],'evidence_reference'=>['required','string','min:5','max:500']]);
        return response()->json(['success'=>true,'data'=>$this->cases->verifySettlementAndComplete($caseId,$this->actor($request),$data['settlement_reference'],$data['evidence_reference'])]);
    }

    public function approveCasePayoutRecipient(Request $request,string $caseId):JsonResponse
    {
        $data=$request->validate(['recipient_actor_id'=>['required','uuid'],'authority_basis'=>['required','string','min:5','max:2000'],'destination_type'=>['required','in:wallet,bank_transfer'],'beneficiary_id'=>['required_if:destination_type,bank_transfer','nullable','uuid']]);
        return response()->json(['success'=>true,'data'=>$this->cases->approvePayoutRecipient($caseId,$this->actor($request),$data['recipient_actor_id'],$data['authority_basis'],$data['destination_type'],$data['beneficiary_id']??null)]);
    }

    public function reconcileCasePayout(Request $request,string $caseId):JsonResponse
    {
        return response()->json(['success'=>true,'data'=>$this->cases->reconcileCasePayout($caseId,$this->actor($request))]);
    }

    public function prepareCasePayout(Request $request,string $caseId):JsonResponse
    {
        $key=(string)($request->header('Idempotency-Key')??''); abort_unless($key!=='',422,'Idempotency-Key header is required.');
        return response()->json(['success'=>true,'data'=>$this->cases->prepareCasePayout($caseId,$this->actor($request),$key)],201);
    }

    public function approveCasePayout(Request $request,string $caseId):JsonResponse
    {
        return response()->json(['success'=>true,'data'=>$this->cases->approveCasePayout($caseId,$this->actor($request))]);
    }

    public function requestPayoutHoldResolution(Request $request,string $caseId):JsonResponse
    {
        $data=$request->validate(['amount_minor'=>['required','integer','min:1'],'evidence_reference'=>['required','string','min:5','max:500']]);
        $key=(string)($request->header('Idempotency-Key')??'');abort_unless($key!=='',422,'Idempotency-Key header is required.');
        return response()->json(['success'=>true,'data'=>$this->cases->requestPayoutHoldResolution($caseId,$this->actor($request),(int)$data['amount_minor'],$data['evidence_reference'],$key)],201);
    }

    public function approvePayoutHoldResolution(Request $request,string $caseId):JsonResponse
    {
        return response()->json(['success'=>true,'data'=>$this->cases->approvePayoutHoldResolution($caseId,$this->actor($request))]);
    }

    public function verifyCustomerAddress(Request $request,string $userId):JsonResponse
    {
        $data=$request->validate([
            'verification_method'=>['required','in:admin_review'],
            'evidence_reference'=>['required','string','min:5','max:255'],
        ]);
        $actorId = $this->actor($request);
        $updated=DB::connection('identity')->table('identity.user_addresses')->where('user_id',$userId)->update([
            'verified_at'=>now(),'verified_by'=>$actorId,'verification_method'=>$data['verification_method'],
            'verification_evidence_reference'=>trim($data['evidence_reference']),'updated_at'=>now(),
        ]);
        abort_if(!$updated,404,'Customer address was not found.');
        $enrolled = app(\App\Modules\Identity\Application\Services\GeographicMembershipService::class)->enrollActiveRulesForUser($userId);
        app(\App\Modules\Platform\Domain\Contracts\AuditServiceInterface::class)->record(new \App\Modules\Platform\Domain\ValueObjects\AuditEventData(
            action: 'customer.address.verified', actorType: 'ADMIN', resourceType: 'identity.user_address',
            correlationId: (string) $request->attributes->get('identity.correlation_id', \Illuminate\Support\Str::uuid()),
            outcome: 'success', actorId: $actorId, resourceId: $userId,
            afterState: ['verification_method'=>$data['verification_method'],'evidence_reference'=>trim($data['evidence_reference']),'enrolled_memberships'=>$enrolled],
        ));
        return response()->json(['success'=>true,'data'=>['user_id'=>$userId,'verified'=>true,'enrolled_memberships'=>$enrolled]]);
    }

    public function addStaff(AddStaffRequest $request, string $communityId): JsonResponse
    {
        $data = $request->validated();
        $this->service->addCommunityStaff($communityId, $data['actor_id'], $data['role'], $this->actor($request));
        return response()->json(['success' => true, 'data' => ['community_id' => $communityId, 'actor_id' => $data['actor_id'], 'role' => $data['role']]]);
    }

    public function createHousehold(CreateHouseholdRequest $request, string $communityId): JsonResponse
    {
        $data = $request->validated();
        return response()->json(['success' => true, 'data' => $this->service->createHousehold(
            $communityId,
            $data['private_reference'],
            $this->actor($request),
            $data['contact_phone'] ?? null,
            (bool) ($data['contact_consent'] ?? false),
        )], 201);
    }

    public function reviewHousehold(ReviewHouseholdRequest $request, string $householdId): JsonResponse
    {
        $data = $request->validated();
        $this->service->reviewHousehold($householdId, $data['decision'], $data['exemption_reference'] ?? null, $this->actor($request));
        return response()->json(['success' => true, 'data' => ['household_id' => $householdId, 'status' => $data['decision']]]);
    }

    public function addRepresentative(AddRepresentativeRequest $request, string $householdId): JsonResponse
    {
        $data = $request->validated();
        return response()->json(['success' => true, 'data' => $this->service->addRepresentative($householdId, $data['actor_id'], $data['evidence_reference'] ?? null, $this->actor($request))], 201);
    }

    public function verifyRepresentative(Request $request, string $householdId, string $representativeId): JsonResponse
    {
        $this->service->verifyRepresentative($householdId, $representativeId, $this->actor($request));
        return response()->json(['success' => true, 'data' => ['representative_id' => $representativeId, 'status' => 'verified']]);
    }

    public function revokeRepresentative(Request $request, string $householdId, string $representativeId): JsonResponse
    {
        $this->service->revokeRepresentative($householdId, $representativeId, $this->actor($request));
        return response()->json(['success' => true, 'data' => ['representative_id' => $representativeId, 'status' => 'revoked']]);
    }

    public function createCollection(CreateCollectionRequest $request, string $communityId): JsonResponse
    {
        $data = $request->validated();
        $collection = $this->service->createCollection(
            $communityId,
            $data['beneficiary_id'],
            $data['target_household_id'],
            $data['evidence_reference'] ?? null,
            $this->actor($request),
            $data['purpose'] ?? null,
        );
        $collection['target_household_reference'] = DB::connection('community_services')->table('community_services.funeral_households')
            ->where('id', $data['target_household_id'])->value('private_reference');
        return response()->json(['success' => true, 'data' => (new FuneralCollectionResource($collection))->resolve()], 201);
    }

    public function changeBeneficiary(ChangeBeneficiaryRequest $request, string $collectionId): JsonResponse
    {
        $data = $request->validated();
        $this->service->changeBeneficiary($collectionId, $data['beneficiary_id'], $this->actor($request));
        return response()->json(['success' => true, 'data' => ['collection_id' => $collectionId, 'status' => 'under_review']]);
    }

    public function approve(Request $request, string $collectionId): JsonResponse
    {
        $this->service->approveCollection($collectionId, $this->actor($request));
        return response()->json(['success' => true, 'data' => ['collection_id' => $collectionId, 'status' => 'approved']]);
    }

    public function activate(Request $request, string $collectionId): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $this->service->activateCollection($collectionId, $this->actor($request))]);
    }

    public function myObligations(Request $request): JsonResponse
    {
        $obligations = $this->service->obligationsForActor($this->actor($request));
        return response()->json(['success' => true, 'data' => FuneralObligationResource::collection($obligations)->resolve()]);
    }

    public function claimHouseholdInvitation(ClaimHouseholdInvitationRequest $request): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $this->service->claimHouseholdInvitation(
            $request->validated('token'),
            $this->actor($request),
        )]);
    }

    public function householdInvitationLink(Request $request, string $householdId): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $this->service->householdInvitationLink(
            $householdId,
            $this->actor($request),
        )]);
    }

    public function close(Request $request, string $collectionId): JsonResponse
    {
        $this->service->closeCollection($collectionId, $this->actor($request));
        $report = $this->service->aggregateReport($collectionId, $this->actor($request));
        return response()->json(['success' => true, 'data' => (new FuneralReportResource($report))->resolve()]);
    }

    public function report(Request $request, string $collectionId): JsonResponse
    {
        $report = $this->service->aggregateReport($collectionId, $this->actor($request));
        return response()->json(['success' => true, 'data' => (new FuneralReportResource($report))->resolve()]);
    }

    public function transactions(Request $request, string $collectionId): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $this->service->transactionHistory($collectionId, $this->actor($request))]);
    }

    public function offlineContributionOptions(Request $request, string $collectionId): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $this->service->offlineContributionOptions($collectionId, $this->actor($request))]);
    }

    public function exportTransactions(Request $request, string $collectionId): \Symfony\Component\HttpFoundation\Response
    {
        $rows = $this->service->transactionHistory($collectionId, $this->actor($request));
        $stream = fopen('php://temp', 'r+');
        fputcsv($stream, ['Date', 'Channel', 'Reference', 'Payment Intent', 'Obligation', 'Amount Minor', 'Currency', 'Fee Minor', 'Status', 'Evidence Reference', 'Review Reason']);
        foreach ($rows as $row) {
            fputcsv($stream, [$row['occurred_at'], $row['channel'] ?? 'in_app', $row['reference'], $row['payment_intent_id'] ?? '', $row['obligation_id'], $row['amount_minor'], $row['currency_code'], $row['fee_minor'], $row['status'], $row['evidence_reference'] ?? '', $row['review_reason'] ?? '']);
        }
        rewind($stream);
        $csv = stream_get_contents($stream) ?: '';
        fclose($stream);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="funeral-collection-'.$collectionId.'-transactions.csv"',
        ]);
    }

    public function recordOfflineContribution(RecordOfflineContributionRequest $request, string $collectionId): JsonResponse
    {
        $data = $request->validated();
        return response()->json(['success' => true, 'data' => $this->service->recordOfflineContribution(
            $collectionId, $data['household_id'], (int) $data['amount_minor'], $data['reference'],
            $data['evidence_reference'] ?? null, $data['received_at'] ?? null, $this->actor($request),
        )], 201);
    }

    public function reviewOfflineContribution(Request $request, string $contributionId): JsonResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:confirmed,rejected'],
            'reason' => ['required_if:decision,rejected', 'nullable', 'string', 'min:3', 'max:500'],
        ]);
        return response()->json(['success' => true, 'data' => $this->service->reviewOfflineContribution(
            $contributionId, $data['decision'], $data['reason'] ?? null, $this->actor($request),
        )]);
    }

    public function requestOfflineDisbursement(RequestOfflineDisbursement $request, string $collectionId): JsonResponse
    {
        $data = $request->validated();
        return response()->json(['success' => true, 'data' => $this->service->requestOfflineDisbursement(
            $collectionId, $data['recipient_actor_id'], (int) $data['amount_minor'], $data['reference'],
            $data['evidence_reference'], $this->actor($request),
        )], 201);
    }

    public function reviewOfflineDisbursement(Request $request, string $disbursementId): JsonResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:confirmed,rejected'],
            'reason' => ['required_if:decision,rejected', 'nullable', 'string', 'min:3', 'max:500'],
        ]);
        return response()->json(['success' => true, 'data' => $this->service->reviewOfflineDisbursement(
            $disbursementId, $data['decision'], $data['reason'] ?? null, $this->actor($request),
        )]);
    }

    public function archive(Request $request, string $collectionId): JsonResponse
    {
        $this->service->archiveCollection($collectionId, $this->actor($request));
        return response()->json(['success' => true, 'data' => ['collection_id' => $collectionId, 'status' => 'archived']]);
    }

    public function requestCarryForward(CarryForwardRequest $request, string $collectionId): JsonResponse
    {
        $data = $request->validated();
        $this->service->requestCarryForward($collectionId, $data['carry_forward_reference'], $this->actor($request));
        return response()->json(['success' => true, 'data' => ['collection_id' => $collectionId, 'status' => 'awaiting_approval']]);
    }

    public function approveCarryForward(Request $request, string $collectionId): JsonResponse
    {
        $this->service->approveCarryForward($collectionId, $this->actor($request));
        return response()->json(['success' => true, 'data' => ['collection_id' => $collectionId, 'status' => 'approved']]);
    }

    public function requestDisbursement(RequestFuneralDisbursement $request, string $collectionId): JsonResponse
    {
        $data = $request->validated();
        $payout = $this->service->requestDisbursement($collectionId, $this->actor($request), $data['recipient_actor_id'], $data['destination_type'], $data['beneficiary_id'] ?? null);
        return response()->json(['success' => true, 'data' => $payout], 201);
    }

    public function approveDisbursement(Request $request, string $collectionId): JsonResponse
    {
        $payout = $this->service->approveDisbursement($collectionId, $this->actor($request));
        return response()->json(['success' => true, 'data' => $payout]);
    }

    public function rejectDisbursement(Request $request, string $collectionId): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']]);
        $payout = $this->service->rejectDisbursement($collectionId, $data['reason'], $this->actor($request));
        return response()->json(['success' => true, 'data' => $payout]);
    }

    private function actor(Request $request): string
    {
        return (string) $request->attributes->get('identity.user_id', '');
    }

    private function accessibleCommunity(string $communityId, string $actorId): object
    {
        $community = DB::connection('community_services')->table('community_services.funeral_communities as community')
            ->where('community.id', $communityId)
            ->first([
                'community.id', 'community.organisation_id', 'community.display_name', 'community.status',
                'community.city_id', 'community.policy_version', 'community.created_by',
            ]);
        abort_if($community === null, 404);
        $isOwner = $community->created_by === $actorId;
        $isStaff = DB::connection('community_services')->table('community_services.funeral_community_staff')
            ->where('community_id', $communityId)->where('actor_id', $actorId)->where('status', 'active')->exists();
        abort_unless($isOwner || $isStaff, 403, 'Community access is not authorised.');

        $community->organisation_name = (string) (DB::connection('community_services')->table('community_services.funeral_organisations')
            ->where('id', $community->organisation_id)->value('display_name') ?? 'Organisation');

        return $community;
    }
}
