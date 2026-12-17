<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application\Services;

use App\Modules\Identity\Domain\Contracts\IdentityModuleContract;
use App\Modules\Platform\Domain\Contracts\AuditServiceInterface;
use App\Modules\Platform\Domain\ValueObjects\AuditEventData;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

/** Canonical location hierarchy, address persistence, and city-based membership enrollment. */
final class GeographicMembershipService
{
    public function __construct(private readonly IdentityModuleContract $identity) {}

    private function db(): Connection { return DB::connection('identity'); }

    /** @return list<array<string,mixed>> */
    public function locations(?string $parentId, ?string $level = null): array
    {
        $db = $this->db();
        if ($parentId === null) {
            if ($level !== null && $level !== 'country') return [];
            $table = 'identity.geographic_countries';
            $typedRows = $db->table($table)->where('active', true)
                    ->get(['id', 'parent_id', DB::raw("'country' as level"), 'code', 'display_name', 'location_type', 'active'])
                    ->map(fn ($row) => (array) $row)->all();
            $legacyQuery = $db->table('identity.geographic_locations')->where('level', 'country')->whereNull('parent_id')->where('active', true);
            if ($typedRows !== []) $legacyQuery->whereNotIn('id', array_column($typedRows, 'id'));
            $rows = [...$typedRows, ...$legacyQuery->get(['id', 'parent_id', 'level', 'code', 'display_name', 'location_type', 'active'])->map(fn ($row) => (array) $row)->all()];
            usort($rows, static fn (array $left, array $right): int => strcasecmp($left['display_name'], $right['display_name']));
            return $rows;
        }

        $parent = $db->table('identity.geographic_locations')->where('id', $parentId)->where('active', true)->first(['level']);
        if ($parent === null) return [];
        $childLevels = match ($parent->level) {
            'country' => $this->hasStateChildren($parentId) ? ['state_province'] : ['district'],
            'state_province' => ['district'],
            'district' => ['city'],
            default => [],
        };
        if ($level !== null) $childLevels = array_values(array_intersect($childLevels, [$level]));
        $rows = [];
        foreach ($childLevels as $level) {
            $table = $this->typedLocationTable($level);
            $typedQuery = $db->table($table)->where('parent_id', $parentId)->where('active', true);
            $typedRows = $typedQuery->orderBy('display_name')->get(['id', 'parent_id', 'code', 'display_name', 'location_type', 'active']);
            $legacyQuery = $db->table('identity.geographic_locations')->where('level', $level)->where('parent_id', $parentId)->where('active', true);
            if ($typedRows->isNotEmpty()) $legacyQuery->whereNotIn('id', $typedRows->pluck('id')->all());
            $legacyRows = $legacyQuery->orderBy('display_name')->get(['id', 'parent_id', 'code', 'display_name', 'location_type', 'active']);
            $typedRows = $typedRows->concat($legacyRows);
            foreach ($typedRows as $row) $rows[] = [...(array) $row, 'level' => $level];
        }
        usort($rows, static fn (array $left, array $right): int => strcasecmp($left['display_name'], $right['display_name']));
        return $rows;
    }

