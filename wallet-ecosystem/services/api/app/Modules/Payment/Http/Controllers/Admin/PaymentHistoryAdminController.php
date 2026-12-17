<?php

declare(strict_types=1);

namespace App\Modules\Payment\Http\Controllers\Admin;

use App\Modules\Payment\Application\Services\PaymentHistoryService;
use App\Modules\Payment\Http\Requests\GetPaymentHistoryRequest;
use App\Modules\Identity\Domain\Contracts\IdentityModuleContract;
use App\Modules\Identity\Domain\Contracts\OrganisationMembershipAuthority;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;

final class PaymentHistoryAdminController extends Controller
{
    public function __construct(
        private readonly PaymentHistoryService $historyService,
        private readonly IdentityModuleContract $identity,
        private readonly OrganisationMembershipAuthority $organisationMembership,
    ) {
    }

    public function index(GetPaymentHistoryRequest $request): JsonResponse
    {
        $actorId = (string) $request->attributes->get('identity.user_id', '');
        $validated  = $request->validated();
        $hasPlatformPermission = $this->identity->hasPermission($actorId, 'payment.history.read.platform');
        $orgId = $validated['organisation_id'] ?? null;

        if ($hasPlatformPermission && $orgId === null) {
            $paginator = $this->historyService->getForPlatform($validated);
        } elseif ($hasPlatformPermission && $orgId !== null) {
            $paginator = $this->historyService->getForOrganisation($orgId, $validated);
        } else {
            // Org-scoped admin: must have payment.history.read.organisation
            if ($orgId === null) {
                return response()->json(['message' => 'organisation_id is required for organisation-scoped access.'], 422);
            }

            abort_unless($this->identity->hasPermission($actorId, 'payment.history.read.organisation'), 403);
            $this->organisationMembership->assertActiveStaffAffiliation($actorId, $orgId);
            $paginator = $this->historyService->getForOrganisation($orgId, $validated);
        }

        return response()->json([
            'data' => collect($paginator->items())->filter()->values(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page'     => $paginator->perPage(),
                'total'        => $paginator->total(),
                'last_page'    => $paginator->lastPage(),
            ],
        ]);
    }
}
