<?php

declare(strict_types=1);

namespace App\Modules\Admin\Infrastructure\Http\Controllers;

use App\Modules\Admin\Application\Services\UserAdminService;
use App\Modules\Admin\Infrastructure\Http\Requests\SearchUsersRequest;
use App\Modules\Admin\Infrastructure\Http\Requests\UserActionRequest;
use App\Modules\Identity\Application\Commands\RegisterUserCommand;
use App\Modules\Identity\Application\Services\PhoneNumberNormalizer;
use App\Modules\Identity\Application\Services\GeographicMembershipService;
use App\Modules\Identity\Domain\Services\RegistrationService;
use App\Modules\Identity\Domain\Contracts\UserRepositoryInterface;
use App\Modules\Identity\Domain\Exceptions\IdentifierAlreadyRegisteredException;
use App\Modules\Identity\Infrastructure\Security\IpHasher;
use App\Modules\Platform\Domain\Contracts\AuditServiceInterface;
use App\Modules\Platform\Domain\ValueObjects\AuditEventData;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

final class AdminUserController extends Controller
{
    public function __construct(
        private readonly UserAdminService $service,
        private readonly RegistrationService $registration,
        private readonly UserRepositoryInterface $users,
        private readonly IpHasher $ipHasher,
        private readonly AuditServiceInterface $audit,
        private readonly PhoneNumberNormalizer $phoneNumbers,
    ) {}

