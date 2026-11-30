<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\CommunityFuneral\Application\FuneralAssistanceService;
use App\Modules\Payment\Application\Services\PayoutBeneficiaryService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

/** Local-only multi-community Funeral Assistance data for customer +26771000001. */
final class DevCustomerFuneralCommunitiesSeeder extends Seeder
{
    private const COMMUNITIES = [
        [
            'organisation' => 'Gaborone Community Arts',
            'community' => 'Gaborone Neighbourhood Funeral Support',
            'purpose' => 'Community contribution to support a bereaved household in the Gaborone Community Arts community.',
            'key' => 'gaborone-arts',
            'bank_suffix' => '301',
        ],
        [
            'organisation' => 'Francistown Youth Network',
            'community' => 'Francistown Community Funeral Support',
            'purpose' => 'Community contribution to support a bereaved household in the Francistown Youth Network community.',
            'key' => 'francistown-youth',
            'bank_suffix' => '302',
        ],
        [
            'organisation' => 'Maun Cultural Association',
            'community' => 'Maun Family Funeral Support',
            'purpose' => 'Community contribution to support a bereaved household in the Maun Cultural Association community.',
            'key' => 'maun-cultural',
            'bank_suffix' => '303',
        ],
    ];

    public function run(): void
    {
        if (! app()->environment('local')) {
            throw new \RuntimeException('This customer Funeral Assistance fixture is local-only.');
        }

        $identity = DB::connection('identity');
        $customerId = $identity->table('identity.users')->where('mobile_number', '+26771000001')->where('status', 'active')->value('id');
        $bereavedCustomerId = $identity->table('identity.users')->where('mobile_number', '+26771000011')->where('actor_type', 'CUSTOMER')->where('status', 'active')->value('id');
        $creatorId = $identity->table('identity.users')->where('email', 'event.creator@olekard.local')->where('status', 'active')->value('id');
        $reviewerId = $identity->table('identity.users')->where('email', 'event.reviewer@olekard.local')->where('status', 'active')->value('id');
        if (!$customerId || !$bereavedCustomerId || !$creatorId || !$reviewerId) {
            throw new \RuntimeException('The customer, bereaved-household demo customer, community manager, and independent reviewer accounts must exist.');
        }

        $platform = DB::connection('platform');
        $setting = $platform->table('platform.configuration_values')
            ->where('config_key', 'community_funeral.http_enabled')->where('status', 'active')
            ->orderByDesc('version')->value('config_value');
        $decoded = is_string($setting) ? json_decode($setting, true) : null;
        if (($decoded['value'] ?? false) !== true) {
            throw new \RuntimeException('Enable and approve community_funeral.http_enabled in Admin Configuration before provisioning this demo.');
        }

        $customerRole = $identity->table('identity.roles')->where('slug', 'customer')->whereNull('deleted_at')->value('id');
        $permissionId = $identity->table('identity.permissions')->where('slug', 'community.funeral.household.read')->value('id');
        if ($customerRole === null || $permissionId === null
            || !$identity->table('identity.role_permissions')->where('role_id', $customerRole)->where('permission_id', $permissionId)->exists()) {
            throw new \RuntimeException('The customer role needs community.funeral.household.read before this customer can view obligations.');
        }

        $service = app(FuneralAssistanceService::class);
        $created = 0;
        foreach (self::COMMUNITIES as $fixture) {
            $organisationId = $identity->table('identity.organisations')
                ->where('display_name', $fixture['organisation'])->where('status', 'active')->value('id');
            if (!$organisationId) {
                throw new \RuntimeException('Run DevFiveOrganisationEventsSeeder first; a required active demo organisation is missing.');
            }
            foreach ([$creatorId, $reviewerId, $customerId] as $actorId) {
                $activeMember = $identity->table('identity.organisation_memberships')
                    ->where('organisation_id', $organisationId)->where('user_id', $actorId)->where('status', 'active')->exists();
                if (!$activeMember) {
                    throw new \RuntimeException("A required active organisation membership is missing for {$fixture['organisation']}. Run the local organisation fixture seeder first.");
                }
            }

            $community = DB::connection('community_services')->table('community_services.funeral_communities')
                ->where('organisation_id', $organisationId)->where('display_name', $fixture['community'])->first();
            $community = $community === null
                ? (object) $service->createCommunity((string) $organisationId, $fixture['community'], (string) $creatorId)
                : $community;
            $communityId = (string) $community->id;
            $service->addCommunityStaff($communityId, (string) $reviewerId, 'reviewer', (string) $creatorId);

            $memberHousehold = $this->household($service, $communityId, 'CUSTOMER-DEMO-01', (string) $creatorId, (string) $reviewerId, 'eligible');
            $this->verifiedRepresentative($service, (string) $memberHousehold->id, (string) $customerId, (string) $creatorId, (string) $reviewerId, $fixture['key']);
            $targetHousehold = $this->household($service, $communityId, 'BEREAVED-HOUSEHOLD-DEMO', (string) $creatorId, (string) $reviewerId, 'eligible');
            $this->verifiedRepresentative($service, (string) $targetHousehold->id, (string) $bereavedCustomerId, (string) $creatorId, (string) $reviewerId, $fixture['key'].'-bereaved');

            $beneficiary = $this->beneficiary((string) $organisationId, $fixture['key'], $fixture['bank_suffix'], (string) $creatorId, (string) $reviewerId);
            $evidence = 'local-demo://customer-funeral-validation/'.$fixture['key'].'/collection-v1';
            $collection = DB::connection('community_services')->table('community_services.funeral_collections')
                ->where('community_id', $communityId)->where('evidence_reference', $evidence)->first();
            if ($collection === null) {
                $collection = (object) $service->createCollection(
                    $communityId,
                    (string) $beneficiary->id,
                    (string) $targetHousehold->id,
                    $evidence,
                    (string) $creatorId,
                    $fixture['purpose'],
                );
                $created++;
            }

            if ($collection->status === 'under_review') {
                $service->approveCollection((string) $collection->id, (string) $reviewerId);
                $collection->status = 'approved';
            }
            if ($collection->status === 'approved') {
                $service->activateCollection((string) $collection->id, (string) $reviewerId);
            } elseif ($collection->status !== 'active') {
                throw new \RuntimeException("The existing local demo collection for {$fixture['community']} is {$collection->status}; it was left unchanged.");
            }
        }

        $this->command?->info('Provisioned three active local Funeral Assistance collections for customer +26771000001.');
        $this->command?->line('Each collection requests the configured BWP 20.00 contribution and has an unpaid customer obligation.');
        $this->command?->line("New collections created: {$created}. Re-running this seeder is safe and does not add duplicate collections.");
        $this->command?->warn('Beneficiaries are simulated local bank records. No payout or real bank transfer is executed.');
    }

