<?php

declare(strict_types=1);

namespace App\Modules\Payment\Http\Controllers\Admin;

use App\Modules\Payment\Application\Services\PaymentModuleConfigService;
use App\Modules\Payment\Application\Services\PaymentConfigDraftService;
use App\Modules\Payment\Domain\Exceptions\InvalidStateTransitionException;
use App\Modules\Payment\Domain\Exceptions\SelfApprovalNotAllowedException;
use App\Modules\Payment\Infrastructure\Models\PaymentConfigChangeDraftModel;
use App\Modules\Payment\Infrastructure\Models\PaymentModuleConfigModel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Ramsey\Uuid\Uuid;

/**
 * P20: Admin controller for module availability configuration.
 *
 * Changes are always submitted as drafts for maker-checker approval.
 * Permission enforcement via route middleware only — no $this->authorize().
 */
final class PaymentModuleConfigAdminController extends Controller
{
    public function __construct(
        private readonly PaymentModuleConfigService $moduleConfigService,
        private readonly PaymentConfigDraftService $draftService,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $modules = $this->moduleConfigService->list();

        return response()->json([
            'data' => $modules->values()->all(),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'modules'                    => ['required', 'array', 'min:1'],
            'modules.*.module_key'       => ['required', 'string', 'max:100', 'distinct'],
            'modules.*.is_enabled'       => ['nullable', 'boolean'],
            'modules.*.display_order'    => ['nullable', 'integer'],
            'modules.*.description'      => ['nullable', 'string', 'max:2000'],
        ]);

        $actorId       = (string) ($request->user()?->id ?? 'system');
        $correlationId = (string) ($request->header('X-Correlation-ID') ?? Uuid::uuid7()->toString());

        /** @var array<int, array<string, mixed>> $modules */
        $modules = $validated['modules'];
        $pendingKeys = $this->pendingModuleKeys(array_column($modules, 'module_key'));
        if ($pendingKeys !== []) {
            return response()->json([
                'error' => [
                    'code' => 'PAYMENT_MODULE_PENDING',
                    'message' => 'A request for one or more modules is already awaiting approval.',
                    'details' => array_map(static fn (string $key): array => ['module_key' => $key], $pendingKeys),
                ],
            ], 409);
        }

        $draft = $this->moduleConfigService->submitDraft(
            updates: $modules,
            actorId: $actorId,
            correlationId: $correlationId,
        );

        return response()->json([
            'requires_approval' => true,
            'draft_id'          => $draft->id,
            'message'           => 'Module config changes submitted for approval.',
        ], 202);
    }

