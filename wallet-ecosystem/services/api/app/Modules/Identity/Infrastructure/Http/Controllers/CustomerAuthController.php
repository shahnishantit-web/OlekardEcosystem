<?php

declare(strict_types=1);

namespace App\Modules\Identity\Infrastructure\Http\Controllers;

use App\Modules\Identity\Application\Commands\LoginWithPinCommand;
use App\Modules\Identity\Application\Commands\CreatePinCommand;
use App\Modules\Identity\Application\Commands\RegisterUserCommand;
use App\Modules\Identity\Application\Commands\VerifyOtpCommand;
use App\Modules\Identity\Application\Services\PhoneNumberNormalizer;
use App\Modules\Identity\Application\Services\ReviewedOrganisationMembershipService;
use App\Modules\Identity\Domain\Contracts\TokenServiceContract;
use App\Modules\Identity\Domain\Contracts\UserRepositoryInterface;
use App\Modules\Identity\Domain\Exceptions\AccountLockedException;
use App\Modules\Identity\Domain\Exceptions\DeviceBlockedException;
use App\Modules\Identity\Domain\Exceptions\DeviceVerificationRequiredException;
use App\Modules\Identity\Domain\Exceptions\IdentifierAlreadyRegisteredException;
use App\Modules\Identity\Domain\Exceptions\InvalidCredentialsException;
use App\Modules\Identity\Domain\Exceptions\OtpInvalidOrExpiredException;
use App\Modules\Identity\Domain\Exceptions\OtpRateLimitException;
use App\Modules\Identity\Domain\Exceptions\PinComplexityException;
use App\Modules\Identity\Domain\Exceptions\PinBlockedException;
use App\Modules\Identity\Domain\Services\CredentialService;
use App\Modules\Identity\Domain\Services\AuthenticationService;
use App\Modules\Identity\Domain\Services\RegistrationService;
use App\Modules\Platform\Domain\Contracts\AuditServiceInterface;
use App\Modules\Platform\Domain\ValueObjects\AuditEventData;
use App\Modules\Identity\Infrastructure\Cache\IdentityRedisKeys;
use App\Modules\Identity\Infrastructure\Security\IpHasher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;

/**
 * Customer-facing auth endpoints.
 * Wraps the generic Identity services with phone-first, challenge-based
 * login and OTP-gated registration flows expected by the Flutter customer app.
 */
final class CustomerAuthController extends Controller
{
    private const LOGIN_CHALLENGE_TTL = 300; // 5 minutes
    private const RAW_FINGERPRINT_PREFIX = 'mobile-customer-';

    public function __construct(
        private readonly RegistrationService   $registration,
        private readonly AuthenticationService $authentication,
        private readonly CredentialService     $credentialService,
        private readonly TokenServiceContract  $tokenService,
        private readonly UserRepositoryInterface $users,
        private readonly IpHasher              $ipHasher,
        private readonly AuditServiceInterface $audit,
        private readonly PhoneNumberNormalizer $phoneNumbers,
        private readonly ReviewedOrganisationMembershipService $organisationRegistry,
    ) {}

    // -------------------------------------------------------------------------
    // Registration
    // -------------------------------------------------------------------------

