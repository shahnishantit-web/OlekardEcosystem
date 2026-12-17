<?php

declare(strict_types=1);

namespace App\Modules\Identity\Infrastructure\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

final class RequireAdminAccountContextMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $identityId = (string) $request->attributes->get('identity.user_id', '');
        $tokenActor = strtoupper((string) $request->attributes->get('identity.actor_type', ''));
        $sessionActor = strtoupper((string) $request->attributes->get('identity.session_actor_type', ''));

        $active = $tokenActor === 'ADMIN' && $sessionActor === 'ADMIN'
            && DB::connection('identity')->table('identity.users')
                ->where('id', $identityId)->where('actor_type', 'ADMIN')->where('status', 'active')->exists()
            && DB::connection('identity')->table('identity.admin_users')
                ->where('identity_user_id', $identityId)->where('status', 'active')->exists();

        if (! $active) {
            return response()->json([
                'success' => false,
                'data' => null,
                'error' => ['code' => 'ADMIN_ACCOUNT_REQUIRED', 'message' => 'An active Admin account and Admin-context session are required.'],
                'correlation_id' => $request->header('X-Correlation-ID'),
                'meta' => null,
            ], 403, ['Cache-Control' => 'no-store']);
        }

        return $next($request);
    }
}
