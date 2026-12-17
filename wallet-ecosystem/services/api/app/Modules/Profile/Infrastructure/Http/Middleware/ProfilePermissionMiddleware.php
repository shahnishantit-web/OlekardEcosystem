<?php

declare(strict_types=1);

namespace App\Modules\Profile\Infrastructure\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use App\Modules\Identity\Domain\Contracts\IdentityModuleContract;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces a named permission on admin profile routes.
 *
 * Resolves the permission from Identity's current role assignments.
 * Fails closed: if the attribute is absent or the permission is not present → 403.
 */
final class ProfilePermissionMiddleware
{
    public function __construct(private readonly IdentityModuleContract $identity) {}

    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $actorId = (string) $request->attributes->get('identity.user_id', '');

        if ($actorId === '' || (!$this->identity->hasPermission($actorId, $permission)
            && !$this->identity->hasPermission($actorId, '*'))) {
            return response()->json([
                'success' => false,
                'error'   => [
                    'code'    => 'FORBIDDEN',
                    'message' => 'Insufficient permissions.',
                    'trace_id' => $request->header('X-Correlation-ID', ''),
                ],
            ], 403);
        }

        return $next($request);
    }
}
