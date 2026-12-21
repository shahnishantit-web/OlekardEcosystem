<?php

declare(strict_types=1);

namespace App\Modules\CommunityFuneral\Domain\Permissions;

final class FuneralOrganisationPermissions
{
    public const REQUEST = 'community.funeral.organisation.request';
    public const READ = 'community.funeral.organisation.read';
    public const REVIEW = 'community.funeral.organisation.review';
    public const APPROVE = 'community.funeral.organisation.approve';
    public const STAFF_MANAGE = 'community.funeral.organisation.staff.manage';
}