    /**
     * POST /v1/customer/auth/register/initiate
     * Expects: {phone, first_name, last_name}
     * Returns: {otp_reference}
     */
    public function initiateRegistration(Request $request): JsonResponse
    {
        $correlationId = $request->header('X-Correlation-ID', (string) Str::uuid());
        $phoneInput = $request->input('phone');
        if (! is_string($phoneInput) || trim($phoneInput) === '') {
            return $this->errorResponse('VALIDATION', 'phone is required.', 422, $correlationId);
        }
        $request->validate([
            'phone' => ['string', 'max:40'],
            'address.line_1' => ['nullable', 'string', 'max:255'],
            'address.line_2' => ['nullable', 'string', 'max:255'],
            'address.postal_code' => ['nullable', 'string', 'max:32'],
            'address.country_id' => ['nullable', 'uuid', 'required_with:address.city_id'],
            'address.district_id' => ['nullable', 'uuid', 'required_with:address.city_id'],
            'address.state_province_id' => ['nullable', 'uuid'],
            'address.city_id' => ['nullable', 'uuid', 'required_with:address.country_id,address.district_id'],
            'address.country_code' => ['nullable', 'string', 'size:2'],
        ]);
        $address = (array) $request->input('address', []);
        if (isset($address['country_id'], $address['district_id'], $address['city_id'])) {
            if (empty($address['line_1'])) {
                throw \Illuminate\Validation\ValidationException::withMessages(['address.line_1' => 'Address line is required when selecting a city.']);
            }
            app(\App\Modules\Identity\Application\Services\GeographicMembershipService::class)->assertHierarchy(
                $address['country_id'], $address['state_province_id'] ?? null, $address['district_id'], $address['city_id'],
            );
        }
        $idempotencyKey = $request->header('X-Idempotency-Key', '');
        $ipHash         = $this->ipHasher->hash($request->ip() ?? '0.0.0.0');

        $phone     = $this->phoneNumbers->normalize($phoneInput);
        $firstName = (string) $request->input('first_name', '');
        $lastName  = (string) $request->input('last_name', '');

        try {
            $existingUser = $this->users->findByMobile($phone);
            if ($existingUser !== null && $existingUser->actor_type === 'CUSTOMER'
                && $existingUser->status === 'pending_kyc'
                && ! DB::connection('identity')->table('identity.credentials')
                    ->where('user_id', $existingUser->id)->where('credential_type', 'pin')->exists()) {
                $challenge = $this->registration->initiateAgentCustomerActivation($phone, $correlationId, $ipHash);
            } elseif ($existingUser !== null
                && $existingUser->actor_type === 'CUSTOMER'
                && $existingUser->status === 'pending_verification'
                && ! DB::connection('identity')->table('identity.credentials')
                    ->where('user_id', $existingUser->id)->where('credential_type', 'pin')->exists()) {
                $challenge = $this->registration->reinitiatePendingRegistration($phone, $correlationId, $ipHash);
            } elseif ($existingUser !== null) {
                // Keep the initiation response indistinguishable from a new
                // registration. Account state is disclosed only after OTP proof.
                $challenge = $this->registration->initiateExistingAccountVerification(
                    $phone, (string) $existingUser->id, (string) $existingUser->actor_type,
                    $correlationId, $ipHash,
                );
            } else {
                $challenge = $this->registration->initiateRegistration(new RegisterUserCommand(
                    actorType:      'CUSTOMER',
                    correlationId:  $correlationId,
                    idempotencyKey: $idempotencyKey,
                    ipHash:         $ipHash,
                    mobileNumber:   $phone,
                    email:          null,
                ));
            }

            // Admin-assisted applications already have profile names. A new
            // self-service registration collects them only after OTP proof.
            if ($existingUser === null && ($firstName !== '' || $lastName !== '')) {
                DB::connection('profile')->table('profile.user_profiles')->upsert(
                    [[
                        'id' => (string) Str::orderedUuid(), 'user_id' => $challenge->user_id,
                        'first_name' => $firstName ?: null, 'last_name' => $lastName ?: null,
                        'mobile_number' => $phone, 'email' => $existingUser?->email,
                        'created_at' => now(), 'updated_at' => now(),
                    ]],
                    ['user_id'],
                    ['first_name', 'last_name', 'mobile_number', 'email', 'updated_at'],
                );
            }

            if ($existingUser === null) {
                DB::connection('identity')->table('identity.users')->where('id', $challenge->user_id)
                    ->whereNull('onboarding_channel')->update(['onboarding_channel' => 'customer_app', 'updated_at' => now()]);
            }

            if (isset($address['country_id'], $address['district_id'], $address['city_id'])) {
                app(\App\Modules\Identity\Application\Services\GeographicMembershipService::class)->upsertAddress(
                    (string) $challenge->user_id, $address, 'customer_self_service', (string) $challenge->user_id,
                );
            }

            return response()->json([
                'success'       => true,
                'otp_reference' => $challenge->id,
                'expires_at'    => $challenge->expires_at,
            ], 202, ['X-Correlation-ID' => $correlationId]);
        } catch (IdentifierAlreadyRegisteredException) {
            return $this->errorResponse('IDENTITY_007', 'Unable to start verification. Check the number or try again later.', 409, $correlationId);
        } catch (OtpRateLimitException) {
            return $this->errorResponse('IDENTITY_005', 'Rate limit exceeded. Try again later.', 429, $correlationId);
        }
    }