    private function household(FuneralAssistanceService $service, string $communityId, string $reference, string $creatorId, string $reviewerId, string $decision): object
    {
        $services = DB::connection('community_services');
        $household = $services->table('community_services.funeral_households')
            ->where('community_id', $communityId)->where('private_reference', $reference)->first();
        if ($household === null) {
            $household = (object) $service->createHousehold($communityId, $reference, $creatorId);
        }
        if ($household->status === 'pending_review' || in_array($household->status, ['eligible', 'exempt'], true) && $household->status !== $decision) {
            $service->reviewHousehold(
                (string) $household->id,
                $decision,
                $decision === 'exempt' ? 'local-demo://bereaved-household-exemption' : null,
                $reviewerId,
            );
            $household->status = $decision;
        }
        if ($household->status !== $decision) {
            throw new \RuntimeException("The existing local household {$reference} has status {$household->status}, expected {$decision}; it was left unchanged.");
        }

        return $household;
    }

    private function verifiedRepresentative(FuneralAssistanceService $service, string $householdId, string $customerId, string $creatorId, string $reviewerId, string $key): void
    {
        $services = DB::connection('community_services');
        $representative = $services->table('community_services.funeral_representatives')
            ->where('household_id', $householdId)->where('actor_id', $customerId)->first();
        if ($representative === null) {
            $representative = (object) $service->addRepresentative(
                $householdId,
                $customerId,
                'local-demo://customer-funeral-validation/'.$key.'/representative',
                $creatorId,
            );
        }
        if ($representative->status === 'unverified') {
            $service->verifyRepresentative($householdId, (string) $representative->id, $reviewerId);
            $representative->status = 'verified';
        }
        if ($representative->status !== 'verified') {
            throw new \RuntimeException('Customer demo household representative is not verified; no collection was activated.');
        }
    }

    private function beneficiary(string $organisationId, string $key, string $accountSuffix, string $creatorId, string $reviewerId): object
    {
        $payment = DB::connection('payment');
        $holder = 'Local Demo Funeral Recipient '.strtoupper($key);
        $beneficiary = $payment->table('payment.payout_beneficiaries')
            ->where('organisation_id', $organisationId)->where('account_holder_name', $holder)->first();
        $service = app(PayoutBeneficiaryService::class);
        if ($beneficiary === null) {
            $beneficiary = $service->register([
                'organisation_id' => $organisationId,
                'account_type' => 'bank_account',
                'account_number' => '0000000'.$accountSuffix,
                'bank_code' => 'DEMO',
                'bank_name' => 'Local Demo Bank (simulated)',
                'account_holder_name' => $holder,
                'currency_code' => 'BWP',
            ], $creatorId);
        }
        if ($beneficiary->status !== 'verified') {
            $beneficiary = $service->recordVerification(
                (string) $beneficiary->id,
                'local-demo://customer-funeral-validation/'.$key.'/beneficiary-verified',
                $reviewerId,
            );
        }

        return $beneficiary;
    }
}