    /** Admin catalogue query. Inactive rows remain visible for historical references. */
    public function adminLocations(string $actorId, ?string $parentId, ?string $search, bool $includeInactive = true, bool $all = false, int $perPage = 100, int $page = 1, ?string $level = null): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        $this->requireAdmin($actorId, 'configuration.policy.view');
        $db = $this->db();
        $typedTable = $level === null ? null : $this->typedLocationTable($level);
        $useTyped = $typedTable !== null && $db->table($typedTable)->exists();
        $query = $useTyped
            ? $db->table("{$typedTable} as location")->join('identity.geographic_locations as registry', 'registry.id', '=', 'location.id')
            : $db->table('identity.geographic_locations as location');
        if ($level !== null) $query->where($useTyped ? 'registry.level' : 'location.level', $level);
        if (! $all) $parentId === null
            ? $query->whereNull('location.parent_id')
            : $query->where('location.parent_id', $parentId);
        if (! $includeInactive) $query->where('location.active', true);
        if ($search !== null && trim($search) !== '') $query->where(function ($q) use ($search): void {
            $q->where('location.display_name', 'ilike', '%'.trim($search).'%')->orWhere('location.code', 'ilike', '%'.trim($search).'%');
        });
        $parentJoinColumn = $useTyped ? 'location.parent_id' : 'location.parent_id';
        $query->leftJoin('identity.geographic_locations as parent', 'parent.id', '=', $parentJoinColumn);
        $columns = $useTyped
            ? ['location.id', 'location.parent_id', 'registry.level', 'location.code', 'location.iso_alpha3', 'location.display_name', 'location.location_type', 'location.active', 'registry.source_version', 'registry.source_url', 'parent.display_name as parent_name']
            : ['location.id', 'location.parent_id', 'location.level', 'location.code', 'location.iso_alpha3', 'location.display_name', 'location.location_type', 'location.active', 'location.source_version', 'location.source_url', 'parent.display_name as parent_name'];
        return $query->orderBy($useTyped ? 'registry.level' : 'location.level')->orderBy('location.display_name')->paginate($perPage, $columns, 'page', $page);
    }

    /** Create or edit a catalogue node; parent and code are immutable when references exist. */
    public function saveLocation(array $data, string $actorId, ?string $locationId = null): array
    {
        $this->requireAdmin($actorId, 'configuration.policy.update');
        $db = $this->db();
        return $db->transaction(function () use ($db, $data, $actorId, $locationId): array {
            $level = (string) $data['level']; $parentId = $data['parent_id'] ?? null;
            $allowed = ['country' => null, 'state_province' => 'country', 'district' => 'state_province', 'city' => 'district'];
            if (! array_key_exists($level, $allowed)) throw ValidationException::withMessages(['level' => 'Unsupported location level.']);
            if ($level === 'country') { if ($parentId !== null) throw ValidationException::withMessages(['parent_id' => 'A country cannot have a parent.']); }
            else {
                $parent = $db->table('identity.geographic_locations')->where('id', $parentId)->where('active', true)->first();
                $required = $allowed[$level];
                if ($parent === null || ! in_array($parent->level, (array) $required, true)) throw ValidationException::withMessages(['parent_id' => 'Select an active parent at the correct hierarchy level.']);
            }
            $code = strtoupper(trim((string) $data['code'])); $name = trim((string) $data['display_name']);
            if ($code === '' || $name === '') throw ValidationException::withMessages(['code' => 'Code and display name are required.']);
            if ($level === 'country' && preg_match('/^[A-Z]{2}$/', $code) !== 1) throw ValidationException::withMessages(['code' => 'Country codes must use ISO alpha-2.']);
            $query = $db->table('identity.geographic_locations')->where('level', $level)->where('code', $code);
            $parentId === null ? $query->whereNull('parent_id') : $query->where('parent_id', $parentId);
            if ($locationId !== null) $query->where('id', '<>', $locationId);
            if ($query->exists()) throw ValidationException::withMessages(['code' => 'This code already exists under the selected parent.']);
            if ($locationId === null) {
                $id = (string) Uuid::uuid7();
                $alpha3 = isset($data['iso_alpha3']) ? strtoupper(trim((string) $data['iso_alpha3'])) : null;
                if ($level === 'country' && $alpha3 !== null && preg_match('/^[A-Z]{3}$/', $alpha3) !== 1) throw ValidationException::withMessages(['iso_alpha3' => 'Use a three-letter ISO alpha-3 country code.']);
                $db->table('identity.geographic_locations')->insert(['id'=>$id,'parent_id'=>$parentId,'level'=>$level,'code'=>$code,'iso_alpha3'=>$alpha3,'display_name'=>$name,'location_type'=>$data['location_type'] ?? null,'active'=>(bool)($data['active'] ?? true),'created_at'=>now(),'updated_at'=>now()]);
                $this->syncTypedLocation($id);
                $this->recordLocationImport($id, $actorId);
            } else {
                $prior = $db->table('identity.geographic_locations')->where('id',$locationId)->lockForUpdate()->first();
                abort_if($prior === null, 404, 'Location was not found.');
                abort_if($prior->level !== $level || $prior->parent_id !== $parentId || $prior->code !== $code, 409, 'A referenced location cannot be reassigned or recoded.');
                $alpha3 = isset($data['iso_alpha3']) ? strtoupper(trim((string) $data['iso_alpha3'])) : null;
                if ($level === 'country' && $alpha3 !== null && preg_match('/^[A-Z]{3}$/', $alpha3) !== 1) throw ValidationException::withMessages(['iso_alpha3' => 'Use a three-letter ISO alpha-3 country code.']);
                $db->table('identity.geographic_locations')->where('id',$locationId)->update(['display_name'=>$name,'location_type'=>$data['location_type'] ?? null,'iso_alpha3'=>$alpha3,'updated_at'=>now()]);
                $this->syncTypedLocation($locationId);
                $id = $locationId;
            }
            $this->authorityEvent($id, $locationId === null ? 'created' : 'renamed', $actorId, null, 'active', 'geographic_location', ['level'=>$level,'code'=>$code,'display_name'=>$name,'parent_id'=>$parentId]);
            return (array) $db->table('identity.geographic_locations')->where('id',$id)->first();
        });
    }

    public function setLocationActive(string $locationId, bool $active, string $actorId): array
    {
        $this->requireAdmin($actorId, 'configuration.policy.update');
        $db=$this->db();
        return $db->transaction(function () use ($db,$locationId,$active,$actorId): array {
            $row=$db->table('identity.geographic_locations')->where('id',$locationId)->lockForUpdate()->first();
            abort_if($row===null,404,'Location was not found.');
            if ($active && $row->parent_id !== null) abort_unless($db->table('identity.geographic_locations')->where('id',$row->parent_id)->where('active',true)->exists(),409,'Activate the parent location first.');
            $db->table('identity.geographic_locations')->where('id',$locationId)->update(['active'=>$active,'updated_at'=>now()]);
            $this->syncTypedLocation($locationId);
            if (! $active) {
                $frontier = [$locationId];
                $descendants = [];
                while ($frontier !== []) {
                    $children = $db->table('identity.geographic_locations')->whereIn('parent_id', $frontier)
                        ->where('active', true)->get(['id', 'code', 'display_name'])->all();
                    if ($children === []) break;
                    foreach ($children as $child) {
                        $descendants[] = $child;
                        $frontier[] = (string) $child->id;
                    }
                    $frontier = array_map(static fn (object $child): string => (string) $child->id, $children);
                }
                if ($descendants !== []) {
                    $descendantIds = array_map(static fn (object $child): string => (string) $child->id, $descendants);
                    $db->table('identity.geographic_locations')->whereIn('id', $descendantIds)
                        ->update(['active' => false, 'updated_at' => now()]);
                    foreach ($descendants as $child) {
                        $this->syncTypedLocation((string) $child->id);
                        $this->authorityEvent((string) $child->id, 'deactivated_with_parent', $actorId, 'active', 'inactive',
                            'geographic_location', ['code' => $child->code, 'display_name' => $child->display_name, 'parent_id' => $locationId]);
                    }
                }
            }
            $this->authorityEvent($locationId,$active?'activated':'deactivated',$actorId,$row->active?'active':'inactive',$active?'active':'inactive','geographic_location',['code'=>$row->code,'display_name'=>$row->display_name]);
            return (array)$db->table('identity.geographic_locations')->where('id',$locationId)->first();
        });
    }

    /** @return array<string, mixed>|null */
    public function addressForUser(string $userId): ?array
    {
        $row = $this->db()->table('identity.user_addresses as address')
            ->leftJoin('identity.geographic_countries as country', 'country.id', '=', 'address.country_id')
            ->leftJoin('identity.geographic_states as state', 'state.id', '=', 'address.state_province_id')
            ->leftJoin('identity.geographic_districts as district', 'district.id', '=', 'address.district_id')
            ->leftJoin('identity.geographic_cities as city', 'city.id', '=', 'address.city_id')
            ->leftJoin('identity.geographic_locations as legacy_country', 'legacy_country.id', '=', 'address.country_id')
            ->leftJoin('identity.geographic_locations as legacy_state', 'legacy_state.id', '=', 'address.state_province_id')
            ->leftJoin('identity.geographic_locations as legacy_district', 'legacy_district.id', '=', 'address.district_id')
            ->leftJoin('identity.geographic_locations as legacy_city', 'legacy_city.id', '=', 'address.city_id')
            ->where('address.user_id', $userId)
            ->first(['address.line_1', 'address.line_2', 'address.postal_code', 'address.country_id',
                'address.state_province_id', 'address.district_id', 'address.city_id',
                'address.verified_at', 'address.verified_by', 'address.verification_method', 'address.verification_evidence_reference',
                DB::raw('COALESCE(country.display_name, legacy_country.display_name) as country_name'),
                DB::raw('COALESCE(state.display_name, legacy_state.display_name) as state_province_name'),
                DB::raw('COALESCE(district.display_name, legacy_district.display_name) as district_name'),
                DB::raw('COALESCE(city.display_name, legacy_city.display_name) as city_name')]);
        return $row === null ? null : (array) $row;
    }

    /** Import a parent-first approved geography snapshot. Existing IDs remain stable on retries. */
    public function importLocations(array $items, string $actorId): array
    {
        $this->requireAdmin($actorId, 'configuration.policy.update');
        $expectedParent = ['country' => null, 'state_province' => 'country', 'district' => 'state_province', 'city' => 'district'];
        $created = 0; $updated = 0; $references = []; $results = [];
        $this->db()->transaction(function () use ($items, $actorId, $expectedParent, &$created, &$updated, &$references, &$results): void {
            foreach ($items as $index => $item) {
                $level = (string) ($item['level'] ?? ''); $parentId = $item['parent_id'] ?? null;
                if (! array_key_exists($level, $expectedParent)) throw ValidationException::withMessages(["locations.$index.level" => 'Use country, state_province, district, or city.']);
                if (! empty($item['parent_ref'])) {
                    $parentId = $references[(string) $item['parent_ref']] ?? null;
                    if ($parentId === null) throw ValidationException::withMessages(["locations.$index.parent_ref" => 'Import parent locations before their children.']);
                }
                if ($level === 'country' && $parentId !== null) throw ValidationException::withMessages(["locations.$index.parent_id" => 'A country cannot have a parent.']);
                if ($level !== 'country') {
                    $parent = $this->db()->table('identity.geographic_locations')->where('id', $parentId)->where('active', true)->first();
                    if ($parent === null || ! in_array($parent->level, (array) $expectedParent[$level], true)) throw ValidationException::withMessages(["locations.$index.parent_id" => 'The selected parent does not match the required location level. Import parent locations first.']);
                }
                $code = strtoupper(trim((string) ($item['code'] ?? '')));
                $name = trim((string) ($item['display_name'] ?? ''));
                if ($code === '' || strlen($code) > 32 || $name === '' || mb_strlen($name) > 120) throw ValidationException::withMessages(["locations.$index" => 'Each location needs a code (1–32 characters) and display name (1–120 characters).']);
                if ($level === 'country' && preg_match('/^[A-Z]{2}$/', $code) !== 1) throw ValidationException::withMessages(["locations.$index.code" => 'Country codes must use ISO 3166-1 alpha-2 format.']);
                $query = $this->db()->table('identity.geographic_locations')->where('level', $level)->where('code', $code);
                $parentId === null ? $query->whereNull('parent_id') : $query->where('parent_id', $parentId);
                $existing = $query->lockForUpdate()->first();
                // Preserve IDs (and therefore address/membership references) when
                // a trusted source moves an existing code under its corrected parent.
                if ($existing === null) {
                    $matches = $this->db()->table('identity.geographic_locations')
                        ->where('level', $level)->where('code', $code)->lockForUpdate()->get();
                    if ($matches->count() > 1) {
                        throw ValidationException::withMessages(["locations.$index.code" => 'This code exists under multiple parents; resolve the duplicate before importing.']);
                    }
                    $existing = $matches->first();
                }
                if ($existing !== null) {
                    $this->db()->table('identity.geographic_locations')->where('id', $existing->id)->update([
                        'parent_id' => $parentId, 'display_name' => $name, 'location_type' => $item['location_type'] ?? null,
                        'iso_alpha3' => isset($item['iso_alpha3']) ? strtoupper((string) $item['iso_alpha3']) : null,
                        'active' => true, 'updated_at' => now(),
                    ]);
                    $this->syncTypedLocation((string) $existing->id);
                    $updated++;
                    if (! empty($item['ref'])) $references[(string) $item['ref']] = (string) $existing->id;
                    $results[] = ['ref' => $item['ref'] ?? null, 'id' => (string) $existing->id, 'parent_id' => $parentId, 'level' => $level, 'code' => $code, 'display_name' => $name];
                    continue;
                }
                $locationId = (string) Uuid::uuid7();
                $inserted = $this->db()->table('identity.geographic_locations')->insertOrIgnore([
                    'id' => $locationId, 'parent_id' => $parentId, 'level' => $level, 'code' => $code,
                    'display_name' => $name, 'location_type' => $item['location_type'] ?? null,
                    'iso_alpha3' => isset($item['iso_alpha3']) ? strtoupper((string) $item['iso_alpha3']) : null,
                    'source_version' => $item['source_version'] ?? null, 'source_url' => $item['source_url'] ?? null,
                    'source_parent_code' => $item['source_parent_code'] ?? null,
                    'active' => true, 'created_at' => now(), 'updated_at' => now(),
                ]);
                if ($inserted > 0) { $created++; $this->recordLocationImport($locationId, $actorId); }
                else {
                    $updated++;
                    $raceQuery = $this->db()->table('identity.geographic_locations')->where('level', $level)->where('code', $code);
                    $parentId === null ? $raceQuery->whereNull('parent_id') : $raceQuery->where('parent_id', $parentId);
                    $locationId = (string) $raceQuery->value('id');
                }
                $this->syncTypedLocation($locationId);
                if (! empty($item['ref'])) $references[(string) $item['ref']] = $locationId;
                $results[] = ['ref' => $item['ref'] ?? null, 'id' => $locationId, 'parent_id' => $parentId, 'level' => $level, 'code' => $code, 'display_name' => $name];
            }
        });
        return ['created' => $created, 'updated' => $updated, 'processed' => count($items), 'locations' => $results];
    }

    /** @return array{country:object,state:object,district:object,city:object} */
    public function assertHierarchy(string $countryId, ?string $stateId, string $districtId, string $cityId): array
    {
        $country = $this->location($countryId, 'country');
        $state = $stateId !== null && $stateId !== '' ? $this->location($stateId, 'state_province', $countryId) : null;
        $district = $this->location($districtId, 'district', $state?->id ?? $countryId);
        $city = $this->location($cityId, 'city', $districtId);
        return compact('country', 'state', 'district', 'city');
    }

    /** @return array<string,mixed> */
    public function upsertAddress(string $userId, array $address, string $source, ?string $actorId): array
    {
        $hierarchy = $this->assertHierarchy(
            (string) $address['country_id'], isset($address['state_province_id']) ? (string) $address['state_province_id'] : null,
            (string) $address['district_id'], (string) $address['city_id'],
        );
        $db = $this->db();
        return $db->transaction(function () use ($db, $userId, $address, $source, $actorId, $hierarchy): array {
            $existing = $db->table('identity.user_addresses')->where('user_id', $userId)->lockForUpdate()->first();
            $id = $existing?->id ?? (string) Uuid::uuid7();
            $values = [
                'line_1' => trim((string) ($address['line_1'] ?? $existing?->line_1 ?? '')),
                'line_2' => isset($address['line_2']) && trim((string) $address['line_2']) !== '' ? trim((string) $address['line_2']) : null,
                'postal_code' => isset($address['postal_code']) && trim((string) $address['postal_code']) !== '' ? trim((string) $address['postal_code']) : null,
                'country_id' => $hierarchy['country']->id,
                'state_province_id' => $hierarchy['state']?->id,
                'district_id' => $hierarchy['district']->id,
                'city_id' => $hierarchy['city']->id,
                'source' => $source,
                'captured_by' => $actorId,
                'verified_at' => null,
                'verified_by' => null,
                'verification_method' => null,
                'verification_evidence_reference' => null,
                'updated_at' => now(),
            ];
            $comparedFields = ['line_1', 'line_2', 'postal_code', 'country_id', 'state_province_id', 'district_id', 'city_id'];
            $changed = $existing === null;
            if ($existing !== null) {
                foreach ($comparedFields as $field) {
                    $oldValue = $existing->{$field} === null ? null : (string) $existing->{$field};
                    if (in_array($field, ['line_2', 'postal_code'], true) && $oldValue !== null && trim($oldValue) === '') $oldValue = null;
                    $newValue = $values[$field] === null ? null : (string) $values[$field];
                    if ($oldValue !== $newValue) { $changed = true; break; }
                }
            }
            if ($changed) {
                if ($existing === null) $db->table('identity.user_addresses')->insert($values + ['id' => $id, 'user_id' => $userId, 'created_at' => now()]);
                else $db->table('identity.user_addresses')->where('id', $id)->update($values);
                $this->reviewMembershipsAfterAddressChange($userId, $existing?->city_id, $hierarchy['city']->id, $actorId);
                $enrolled = $this->enrollForUser($userId, $hierarchy);
            } else {
                $enrolled = 0;
            }
            return [
                'id' => $id,
                'country_code' => $hierarchy['country']->code,
                'enrolled_memberships' => $enrolled,
                'changed' => $changed,
                'message' => $changed ? 'Address changes saved.' : 'No address changes were found.',
            ];
        });
    }

    public function enrollActiveRulesForUser(string $userId): int
    {
        $address = $this->db()->table('identity.user_addresses')->where('user_id', $userId)->first();
        if ($address === null) return 0;
        $hierarchy = $this->assertHierarchy($address->country_id, $address->state_province_id, $address->district_id, $address->city_id);
        return $this->enrollForUser($userId, $hierarchy);
    }

    /** @return list<array<string,mixed>> */
    public function openRuleReviews(string $actorId): array
    {
        $this->requireAdmin($actorId, 'organisation.registry.read');
        return $this->db()->table('identity.organisation_membership_rule_reviews as review')
            ->join('identity.organisations as organisation', 'organisation.id', '=', 'review.organisation_id')
            ->join('identity.users as user', 'user.id', '=', 'review.user_id')
            ->leftJoin('identity.organisation_memberships as membership', 'membership.id', '=', 'review.membership_id')
            ->join('identity.geographic_locations as previous_city', 'previous_city.id', '=', 'review.previous_city_id')
            ->leftJoin('identity.geographic_locations as current_city', 'current_city.id', '=', 'review.current_city_id')
            ->where('review.status', 'open')->orderBy('review.created_at')
            ->get(['review.id', 'review.organisation_id', 'review.membership_id', 'review.reason', 'review.created_at',
                'organisation.display_name as organisation_name', 'user.email as customer_email',
                'membership.status as membership_status',
                'previous_city.display_name as previous_city', 'current_city.display_name as current_city'])
            ->map(fn ($row) => (array) $row)->all();
    }

    public function resolveRuleReview(string $reviewId, string $actorId, string $comment): array
    {
        $this->requireAdmin($actorId, 'organisation.registry.review');
        return $this->db()->transaction(function () use ($reviewId, $actorId, $comment): array {
            $review = $this->db()->table('identity.organisation_membership_rule_reviews')
                ->where('id', $reviewId)->lockForUpdate()->first();
            abort_if($review === null, 404, 'City membership reconciliation was not found.');
            abort_if($review->status !== 'open', 409, 'City membership reconciliation is already resolved.');
            $this->db()->table('identity.organisation_membership_rule_reviews')->where('id', $reviewId)->update([
                'status' => 'resolved', 'resolved_at' => now(), 'resolved_by' => $actorId,
                'resolution_comment' => trim($comment),
            ]);
            $this->authorityEvent($reviewId, 'resolved', $actorId,
                'open', 'resolved', 'membership_rule_review', [
                    'review_id' => $reviewId, 'organisation_id' => (string) $review->organisation_id,
                    'user_id' => (string) $review->user_id, 'resolution_comment' => trim($comment),
                ]);
            return ['id' => $reviewId, 'status' => 'resolved'];
        });
    }

    /** @return array<string,mixed> */
    public function preview(string $organisationId, string $countryId, ?string $stateId, string $districtId, string $cityId, string $actorId): array
    {
        $this->requireAdmin($actorId, 'organisation.registry.request');
        $org = $this->db()->table('identity.organisations')->where('id', $organisationId)->first();
        abort_if($org === null || $org->status !== 'active', 404, 'Active organisation was not found.');
        $hierarchy = $this->assertHierarchy($countryId, $stateId, $districtId, $cityId);
        if ($org->country_id !== null && $org->country_id !== $countryId) {
            throw ValidationException::withMessages(['country_id' => 'The selected country does not match the organisation country.']);
        }
        $count = $this->matchingCustomers($hierarchy)->count();
        $existing = $this->db()->table('identity.organisation_memberships')->where('organisation_id', $organisationId)->whereIn('user_id', $this->matchingCustomers($hierarchy)->select('users.id'))->count();
        return ['organisation_id' => $organisationId, 'country' => $hierarchy['country']->display_name,
            'state_province' => $hierarchy['state']?->display_name, 'district' => $hierarchy['district']->display_name,
            'city' => $hierarchy['city']->display_name, 'matching_customer_count' => $count,
            'already_member_count' => $existing, 'eligible_to_enrol_count' => max(0, $count - $existing)];
    }

    /** @return array<string,mixed> */
    public function configureRule(string $organisationId, string $countryId, ?string $stateId, string $districtId, string $cityId, string $actorId): array
    {
        $this->requireAdmin($actorId, 'organisation.registry.request');
        $db = $this->db();
        $hierarchy = $this->assertHierarchy($countryId, $stateId, $districtId, $cityId);
        return $db->transaction(function () use ($db, $organisationId, $countryId, $stateId, $districtId, $cityId, $actorId, $hierarchy): array {
            $org = $db->table('identity.organisations')->where('id', $organisationId)->lockForUpdate()->first();
            abort_if($org === null || $org->status !== 'active', 404, 'Active organisation was not found.');
            if ($org->country_id !== null && $org->country_id !== $countryId) {
                throw ValidationException::withMessages(['country_id' => 'The selected country does not match the organisation country.']);
            }
            if ($org->country_id === null) $db->table('identity.organisations')->where('id', $organisationId)->update(['country_id' => $countryId, 'updated_at' => now()]);
            $previous = $db->table('identity.organisation_membership_rules')->where('organisation_id', $organisationId)->lockForUpdate()->first();
            $ruleId = $previous?->id ?? (string) Uuid::uuid7();
            if ($previous !== null && $previous->city_id !== $cityId) $this->openRuleChangeReviews($organisationId, (string) $previous->city_id, $cityId, $actorId);
            $matches = $this->matchingCustomers($hierarchy)->get(['users.id']);
            $newCount = 0;
            foreach ($matches as $customer) {
                if ($this->createGeographicMembership($organisationId, $ruleId, (string) $customer->id, $actorId)) $newCount++;
            }
            $ruleValues = [
                'country_id' => $countryId, 'state_province_id' => $hierarchy['state']?->id, 'district_id' => $hierarchy['district']->id,
                'city_id' => $cityId, 'status' => 'active', 'updated_by' => $actorId,
                'last_match_count' => $matches->count(), 'last_enrolled_count' => $newCount, 'updated_at' => now(),
            ];
            if ($previous === null) $db->table('identity.organisation_membership_rules')->insert($ruleValues + [
                'id' => $ruleId, 'organisation_id' => $organisationId, 'configured_by' => $actorId, 'created_at' => now(),
            ]);
            else $db->table('identity.organisation_membership_rules')->where('id', $ruleId)->update($ruleValues);
            $this->authorityEvent($ruleId, 'configured', $actorId, $previous?->status, 'active', 'membership_rule', [
                'organisation_id' => $organisationId, 'country_id' => $countryId,
                'state_province_id' => $hierarchy['state']?->id, 'district_id' => $hierarchy['district']->id, 'city_id' => $cityId,
                'matching_customer_count' => $matches->count(), 'enrolled_count' => $newCount,
            ]);
            return ['id' => $ruleId, 'status' => 'active', 'matching_customer_count' => $matches->count(),
                'enrolled_count' => $newCount, 'existing_memberships_preserved' => $matches->count() - $newCount];
        });
    }

    /** Deactivation stops automatic enrollment; existing memberships and history remain intact. */
    public function deactivateRule(string $organisationId, string $actorId, string $reason): array
    {
        $this->requireAdmin($actorId, 'organisation.registry.request');
        return $this->db()->transaction(function () use ($organisationId, $actorId, $reason): array {
            $rule = $this->db()->table('identity.organisation_membership_rules')->where('organisation_id', $organisationId)->lockForUpdate()->first();
            abort_if($rule === null, 404, 'No city membership rule exists for this organisation.');
            if ($rule->status === 'inactive') return ['id' => $rule->id, 'status' => 'inactive', 'existing_memberships_preserved' => true];
            $this->db()->table('identity.organisation_membership_rules')->where('id', $rule->id)->update([
                'status' => 'inactive', 'updated_by' => $actorId, 'updated_at' => now(),
            ]);
            $memberships = $this->db()->table('identity.organisation_memberships')
                ->where('organisation_id', $organisationId)->where('membership_source', 'geographic_city')
                ->where('source_reference', $rule->id)->where('status', 'active')->lockForUpdate()->get(['id', 'user_id']);
            foreach ($memberships as $membership) {
                $this->db()->table('identity.organisation_memberships')->where('id', $membership->id)
                    ->update(['status' => 'suspended', 'updated_at' => now()]);
                $this->authorityEvent((string) $membership->id, 'city_eligibility_suspended', $actorId,
                    'active', 'suspended', 'membership', ['rule_id' => (string) $rule->id, 'reason' => 'city_rule_deactivated']);
                $this->createReviewCase($organisationId, (string) $membership->user_id, (string) $membership->id,
                    (string) $rule->city_id, null, 'city_rule_deactivated', $actorId);
            }
            $this->authorityEvent((string) $rule->id, 'deactivated', $actorId, (string) $rule->status, 'inactive', 'membership_rule', [
                'organisation_id' => $organisationId, 'reason' => $reason,
                'existing_memberships_suspended' => $memberships->count(), 'history_preserved' => true,
            ]);
            return ['id' => (string) $rule->id, 'status' => 'inactive', 'suspended_memberships_count' => $memberships->count(), 'history_preserved' => true];
        });
    }

    /** Apply active rules on Customer address capture; non-customer actor types are always excluded. */
    private function enrollForUser(string $userId, array $hierarchy): int
    {
        $user = $this->db()->table('identity.users')->where('id', $userId)->where('actor_type', 'CUSTOMER')->where('status', 'active')->first();
        if ($user === null) return 0;
        $address = $this->db()->table('identity.user_addresses')->where('user_id', $userId)->whereNotNull('verified_at')->first(['city_id']);
        if ($address === null || (string) $address->city_id !== (string) $hierarchy['city']->id) return 0;
        $rules = $this->db()->table('identity.organisation_membership_rules as rule')
            ->join('identity.organisations as organisation', 'organisation.id', '=', 'rule.organisation_id')
            ->where('rule.status', 'active')->where('organisation.status', 'active')
            ->where('rule.city_id', $hierarchy['city']->id)->where('rule.district_id', $hierarchy['district']->id)
            ->where('rule.country_id', $hierarchy['country']->id)
            ->get(['rule.id as rule_id', 'rule.organisation_id', 'rule.configured_by']);
        $created = 0;
        foreach ($rules as $rule) {
            // Use the persisted rule owner as the UUID actor reference for audit and
            // membership provenance; the source label records that enrollment was automatic.
            if ($this->createGeographicMembership((string) $rule->organisation_id, (string) $rule->rule_id, $userId, (string) $rule->configured_by)) $created++;
        }
        return $created;
    }

    private function createGeographicMembership(string $orgId, string $ruleId, string $userId, string $actorId): bool
    {
        $db = $this->db();
        $customer = $db->table('identity.users')->where('id', $userId)->where('actor_type', 'CUSTOMER')->where('status', 'active')->exists();
        if (! $customer) return false;
        $existing = $db->table('identity.organisation_memberships')->where('organisation_id', $orgId)->where('user_id', $userId)->lockForUpdate()->first();
        if ($existing !== null) {
            if ($existing->membership_source !== 'geographic_city') return false;
            if ($existing->status === 'active' && (string) $existing->source_reference === $ruleId) return false;
            $db->table('identity.organisation_memberships')->where('id', $existing->id)->update([
                'status' => 'active', 'source_reference' => $ruleId, 'evidence_reference' => 'geographic-rule:'.$ruleId,
                'requested_by' => $actorId, 'reviewed_by' => null, 'updated_at' => now(),
            ]);
            $this->authorityEvent((string) $existing->id, 'geographic_reconciled', $actorId,
                (string) $existing->status, 'active', 'membership', ['rule_id' => $ruleId, 'user_id' => $userId]);
            return true;
        }
        $id = (string) Uuid::uuid7();
        $inserted = $db->table('identity.organisation_memberships')->insertOrIgnore([
                'id' => $id, 'organisation_id' => $orgId, 'user_id' => $userId, 'status' => 'active',
                'membership_source' => 'geographic_city', 'source_reference' => $ruleId,
                'evidence_reference' => 'geographic-rule:'.$ruleId, 'requested_by' => $actorId,
                'reviewed_by' => null, 'created_at' => now(), 'updated_at' => now(),
            ]);
        if ($inserted === 0) return false;
        $this->authorityEvent($id, 'geographic_enrolled', $actorId, null, 'active', 'membership');
        return true;
    }

    private function matchingCustomers(array $hierarchy): \Illuminate\Database\Query\Builder
    {
        return $this->db()->table('identity.users as users')
            ->join('identity.user_addresses as address', 'address.user_id', '=', 'users.id')
            ->where('users.actor_type', 'CUSTOMER')->where('users.status', 'active')->whereNotNull('address.verified_at')
            ->where('address.country_id', $hierarchy['country']->id)
            ->where('address.district_id', $hierarchy['district']->id)->where('address.city_id', $hierarchy['city']->id);
    }

    private function reviewMembershipsAfterAddressChange(string $userId, ?string $previousCityId, string $currentCityId, ?string $actorId): void
    {
        $db = $this->db();
        $memberships = $db->table('identity.organisation_memberships as membership')
            ->join('identity.organisation_membership_rules as rule', 'rule.id', '=', 'membership.source_reference')
            ->where('membership.user_id', $userId)->where('membership.membership_source', 'geographic_city')
            ->where('membership.status', 'active')->get(['membership.id', 'membership.organisation_id', 'rule.city_id as source_city_id']);
        foreach ($memberships as $membership) {
            $db->table('identity.organisation_memberships')->where('id', $membership->id)
                ->update(['status' => 'suspended', 'updated_at' => now()]);
            $this->authorityEvent((string) $membership->id, 'city_eligibility_suspended', $actorId ?? $userId,
                'active', 'suspended', 'membership', ['reason' => 'customer_address_changed']);
            $this->createReviewCase((string) $membership->organisation_id, $userId, (string) $membership->id,
                $previousCityId ?? (string) $membership->source_city_id,
                $currentCityId, 'customer_address_changed', $actorId ?? $userId);
        }
    }

    private function openRuleChangeReviews(string $organisationId, string $previousCity, string $newCity, string $actorId): void
    {
        $memberships = $this->db()->table('identity.organisation_memberships')
            ->where('organisation_id', $organisationId)->where('membership_source', 'geographic_city')
            ->where('status', 'active')->get(['id', 'user_id']);
        foreach ($memberships as $membership) {
            $this->db()->table('identity.organisation_memberships')->where('id', $membership->id)
                ->update(['status' => 'suspended', 'updated_at' => now()]);
            $this->authorityEvent((string) $membership->id, 'city_eligibility_suspended', $actorId,
                'active', 'suspended', 'membership', ['reason' => 'organisation_city_rule_changed']);
            $this->createReviewCase($organisationId, (string) $membership->user_id, (string) $membership->id,
                $previousCity, $newCity, 'organisation_city_rule_changed', $actorId);
        }
    }

    private function createReviewCase(string $orgId, string $userId, string $membershipId, string $previousCity, ?string $currentCity, string $reason, string $actorId): void
    {
        $db = $this->db();
        $existing = $db->table('identity.organisation_membership_rule_reviews')->where('organisation_id', $orgId)
            ->where('user_id', $userId)->where('previous_city_id', $previousCity)->where('reason', $reason)
            ->where('status', 'open')->lockForUpdate()->first();
        if ($existing === null) {
            $reviewId = (string) Uuid::uuid7();
            $db->table('identity.organisation_membership_rule_reviews')->insert([
                'id' => $reviewId, 'organisation_id' => $orgId, 'user_id' => $userId,
                'membership_id' => $membershipId, 'previous_city_id' => $previousCity, 'current_city_id' => $currentCity,
                'reason' => $reason, 'status' => 'open', 'created_at' => now(),
            ]);
            $this->authorityEvent($reviewId, 'opened', $actorId, null, 'open', 'membership_rule_review', [
                'organisation_id' => $orgId, 'user_id' => $userId, 'membership_id' => $membershipId,
                'previous_city_id' => $previousCity, 'current_city_id' => $currentCity, 'reason' => $reason,
            ]);
        } elseif ($existing->current_city_id !== $currentCity) {
            $db->table('identity.organisation_membership_rule_reviews')->where('id', $existing->id)->update(['current_city_id' => $currentCity]);
            $this->authorityEvent((string) $existing->id, 'updated', $actorId, 'open', 'open', 'membership_rule_review', [
                'organisation_id' => $orgId, 'user_id' => $userId, 'current_city_id' => $currentCity,
                'reason' => $reason,
            ]);
        } else {
            return;
        }
    }

    private function location(string $id, string $level, ?string $parentId = null): object
    {
        $db = $this->db();
        $typedTable = $this->typedLocationTable($level);
        $query = $db->table($typedTable)->where('id', $id)->where('active', true);
        if ($level === 'country') $query->whereNull('parent_id');
        elseif ($parentId !== null) $query->where('parent_id', $parentId);
        $location = $query->first();
        if ($location === null && ! $db->table($typedTable)->exists()) {
            $legacy = $db->table('identity.geographic_locations')->where('id', $id)->where('level', $level)->where('active', true);
            if ($level === 'country') $legacy->whereNull('parent_id');
            elseif ($parentId !== null) $legacy->where('parent_id', $parentId);
            $location = $legacy->first();
        }
        if ($location === null) throw ValidationException::withMessages([$level => 'Select a valid location from the matching parent location.']);
        return $location;
    }

    private function typedLocationTable(string $level): string
    {
        return match ($level) {
            'country' => 'identity.geographic_countries',
            'state_province' => 'identity.geographic_states',
            'district' => 'identity.geographic_districts',
            'city' => 'identity.geographic_cities',
            default => throw ValidationException::withMessages(['level' => 'Unsupported location level.']),
        };
    }

    private function hasStateChildren(string $countryId): bool
    {
        $db = $this->db();
        return $db->table('identity.geographic_states')->where('parent_id', $countryId)->where('active', true)->exists()
            || $db->table('identity.geographic_locations')->where('parent_id', $countryId)->where('level', 'state_province')->where('active', true)->exists();
    }

    private function syncTypedLocation(string $locationId): void
    {
        $location = $this->db()->table('identity.geographic_locations')->where('id', $locationId)->first();
        if ($location === null) return;
        $table = $this->typedLocationTable((string) $location->level);
        $this->db()->table($table)->updateOrInsert(
            ['id' => $locationId],
            [
                'parent_id' => $location->parent_id,
                'code' => $location->code,
                'display_name' => $location->display_name,
                'location_type' => $location->location_type ?? null,
                'iso_alpha3' => $location->iso_alpha3 ?? null,
                'active' => $location->active,
                'created_at' => $location->created_at,
                'updated_at' => $location->updated_at,
            ],
        );
    }

    private function requireAdmin(string $actorId, string $permission): void
    {
        if (! $this->db()->table('identity.users')->where('id', $actorId)->where('status', 'active')->where('actor_type', 'ADMIN')->exists()
            || ! $this->identity->hasPermission($actorId, $permission)) abort(403, 'Organisation registry permission is required.');
    }

    private function authorityEvent(string $subjectId, string $action, string $actorId, ?string $before, string $after, string $subjectType = 'membership_rule', array $details = []): void
    {
        $eventId = (string) Uuid::uuid7();
        $actorType = (string) ($this->db()->table('identity.users')->where('id', $actorId)->value('actor_type') ?? 'SYSTEM');
        $this->db()->table('identity.organisation_authority_events')->insert([
            'id' => $eventId, 'subject_type' => $subjectType, 'subject_id' => $subjectId,
            'action' => $action, 'actor_id' => $actorId, 'previous_status' => $before,
            'new_status' => $after, 'created_at' => now(),
        ]);
        $this->db()->afterCommit(static function () use ($eventId, $subjectId, $action, $actorId, $actorType, $before, $after, $subjectType, $details): void {
            app(AuditServiceInterface::class)->record(new AuditEventData(
                action: 'identity.organisation_'.$subjectType.'_'.$action, actorType: $actorType,
                resourceType: 'identity_organisation_'.$subjectType, correlationId: $eventId,
                outcome: 'success', actorId: $actorId, resourceId: $subjectId,
                beforeState: $before === null ? null : ['status' => $before], afterState: ['status' => $after] + $details,
            ));
        });
    }

    private function recordLocationImport(string $locationId, string $actorId): void
    {
        $eventId = (string) Uuid::uuid7();
        $this->db()->table('identity.organisation_authority_events')->insert([
            'id' => $eventId, 'subject_type' => 'geographic_location', 'subject_id' => $locationId,
            'action' => 'imported', 'actor_id' => $actorId, 'previous_status' => null,
            'new_status' => 'active', 'created_at' => now(),
        ]);
        $this->db()->afterCommit(static function () use ($eventId, $locationId, $actorId): void {
            app(AuditServiceInterface::class)->record(new AuditEventData(
                action: 'identity.geographic_location.imported', actorType: 'admin', resourceType: 'identity_geographic_location',
                correlationId: $eventId, outcome: 'success', actorId: $actorId, resourceId: $locationId,
                afterState: ['status' => 'active'],
            ));
        });
    }
}