    /**
     * POST /v1/customer/auth/register/verify
     * Expects: {otp_reference, otp_code}
     * Returns: {registration_token}
     */
    public function verifyRegistration(Request $request): JsonResponse
    {
        $correlationId  = $request->header('X-Correlation-ID', (string) Str::uuid());
        $idempotencyKey = $request->header('X-Idempotency-Key', '');
        $ipHash         = $this->ipHasher->hash($request->ip() ?? '0.0.0.0');

        try {
            $challenge = $this->registration->verifyOtp(new VerifyOtpCommand(
                challengeId:    (string) $request->input('otp_reference', ''),
                otp:            (string) $request->input('otp_code', ''),
                correlationId:  $correlationId,
                idempotencyKey: $idempotencyKey,
                ipHash:         $ipHash,
            ));

            $verifiedUser = $challenge->user_id !== null ? $this->users->findById((string) $challenge->user_id) : null;
            $hasPin = $verifiedUser !== null && DB::connection('identity')->table('identity.credentials')
                ->where('user_id', $verifiedUser->id)->where('credential_type', 'pin')->exists();

            if ($verifiedUser === null || $verifiedUser->actor_type !== 'CUSTOMER'
                || ($verifiedUser->status !== 'pending_verification' && $verifiedUser->status !== 'pending_kyc')
                || ($verifiedUser->status === 'pending_verification' && $hasPin)
                || ($verifiedUser->status === 'pending_kyc' && $hasPin)) {
                return response()->json([
                    'success' => true,
                    'next_action' => 'sign_in',
                    'message' => 'Your number is verified. Sign in or use account recovery to continue.',
                ], 200, ['X-Correlation-ID' => $correlationId]);
            }

            // Issue a single-use registration token (same mechanism as setup_token).
            $rawToken  = base64_encode(random_bytes(32));
            $tokenHash = hash('sha256', $rawToken);
            Redis::connection(IdentityRedisKeys::REDIS_CONNECTION)
                ->setex(IdentityRedisKeys::setupToken($tokenHash), 600, (string) $challenge->user_id);

            return response()->json([
                'success'            => true,
                'registration_token' => $rawToken,
                'next_action'        => $verifiedUser->status === 'pending_kyc' ? 'agent_customer_activation' : 'finish_setup',
                'prefill'             => $verifiedUser->status === 'pending_verification'
                    ? $this->verifiedNamePrefill((string) $verifiedUser->id)
                    : null,
            ], 200, ['X-Correlation-ID' => $correlationId]);
        } catch (OtpInvalidOrExpiredException) {
            return $this->errorResponse('IDENTITY_003', 'OTP is invalid or expired.', 401, $correlationId);
        }
    }

