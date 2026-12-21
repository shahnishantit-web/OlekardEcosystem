<?php

declare(strict_types=1);

namespace App\Modules\CommunityFuneral\Http\Controllers;

use App\Modules\CommunityFuneral\Application\FuneralOrganisationManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

final class FuneralOrganisationController extends Controller
{
    public function __construct(private readonly FuneralOrganisationManagementService $organisations) {}

    public function index(Request $request): JsonResponse
    {
        $stage = (string) $request->query('stage', 'all');
        abort_unless(in_array($stage, ['all', 'mine', 'pending_review', 'pending_approval', 'active', 'rejected', 'suspended'], true), 422, 'Invalid Community Support organisation stage.');
        return response()->json(['data' => $this->organisations->index($this->actor($request), $stage)]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'registry_reference' => ['required', 'string', 'max:120'], 'display_name' => ['required', 'string', 'max:200'],
            'evidence_reference' => ['required', 'string', 'max:255'], 'country_id' => ['nullable', 'uuid'],
            'organisation_type' => ['nullable', 'string', 'max:40'],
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

    public function members(Request $request, string $id): JsonResponse
    {
        return response()->json(['data' => $this->organisations->members($id, $this->actor($request))]);
    }

    public function candidates(Request $request): JsonResponse
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:100']]);
        return response()->json(['data' => $this->organisations->candidates($this->actor($request), $data['q'] ?? null)]);
    }

    public function requestMembership(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['user_id' => ['required', 'uuid'], 'membership_type' => ['required', 'in:staff,member'], 'evidence_reference' => ['required', 'string', 'max:255']]);
        return response()->json(['data' => $this->organisations->requestMembership($id, $data['user_id'], $data['membership_type'], $data['evidence_reference'], $this->actor($request))], 201);
    }

    public function reviewMembership(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['decision' => ['required', 'in:active,rejected']]);
        $this->organisations->reviewMembership($id, $data['decision'], $this->actor($request));
        return response()->json(['data' => ['id' => $id, 'status' => $data['decision']]]);
    }

    public function revokeMembership(Request $request, string $id): JsonResponse
    {
        $this->organisations->revokeMembership($id, $this->actor($request));
        return response()->json(['data' => ['id' => $id, 'status' => 'revoked']]);
    }

    private function actor(Request $request): string { return (string) $request->attributes->get('identity.user_id', ''); }
}
