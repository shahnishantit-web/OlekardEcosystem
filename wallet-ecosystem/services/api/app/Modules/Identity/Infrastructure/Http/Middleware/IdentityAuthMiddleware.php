<?php

declare(strict_types=1);

namespace App\Modules\Identity\Infrastructure\Http\Middleware;

use App\Modules\Identity\Domain\Contracts\DeviceBlockCheckServiceInterface;
use App\Modules\Identity\Domain\Contracts\JwksProviderContract;
use App\Modules\Identity\Domain\Exceptions\InvalidCredentialsException;
use App\Modules\Identity\Domain\Services\RuntimeSecurityPolicy;
use App\Modules\Identity\Domain\Services\SessionService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Lcobucci\Clock\SystemClock;
use Lcobucci\JWT\Configuration;
use Lcobucci\JWT\Signer\Ecdsa\Sha256;
use Lcobucci\JWT\Signer\Key\InMemory;
use Lcobucci\JWT\UnencryptedToken;
use Lcobucci\JWT\Validation\Constraint\LooseValidAt;
use Lcobucci\JWT\Validation\Constraint\PermittedFor;
use Lcobucci\JWT\Validation\Constraint\SignedWith;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpFoundation\Response;

/**
 * Validates Bearer JWT, checks session revocation, and attaches identity claims to the request.
 * Downstream controllers read claims from $request->attributes: identity.user_id, identity.session_id,
 * identity.actor_type, identity.device_id, identity.correlation_id.
 */
final class IdentityAuthMiddleware
{
    public function __construct(
        private readonly JwksProviderContract $jwks,
        private readonly SessionService $sessions,
        private readonly DeviceBlockCheckServiceInterface $deviceBlockCheck,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();

        if ($token === null) {
            return $this->unauthorized($request, 'Bearer token required.');
        }

        try {
            $claims = $this->validateJwt($token);
        } catch (\Throwable) {
            return $this->unauthorized($request, 'Token is invalid or expired.');
        }

        try {
            $session = $this->sessions->validateSession($claims['session_id']);
        } catch (InvalidCredentialsException) {
            return $this->unauthorized($request, 'Session has been revoked or expired.');
        }

        $actorType = strtoupper((string) ($claims['actor_type'] ?? ''));
        if ((string) $session->user_id !== (string) $claims['sub']
            || $actorType === ''
            || $actorType !== strtoupper((string) $session->actor_type)) {
            return $this->unauthorized($request, 'Session context does not match the access token.');
        }

        $identity = DB::connection('identity')->table('identity.users')
            ->where('id', $claims['sub'])->first(['status']);
        if ($identity === null || $identity->status !== 'active') {
            return $this->unauthorized($request, 'Identity is disabled or unavailable.');
        }

        $profileIsActive = match ($actorType) {
            'CUSTOMER' => DB::connection('identity')->table('identity.customer_users')
                ->where('identity_user_id', $claims['sub'])->where('status', 'active')->exists(),
            'AGENT' => DB::connection('platform')->table('agent.agents')
                ->where('user_id', $claims['sub'])->where('status', 'active')->exists(),
            'ADMIN' => DB::connection('identity')->table('identity.admin_users')
                ->where('identity_user_id', $claims['sub'])->where('status', 'active')->exists(),
            default => false,
        };
        if (! $profileIsActive) {
            return response()->json([
                'success' => false, 'data' => null,
                'error' => ['code' => 'ACCOUNT_CONTEXT_INACTIVE', 'message' => 'The selected account profile is unavailable.'],
                'correlation_id' => $request->header('X-Correlation-ID'), 'meta' => null,
            ], 403, ['Cache-Control' => 'no-store']);
        }

        $request->attributes->set('identity.user_id', $claims['sub']);
        $request->attributes->set('identity.session_id', $claims['session_id']);
        $request->attributes->set('identity.actor_type', $actorType);
        $request->attributes->set('identity.session_actor_type', $session->actor_type);
        $request->attributes->set('identity.device_id', $claims['device_id'] ?? '');
        // Permission claims remain available in the signed token for client UI hints only.
        // API authorization always resolves current assignments through IdentityModuleContract.

        // Agent-created accounts use a temporary PIN. Until it is replaced,
        // the bearer token may only change the PIN or end the session.
        $temporaryPin = DB::connection('identity')->table('identity.credentials')
            ->where('user_id', $claims['sub'])
            ->where('credential_type', 'pin')
            ->where('status', 'temporary')
            ->exists();
        if ($temporaryPin) {
            $path = trim($request->path(), '/');
            $allowed = str_ends_with($path, 'auth/pin/change')
                || str_ends_with($path, 'auth/logout');
            if (! $allowed) {
                return response()->json([
                    'success' => false,
                    'data' => null,
                    'error' => [
                        'code' => 'PIN_CHANGE_REQUIRED',
                        'message' => 'Change your temporary PIN before continuing.',
                        'details' => [],
                    ],
                    'correlation_id' => $request->header('X-Correlation-ID'),
                    'meta' => null,
                ], 403, ['X-Correlation-ID' => $request->header('X-Correlation-ID', '')]);
            }
        }

        // FR-E03-045: Block requests from blocked devices
        $deviceId = (string) ($claims['device_id'] ?? '');

        if ($deviceId !== '' && $this->deviceBlockCheck->isBlocked($deviceId)) {
            return response()->json([
                'success' => false,
                'error' => [
                    'code' => 'DEVICE_BLOCKED',
                    'message' => 'This device has been blocked.',
                ],
            ], 403);
        }

        app(RuntimeSecurityPolicy::class)->authorize($request, $session);

        // Domain controllers use identity attributes; Laravel FormRequests and
        // aggregation controllers also need the authenticated request user.
        // Populate it only after JWT, session, device and runtime-policy checks.
        $request->setUserResolver(fn () => new \Illuminate\Auth\GenericUser([
            'id' => $claims['sub'], 'actor_type' => $claims['actor_type'] ?? 'customer',
        ]));

        return $next($request);
    }

