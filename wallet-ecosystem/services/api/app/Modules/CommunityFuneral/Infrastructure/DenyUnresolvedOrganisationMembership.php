<?php

declare(strict_types=1);

namespace App\Modules\CommunityFuneral\Infrastructure;

use App\Modules\CommunityFuneral\Domain\Contracts\OrganisationMembershipVerifier;

/** Fails closed when the Identity membership authority is unavailable. */
final class DenyUnresolvedOrganisationMembership implements OrganisationMembershipVerifier
{
    public function assertActiveMembership(string $actorId, string $organisationId): void
    {
        abort(403, 'Authoritative organisation membership is unavailable.');
    }

    public function assertActiveStaffAffiliation(string $actorId, string $organisationId): void
    {
        abort(403, 'Active reviewed organisation staff affiliation is required.');
    }
}