    /** Finish setup after phone verification. Legacy clients may still omit PIN fields. */
    public function completeRegistration(Request $request): JsonResponse
    {
        $correlationId = $request->header('X-Correlation-ID', (string) Str::uuid());
        $ipHash        = $this->ipHasher->hash($request->ip() ?? '0.0.0.0');
        $data = $request->validate([
            'first_name' => ['required_with:pin', 'string', 'max:100'],
            'last_name' => ['required_with:pin', 'string', 'max:100'],
            'pin' => ['sometimes', 'required', 'string', 'regex:/^\d{6}$/'],
            'pin_confirmation' => ['required_with:pin', 'same:pin'],
            'terms_accepted' => ['required_with:pin', 'accepted'],
            'email' => ['nullable', 'email:rfc', 'max:255'],
        ]);

        $authorization = trim((string) $request->header('Authorization', ''));
        $rawToken = preg_match('/^Bearer\s+(\S+)$/i', $authorization, $matches) === 1
            ? $matches[1]
            : '';
        $tokenHash = hash('sha256', $rawToken);

        $userId = Redis::connection(IdentityRedisKeys::REDIS_CONNECTION)
            ->get(IdentityRedisKeys::setupToken($tokenHash));

        if (!$userId) {
            return $this->errorResponse('IDENTITY_018', 'Invalid or expired registration token.', 401, $correlationId);
        }

        $user = $this->users->findById((string) $userId);
        if ($user === null || $user->actor_type !== 'CUSTOMER') {
            return $this->errorResponse('IDENTITY_018', 'Invalid or expired registration token.', 401, $correlationId);
        }

        $isNewSetup = isset($data['pin']);
        if ($isNewSetup && $user->status !== 'pending_verification') {
            return $this->errorResponse('IDENTITY_018', 'This registration flow is no longer available. Sign in or contact support.', 409, $correlationId);
        }

        try {
            if ($isNewSetup) {
                $existingPin = DB::connection('identity')->table('identity.credentials')
                    ->where('user_id', (string) $userId)
                    ->where('credential_type', 'pin')
                    ->first(['credential_hash', 'status']);
                if ($existingPin === null) {
                    $this->credentialService->createPin(new CreatePinCommand(
                        userId: (string) $userId,
                        pin: $data['pin'],
                        correlationId: $correlationId,
                        ipHash: $ipHash,
                    ));
                } elseif ($existingPin->status !== 'active' || ! Hash::driver('argon2id')->check($data['pin'], $existingPin->credential_hash)) {
                    return $this->errorResponse('IDENTITY_019', 'Setup was already completed with another PIN. Sign in or use account recovery.', 409, $correlationId);
                }
                DB::connection('profile')->table('profile.user_profiles')->upsert([[
                    'id' => (string) Str::orderedUuid(), 'user_id' => (string) $userId,
                    'first_name' => trim($data['first_name']), 'last_name' => trim($data['last_name']),
                    'mobile_number' => $user->mobile_number, 'created_at' => now(), 'updated_at' => now(),
                ]], ['user_id'], ['first_name', 'last_name', 'mobile_number', 'updated_at']);
                DB::connection('identity')->transaction(function () use ($userId): void {
                    $activated = DB::connection('identity')->table('identity.users')->where('id', (string) $userId)
                        ->where('status', 'pending_verification')->update(['status' => 'active', 'updated_at' => now()]);
                    if ($activated > 0) {
                        DB::connection('identity')->table('identity.customer_users')
                            ->where('identity_user_id', (string) $userId)
                            ->whereNotIn('status', ['suspended', 'closed', 'deactivated'])
                            ->update(['status' => 'active', 'updated_at' => now()]);
                    }
                    $this->organisationRegistry->completePendingStaffInvitations((string) $userId);
                });

                $termsVersion = (string) config('identity.customer_terms_version', 'customer-onboarding-v1');
                $this->audit->record(new AuditEventData(
                    action: 'identity.customer.terms-accepted', actorType: 'CUSTOMER', resourceType: 'identity.user',
                    correlationId: $correlationId, outcome: 'success', actorId: (string) $userId, resourceId: (string) $userId,
                    afterState: ['terms_version' => $termsVersion, 'accepted' => true], ipAddress: $ipHash,
                ));
            } else {
                // Compatibility for older clients and the Agent-assisted pending_kyc flow.
                $temporaryPin = (string) config('identity_poc.default_temporary_pin', '111111');
                if (preg_match('/^\d{6}$/', $temporaryPin) !== 1) $temporaryPin = '111111';
                $this->credentialService->createTemporaryPin(new CreatePinCommand(
                    userId: (string) $userId, pin: $temporaryPin, correlationId: $correlationId, ipHash: $ipHash,
                ));
            }
        } catch (\DomainException $exception) {
            return $this->errorResponse('IDENTITY_019', $exception->getMessage(), 409, $correlationId);
        } catch (PinComplexityException $exception) {
            return $this->errorResponse('PIN_POLICY', $exception->getMessage(), 422, $correlationId);
        }

        if (($data['email'] ?? null) !== null) {
            DB::connection('profile')->table('profile.user_profiles')
                ->where('user_id', (string) $userId)->update(['email' => $data['email'], 'updated_at' => now()]);
        }

        // Consume only after successful credential/profile completion.
        Redis::connection(IdentityRedisKeys::REDIS_CONNECTION)->del(IdentityRedisKeys::setupToken($tokenHash));

        // Pre-trust the device that just completed phone OTP verification.
        $phone          = $user?->mobile_number ?? '';
        $rawFingerprint = self::RAW_FINGERPRINT_PREFIX . $phone;
        $fingerprintHash = hash('sha256', $rawFingerprint);

        $deviceRow = [
            'device_name'        => 'Customer App (registered)',
            'platform'           => 'mobile',
            'status'             => 'trusted',
            'trusted_at'         => now(),
            'last_seen_at'       => now(),
            'updated_at'         => now(),
        ];

        $deviceId = DB::connection('identity')->table('identity.devices')
            ->where('user_id', (string) $userId)
            ->where('device_fingerprint', $fingerprintHash)
            ->value('id');

        if ($deviceId === null) {
            $deviceId = (string) Str::orderedUuid();
            DB::connection('identity')->table('identity.devices')->insert($deviceRow + [
                'id'                 => $deviceId,
                'user_id'            => (string) $userId,
                'device_fingerprint' => $fingerprintHash,
                'created_at'         => now(),
            ]);
        } else {
            DB::connection('identity')->table('identity.devices')
                ->where('id', $deviceId)
                ->update($deviceRow);
        }

        // Issue token pair directly (device trust already established).
        $session = $this->tokenService->issueTokenPair(
            $user,
            $deviceId,
            'CUSTOMER',
            $ipHash,
            $correlationId,
        );

        $profile = DB::connection('profile')->table('profile.user_profiles')
            ->where('user_id', (string) $userId)
            ->first();

        $mustChangePin = ! $isNewSetup;
        return response()->json([
            'success'       => true,
            'access_token'  => $session->accessToken,
            'refresh_token' => $session->refreshToken,
            'expires_in'    => $session->expiresIn,
            'must_change_pin' => $mustChangePin,
            'status' => $isNewSetup ? 'active' : $user->status,
            'next_action' => $isNewSetup ? 'home' : 'change_temporary_pin',
            'customer'      => $this->buildCustomerPayload((string) $userId, $phone, $profile),
        ], 200, ['X-Correlation-ID' => $correlationId]);
    }

