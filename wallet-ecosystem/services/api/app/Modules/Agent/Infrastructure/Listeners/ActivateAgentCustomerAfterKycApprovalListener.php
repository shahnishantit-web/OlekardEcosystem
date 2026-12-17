<?php

declare(strict_types=1);

namespace App\Modules\Agent\Infrastructure\Listeners;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** Synchronizes approved KYC into the Agent's customer status projection. */
final class ActivateAgentCustomerAfterKycApprovalListener
{
    /** @param array<string, mixed> $payload */
    public function handle(string $eventName, array $payload): void
    {
        $userId = $payload['user_id'] ?? null;
        if (! is_string($userId) || $userId === '') {
            Log::warning('agent.customer.kyc_approved_missing_user', ['event' => $eventName]);
            return;
        }

        $userUpdated = DB::connection('identity')->table('identity.users')
            ->where('id', $userId)
            ->where('actor_type', 'CUSTOMER')
            ->where('status', 'pending_kyc')
            ->update(['status' => 'active', 'updated_at' => now()]);

        if ($userUpdated > 0) {
            DB::connection('identity')->table('identity.customer_users')
                ->where('identity_user_id', $userId)
                ->where('status', 'pending_kyc')
                ->update(['status' => 'active', 'updated_at' => now()]);
        }

        // KYC may have collected the canonical address before this account was
        // eligible. Activate city-rule memberships only after the customer is active.
        if ($userUpdated > 0 || DB::connection('identity')->table('identity.users')->where('id', $userId)->where('actor_type', 'CUSTOMER')->where('status', 'active')->exists()) {
            app(\App\Modules\Identity\Application\Services\GeographicMembershipService::class)->enrollActiveRulesForUser($userId);
        }

        $relationshipsUpdated = DB::connection('platform')->table('agent.agent_customer_relationships')
            ->where('customer_id', $userId)
            ->where('customer_status', '!=', 'kyc_verified')
            ->update(['customer_status' => 'kyc_verified']);

        if ($userUpdated === 0 && $relationshipsUpdated === 0) {
            Log::info('agent.customer.kyc_approval_no_pending_account', [
                'user_id' => $userId,
                'correlation_id' => $payload['correlation_id'] ?? null,
            ]);
        }
    }
}