    /** Start Customer verification in the shared Identity flow; Admin never sees the OTP. */
    public function initiateOnboarding(Request $request): JsonResponse
    {
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'string', 'max:40'],
            'email' => ['nullable', 'email:rfc', 'max:255'],
            'address.line_1' => ['nullable', 'string', 'max:255'],
            'address.line_2' => ['nullable', 'string', 'max:255'],
            'address.postal_code' => ['nullable', 'string', 'max:32'],
            'address.country_id' => ['nullable', 'uuid'],
            'address.state_province_id' => ['nullable', 'uuid'],
            'address.district_id' => ['nullable', 'uuid'],
            'address.city_id' => ['nullable', 'uuid'],
        ]);
        $data['phone'] = $this->phoneNumbers->normalize($data['phone']);
        $address = $data['address'] ?? [];
        $hasAnyLocation = collect($address)->contains(fn ($value) => $value !== null && $value !== '');
        if ($hasAnyLocation && (! isset($address['country_id'], $address['district_id'], $address['city_id']) || empty($address['line_1']))) {
            throw ValidationException::withMessages(['address' => 'Provide a complete address and locality, or leave the address blank.']);
        }
        if ($hasAnyLocation) {
            app(GeographicMembershipService::class)->assertHierarchy(
                $address['country_id'], $address['state_province_id'] ?? null, $address['district_id'], $address['city_id'],
            );
        }
        $actorId = (string) $request->attributes->get('identity.user_id');
        $correlationId = $request->header('X-Correlation-ID', (string) Str::uuid());
        $idempotencyKey = (string) $request->header('Idempotency-Key', '');
        if ($idempotencyKey === '') {
            throw ValidationException::withMessages(['Idempotency-Key' => 'Idempotency-Key header is required.']);
        }

        $existing = $this->users->findByMobile($data['phone']);
        if ($existing !== null && ($existing->actor_type !== 'CUSTOMER' || $existing->status !== 'pending_verification'
            || DB::connection('identity')->table('identity.credentials')->where('user_id', $existing->id)->where('credential_type', 'pin')->exists())) {
            return response()->json(['success' => false, 'error' => ['code' => 'IDENTIFIER_ALREADY_REGISTERED', 'message' => 'This number cannot be used for a new Customer application. Ask the customer to sign in or contact support.']], 409);
        }
        if ($existing === null && ! empty($data['email']) && $this->users->findByEmail($data['email']) !== null) {
            return response()->json(['success' => false, 'error' => ['code' => 'IDENTIFIER_ALREADY_REGISTERED', 'message' => 'The supplied email is already associated with an account.']], 409);
        }

        try {
            $ipHash = $this->ipHasher->hash($request->ip() ?? '0.0.0.0');
            $challenge = $existing !== null
                ? $this->registration->reinitiatePendingRegistration($data['phone'], $correlationId, $ipHash)
                : $this->registration->initiateRegistration(new RegisterUserCommand(
                    actorType: 'CUSTOMER', correlationId: $correlationId, idempotencyKey: $idempotencyKey,
                    ipHash: $ipHash, mobileNumber: $data['phone'], email: $data['email'] ?? null,
                ));
        } catch (IdentifierAlreadyRegisteredException) {
            return response()->json(['success' => false, 'error' => ['code' => 'IDENTIFIER_ALREADY_REGISTERED', 'message' => 'An account with this phone or email already exists.']], 409);
        }

        if ($existing === null) {
            DB::connection('identity')->table('identity.users')->where('id', $challenge->user_id)->update([
                'onboarding_channel' => 'admin', 'onboarding_initiated_by' => $actorId,
            ]);
            DB::connection('identity')->table('identity.customer_users')->where('identity_user_id', $challenge->user_id)->update([
                'provisioning_source' => 'admin_assisted',
                'provisioned_by_identity_user_id' => $actorId,
                'updated_at' => now(),
            ]);
        }
        DB::connection('profile')->table('profile.user_profiles')->upsert([[
            'id' => (string) Str::orderedUuid(), 'user_id' => $challenge->user_id,
            'first_name' => $data['first_name'], 'last_name' => $data['last_name'],
            'mobile_number' => $data['phone'], 'email' => $data['email'] ?? null,
            'created_at' => now(), 'updated_at' => now(),
        ]], ['user_id'], ['first_name', 'last_name', 'mobile_number', 'email', 'updated_at']);
        if ($hasAnyLocation) {
            app(GeographicMembershipService::class)->upsertAddress(
                (string) $challenge->user_id, $address, 'admin_assisted', $actorId,
            );
        }
        $this->audit->record(new AuditEventData(
            action: $existing !== null ? 'admin.customer.onboarding.resumed' : 'admin.customer.onboarding.initiated', actorType: 'ADMIN', resourceType: 'identity.user',
            correlationId: $correlationId, outcome: 'success', actorId: $actorId, resourceId: (string) $challenge->user_id,
            afterState: ['status' => 'pending_verification', 'channel' => 'admin', 'verification' => 'otp_dispatched'],
            ipAddress: $this->ipHasher->hash($request->ip() ?? '0.0.0.0'),
        ));

        return response()->json(['data' => [
            'user_id' => $challenge->user_id, 'status' => 'pending_verification',
            'channel' => $existing?->onboarding_channel ?? 'admin', 'initiated_by' => $existing === null ? $actorId : $existing->onboarding_initiated_by,
            'phone_masked' => \App\Modules\Platform\Infrastructure\Security\PiiMasker::maskPhone($data['phone']),
            'verification' => 'pending_customer_verification',
            'next_action' => 'Customer opens the app, selects Get started, and verifies this number.',
        ]], 202, ['X-Correlation-ID' => $correlationId]);
    }

    public function list(SearchUsersRequest $request): JsonResponse
    {
        $paginator = $this->service->searchUsers(
            filters: $request->validated(),
            page:    (int) $request->query('page', 1),
            perPage: (int) $request->query('per_page', 20),
        );

        return response()->json([
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page'     => $paginator->perPage(),
                'total'        => $paginator->total(),
                'last_page'    => $paginator->lastPage(),
            ],
        ]);
    }

    public function show(Request $request, string $userId): JsonResponse
    {
        try {
            $profile = $this->service->getUserProfile($userId);
        } catch (\DomainException $e) {
            if ($e->getMessage() === 'USER_NOT_FOUND') {
                return response()->json(['message' => 'User not found'], 404);
            }
            throw $e;
        }

        return response()->json(['data' => $profile]);
    }

    public function suspend(UserActionRequest $request, string $userId): JsonResponse
    {
        try {
            $this->service->suspendUser(
                userId:  $userId,
                reason:  $request->validated('reason'),
                actorId: $request->user()->id,
                ip:      $request->ip(),
            );
        } catch (\DomainException $e) {
            return match ($e->getMessage()) {
                'USER_NOT_FOUND'      => response()->json(['message' => 'User not found'], 404),
                'USER_ALREADY_SUSPENDED' => response()->json(['message' => 'User is already suspended'], 409),
                default               => throw $e,
            };
        }

        return response()->json(['data' => ['action_type' => 'suspend_user', 'user_id' => $userId]]);
    }

    public function reactivate(UserActionRequest $request, string $userId): JsonResponse
    {
        try {
            $this->service->reactivateUser(
                userId:  $userId,
                reason:  $request->validated('reason'),
                actorId: $request->user()->id,
                ip:      $request->ip(),
            );
        } catch (\DomainException $e) {
            return match ($e->getMessage()) {
                'USER_NOT_FOUND'   => response()->json(['message' => 'User not found'], 404),
                'USER_ALREADY_ACTIVE' => response()->json(['message' => 'User is already active'], 409),
                default            => throw $e,
            };
        }

        return response()->json(['data' => ['action_type' => 'reactivate_user', 'user_id' => $userId]]);
    }

    public function resetAuth(UserActionRequest $request, string $userId): JsonResponse
    {
        try {
            $this->service->resetUserAuth(
                userId:  $userId,
                reason:  $request->validated('reason'),
                actorId: $request->user()->id,
                ip:      $request->ip(),
            );
        } catch (\DomainException $e) {
            if ($e->getMessage() === 'USER_NOT_FOUND') {
                return response()->json(['message' => 'User not found'], 404);
            }
            throw $e;
        }

        return response()->json(['data' => ['action_type' => 'reset_auth', 'user_id' => $userId]]);
    }

    public function sessions(Request $request, string $userId): JsonResponse
    {
        $sessions = $this->service->listSessions($userId);
        return response()->json(['data' => $sessions]);
    }

    public function terminateSession(UserActionRequest $request, string $userId, string $sessionId): JsonResponse
    {
        try {
            $this->service->terminateSession(
                userId:    $userId,
                sessionId: $sessionId,
                reason:    $request->validated('reason'),
                actorId:   $request->user()->id,
                ip:        $request->ip(),
            );
        } catch (\DomainException $e) {
            return match ($e->getMessage()) {
                'SESSION_NOT_FOUND'     => response()->json(['message' => 'Session not found'], 404),
                'SESSION_ALREADY_REVOKED' => response()->json(['message' => 'Session is already revoked'], 409),
                default                 => throw $e,
            };
        }

        return response()->json(['data' => ['action_type' => 'terminate_session', 'session_id' => $sessionId]]);
    }
}
