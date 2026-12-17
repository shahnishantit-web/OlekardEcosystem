<?php

declare(strict_types=1);

use App\Modules\Identity\Application\Services\PhoneNumberNormalizer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'identity';

    public function up(): void
    {
        Schema::connection('identity')->table('identity.users', function (Blueprint $table): void {
            $table->string('mobile_number_normalized', 20)->nullable();
        });
        Schema::connection('identity')->create('identity.mobile_number_conflicts', function (Blueprint $table): void {
            $table->string('normalized_number', 20)->primary();
            $table->jsonb('identity_user_ids');
            $table->string('review_status', 20)->default('pending');
            $table->timestampsTz();
        });

        $normalizer = app(PhoneNumberNormalizer::class);
        $normalizedGroups = [];
        $invalidIds = [];
        DB::connection('identity')->table('identity.users')->whereNotNull('mobile_number')->orderBy('id')->chunk(500, function ($users) use ($normalizer, &$normalizedGroups, &$invalidIds): void {
            foreach ($users as $user) {
                try {
                    $normalizedGroups[$normalizer->normalize((string) $user->mobile_number)][] = (string) $user->id;
                } catch (Throwable) {
                    $invalidIds[] = (string) $user->id;
                }
            }
        });

        foreach ($normalizedGroups as $number => $identityIds) {
            if (count($identityIds) === 1) {
                DB::connection('identity')->table('identity.users')->where('id', $identityIds[0])
                    ->update(['mobile_number_normalized' => $number]);

                continue;
            }

            DB::connection('identity')->table('identity.mobile_number_conflicts')->insert([
                'normalized_number' => $number,
                'identity_user_ids' => json_encode($identityIds, JSON_THROW_ON_ERROR),
                'review_status' => 'pending',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        DB::connection('identity')->statement('CREATE UNIQUE INDEX identity_users_mobile_normalized_unique ON identity.users (mobile_number_normalized) WHERE mobile_number_normalized IS NOT NULL');
        DB::connection('identity')->statement('CREATE INDEX identity_mobile_conflicts_review_idx ON identity.mobile_number_conflicts (review_status)');
        DB::connection('identity')->unprepared(<<<'SQL'
            CREATE FUNCTION identity.normalize_mobile_number(input text) RETURNS text AS $$
            DECLARE normalized text;
            BEGIN
                normalized := regexp_replace(trim(input), '[\s().-]+', '', 'g');
                IF left(normalized, 2) = '00' THEN
                    normalized := '+' || substring(normalized from 3);
                ELSIF normalized ~ '^[0-9]{8}$' THEN
                    normalized := '+267' || normalized;
                ELSIF normalized ~ '^267[0-9]{8}$' THEN
                    normalized := '+' || normalized;
                ELSIF normalized !~ '^\+' AND normalized ~ '^[0-9]+$' THEN
                    RETURN NULL;
                END IF;
                IF normalized ~ '^\+[1-9][0-9]{7,14}$' THEN RETURN normalized; END IF;
                RETURN NULL;
            END;
            $$ LANGUAGE plpgsql IMMUTABLE;

            CREATE FUNCTION identity.set_user_normalized_mobile() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'UPDATE' AND NEW.mobile_number IS NOT DISTINCT FROM OLD.mobile_number THEN
                    RETURN NEW;
                END IF;
                NEW.mobile_number_normalized := identity.normalize_mobile_number(NEW.mobile_number);
                IF NEW.mobile_number_normalized IS NOT NULL AND EXISTS (
                    SELECT 1 FROM identity.mobile_number_conflicts c
                    WHERE c.normalized_number = NEW.mobile_number_normalized
                      AND c.review_status = 'pending'
                ) THEN
                    RAISE EXCEPTION 'Mobile number requires identity conflict review'
                        USING ERRCODE = '23505', CONSTRAINT = 'identity_mobile_number_conflict_review';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER identity_users_normalize_mobile
            BEFORE INSERT OR UPDATE ON identity.users
            FOR EACH ROW EXECUTE FUNCTION identity.set_user_normalized_mobile();
            SQL);

        if ($normalizedGroups !== [] || $invalidIds !== []) {
            logger()->warning('Identity mobile-number normalization backfill completed with review candidates.', [
                'normalized_unique_count' => count(array_filter($normalizedGroups, static fn (array $ids): bool => count($ids) === 1)),
                'conflict_group_count' => count(array_filter($normalizedGroups, static fn (array $ids): bool => count($ids) > 1)),
                'invalid_identity_user_ids' => $invalidIds,
            ]);
        }
    }

    public function down(): void
    {
        DB::connection('identity')->statement('DROP TRIGGER IF EXISTS identity_users_normalize_mobile ON identity.users');
        DB::connection('identity')->statement('DROP FUNCTION IF EXISTS identity.set_user_normalized_mobile()');
        DB::connection('identity')->statement('DROP FUNCTION IF EXISTS identity.normalize_mobile_number(text)');
        Schema::connection('identity')->dropIfExists('identity.mobile_number_conflicts');
        DB::connection('identity')->statement('DROP INDEX IF EXISTS identity.identity_users_mobile_normalized_unique');
        DB::connection('identity')->statement('DROP INDEX IF EXISTS identity.identity_mobile_conflicts_review_idx');
        Schema::connection('identity')->table('identity.users', function (Blueprint $table): void {
            $table->dropColumn('mobile_number_normalized');
        });
    }
};