    // -------------------------------------------------------------------------
    // Login (two-step challenge)
    // -------------------------------------------------------------------------

    /**
     * POST /v1/customer/auth/login
     * Expects: {phone, method}
     * Returns: {challenge_token, method}
     */
    public function initiateLogin(Request $request): JsonResponse
    {
        $correlationId = $request->header('X-Correlation-ID', (string) Str::uuid());

        $phoneInput = (string) $request->input('phone', '');
        $method = (string) $request->input('method', 'pin');

        if ($phoneInput === '') {
            return $this->errorResponse('VALIDATION', 'phone is required.', 422, $correlationId);
        }
        $phone = $this->phoneNumbers->normalize($phoneInput);

        // Store phone + method in Redis; hand client an opaque challenge token.
        $rawToken   = base64_encode(random_bytes(32));
        $tokenHash  = hash('sha256', $rawToken);

        Redis::connection(IdentityRedisKeys::REDIS_CONNECTION)->setex(
            "identity:customer_login_challenge:{$tokenHash}",
            self::LOGIN_CHALLENGE_TTL,
            json_encode(['phone' => $phone, 'method' => $method]),
        );

        return response()->json([
            'success'         => true,
            'challenge_token' => $rawToken,
            'method'          => $method,
        ], 200, ['X-Correlation-ID' => $correlationId]);
    }