    public function create(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'module_key'    => ['required', 'string', 'max:100', 'regex:/^[a-z][a-z0-9_]*$/D'],
            'display_name'  => ['required', 'string', 'max:128'],
            'description'   => ['nullable', 'string', 'max:2000'],
            'is_enabled'    => ['sometimes', 'boolean'],
            'display_order' => ['sometimes', 'integer', 'min:0'],
        ]);

        $moduleKey = (string) $validated['module_key'];
        if (trim((string) $validated['display_name']) === '') {
            return response()->json([
                'error' => ['code' => 'VALIDATION_ERROR', 'message' => 'Display name cannot be blank.'],
            ], 422);
        }
        if (PaymentModuleConfigModel::on('payment')->where('module_key', $moduleKey)->exists()) {
            return response()->json([
                'error' => ['code' => 'PAYMENT_MODULE_EXISTS', 'message' => 'A payment module with this key already exists.'],
            ], 409);
        }
        if (in_array($moduleKey, $this->pendingModuleKeys([$moduleKey]), true)) {
            return response()->json([
                'error' => ['code' => 'PAYMENT_MODULE_PENDING', 'message' => 'A request for this module key is already awaiting approval.'],
            ], 409);
        }

        $maxOrder = (int) (PaymentModuleConfigModel::on('payment')->max('display_order') ?? -1);
        $moduleDraft = [
            'module_key' => $moduleKey,
            'display_name' => trim((string) $validated['display_name']),
            'description' => $validated['description'] ?? null,
            'is_enabled' => (bool) ($validated['is_enabled'] ?? false),
            'display_order' => (int) ($validated['display_order'] ?? $maxOrder + 1),
        ];

        $draft = $this->moduleConfigService->submitDraft(
            updates: [$moduleDraft],
            actorId: (string) ($request->user()?->id ?? 'system'),
            correlationId: (string) ($request->header('X-Correlation-ID') ?? Uuid::uuid7()->toString()),
        );

        return response()->json([
            'requires_approval' => true,
            'draft_id' => $draft->id,
            'message' => 'Payment module submitted for approval.',
        ], 202);
    }

    public function drafts(Request $request): JsonResponse
    {
        $query = PaymentConfigChangeDraftModel::on('payment')
            ->where('change_type', 'module_config')
            ->orderByDesc('created_at');

        $status = $request->query('status', 'pending_approval');
        if (is_string($status) && $status !== '') {
            $query->where('status', $status);
        }

        $paginated = $query->paginate(20);
        $items = $paginated->getCollection()->map(static function (PaymentConfigChangeDraftModel $draft): array {
            return [
                'id' => $draft->id,
                'provider_id' => null,
                'change_type' => $draft->change_type,
                'change_payload' => $draft->change_payload ?? [],
                'status' => $draft->status->value,
                'drafted_by_actor_id' => $draft->drafted_by_actor_id,
                'reviewed_by_actor_id' => $draft->reviewed_by_actor_id,
                'reviewed_at' => $draft->reviewed_at?->toIso8601String(),
                'review_notes' => $draft->review_notes,
                'created_at' => $draft->created_at?->toIso8601String(),
                'updated_at' => $draft->updated_at?->toIso8601String(),
            ];
        })->all();

        return response()->json([
            'data' => $items,
            'pagination' => [
                'total' => $paginated->total(),
                'per_page' => $paginated->perPage(),
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
            ],
        ]);
    }

    public function approveDraft(Request $request, string $draftId): JsonResponse
    {
        $validated = $request->validate(['notes' => ['nullable', 'string', 'max:2000']]);
        try {
            $draft = $this->draftService->approveDraft(
                draftId: $draftId,
                approverActorId: (string) ($request->user()?->id ?? 'system'),
                notes: $validated['notes'] ?? null,
                correlationId: (string) ($request->header('X-Correlation-ID') ?? Uuid::uuid7()->toString()),
            );
        } catch (SelfApprovalNotAllowedException) {
            return response()->json(['error' => ['code' => 'SELF_APPROVAL_NOT_ALLOWED', 'message' => 'The drafter cannot approve their own change.']], 403);
        } catch (InvalidStateTransitionException $e) {
            return response()->json(['error' => ['code' => 'DRAFT_NOT_PENDING', 'message' => $e->getMessage()]], 409);
        }

        return response()->json(['data' => ['id' => $draft->id, 'status' => $draft->status->value]]);
    }

    public function rejectDraft(Request $request, string $draftId): JsonResponse
    {
        $validated = $request->validate(['reason' => ['required', 'string', 'max:2000']]);
        try {
            $draft = $this->draftService->rejectDraft(
                draftId: $draftId,
                reviewerActorId: (string) ($request->user()?->id ?? 'system'),
                reason: $validated['reason'],
                correlationId: (string) ($request->header('X-Correlation-ID') ?? Uuid::uuid7()->toString()),
            );
        } catch (SelfApprovalNotAllowedException) {
            return response()->json(['error' => ['code' => 'SELF_APPROVAL_NOT_ALLOWED', 'message' => 'The drafter cannot reject their own change.']], 403);
        } catch (InvalidStateTransitionException $e) {
            return response()->json(['error' => ['code' => 'DRAFT_NOT_PENDING', 'message' => $e->getMessage()]], 409);
        }

        return response()->json(['data' => ['id' => $draft->id, 'status' => $draft->status->value]]);
    }

    /** @param array<int, string> $moduleKeys
     *  @return array<int, string>
     */
    private function pendingModuleKeys(array $moduleKeys): array
    {
        $requested = array_fill_keys(array_filter($moduleKeys, 'is_string'), true);
        if ($requested === []) {
            return [];
        }

        $pending = [];
        PaymentConfigChangeDraftModel::on('payment')
            ->where('change_type', 'module_config')
            ->where('status', 'pending_approval')
            ->get(['change_payload'])
            ->each(static function (PaymentConfigChangeDraftModel $draft) use (&$pending, $requested): void {
                foreach (($draft->change_payload['modules'] ?? []) as $item) {
                    $key = $item['module_key'] ?? null;
                    if (is_string($key) && isset($requested[$key])) {
                        $pending[$key] = true;
                    }
                }
            });

        return array_keys($pending);
    }
}
