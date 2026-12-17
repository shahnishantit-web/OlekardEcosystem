<?php

declare(strict_types=1);

namespace App\Modules\Agent\Application\Services;

use App\Modules\Agent\Domain\Exceptions\AgentNotActiveException;
use App\Modules\Agent\Domain\Exceptions\DuplicatePhoneException;
use App\Modules\Agent\Domain\Exceptions\KycAlreadyCompletedException;
use App\Modules\Agent\Domain\Exceptions\SearchQueryTooShortException;
use App\Modules\Agent\Domain\Exceptions\UnauthorizedCustomerAccessException;
use App\Modules\Agent\Infrastructure\Models\AgentCustomerRelationshipModel;
use App\Modules\Identity\Application\Services\PhoneNumberNormalizer;
use App\Modules\Notification\Application\Services\NotificationAuditLogService;
use App\Modules\Agent\Infrastructure\Models\AgentModel;
use App\Modules\Platform\Domain\Contracts\ConfigurationServiceInterface;
use App\Modules\Platform\Domain\Contracts\IdempotencyServiceInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

final class AgentCustomerService
{
    public function __construct(
        private readonly IdempotencyServiceInterface   $idempotency,
        private readonly ConfigurationServiceInterface $config,
        private readonly PhoneNumberNormalizer $phoneNumbers,
    ) {}

    // T076 ————————————————————————————————————————————————
    public function assertLinked(
        string $agentId,
        string $customerId,
        string $actorId,
        string $correlationId,
    ): void {
        $exists = DB::connection('platform')
            ->table('agent.agent_customer_relationships')
            ->where('agent_id', $agentId)
            ->where('customer_id', $customerId)
            ->exists();

        if (! $exists) {
            // Publish security event directly (cannot use OutboxEventPublisher outside transaction)
            DB::connection('platform')->table('platform.outbox_events')->insert([
                'id'             => Uuid::uuid7()->toString(),
                'aggregate_id'   => $customerId,
                'aggregate_type' => 'unauthorized_access',
                'correlation_id' => $correlationId,
                'event_name'     => 'security.unauthorized_access_attempt',
                'event_version'  => '1.0.0',
                'payload'        => json_encode([
                    'actor_id'       => $actorId,
                    'resource'       => 'agent.customer',
                    'resource_id'    => $customerId,
                    'agent_id'       => $agentId,
                    'occurred_at'    => now()->toIso8601String(),
                    'correlation_id' => $correlationId,
                ]),
                'metadata'       => json_encode(['correlation_id' => $correlationId]),
                'created_at'     => now(),
            ]);

            throw new UnauthorizedCustomerAccessException();
        }
    }

    // T077 ————————————————————————————————————————————————
    public function assertAgentActive(string $agentId): AgentModel
    {
        /** @var AgentModel|null $agent */
        $agent = AgentModel::on('platform')->find($agentId);

        if ($agent === null || $agent->status->value === 'suspended') {
            throw new AgentNotActiveException();
        }

        return $agent;
    }