    /**
     * Parse and verify the JWT; return claims array on success.
     */
    private function validateJwt(string $rawJwt): array
    {
        $signingKey = $this->jwks->getSigningKey();
        if ($rawJwt === '' || $signingKey->privateKeyPem === '') {
            throw new \RuntimeException('Missing access token or signing key.');
        }
        $privateKey = openssl_pkey_get_private($signingKey->privateKeyPem);
        if ($privateKey === false) {
            throw new \RuntimeException('Invalid signing key.');
        }
        $privDetails = openssl_pkey_get_details($privateKey);

        if ($privDetails === false) {
            throw new \RuntimeException('Cannot extract public key for JWT verification.');
        }

        $publicKeyPem = $privDetails['key'];
        if ($publicKeyPem === '') {
            throw new \RuntimeException('Missing verification key.');
        }
        $audience = (string) config('app.url', 'identity-service');
        if ($audience === '') {
            throw new \RuntimeException('Missing token audience.');
        }

        $config = Configuration::forAsymmetricSigner(
            new Sha256,
            InMemory::plainText($signingKey->privateKeyPem),
            InMemory::plainText($publicKeyPem),
        );

        $parsed = $config->parser()->parse($rawJwt);
        if (! $parsed instanceof UnencryptedToken) {
            throw new \RuntimeException('Invalid access token.');
        }
        foreach (['sub', 'session_id'] as $claim) {
            if (! is_string($parsed->claims()->get($claim)) || ! Uuid::isValid($parsed->claims()->get($claim))) {
                throw new \RuntimeException('Invalid access claims.');
            }
        }

        $config->validator()->assert($parsed,
            new SignedWith($config->signer(), $config->verificationKey()),
            new LooseValidAt(new SystemClock(new \DateTimeZone('UTC'))),
            new PermittedFor($audience),
        );

        return array_map(
            static fn ($claim) => $claim,
            $parsed->claims()->all(),
        );
    }

    private function unauthorized(Request $request, string $message): Response
    {
        $correlationId = $request->header('X-Correlation-ID', '');

        return response()->json([
            'success' => false,
            'error' => [
                'code' => 'IDENTITY_022',
                'message' => $message,
                'trace_id' => $correlationId,
            ],
        ], 401, ['X-Correlation-ID' => $correlationId]);
    }
}
