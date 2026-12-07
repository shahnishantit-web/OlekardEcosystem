<?php

declare(strict_types=1);

namespace App\Modules\Agent\Application\Services;

use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

final class AgentRoleAssignmentService
{
    public function assignAgentRole(string $userId, string $actorId): void
    {
        $role = DB::connection('identity')
            ->table('identity.roles')
            ->where('slug', 'agent')
            ->first();

        if ($role === null) {
            return;
        }

        // Promote the applicant's default role only at approval. This removes
        // the restricted applicant default and prevents mixed/stale claims.
        DB::connection('identity')->table('identity.users')->where('id', $userId)->update([
            'default_role_id' => $role->id,
            'updated_at' => now(),
        ]);

        $applicantRoleId = DB::connection('identity')->table('identity.roles')
            ->where('slug', 'agent_applicant')->value('id');
        if ($applicantRoleId !== null) {
            DB::connection('identity')->table('identity.user_roles')
                ->where('user_id', $userId)->where('role_id', $applicantRoleId)->delete();
        }

        DB::connection('identity')->table('identity.user_roles')->insertOrIgnore([
            'id'                  => (string) Uuid::uuid7(),
            'user_id'             => $userId,
            'role_id'             => $role->id,
            'created_by_actor_id' => $actorId,
            'created_at'          => now(),
        ]);
    }
}
