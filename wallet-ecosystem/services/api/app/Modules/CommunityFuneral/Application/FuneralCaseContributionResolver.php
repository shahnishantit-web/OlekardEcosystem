<?php

declare(strict_types=1);

namespace App\Modules\CommunityFuneral\Application;

use App\Modules\Payment\Domain\Contracts\BusinessPurposeResolverInterface;
use App\Modules\Payment\Domain\Exceptions\PurposeNotPayableException;
use App\Modules\Payment\Domain\ValueObjects\EnrichedPayableObligation;
use Illuminate\Support\Facades\DB;

final class FuneralCaseContributionResolver implements BusinessPurposeResolverInterface
{
    public function supportedPurposeType(): string { return 'funeral_case_contribution'; }

    public function resolve(string $purposeReference, string $actorId, string $correlationId): EnrichedPayableObligation
    {
        $active = DB::connection('identity')->table('identity.customer_users as account')
            ->join('identity.users as user', 'user.id', '=', 'account.identity_user_id')
            ->where('account.identity_user_id', $actorId)->where('account.status', 'active')
            ->where('user.status', 'active')->where('user.actor_type', 'CUSTOMER')->exists();
        if (! $active) throw new PurposeNotPayableException('funeral_case_contribution',$purposeReference,'An active customer account is required to contribute.');
        $identity = DB::connection('identity');
        $city=$identity->table('identity.user_addresses')->where('user_id',$actorId)->whereNotNull('verified_at')->value('city_id');
        if (!$city) throw new PurposeNotPayableException('funeral_case_contribution',$purposeReference,'A verified city is required to contribute.');
        $organisationIds = DB::connection('community_services')->table('community_services.funeral_organisation_memberships as membership')
            ->join('community_services.funeral_organisations as organisation', 'organisation.id', '=', 'membership.organisation_id')
            ->where('membership.user_id', $actorId)->where('membership.membership_type', 'member')->where('membership.status', 'active')
            ->where('organisation.status', 'active')->pluck('membership.organisation_id');
        if ($organisationIds->isEmpty()) throw new PurposeNotPayableException('funeral_case_contribution',$purposeReference,'Active Funeral Assistance community membership is required to contribute.');
        $row=DB::connection('community_services')->table('community_services.funeral_case_contributions as p')
            ->join('community_services.funeral_cases as c','c.id','=','p.case_id')
            ->join('community_services.funeral_communities as m','m.id','=','c.community_id')
            ->where('m.city_id',$city)->whereIn('m.organisation_id',$organisationIds)->where('p.id',$purposeReference)->where('p.contributor_actor_id',$actorId)
            ->where('p.status','pending')->where('c.status','open_for_contributions')->whereNotNull('c.published_at')
            ->whereNotNull('c.payout_recipient_actor_id')->whereColumn('c.payout_recipient_approved_version','c.payout_recipient_version')
            ->where(function($q):void{$q->whereNull('c.contribution_deadline')->orWhere('c.contribution_deadline','>',now());})
            ->select(['p.amount_minor','p.currency_code','m.organisation_id','c.id as case_id'])->first();
        if(!$row) throw new PurposeNotPayableException('funeral_case_contribution',$purposeReference,'Case contribution is not payable for this customer or is closed.');
        return new EnrichedPayableObligation(amountMinor:(int)$row->amount_minor,currencyCode:(string)$row->currency_code,
            organisationId:(string)$row->organisation_id,payerActorId:$actorId,holdReference:null,beneficiaryAllocations:[],metadata:['funeral_case_id'=>$row->case_id]);
    }
}