    /**
     * POST /v1/customer/auth/login/verify
     * Expects: {challenge_token, pin}
     * Returns: {access_token, refresh_token, expires_in, customer}
     */
    public function verifyLogin(Request $request): JsonResponse
    {
        $correlationId  = $request->header('X-Correlation-ID', (string) Str::uuid());
        $idempotencyKey = $request->header('X-Idempotency-Key', '');
        $ipHash         = $this->ipHasher->hash($request->ip() ?? '0.0.0.0');

        // The central identity service verifies the entered PIN against its
        // server-side hash. A newly salted client bcrypt hash is not a PIN.
        // Accept the historical field name for numeric PIN clients only.
        $request->merge(['pin' => $request->input('pin', $request->input('pin_hash'))]);
        $validated = $request->validate([
            'challenge_token' => ['required', 'string', 'max:255'],
            'pin' => ['required', 'string', 'max:255', 'regex:/^[0-9]+$/'],
        ]);
        $rawToken = $validated['challenge_token'];
        $pin = $validated['pin'];

        $tokenHash    = hash('sha256', $rawToken);
        $challengeKey = "identity:customer_login_challenge:{$tokenHash}";

        $challengeJson = Redis::connection(IdentityRedisKeys::REDIS_CONNECTION)->get($challengeKey);

        if (! is_string($challengeJson) || $challengeJson === '') {
            return $this->errorResponse('IDENTITY_003', 'Challenge token is invalid or expired.', 401, $correlationId);
        }

        $challenge = json_decode($challengeJson, true);
        if (! is_array($challenge) || ! is_string($challenge['phone'] ?? null)) {
            return $this->errorResponse('IDENTITY_003', 'Challenge token is invalid or expired.', 401, $correlationId);
        }
        $phone     = $challenge['phone'];

        // Use deterministic fingerprint so pre-seeded trusted devices are matched.
        $rawFingerprint = self::RAW_FINGERPRINT_PREFIX . $phone;

        try {
            $session = $this->authentication->loginWithPin(new LoginWithPinCommand(
                identifier:           $phone,
                pin:                  $pin,
                correlationId:        $correlationId,
                idempotencyKey:       $idempotencyKey,
                ipHash:               $ipHash,
                rawDeviceFingerprint: $rawFingerprint,
                deviceName:           'Customer App',
                platform:             'mobile',
                actorContext:         'CUSTOMER',
            ));

            // Consume challenge (single-use).
            Redis::connection(IdentityRedisKeys::REDIS_CONNECTION)->del($challengeKey);

            $profile = DB::connection('profile')->table('profile.user_profiles')
                ->where('user_id', $session->userId)
                ->first();
            $mustChangePin = DB::connection('identity')->table('identity.credentials')
                ->where('user_id', $session->userId)
                ->where('credential_type', 'pin')
                ->where('status', 'temporary')
                ->exists();

            return response()->json([
                'success'       => true,
                'access_token'  => $session->accessToken,
                'refresh_token' => $session->refreshToken,
                'expires_in'    => $session->expiresIn,
                'must_change_pin' => $mustChangePin,
                'customer'      => $this->buildCustomerPayload($session->userId, $phone, $profile),
            ], 200, ['X-Correlation-ID' => $correlationId]);
        } catch (DeviceVerificationRequiredException $e) {
            return response()->json([
                'success' => false,
                'error'   => [
                    'code'         => 'IDENTITY_023',
                    'message'      => 'Device verification required.',
                    'challenge_id' => $e->challengeId,
                    'trace_id'     => $correlationId,
                ],
            ], 403, ['X-Correlation-ID' => $correlationId]);
        } catch (DeviceBlockedException) {
            return $this->errorResponse('DEVICE_BLOCKED', 'Device is blocked. Contact support.', 403, $correlationId);
        } catch (PinBlockedException) {
            return $this->errorResponse('IDENTITY_016', 'PIN is blocked. Use recovery flow to unblock.', 423, $correlationId);
        } catch (InvalidCredentialsException) {
            return $this->errorResponse('IDENTITY_002', 'Invalid credentials.', 401, $correlationId);
        } catch (AccountLockedException $exception) {
            $lockedUntil = $exception->lockedUntil;
            $retryAfterSeconds = $lockedUntil === null
                ? null
                : max(0, $lockedUntil->getTimestamp() - now()->timestamp);

            return response()->json([
                'success' => false,
                'error' => [
                    'code' => 'IDENTITY_004',
                    'message' => 'Account is locked.',
                    'retry_after_seconds' => $retryAfterSeconds,
                    'locked_until' => $lockedUntil?->format(DATE_ATOM),
                    'trace_id' => $correlationId,
                ],
            ], 423, array_filter([
                'X-Correlation-ID' => $correlationId,
                'Retry-After' => $retryAfterSeconds === null
                    ? null
                    : (string) $retryAfterSeconds,
            ], static fn (mixed $value): bool => $value !== null));
        }
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    /** @param object|null $profile */
    private function verifiedNamePrefill(string $userId): array
    {
        $profile = DB::connection('profile')->table('profile.user_profiles')
            ->where('user_id', $userId)->first(['first_name', 'last_name']);

        return [
            'first_name' => $profile?->first_name,
            'last_name' => $profile?->last_name,
        ];
    }

    /** @param object|null $profile */
    private function buildCustomerPayload(string $userId, string $phone, mixed $profile): array
    {
        $latestKycStatus = DB::connection('kyc')->table('kyc.kyc_cases')
            ->where('user_id', $userId)
            ->orderByDesc('created_at')
            ->value('status');
        $customerKycStatus = match ($latestKycStatus) {
            'approved' => 'approved',
            'rejected' => 'rejected',
            null => 'none',
            default => 'pending',
        };

        return [
            'id'         => $userId,
            'phone'      => $phone,
            'email'      => $profile?->email,
            'first_name' => $profile?->first_name ?? 'Customer',
            'last_name'  => $profile?->last_name ?? 'User',
            'avatar_url' => null,
            'kyc_status' => $customerKycStatus,
            'locale'     => 'en',
            'created_at' => $profile
                ? \Carbon\Carbon::parse($profile->created_at)->toIso8601String()
                : now()->toIso8601String(),
        ];
    }

    private function errorResponse(string $code, string $message, int $status, string $correlationId): JsonResponse
    {
        return response()->json([
            'success' => false,
            'error'   => ['code' => $code, 'message' => $message, 'trace_id' => $correlationId],
        ], $status, ['X-Correlation-ID' => $correlationId]);
    }
}
