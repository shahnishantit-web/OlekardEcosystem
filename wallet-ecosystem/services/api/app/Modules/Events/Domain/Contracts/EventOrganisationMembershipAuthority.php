<?php

declare(strict_types=1);

namespace App\Modules\Events\Domain\Contracts;

/** Events-owned organisation and staff-affiliation authority. Identity remains the actor source. */
interface EventOrganisationMembershipAuthority
{
    public function assertActiveStaffAffiliation(string $actorId, string $organisationId): void;
}
