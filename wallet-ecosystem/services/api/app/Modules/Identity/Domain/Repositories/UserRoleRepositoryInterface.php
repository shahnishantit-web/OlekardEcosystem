<?php

declare(strict_types=1);

namespace App\Modules\Identity\Domain\Repositories;

interface UserRoleRepositoryInterface
{
    /** Returns all role UUIDs assigned to the actor via identity.user_roles. */
    public function getActorRoleIds(string $actorId, ?string $actorContext = null): array;

    public function assignRole(string $userId, string $roleId, string $assignedByActorId, ?string $actorContext = null): void;

    public function removeRole(string $userId, string $roleId): void;
}
