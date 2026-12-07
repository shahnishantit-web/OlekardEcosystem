<?php

declare(strict_types=1);

namespace App\Modules\Identity\Infrastructure\Http\Controllers;

use App\Modules\Identity\Application\Services\GeographicMembershipService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class IdentityLocationController
{
    public function __construct(private readonly GeographicMembershipService $locations) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['parent_id' => ['nullable', 'uuid']]);
        return response()->json(['data' => $this->locations->locations($data['parent_id'] ?? null)]);
    }

    public function adminIndex(Request $request): JsonResponse
    {
        $data = $request->validate(['parent_id'=>['nullable','uuid'],'search'=>['nullable','string','max:120'],'include_inactive'=>['sometimes','boolean'],'all'=>['sometimes','boolean']]);
        $actorId=(string)$request->attributes->get('identity.user_id','');
        return response()->json(['data'=>$this->locations->adminLocations($actorId,$data['parent_id']??null,$data['search']??null,(bool)($data['include_inactive']??true),(bool)($data['all']??false))]);
    }

    public function create(Request $request): JsonResponse
    {
        $data=$this->validatedLocation($request);
        $actorId=(string)$request->attributes->get('identity.user_id','');
        return response()->json(['data'=>$this->locations->saveLocation($data,$actorId)],201);
    }

    public function update(Request $request,string $id): JsonResponse
    {
        $data=$this->validatedLocation($request);
        $actorId=(string)$request->attributes->get('identity.user_id','');
        return response()->json(['data'=>$this->locations->saveLocation($data,$actorId,$id)]);
    }

    public function setActive(Request $request,string $id): JsonResponse
    {
        $data=$request->validate(['active'=>['required','boolean']]);
        $actorId=(string)$request->attributes->get('identity.user_id','');
        return response()->json(['data'=>$this->locations->setLocationActive($id,(bool)$data['active'],$actorId)]);
    }

    private function validatedLocation(Request $request): array
    {
        return $request->validate([
            'level'=>['required','in:country,state_province,district,city'],'parent_id'=>['nullable','uuid'],
            'code'=>['required','string','max:32'],'display_name'=>['required','string','max:120'],
            'iso_alpha3'=>['nullable','string','size:3','regex:/^[A-Za-z]{3}$/'],
            'location_type'=>['nullable','string','max:40'],'active'=>['sometimes','boolean'],
        ]);
    }

    public function saveMyAddress(Request $request): JsonResponse
    {
        $data = $request->validate([
            // Locality can be confirmed before the customer has a street address.
            'address.line_1' => ['nullable', 'string', 'max:255'],
            'address.line_2' => ['nullable', 'string', 'max:255'],
            'address.postal_code' => ['nullable', 'string', 'max:32'],
            'address.country_id' => ['required', 'uuid'], 'address.state_province_id' => ['nullable', 'uuid'],
            'address.district_id' => ['nullable', 'uuid'], 'address.city_id' => ['required', 'uuid'],
        ]);
        $actorId = (string) $request->attributes->get('identity.user_id', '');
        return response()->json(['data' => $this->locations->upsertAddress($actorId, $data['address'], 'customer_self_service', $actorId)]);
    }

    public function myAddress(Request $request): JsonResponse
    {
        $actorId = (string) $request->attributes->get('identity.user_id', '');
        return response()->json(['data' => $this->locations->addressForUser($actorId)]);
    }

    public function import(Request $request): JsonResponse
    {
        $data = $request->validate([
            'locations' => ['required', 'array', 'min:1', 'max:5000'],
            'locations.*.level' => ['required', 'in:country,state_province,district,city'],
            'locations.*.parent_id' => ['nullable', 'uuid'],
            'locations.*.parent_ref' => ['nullable', 'string', 'max:100'],
            'locations.*.ref' => ['nullable', 'string', 'max:100'],
            'locations.*.code' => ['required', 'string', 'max:32'],
            'locations.*.iso_alpha3' => ['nullable','string','size:3','regex:/^[A-Za-z]{3}$/'],
            'locations.*.display_name' => ['required', 'string', 'max:120'],
            'locations.*.location_type' => ['nullable','string','max:40'],
            'locations.*.source_version' => ['nullable','string','max:80'], 'locations.*.source_url' => ['nullable','url','max:500'],
            'locations.*.source_parent_code' => ['nullable','string','max:80'],
        ]);
        $actorId = (string) $request->attributes->get('identity.user_id', '');
        return response()->json(['data' => $this->locations->importLocations($data['locations'], $actorId)]);
    }
}