    // T078 ————————————————————————————————————————————————
    public function searchCustomers(
        string $agentId,
        string $query,
        int    $page,
        int    $perPage,
        string $actorId,
        string $correlationId,
    ): LengthAwarePaginator {
        $minLength = (int) ($this->config->get('agent.customer.search.min_length') ?? 3);

        if (mb_strlen($query) < $minLength) {
            throw new SearchQueryTooShortException($minLength);
        }

        $this->assertAgentActive($agentId);

        $likeQuery = '%' . $query . '%';

        $paginator = DB::connection('platform')
            ->table('agent.agent_customer_relationships')
            ->where('agent_id', $agentId)
            ->where(function ($q) use ($likeQuery) {
                $q->where('first_name', 'like', $likeQuery)
                    ->orWhere('last_name', 'like', $likeQuery)
                    ->orWhere('mobile_number', 'like', $likeQuery);
            })
            ->select(
                'customer_id as id',
                'first_name',
                'last_name',
                'national_id_number',
                'national_id_type',
                'mobile_number as phone',
                'customer_status as status'
            )
            ->paginate($perPage, ['*'], 'page', $page);

        DB::connection('platform')->table('platform.outbox_events')->insert([
            'id'             => Uuid::uuid7()->toString(),
            'aggregate_id'   => $agentId,
            'aggregate_type' => 'agent',
            'correlation_id' => $correlationId,
            'event_name'     => 'agent.customer.searched',
            'event_version'  => '1.0.0',
            'payload'        => json_encode([
                'agent_id'       => $agentId,
                'actor_id'       => $actorId,
                'query'          => $query,
                'result_count'   => $paginator->total(),
                'occurred_at'    => now()->toIso8601String(),
                'correlation_id' => $correlationId,
            ]),
            'metadata'       => json_encode(['correlation_id' => $correlationId]),
            'created_at'     => now(),
        ]);

        return $paginator;
    }

    /** Return the linked customer's identity and KYC state for the owning agent. */
    public function customerStatus(
        string $agentId,
        string $customerId,
        string $actorId,
        string $correlationId,
    ): array {
        $this->assertAgentActive($agentId);
        $this->assertLinked($agentId, $customerId, $actorId, $correlationId);

        $customer = DB::connection('platform')
            ->table('agent.agent_customer_relationships')
            ->where('agent_id', $agentId)
            ->where('customer_id', $customerId)
            ->first(['customer_id', 'first_name', 'last_name', 'mobile_number', 'customer_status']);

        if ($customer === null) {
            throw new UnauthorizedCustomerAccessException();
        }

        $accountStatus = DB::connection('identity')
            ->table('identity.users')
            ->where('id', $customerId)
            ->value('status') ?? (string) $customer->customer_status;

        $latestKycStatus = DB::connection('kyc')
            ->table('kyc.kyc_cases')
            ->where('user_id', $customerId)
            ->orderByDesc('created_at')
            ->value('status');

        return [
            'id' => $customer->customer_id,
            'name' => trim($customer->first_name . ' ' . $customer->last_name),
            'phone' => $customer->mobile_number,
            'account_status' => $accountStatus,
            'kyc_status' => $customer->customer_status === 'kyc_verified'
                ? 'verified'
                : ($latestKycStatus ?? 'not_started'),
        ];
    }

