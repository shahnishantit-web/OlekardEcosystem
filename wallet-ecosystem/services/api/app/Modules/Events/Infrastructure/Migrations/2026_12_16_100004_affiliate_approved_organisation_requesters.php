<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

return new class extends Migration
{
    protected $connection = 'community_services';

    public function up(): void
    {
        $events = DB::connection('community_services');
        $organisations = $events->table('community_services.event_organisations')
            ->where('status', 'active')->orderBy('id')->get(['id', 'requested_by', 'approved_by']);

        foreach ($organisations as $organisation) {
            $requester = DB::connection('identity')->table('identity.users as user')
                ->join('identity.admin_users as account', 'account.identity_user_id', '=', 'user.id')
                ->where('user.id', $organisation->requested_by)->where('user.actor_type', 'ADMIN')
                ->where('user.status', 'active')->where('account.status', 'active')->exists();
            if (! $requester) {
                continue;
            }

            $existing = $events->table('community_services.event_organisation_staff_affiliations')
                ->where('organisation_id', $organisation->id)->where('user_id', $organisation->requested_by)->first();
            if ($existing !== null && $existing->status === 'active') {
                continue;
            }

            $affiliationId = $existing?->id ?? (string) Uuid::uuid7();
            $values = [
                'status' => 'active', 'evidence_reference' => 'approved-organisation-requester',
                'requested_by' => $organisation->requested_by, 'reviewed_by' => $organisation->approved_by,
                'updated_at' => now(),
            ];
            if ($existing === null) {
                $events->table('community_services.event_organisation_staff_affiliations')->insert($values + [
                    'id' => $affiliationId, 'organisation_id' => $organisation->id,
                    'user_id' => $organisation->requested_by, 'created_at' => now(),
                ]);
            } else {
                $events->table('community_services.event_organisation_staff_affiliations')
                    ->where('id', $affiliationId)->update($values);
            }

            if (($existing === null || $existing->status !== 'active')
                && $events->getSchemaBuilder()->hasTable('community_services.event_organisation_authority_events')) {
                $events->table('community_services.event_organisation_authority_events')->insert([
                    'id' => (string) Uuid::uuid7(), 'subject_type' => 'staff_affiliation',
                    'subject_id' => $affiliationId, 'action' => 'initial_staff_assigned',
                    'actor_id' => $organisation->approved_by ?? $organisation->requested_by,
                    'previous_status' => $existing?->status, 'new_status' => 'active', 'created_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Approved organisation requester affiliations are retained for audit and access history.');
    }
};
