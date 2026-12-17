<?php

declare(strict_types=1);

namespace App\Modules\Identity\Infrastructure\Http\Middleware;

use App\Modules\Platform\Application\Services\AuthorizationGuard;
use App\Modules\Platform\Domain\ValueObjects\Actor;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces a named permission on the authenticated actor.
 * Requires identity.auth middleware to run first (sets identity.user_id and identity.actor_type).
 * Returns 403 AUTHORIZATION_001 when permission is denied.
 */
final class RequirePermissionMiddleware
{
    public function __construct(
        private readonly AuthorizationGuard $guard,
    ) {}

    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $actorId       = (string) $request->attributes->get('identity.user_id', '');
        $actorType     = (string) $request->attributes->get('identity.actor_type', 'CUSTOMER');
        $correlationId = (string) ($request->header('X-Correlation-ID') ?? $request->attributes->get('identity.correlation_id') ?? (string) Str::uuid());

        $actor = new Actor($actorId, strtolower($actorType));

        $adminScopedPermission = $actorType === 'ADMIN'
            || str_starts_with($permission, 'admin.')
            || str_starts_with($permission, 'adminapp.')
            || str_starts_with($permission, 'configuration.')
            || str_starts_with($permission, 'events.')
            || str_starts_with($permission, 'organisation.registry.')
            || str_starts_with($permission, 'organization.registry.')
            || $request->is('v1/admin/*');
        if ($adminScopedPermission) {
            $adminContext = strtoupper($actorType) === 'ADMIN'
                && strtoupper((string) $request->attributes->get('identity.session_actor_type', '')) === 'ADMIN'
                && DB::connection('identity')->table('identity.users')
                    ->where('id', $actorId)->where('actor_type', 'ADMIN')->where('status', 'active')->exists()
                && DB::connection('identity')->table('identity.admin_users')
                    ->where('identity_user_id', $actorId)->where('status', 'active')->exists();
            if (! $adminContext) {
                return response()->json([
                    'success' => false,
                    'data' => null,
                    'error' => ['code' => 'ADMIN_ACCOUNT_REQUIRED', 'message' => 'An active Admin account and Admin-context session are required.'],
                    'correlation_id' => $correlationId,
                    'meta' => null,
                ], 403, ['Cache-Control' => 'no-store', 'X-Correlation-ID' => $correlationId]);
            }
        }

        $blockedPrefixes = match (strtoupper($actorType)) {
            'CUSTOMER' => ['admin.', 'adminapp.', 'agent.', 'configuration.', 'organisation.registry.', 'organization.registry.'],
            'AGENT' => ['admin.', 'adminapp.', 'configuration.', 'events.', 'organisation.registry.', 'organization.registry.'],
            default => [],
        };
        foreach ($blockedPrefixes as $prefix) {
            if (str_starts_with($permission, $prefix)) {
                return response()->json([
                    'success' => false,
                    'data' => null,
                    'error' => ['code' => 'AUTHORIZATION_001', 'message' => 'Permission is not available in this account context.'],
                    'correlation_id' => $correlationId,
                    'meta' => null,
                ], 403, ['X-Correlation-ID' => $correlationId]);
            }
        }

        try {
            $this->guard->require($actor, $permission, $correlationId);
        } catch (AuthorizationException) {
            return response()->json([
                'success' => false,
                'error'   => [
                    'code'     => 'AUTHORIZATION_001',
                    'message'  => 'Insufficient permissions.',
                    'trace_id' => $correlationId,
                ],
            ], 403, ['X-Correlation-ID' => $correlationId]);
        }

        return $next($request);
    }
}
