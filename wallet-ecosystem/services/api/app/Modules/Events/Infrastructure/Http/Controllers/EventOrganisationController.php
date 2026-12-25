<?php

declare(strict_types=1);

namespace App\Modules\Events\Infrastructure\Http\Controllers;

use App\Modules\Events\Application\EventOrganisationManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class EventOrganisationController extends Controller
{
    public function __construct(private readonly EventOrganisationManagementService $organisations) {}

    public function index(Request $request): JsonResponse
    {
        $stage = $request->query('stage', 'all');
        abort_unless(in_array($stage, ['all', 'mine', 'pending_review', 'pending_approval', 'active', 'rejected', 'suspended'], true), 422, 'Invalid Events organisation stage.');
        return response()->json(['data' => $this->organisations->index($this->actor($request), $stage)]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'registry_reference' => ['required', 'string', 'max:120'], 'display_name' => ['required', 'string', 'max:200'],
            'evidence_reference' => ['required', 'string', 'max:255'], 'country_id' => ['nullable', 'uuid'],
            'organisation_type' => ['required', 'in:event_organiser,promoter,other'],
        ]);
        return response()->json(['data' => $this->organisations->create($this->actor($request), $data)], 201);
    }

    public function review(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['decision' => ['required', 'in:pending_approval,rejected'], 'comments' => ['nullable', 'string', 'max:2000']]);
        $this->organisations->review($id, $data['decision'], $data['comments'] ?? null, $this->actor($request));
        return response()->json(['data' => ['id' => $id, 'status' => $data['decision']]]);
    }

    public function approve(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['decision' => ['required', 'in:active,rejected'], 'comments' => ['nullable', 'string', 'max:2000']]);
        $this->organisations->approve($id, $data['decision'], $data['comments'] ?? null, $this->actor($request));
        return response()->json(['data' => ['id' => $id, 'status' => $data['decision']]]);
    }

    public function staff(Request $request, string $id): JsonResponse
    {
        return response()->json(['data' => $this->organisations->staff($id, $this->actor($request))]);
    }

    public function assignStaff(Request $request, string $id): JsonResponse
    {
        if ($request->has('user_id') && $request->has('user_ids')) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'user_ids' => 'Submit either one user_id or a user_ids list, not both.',
            ]);
        }

        $data = $request->validate([
            'user_id' => ['required_without:user_ids', 'uuid'],
            'user_ids' => ['required_without:user_id', 'array', 'min:1', 'max:100'],
            'user_ids.*' => ['required', 'uuid', 'distinct'],
            'evidence_reference' => ['nullable', 'string', 'max:255'],
        ]);
        $actorId = $this->actor($request);
        $evidence = $data['evidence_reference'] ?? null;
        if (isset($data['user_ids'])) {
            return response()->json(['data' => $this->organisations->assignStaffBatch($id, $data['user_ids'], $actorId, $evidence)], 201);
        }

        return response()->json(['data' => $this->organisations->assignStaff($id, $data['user_id'], $actorId, $evidence)], 201);
    }

    public function grantGateAttendantRole(Request $request, string $id, string $userId): JsonResponse
    {
        return response()->json(['data' => $this->organisations->grantGateAttendantRole(
            $id, $userId, $this->actor($request), $this->correlationId($request),
        )]);
    }

    public function revokeStaff(Request $request, string $affiliationId): JsonResponse
    {
        $this->organisations->revokeStaff($affiliationId, $this->actor($request));
        return response()->json(['data' => ['id' => $affiliationId, 'status' => 'revoked']]);
    }

    public function candidates(Request $request): JsonResponse
    {
        $this->organisations->requireStaffAssignmentPermission($this->actor($request));
        $data = $request->validate(['q' => ['nullable', 'string', 'max:100']]);
        $query = DB::connection('identity')->table('identity.users as user')
            ->join('identity.admin_users as admin', 'admin.identity_user_id', '=', 'user.id')
            ->where('user.actor_type', 'ADMIN')->where('user.status', 'active')->where('admin.status', 'active');
        $term = trim((string) ($data['q'] ?? ''));
        if ($term !== '') $query->where(static fn ($q) => $q->where('user.email', 'ilike', '%'.$term.'%')->orWhere('user.mobile_number', 'ilike', '%'.$term.'%'));
        $admins = $query->orderBy('user.email')->limit(100)->get(['user.id', 'user.email', 'user.mobile_number'])
            ->map(static fn (object $user): array => ['id' => (string) $user->id, 'email' => $user->email, 'mobile_number' => $user->mobile_number, 'actor_type' => 'ADMIN']);
        $activeAgentIds = DB::connection('platform')->table('agent.agents')->where('status', 'active')->pluck('user_id')->all();
        $agentQuery = DB::connection('identity')->table('identity.users as user')
            ->whereIn('user.id', $activeAgentIds)->where('user.actor_type', 'AGENT')->where('user.status', 'active');
        if ($term !== '') $agentQuery->where(static fn ($q) => $q->where('user.email', 'ilike', '%'.$term.'%')->orWhere('user.mobile_number', 'ilike', '%'.$term.'%'));
        $agents = $agentQuery->orderBy('user.email')->limit(100)->get(['user.id', 'user.email', 'user.mobile_number'])
            ->map(static fn (object $user): array => ['id' => (string) $user->id, 'email' => $user->email, 'mobile_number' => $user->mobile_number, 'actor_type' => 'AGENT']);
        return response()->json(['data' => $admins->concat($agents)->values()]);
    }

    private function actor(Request $request): string { return (string) $request->attributes->get('identity.user_id', ''); }

    private function correlationId(Request $request): string
    {
        $candidate = $request->header('X-Correlation-ID');
        return is_string($candidate) && Str::isUuid($candidate) ? $candidate : (string) Str::uuid();
    }
}
