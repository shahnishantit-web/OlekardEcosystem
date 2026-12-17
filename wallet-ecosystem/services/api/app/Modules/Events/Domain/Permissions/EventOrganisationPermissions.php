<?php

declare(strict_types=1);

namespace App\Modules\Events\Domain\Permissions;

/** Permissions for Events-owned organisations, separate from Identity organisations and event operations. */
final class EventOrganisationPermissions
{
    public const REQUEST = 'events.organisation.request';
    public const READ = 'events.organisation.read';
    public const REVIEW = 'events.organisation.review';
    public const APPROVE = 'events.organisation.approve';
    public const STAFF_MANAGE = 'events.organisation.staff.manage';
}
