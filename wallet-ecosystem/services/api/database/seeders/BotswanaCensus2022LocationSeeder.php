<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Ramsey\Uuid\Uuid;

/** Idempotently inserts the Statistics Botswana 2022 geography snapshot. */
final class BotswanaCensus2022LocationSeeder extends Seeder
{
    public function run(): void
    {
        $file = database_path('seeders/data/botswana-census-2022-locations.json');
        $dataset = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        $locations = $dataset['locations'] ?? [];
        $db = DB::connection('identity');
        $ids = [];
        $created = 0;
        $conflicts = [];

        foreach ($locations as $row) {
            $parentId = isset($row['parent_ref']) ? ($ids[$row['parent_ref']] ?? null) : null;
            if (isset($row['parent_ref']) && $parentId === null) {
                $conflicts[] = ['ref' => $row['ref'], 'reason' => 'parent_not_seeded'];
                continue;
            }
            $query = $db->table('identity.geographic_locations')->where('level', $row['level'])->where('code', $row['code']);
            $parentId === null ? $query->whereNull('parent_id') : $query->where('parent_id', $parentId);
            $existing = $query->first();
            if ($existing !== null) {
                $ids[$row['ref']] = (string) $existing->id;
                $this->syncTypedLocation((string) $existing->id);
                if ((string) $existing->display_name !== (string) $row['display_name']) {
                    $conflicts[] = ['ref' => $row['ref'], 'id' => (string) $existing->id, 'reason' => 'existing_name_preserved', 'existing' => (string) $existing->display_name, 'source' => (string) $row['display_name']];
                }
                continue;
            }
            $id = (string) Uuid::uuid7();
            $inserted = $db->table('identity.geographic_locations')->insertOrIgnore([
                'id' => $id, 'parent_id' => $parentId, 'level' => $row['level'], 'code' => $row['code'],
                'display_name' => $row['display_name'], 'location_type' => $row['location_type'] ?? null,
                'iso_alpha3' => $row['iso_alpha3'] ?? null,
                'source_version' => $row['source_version'] ?? $dataset['version'], 'source_url' => $row['source_url'] ?? $dataset['source'],
                'source_parent_code' => $row['source_parent_code'] ?? null,
                'active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
            if ($inserted === 0) {
                $existing = $query->first();
                if ($existing === null) { $conflicts[] = ['ref' => $row['ref'], 'reason' => 'unique_conflict']; continue; }
                $id = (string) $existing->id;
            } else {
                $created++;
            }
            $ids[$row['ref']] = $id;
            $this->syncTypedLocation($id);
        }

        $byLevel = [];
        $byType = [];
        foreach ($locations as $row) {
            $level = (string) $row['level'];
            $byLevel[$level] = ($byLevel[$level] ?? 0) + 1;
            $type = (string) ($row['location_type'] ?? 'unspecified');
            $byType[$type] = ($byType[$type] ?? 0) + 1;
        }
        $this->command?->info(sprintf(
            'Botswana PHC 2022 locations: %d inserted; %d source records processed (countries %d, census districts/urban authorities %d, localities %d).',
            $created, count($locations), $byLevel['country'] ?? 0, $byLevel['district'] ?? 0, $byLevel['city'] ?? 0,
        ));
        $this->command?->line('Locality types: '.implode(', ', array_map(
            static fn (string $type, int $count): string => $type.' '.$count,
            array_keys($byType), array_values($byType),
        )));
        if ($conflicts !== []) {
            $reportPath = 'location-import-reports/botswana-phc-2022-conflicts.json';
            Storage::disk('local')->put($reportPath, json_encode([
                'source' => $dataset['source'], 'version' => $dataset['version'],
                'generated_at' => now()->toIso8601String(), 'conflict_count' => count($conflicts),
                'conflicts' => $conflicts,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
            $this->command?->warn(sprintf('%d existing or unresolved catalogue conflicts were preserved. Full report: storage/app/%s', count($conflicts), $reportPath));
            foreach (array_slice($conflicts, 0, 30) as $conflict) $this->command?->line(json_encode($conflict, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }
    }

    private function syncTypedLocation(string $locationId): void
    {
        $db = DB::connection('identity');
        $location = $db->table('identity.geographic_locations')->where('id', $locationId)->first();
        if ($location === null) return;
        $table = match ($location->level) {
            'country' => 'identity.geographic_countries',
            'state_province' => 'identity.geographic_states',
            'district' => 'identity.geographic_districts',
            'city' => 'identity.geographic_cities',
            default => null,
        };
        // The Botswana data migration sorts before the migration that creates
        // these typed tables. In that ordering, the later table migration
        // backfills these just-seeded registry rows.
        if ($table === null || ! Schema::connection('identity')->hasTable($table)) return;
        $db->table($table)->updateOrInsert(['id' => $locationId], [
            'parent_id' => $location->parent_id, 'code' => $location->code,
            'display_name' => $location->display_name, 'location_type' => $location->location_type ?? null,
            'iso_alpha3' => $location->iso_alpha3 ?? null, 'active' => $location->active,
            'created_at' => $location->created_at, 'updated_at' => $location->updated_at,
        ]);
    }
}
