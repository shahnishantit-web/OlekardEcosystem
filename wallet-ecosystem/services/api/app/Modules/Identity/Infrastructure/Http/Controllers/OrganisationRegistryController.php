<?php

declare(strict_types=1);

namespace App\Modules\Identity\Infrastructure\Http\Controllers;

use App\Modules\Identity\Application\Services\ReviewedOrganisationMembershipService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;

final class OrganisationRegistryController extends Controller
{
    public function __construct(
        private readonly ReviewedOrganisationMembershipService $registry,
        private readonly \App\Modules\Identity\Application\Services\GeographicMembershipService $geography,
    ) {}

    public function requestOrganisation(Request $request): JsonResponse
    {
        $data = $request->validate([
            'registry_reference' => ['required', 'string', 'max:120'],
            'display_name' => ['required', 'string', 'max:200'],
            'evidence_reference' => ['required', 'string', 'max:255'],
            'country_id' => ['nullable', 'uuid'],
        ]);
        return response()->json(['data' => $this->registry->requestOrganisation(
            $data['registry_reference'], $data['display_name'], $data['evidence_reference'], $this->actor($request), $data['country_id'] ?? null,
        )], 201);
    }

    public function updateOrganisation(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            'registry_reference' => ['required', 'string', 'max:120'],
            'display_name' => ['required', 'string', 'max:200'],
            'country_id' => ['nullable', 'uuid'],
        ]);
        return response()->json(['data' => $this->registry->updateOrganisation(
            $id, $data['registry_reference'], $data['display_name'], $this->actor($request), $data['country_id'] ?? null,
        )]);
    }

    public function deleteOrganisation(Request $request, string $id): JsonResponse
    {
        $this->registry->deleteOrganisation($id, $this->actor($request));
        return response()->json(['data' => ['id' => $id, 'status' => 'deleted']]);
    }

    public function index(Request $request): JsonResponse
    {
        $actor = $this->actor($request);
        $stage = $request->query('stage', 'review');
        abort_unless(in_array($stage, ['mine', 'review', 'approval', 'active', 'all'], true), 422, 'Invalid organisation queue stage.');
        return response()->json(['data' => $this->registry->organisationQueue($actor, $stage)]);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        return response()->json(['data' => $this->registry->organisationDetails($id, $this->actor($request))]);
    }

    public function reviewOrganisation(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['decision' => ['required', 'in:pending_approval,rejected'], 'comments' => ['nullable', 'string', 'max:2000']]);
        $this->registry->reviewOrganisation($id, $data['decision'], $this->actor($request), $data['comments'] ?? null);
        return response()->json(['data' => ['id' => $id, 'status' => $data['decision']]]);
    }

    public function approveOrganisation(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['decision' => ['required', 'in:active,rejected'], 'comments' => ['nullable', 'string', 'max:2000']]);
        $this->registry->approveOrganisation($id, $data['decision'], $data['comments'] ?? null, $this->actor($request));
        return response()->json(['data' => ['id' => $id, 'status' => $data['decision']]]);
    }

    public function suspendOrganisation(Request $request, string $id): JsonResponse
    {
        $this->registry->suspendOrganisation($id, $this->actor($request));
        return response()->json(['data' => ['id' => $id, 'status' => 'suspended']]);
    }

    public function requestMembership(Request $request, string $id): JsonResponse
    {
        abort(410, 'Individual email-based membership requests have been replaced by city-based membership rules.');
    }

    public function previewMembershipRule(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            'country_id' => ['required', 'uuid'], 'district_id' => ['required', 'uuid'],
            'state_province_id' => ['required', 'uuid'], 'city_id' => ['required', 'uuid'],
        ]);
        return response()->json(['data' => $this->geography->preview(
            $id, $data['country_id'], $data['state_province_id'], $data['district_id'], $data['city_id'], $this->actor($request),
        )]);
    }

    public function configureMembershipRule(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            'country_id' => ['required', 'uuid'], 'district_id' => ['required', 'uuid'],
            'state_province_id' => ['required', 'uuid'], 'city_id' => ['required', 'uuid'],
        ]);
        return response()->json(['data' => $this->geography->configureRule(
            $id, $data['country_id'], $data['state_province_id'], $data['district_id'], $data['city_id'], $this->actor($request),
        )], 201);
    }

    public function showMembershipRule(Request $request, string $id): JsonResponse
    {
        $actor = $this->actor($request);
        abort_unless(app(\App\Modules\Identity\Domain\Contracts\IdentityModuleContract::class)->hasPermission($actor, 'organisation.registry.read'), 403);
        $rule = \Illuminate\Support\Facades\DB::connection('identity')->table('identity.organisation_membership_rules as rule')
            ->leftJoin('identity.geographic_countries as country', 'country.id', '=', 'rule.country_id')
            ->leftJoin('identity.geographic_states as state', 'state.id', '=', 'rule.state_province_id')
            ->leftJoin('identity.geographic_districts as district', 'district.id', '=', 'rule.district_id')
            ->leftJoin('identity.geographic_cities as city', 'city.id', '=', 'rule.city_id')
            ->leftJoin('identity.geographic_locations as legacy_country', 'legacy_country.id', '=', 'rule.country_id')
            ->leftJoin('identity.geographic_locations as legacy_state', 'legacy_state.id', '=', 'rule.state_province_id')
            ->leftJoin('identity.geographic_locations as legacy_district', 'legacy_district.id', '=', 'rule.district_id')
            ->leftJoin('identity.geographic_locations as legacy_city', 'legacy_city.id', '=', 'rule.city_id')
            ->where('rule.organisation_id', $id)
            ->first(['rule.*',
                \Illuminate\Support\Facades\DB::raw('COALESCE(country.display_name, legacy_country.display_name) as country_name'),
                \Illuminate\Support\Facades\DB::raw('COALESCE(state.display_name, legacy_state.display_name) as state_province_name'),
                \Illuminate\Support\Facades\DB::raw('COALESCE(district.display_name, legacy_district.display_name) as district_name'),
                \Illuminate\Support\Facades\DB::raw('COALESCE(city.display_name, legacy_city.display_name) as city_name')]);
        return response()->json(['data' => $rule]);
    }

    public function indexMemberships(Request $request): JsonResponse
    {
        $stage = $request->query('stage', 'review');
        abort_unless(in_array($stage, ['mine', 'review', 'directory'], true), 422, 'Invalid membership queue stage.');
        $data = $request->validate(['organisation_id' => ['required_if:stage,directory', 'nullable', 'uuid']]);
        return response()->json(['data' => $this->registry->membershipQueue($this->actor($request), $stage, $data['organisation_id'] ?? null)]);
    }

    public function membershipRuleReviews(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->geography->openRuleReviews($this->actor($request))]);
    }

    public function reviewMembership(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['decision' => ['required', 'in:active,rejected']]);
        $this->registry->reviewMembership($id, $data['decision'], $this->actor($request));
        return response()->json(['data' => ['id' => $id, 'status' => $data['decision']]]);
    }

    public function revokeMembership(Request $request, string $id): JsonResponse
    {
        $this->registry->revokeMembership($id, $this->actor($request));
        return response()->json(['data' => ['id' => $id, 'status' => 'revoked']]);
    }

    private function actor(Request $request): string
    {
        return (string) $request->attributes->get('identity.user_id', '');
    }
}
