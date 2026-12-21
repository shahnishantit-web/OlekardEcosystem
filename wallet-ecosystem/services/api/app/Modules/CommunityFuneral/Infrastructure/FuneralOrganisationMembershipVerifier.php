<?php

declare(strict_types=1);

namespace App\Modules\CommunityFuneral\Infrastructure;

use App\Modules\CommunityFuneral\Domain\Contracts\OrganisationMembershipVerifier;
use Illuminate\Support\Facades\DB;

final class FuneralOrganisationMembershipVerifier implements OrganisationMembershipVerifier
{
    public function assertActiveMembership(string $actorId, string $organisationId): void
    {
        $active = DB::connection('community_services')->table('community_services.funeral_organisation_memberships as membership')
            ->join('community_services.funeral_organisations as organisation', 'organisation.id', '=', 'membership.organisation_id')
            ->where('membership.user_id', $actorId)->where('membership.organisation_id', $organisationId)
            ->where('membership.status', 'active')->where('organisation.status', 'active')->exists();
        abort_unless($active, 403, 'Active Community Support organisation membership is required.');
    }

    public function assertActiveStaffAffiliation(string $actorId, string $organisationId): void
    {
        $active = DB::connection('community_services')->table('community_services.funeral_organisation_memberships as membership')
            ->join('community_services.funeral_organisations as organisation', 'organisation.id', '=', 'membership.organisation_id')
            ->where('membership.user_id', $actorId)->where('membership.organisation_id', $organisationId)
            ->where('membership.membership_type', 'staff')->where('membership.status', 'active')
            ->where('organisation.status', 'active')->exists();
        abort_unless($active, 403, 'Active Community Support organisation staff membership is required.');
    }
}
