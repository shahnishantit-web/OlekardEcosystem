<?php

declare(strict_types=1);

namespace App\Modules\Events\Infrastructure;

use App\Modules\Events\Domain\Contracts\EventOrganisationMembershipAuthority;
use Illuminate\Support\Facades\DB;

final class DatabaseEventOrganisationMembershipAuthority implements EventOrganisationMembershipAuthority
{
    public function assertActiveStaffAffiliation(string $actorId, string $organisationId): void
    {
        $validAffiliation = DB::connection('community_services')->table('community_services.event_organisations as organisation')
            ->join('community_services.event_organisation_staff_affiliations as affiliation', 'affiliation.organisation_id', '=', 'organisation.id')
            ->where('organisation.id', $organisationId)->where('organisation.status', 'active')
            ->where('affiliation.user_id', $actorId)->where('affiliation.status', 'active')
            ->exists();
        $activeIdentity = DB::connection('identity')->table('identity.users')
            ->where('id', $actorId)->where('status', 'active')->exists();
        abort_unless($validAffiliation && $activeIdentity, 403, 'An active Events organisation staff affiliation is required.');
    }
}
