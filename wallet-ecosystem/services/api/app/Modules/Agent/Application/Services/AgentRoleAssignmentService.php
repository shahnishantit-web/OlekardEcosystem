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

        $hasCustomerProfile = DB::connection('identity')->table('identity.customer_users')
            ->where('identity_user_id', $userId)->exists();

        // A dual-profile identity keeps its Customer default role. The Agent
        // permission set is attached only to the Agent session context.
        if (! $hasCustomerProfile) {
            DB::connection('identity')->table('identity.users')->where('id', $userId)->update([
                'default_role_id' => $role->id,
                'updated_at' => now(),
            ]);
        }

        $applicantRoleId = DB::connection('identity')->table('identity.roles')
            ->where('slug', 'agent_applicant')->value('id');
        if ($applicantRoleId !== null) {
            DB::connection('identity')->table('identity.user_roles')
                ->where('user_id', $userId)->where('role_id', $applicantRoleId)
                ->where('actor_context', 'AGENT')->delete();
        }

        DB::connection('identity')->table('identity.user_roles')->insertOrIgnore([
            'id'                  => (string) Uuid::uuid7(),
            'user_id'             => $userId,
            'role_id'             => $role->id,
            'actor_context'       => 'AGENT',
            'created_by_actor_id' => $actorId,
            'created_at'          => now(),
        ]);
    }
}