    // T084 ————————————————————————————————————————————————
    public function registerCustomer(
        string $agentId,
        array  $data,
        string $idempotencyKey,
        string $actorId,
        string $correlationId,
    ): array {
        $storeKey = "agent_register_customer:{$agentId}:{$idempotencyKey}";

        $cached = $this->idempotency->findCompletedResponse($storeKey, $actorId);
        if ($cached !== null) {
            // Temporary PINs are deliberately excluded from idempotency storage.
            // A replay can confirm the account, but must never recover its secret.
            return array_merge(['_replay' => true], $cached['body'] ?? []);
        }

        $lock = $this->idempotency->acquireLock(
            $storeKey,
            $actorId,
            hash('sha256', "POST:agent_register_customer:{$agentId}:{$idempotencyKey}"),
            'POST',
            "/api/v1/agents/{$agentId}/customers",
            $correlationId,
        );

        $this->assertAgentActive($agentId);

        try {
            $data['phone'] = $this->phoneNumbers->normalize((string) $data['phone']);
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->idempotency->recordFailure($lock, $exception);
            throw $exception;
        }

        $existingUser = DB::connection('identity')
            ->table('identity.users')
            ->where(static function ($query) use ($data): void {
                $query->where('mobile_number', $data['phone'])
                    ->orWhere('mobile_number_normalized', $data['phone']);
            })
            ->first();

        $phoneConflict = DB::connection('identity')->table('identity.mobile_number_conflicts')
            ->where('normalized_number', $data['phone'])->exists();

        if ($existingUser !== null || $phoneConflict) {
            $this->idempotency->recordFailure($lock, new DuplicatePhoneException());
            throw new DuplicatePhoneException();
        }

        if (! empty($data['email']) && DB::connection('identity')->table('identity.users')->where('email', $data['email'])->exists()) {
            $exception = ValidationException::withMessages(['email' => 'This email address is already registered.']);
            $this->idempotency->recordFailure($lock, $exception);
            throw $exception;
        }

        $customerRoleId = DB::connection('identity')
            ->table('identity.roles')
            ->where('slug', 'customer')
            ->whereNull('deleted_at')
            ->value('id');

        if ($customerRoleId === null) {
            throw new \RuntimeException('The customer role is not configured.');
        }

        $address = $data['address'] ?? null;
        if (is_array($address) && isset($address['country_id'], $address['district_id'], $address['city_id'])) {
            if (empty($address['line_1'])) throw ValidationException::withMessages(['address.line_1' => 'Address line is required when selecting a city.']);
            app(\App\Modules\Identity\Application\Services\GeographicMembershipService::class)->assertHierarchy(
                $address['country_id'], $address['state_province_id'] ?? null, $address['district_id'], $address['city_id'],
            );
        }

        $customerId = Uuid::uuid7()->toString();
        $temporaryPin = $this->generateTemporaryPin();

        DB::connection('identity')->table('identity.users')->insert([
            'id'            => $customerId,
            'mobile_number' => $data['phone'],
            'mobile_number_normalized' => $data['phone'],
            'email'         => $data['email'] ?? null,
            'status'        => 'pending_kyc',
            'default_role_id' => $customerRoleId,
            'actor_type'    => 'CUSTOMER',
            'onboarding_channel' => 'agent_assisted',
            'onboarding_initiated_by' => $actorId,
            'created_at'    => now(),
            'updated_at'    => now(),
        ]);

        DB::connection('identity')->table('identity.customer_users')->insert([
            'id' => Uuid::uuid7()->toString(),
            'identity_user_id' => $customerId,
            'status' => 'pending_kyc',
            'provisioning_source' => 'agent_assisted',
            'provisioned_by_identity_user_id' => $actorId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Create a one-time credential the customer can use to enter the app.
        // Only the Argon2id hash is persisted; the raw PIN is returned on this
        // response once and is never included in logs or the idempotency record.
        DB::connection('identity')->table('identity.credentials')->insert([
            'id'                   => Uuid::uuid7()->toString(),
            'user_id'              => $customerId,
            'credential_type'      => 'pin',
            'credential_hash'      => Hash::driver('argon2id')->make($temporaryPin),
            'status'               => 'temporary',
            'failed_attempt_count' => 0,
            'created_at'           => now(),
            'updated_at'           => now(),
        ]);

        // Match the trusted customer-app fingerprint used by OTP registration,
        // so first sign-in can proceed directly to the mandatory PIN change.
        $deviceFingerprint = hash('sha256', 'mobile-customer-' . $data['phone']);
        DB::connection('identity')->table('identity.devices')->insert([
            'id'                  => Uuid::uuid7()->toString(),
            'user_id'             => $customerId,
            'device_fingerprint'  => $deviceFingerprint,
            'device_name'         => 'Customer App (registered)',
            'platform'            => 'mobile',
            'status'              => 'trusted',
            'trusted_at'          => now(),
            'last_seen_at'        => now(),
            'created_at'          => now(),
            'updated_at'          => now(),
        ]);

        if (is_array($address) && isset($address['country_id'], $address['district_id'], $address['city_id'])) {
            app(\App\Modules\Identity\Application\Services\GeographicMembershipService::class)->upsertAddress(
                $customerId, $address, 'agent_assisted', $actorId,
            );
        }

        $result = DB::connection('platform')->transaction(function () use (
            $agentId, $customerId, $actorId, $correlationId, $data, $lock, $temporaryPin
        ) {
            AgentCustomerRelationshipModel::on('platform')->create([
                'id'                => Uuid::uuid7()->toString(),
                'agent_id'          => $agentId,
                'customer_id'       => $customerId,
                'registered_by'     => $actorId,
                'registered_at'     => now(),
                'first_name'        => $data['first_name'],
                'last_name'         => $data['last_name'],
                'mobile_number'     => $data['phone'],
                'national_id_type'  => $data['id_type'],
                'national_id_number' => $data['id_number'],
                'customer_status'   => 'pending_kyc',
            ]);

            DB::connection('platform')->table('platform.outbox_events')->insert([
                'id'             => Uuid::uuid7()->toString(),
                'aggregate_id'   => $customerId,
                'aggregate_type' => 'customer',
                'correlation_id' => $correlationId,
                'event_name'     => 'agent.customer.registered',
                'event_version'  => '1.0.0',
                'payload'        => json_encode([
                    'agent_id'       => $agentId,
                    'customer_id'    => $customerId,
                    'actor_id'       => $actorId,
                    'occurred_at'    => now()->toIso8601String(),
                    'correlation_id' => $correlationId,
                ]),
                'metadata'       => json_encode(['correlation_id' => $correlationId]),
                'created_at'     => now(),
            ]);

            $response = [
                'id'         => $customerId,
                'first_name' => $data['first_name'],
                'last_name'  => $data['last_name'],
                'phone'      => $data['phone'],
                'status'     => 'pending_kyc',
            ];

            $this->idempotency->recordResponse($lock, 201, $response + [
                'temporary_pin_issued' => true,
            ]);

            return $response + ['temporary_pin' => $temporaryPin];
        });

        if (isset($result['temporary_pin'])) {
            try {
                app(NotificationAuditLogService::class)->recordTemporaryPinIssued(
                    $result['id'],
                    $correlationId,
                    (string) $result['temporary_pin'],
                );
            } catch (\Throwable $exception) {
                // Registration has already committed and the PIN must not be logged.
                \Illuminate\Support\Facades\Log::error('agent.customer.temporary_pin_audit_failed', [
                    'customer_id' => $result['id'],
                    'correlation_id' => $correlationId,
                    'exception_class' => $exception::class,
                ]);
            }
        }

        return $result;
    }

    private function generateTemporaryPin(): string
    {
        // Shared POC default for customers registered by either app.
        $pin = (string) config('identity_poc.default_temporary_pin', '111111');

        return preg_match('/^\d{6}$/', $pin) === 1 ? $pin : '111111';
    }

    // T090 ————————————————————————————————————————————————
    public function initiateCustomerKyc(
        string $agentId,
        string $customerId,
        string $actorId,
        string $idempotencyKey,
        string $correlationId,
    ): void {
        $storeKey = "agent_customer_kyc:{$agentId}:{$customerId}:{$idempotencyKey}";

        $cached = $this->idempotency->findCompletedResponse($storeKey, $actorId);
        if ($cached !== null) {
            return;
        }

        $lock = $this->idempotency->acquireLock(
            $storeKey,
            $actorId,
            hash('sha256', "POST:agent_customer_kyc:{$agentId}:{$customerId}:{$idempotencyKey}"),
            'POST',
            "/api/v1/agents/{$agentId}/customers/{$customerId}/kyc",
            $correlationId,
        );

        $this->assertAgentActive($agentId);
        $this->assertLinked($agentId, $customerId, $actorId, $correlationId);

        $relationship = DB::connection('platform')
            ->table('agent.agent_customer_relationships')
            ->where('agent_id', $agentId)
            ->where('customer_id', $customerId)
            ->first();

        if ($relationship !== null && $relationship->customer_status === 'kyc_verified') {
            $this->idempotency->recordFailure($lock, new KycAlreadyCompletedException());
            throw new KycAlreadyCompletedException();
        }

        DB::connection('platform')->transaction(function () use (
            $agentId, $customerId, $actorId, $correlationId, $lock
        ) {
            DB::connection('platform')->table('platform.outbox_events')->insert([
                'id'             => Uuid::uuid7()->toString(),
                'aggregate_id'   => $customerId,
                'aggregate_type' => 'customer',
                'correlation_id' => $correlationId,
                'event_name'     => 'agent.customer.kyc_initiated',
                'event_version'  => '1.0.0',
                'payload'        => json_encode([
                    'agent_id'       => $agentId,
                    'customer_id'    => $customerId,
                    'actor_id'       => $actorId,
                    'occurred_at'    => now()->toIso8601String(),
                    'correlation_id' => $correlationId,
                ]),
                'metadata'       => json_encode(['correlation_id' => $correlationId]),
                'created_at'     => now(),
            ]);

            $this->idempotency->recordResponse($lock, 202, ['initiated' => true]);
        });
    }

    // T094 ————————————————————————————————————————————————
    public function viewCustomerWallet(
        string $agentId,
        string $customerId,
        string $actorId,
        string $correlationId,
    ): array {
        $this->assertAgentActive($agentId);
        $this->assertLinked($agentId, $customerId, $actorId, $correlationId);

        $wallet = DB::connection('platform')
            ->table('wallet.wallets')
            ->where('owner_id', $customerId)
            ->first();

        $walletId = $wallet?->id;
        $isFrozen = $wallet?->status === 'frozen';

        DB::connection('platform')->table('platform.outbox_events')->insert([
            'id'             => Uuid::uuid7()->toString(),
            'aggregate_id'   => $customerId,
            'aggregate_type' => 'customer',
            'correlation_id' => $correlationId,
            'event_name'     => 'agent.customer.wallet_viewed',
            'event_version'  => '1.0.0',
            'payload'        => json_encode([
                'agent_id'       => $agentId,
                'customer_id'    => $customerId,
                'actor_id'       => $actorId,
                'wallet_id'      => $walletId,
                'occurred_at'    => now()->toIso8601String(),
                'correlation_id' => $correlationId,
            ]),
            'metadata'       => json_encode(['correlation_id' => $correlationId]),
            'created_at'     => now(),
        ]);

        return [
            'wallet_id'          => $walletId,
            'status'             => $wallet?->status,
            'tier'               => null,
            'is_frozen'          => $isFrozen,
            'balance_disclosure' => null,
        ];
    }

    // T099 ————————————————————————————————————————————————
    public function viewCustomerTransactions(
        string $agentId,
        string $customerId,
        int    $page,
        int    $perPage,
        string $actorId,
        string $correlationId,
    ): LengthAwarePaginator {
        $this->assertAgentActive($agentId);
        $this->assertLinked($agentId, $customerId, $actorId, $correlationId);

        $paginator = DB::connection('platform')
            ->table('transaction.transaction_projections')
            ->where('customer_id', $customerId)
            ->whereRaw("metadata->>'source_agent_id' = ?", [$agentId])
            ->orderBy('created_at', 'desc')
            ->paginate($perPage, ['*'], 'page', $page);

        DB::connection('platform')->table('platform.outbox_events')->insert([
            'id'             => Uuid::uuid7()->toString(),
            'aggregate_id'   => $customerId,
            'aggregate_type' => 'customer',
            'correlation_id' => $correlationId,
            'event_name'     => 'agent.customer.transactions_viewed',
            'event_version'  => '1.0.0',
            'payload'        => json_encode([
                'agent_id'       => $agentId,
                'customer_id'    => $customerId,
                'actor_id'       => $actorId,
                'occurred_at'    => now()->toIso8601String(),
                'correlation_id' => $correlationId,
            ]),
            'metadata'       => json_encode(['correlation_id' => $correlationId]),
            'created_at'     => now(),
        ]);

        return $paginator;
    }
}
