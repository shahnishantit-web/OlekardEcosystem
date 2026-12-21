<?php

declare(strict_types=1);

namespace App\Modules\CommunityFuneral\Application;

use App\Modules\CommunityFuneral\Domain\Contracts\OrganisationMembershipVerifier;
use App\Modules\CommunityFuneral\Application\Jobs\DispatchFuneralPrivateNotice;
use App\Modules\CommunityFuneral\Application\Jobs\SendFuneralHouseholdInvitation;
use App\Modules\Payment\Domain\Enums\PayoutBeneficiaryStatus;
use App\Modules\Payment\Infrastructure\Models\PayoutBeneficiaryModel;
use App\Modules\Ledger\Domain\Contracts\LedgerModuleContract;
use App\Modules\Wallet\Domain\Contracts\WalletModuleContract;
use App\Modules\Platform\Domain\Contracts\AuditServiceInterface;
use App\Modules\Platform\Domain\ValueObjects\AuditEventData;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

final class FuneralAssistanceService
{
    public function defaultAmountMinor(): int
    {
        return (int) config('community_funeral.default_amount_minor', 2000);
    }

    public function defaultCurrency(): string
    {
        return (string) config('community_funeral.default_currency', 'BWP');
    }

    public function __construct(
        private readonly OrganisationMembershipVerifier $organisationMembership,
        private readonly LedgerModuleContract $ledger,
        private readonly WalletModuleContract $wallet,
    ) {}

    private function db(): Connection
    {
        return DB::connection('community_services');
    }

    /** @return array<string, mixed> */
    public function createCommunity(string $organisationId, string $displayName, string $actorId, ?string $cityId = null): array
    {
        $this->organisationMembership->assertActiveStaffAffiliation($actorId, $organisationId);
        if ($cityId !== null) {
            $city = DB::connection('identity')->table('identity.geographic_locations')->where('id', $cityId)->where('level', 'city')->where('active', true)->first();
            if ($city === null) throw ValidationException::withMessages(['city_id' => 'Select an active City/Town from the location catalogue.']);
            $district = DB::connection('identity')->table('identity.geographic_locations')->where('id', $city->parent_id)->where('level', 'district')->where('active', true)->first();
            $state = $district ? DB::connection('identity')->table('identity.geographic_locations')->where('id', $district->parent_id)->where('level', 'state_province')->where('active', true)->first() : null;
            $country = $state ? DB::connection('identity')->table('identity.geographic_locations')->where('id', $state->parent_id)->where('level', 'country')->where('active', true)->first() : null;
            if (!$district || !$state || !$country) throw ValidationException::withMessages(['city_id' => 'The City/Town must be within an active District, State/Province, and Country.']);
        }
        $id = (string) Uuid::uuid7();
        $now = now();
        $this->db()->table('community_services.funeral_communities')->insert([
            'id' => $id,
            'organisation_id' => $organisationId,
            'display_name' => $displayName,
            'city_id' => $cityId,
            'status' => 'active',
            'policy_version' => 'lc06-v1.1',
            'created_by' => $actorId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return (array) $this->db()->table('community_services.funeral_communities')->where('id', $id)->first();
    }

    public function addCommunityStaff(string $communityId, string $staffActorId, string $role, string $ownerId): void
    {
        $community = $this->community($communityId);
        $this->organisationMembership->assertActiveStaffAffiliation($ownerId, (string) $community->organisation_id);
        if ($community->created_by !== $ownerId || ! in_array($role, ['manager', 'reviewer'], true)) {
            abort(403, 'Only the community owner can assign an authorised community role.');
        }
        $this->organisationMembership->assertActiveStaffAffiliation($staffActorId, (string) $community->organisation_id);
        if (! DB::connection('identity')->table('identity.users')->where('id', $staffActorId)->where('status', 'active')->exists()) {
            throw ValidationException::withMessages(['actor_id' => 'Staff actor is not active.']);
        }
        $now = now();
        $this->db()->table('community_services.funeral_community_staff')->insertOrIgnore([
            'id' => (string) Uuid::uuid7(), 'community_id' => $communityId, 'actor_id' => $staffActorId,
            'role' => $role, 'status' => 'active', 'granted_by' => $ownerId,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->db()->table('community_services.funeral_community_staff')
            ->where('community_id', $communityId)->where('actor_id', $staffActorId)
            ->update(['role' => $role, 'status' => 'active', 'granted_by' => $ownerId, 'updated_at' => $now]);
    }

    public function reviewHousehold(string $householdId, string $decision, ?string $exemptionReference, string $reviewerId): void
    {
        $household = $this->thisHousehold($householdId);
        $community = $this->community((string) $household->community_id);
        $this->assertCommunityReviewer((string) $community->id, $reviewerId, (string) $community->created_by);
        if ($household->created_by === $reviewerId || ! in_array($decision, ['eligible', 'exempt'], true)) {
            throw ValidationException::withMessages(['household' => 'A separate reviewer must approve eligibility or exemption.']);
        }
        if ($decision === 'exempt' && ($exemptionReference === null || trim($exemptionReference) === '')) {
            throw ValidationException::withMessages(['exemption_reference' => 'An approved exemption reference is required.']);
        }
        $this->db()->table('community_services.funeral_households')->where('id', $householdId)->update([
            'status' => $decision, 'exemption_reference' => $decision === 'exempt' ? $exemptionReference : null,
            'reviewed_by' => $reviewerId, 'reviewed_at' => now(), 'updated_at' => now(),
        ]);
        $this->audit('household.reviewed', $reviewerId, 'household', $householdId, (string) $household->status, $decision);
    }

    /** @return array<string, mixed> */
    public function createHousehold(string $communityId, string $privateReference, string $actorId, ?string $contactPhone = null, bool $contactConsent = false): array
    {
        $community = $this->community($communityId);
        $this->assertCommunityManager($communityId, $actorId, (string) $community->created_by);
        $id = (string) Uuid::uuid7();
        $now = now();
        $this->db()->table('community_services.funeral_households')->insert([
            'id' => $id,
            'community_id' => $communityId,
            'private_reference' => $privateReference,
            'status' => 'pending_review',
            'contact_phone_encrypted' => $contactPhone === null ? null : Crypt::encryptString($contactPhone),
            'contact_consent_at' => $contactPhone !== null && $contactConsent ? $now : null,
            'created_by' => $actorId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $household = (array) $this->thisHousehold($id);
        unset($household['contact_phone_encrypted']);
        $household['has_consented_contact'] = $contactPhone !== null && $contactConsent;

        return $household;
    }

    /** @return array<string, mixed> */
    public function addRepresentative(string $householdId, string $representativeActorId, ?string $evidenceReference, string $actorId): array
    {
        $household = $this->thisHousehold($householdId);
        $community = $this->community((string) $household->community_id);
        $this->assertCommunityManager((string) $community->id, $actorId, (string) $community->created_by);
        $identityUser = DB::connection('identity')->table('identity.users')->where('id', $representativeActorId)->where('status', 'active')->exists();
        if (! $identityUser) {
            throw ValidationException::withMessages(['representative_actor_id' => 'Representative actor is not active.']);
        }
        $evidenceReference = trim((string) $evidenceReference);
        if ($evidenceReference === '') {
            throw ValidationException::withMessages(['evidence_reference' => 'Provide a reference to the evidence used to link this representative.']);
        }
        return $this->db()->transaction(function () use ($householdId, $representativeActorId, $evidenceReference): array {
            $representatives = $this->db()->table('community_services.funeral_representatives');
            $existing = $representatives->where('household_id', $householdId)->where('actor_id', $representativeActorId)->lockForUpdate()->first();
            if ($existing !== null) {
                if ($existing->status !== 'unverified') {
                    throw ValidationException::withMessages(['representative_actor_id' => 'This customer is already linked to the household.']);
                }
                $representatives->where('id', $existing->id)->update([
                    'evidence_reference' => $evidenceReference,
                    'updated_at' => now(),
                ]);

                return ['id' => (string) $existing->id, 'household_id' => $householdId, 'status' => 'unverified'];
            }
            $id = (string) Uuid::uuid7();
            $now = now();
            $representatives->insert([
                'id' => $id,
                'household_id' => $householdId,
                'actor_id' => $representativeActorId,
                'status' => 'unverified',
                'evidence_reference' => $evidenceReference,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return ['id' => $id, 'household_id' => $householdId, 'status' => 'unverified'];
        });
    }

    public function verifyRepresentative(string $householdId, string $representativeId, string $reviewerId): void
    {
        $household = $this->thisHousehold($householdId);
        $community = $this->community((string) $household->community_id);
        $this->assertCommunityReviewer((string) $community->id, $reviewerId, (string) $community->created_by);
        $rep = $this->db()->table('community_services.funeral_representatives')->where('id', $representativeId)->where('household_id', $householdId)->first();
        if ($rep === null || $rep->actor_id === $reviewerId || $household->created_by === $reviewerId || trim((string) $rep->evidence_reference) === '') {
            throw ValidationException::withMessages(['representative' => 'A separate reviewer must verify the household representative.']);
        }
        $this->db()->table('community_services.funeral_representatives')->where('id', $representativeId)->update([
            'status' => 'verified', 'verified_by' => $reviewerId, 'verified_at' => now(), 'updated_at' => now(),
        ]);
        $this->audit('representative.verified', $reviewerId, 'representative', $representativeId, (string) $rep->status, 'verified');
    }

    public function revokeRepresentative(string $householdId, string $representativeId, string $reviewerId): void
    {
        $household = $this->thisHousehold($householdId);
        $community = $this->community((string) $household->community_id);
        $this->assertCommunityReviewer((string) $community->id, $reviewerId, (string) $community->created_by);
        $rep = $this->db()->table('community_services.funeral_representatives')->where('id', $representativeId)->where('household_id', $householdId)->first();
        if ($rep === null || $rep->actor_id === $reviewerId) {
            throw ValidationException::withMessages(['representative' => 'A separate reviewer must revoke the household representative.']);
        }
        $this->db()->table('community_services.funeral_representatives')->where('id', $representativeId)->update([
            'status' => 'revoked', 'updated_at' => now(),
        ]);
        $this->audit('representative.revoked', $reviewerId, 'representative', $representativeId, (string) $rep->status, 'revoked');
    }

    /** @return array<string, mixed> */
    public function createCollection(string $communityId, string $beneficiaryId, string $targetHouseholdId, ?string $evidenceReference, string $actorId, ?string $purpose = null): array
    {
        $community = $this->community($communityId);
        $this->assertCommunityManager($communityId, $actorId, (string) $community->created_by);
        $targetHousehold = $this->thisHousehold($targetHouseholdId);
        if ($targetHousehold->community_id !== $communityId || $targetHousehold->status !== 'eligible') {
            throw ValidationException::withMessages(['target_household_id' => 'Select an eligible household in this community.']);
        }
        $id = (string) Uuid::uuid7();
        $now = now();
        $this->db()->table('community_services.funeral_collections')->insert([
            'id' => $id, 'community_id' => $communityId, 'status' => 'under_review', 'target_household_id' => $targetHouseholdId,
            'beneficiary_id' => $beneficiaryId, 'evidence_reference' => $evidenceReference,
            'purpose' => trim((string) $purpose) !== '' ? trim((string) $purpose) : 'Community funeral assistance contribution',
            'amount_minor' => $this->defaultAmountMinor(), 'currency_code' => $this->defaultCurrency(),
            'terms_version' => 'lc06-v1.1', 'created_by' => $actorId,
            'created_at' => $now, 'updated_at' => $now,
        ]);

        return (array) $this->collection($id);
    }

    public function changeBeneficiary(string $collectionId, string $beneficiaryId, string $actorId): void
    {
        $this->db()->transaction(function () use ($collectionId, $beneficiaryId, $actorId): void {
            $collection = $this->db()->table('community_services.funeral_collections')->where('id', $collectionId)->lockForUpdate()->first();
            if ($collection === null || ! in_array($collection->status, ['under_review', 'approved'], true)) {
                throw ValidationException::withMessages(['collection' => 'This collection cannot change beneficiary.']);
            }
            $community = $this->community((string) $collection->community_id);
            $this->assertCommunityManager((string) $community->id, $actorId, (string) $community->created_by);
            $this->db()->table('community_services.funeral_collections')->where('id', $collectionId)->update([
                'beneficiary_id' => $beneficiaryId,
                'status' => 'under_review',
                'reviewed_by' => null,
                'reviewed_at' => null,
                'updated_at' => now(),
            ]);
            $this->audit('collection.beneficiary_changed', $actorId, 'collection', $collectionId, (string) $collection->status, 'under_review');
        });
    }

    public function approveCollection(string $collectionId, string $reviewerId): void
    {
        $this->db()->transaction(function () use ($collectionId, $reviewerId): void {
            $collection = $this->db()->table('community_services.funeral_collections')->where('id', $collectionId)->lockForUpdate()->first();
            if ($collection === null || $collection->status !== 'under_review' || $collection->created_by === $reviewerId || trim((string) $collection->evidence_reference) === '') {
                throw ValidationException::withMessages(['collection' => 'Independent review is required before approval.']);
            }
            $community = $this->community((string) $collection->community_id);
            $this->assertCommunityReviewer((string) $community->id, $reviewerId, (string) $community->created_by);
            $this->assertVerifiedBeneficiary((string) $collection->beneficiary_id, (string) $community->organisation_id);
            $this->db()->table('community_services.funeral_collections')->where('id', $collectionId)->update([
                'status' => 'approved', 'reviewed_by' => $reviewerId, 'reviewed_at' => now(), 'updated_at' => now(),
            ]);
            $this->audit('collection.approved', $reviewerId, 'collection', $collectionId, 'under_review', 'approved');
        });
    }

    /** @return array{snapshot_id:string, eligible_count:int, exempt_count:int, obligation_count:int} */
    public function activateCollection(string $collectionId, string $actorId): array
    {
        return $this->db()->transaction(function () use ($collectionId, $actorId): array {
            $collection = $this->db()->table('community_services.funeral_collections')->where('id', $collectionId)->lockForUpdate()->first();
            if ($collection === null || $collection->status !== 'approved') {
                throw ValidationException::withMessages(['collection' => 'Only an independently approved collection can be activated.']);
            }
            $community = $this->community((string) $collection->community_id);
            $this->assertCommunityReviewer((string) $community->id, $actorId, (string) $community->created_by);
            $this->assertVerifiedBeneficiary((string) $collection->beneficiary_id, (string) $community->organisation_id);

            $households = $this->db()->table('community_services.funeral_households')
                ->where('community_id', $community->id)->whereIn('status', ['eligible', 'exempt'])->orderBy('id')->get();
            if ($households->isEmpty()) {
                throw ValidationException::withMessages(['households' => 'No reviewed eligible or exempt households are available.']);
            }
            foreach ($households as $household) {
                $hasVerifiedRepresentative = $this->db()->table('community_services.funeral_representatives')
                    ->where('household_id', $household->id)->where('status', 'verified')->exists();
                if ($household->status === 'eligible' && ! $hasVerifiedRepresentative
                    && (empty($household->contact_phone_encrypted) || $household->contact_consent_at === null)) {
                    throw ValidationException::withMessages(['households' => 'Each eligible household needs a verified customer representative or a consented phone contact for its OleKard invitation.']);
                }
            }

            $snapshotId = (string) Uuid::uuid7();
            $version = (int) $this->db()->table('community_services.funeral_eligibility_snapshots')->where('collection_id', $collectionId)->max('version') + 1;
            $eligible = 0;
            $exempt = 0;
            $members = [];
            foreach ($households as $household) {
                $isEligible = $household->status === 'eligible';
                $eligible += $isEligible ? 1 : 0;
                $exempt += $isEligible ? 0 : 1;
                $members[] = [
                    'id' => (string) Uuid::uuid7(), 'snapshot_id' => $snapshotId, 'household_id' => $household->id,
                    'eligibility_status' => $isEligible ? 'eligible' : 'exempt',
                    'decision_reference' => $household->exemption_reference,
                    'created_at' => now(), 'updated_at' => now(),
                ];
            }
            $digest = hash('sha256', json_encode(array_map(static fn (array $m): array => [$m['household_id'], $m['eligibility_status'], $m['decision_reference']], $members), JSON_THROW_ON_ERROR));
            $now = now();
            $this->db()->table('community_services.funeral_eligibility_snapshots')->insert([
                'id' => $snapshotId, 'collection_id' => $collectionId, 'version' => $version,
                'terms_version' => $collection->terms_version, 'eligible_count' => $eligible, 'exempt_count' => $exempt,
                'membership_digest' => $digest, 'activated_by' => $actorId, 'frozen_at' => $now,
                'created_at' => $now, 'updated_at' => $now,
            ]);
            $this->db()->table('community_services.funeral_snapshot_households')->insert($members);
            $obligationCount = 0;
            $noticeIds = [];
            $invitationIds = [];
            foreach ($members as $member) {
                if ($member['eligibility_status'] !== 'eligible') {
                    continue;
                }
                $this->db()->table('community_services.funeral_obligations')->insert([
                    'id' => (string) Uuid::uuid7(), 'collection_id' => $collectionId,
                    'snapshot_household_id' => $member['id'], 'household_id' => $member['household_id'],
                    'amount_minor' => (int) $collection->amount_minor, 'currency_code' => (string) $collection->currency_code,
                    'status' => 'unpaid', 'fulfilment_status' => 'pending', 'created_at' => $now, 'updated_at' => $now,
                ]);
                $obligationCount++;
                $recipients = $this->db()->table('community_services.funeral_representatives')
                    ->where('household_id', $member['household_id'])->where('status', 'verified')->pluck('actor_id');
                if ($recipients->isNotEmpty()) {
                    foreach ($recipients as $recipientId) {
                        $noticeId = (string) Uuid::uuid7();
                        $this->db()->table('community_services.funeral_private_notices')->insertOrIgnore([
                            'id' => $noticeId, 'snapshot_household_id' => $member['id'],
                            'recipient_actor_id' => $recipientId, 'status' => 'pending',
                            'attempts' => 0, 'created_at' => $now, 'updated_at' => $now,
                        ]);
                        $noticeIds[] = $noticeId;
                    }
                } else {
                    $household = $this->thisHousehold((string) $member['household_id']);
                    $invitationId = $this->createHouseholdInvitation($collection, $household, $actorId, $now);
                    $invitationIds[] = $invitationId;
                }
            }
            $this->db()->table('community_services.funeral_collections')->where('id', $collectionId)->update([
                'status' => 'active', 'snapshot_id' => $snapshotId, 'opened_at' => $now, 'updated_at' => $now,
            ]);
            $this->audit('collection.activated', $actorId, 'collection', $collectionId, 'approved', 'active');
            foreach ($noticeIds as $noticeId) {
                $this->db()->afterCommit(static function () use ($noticeId): void {
                    try {
                        DispatchFuneralPrivateNotice::dispatch($noticeId);
                    } catch (\Throwable) {
                        // The durable notice remains pending for funeral:notices-retry.
                        Log::warning('community_funeral.private_notice_pending', ['notice_id' => $noticeId]);
                    }
                });
            }
            foreach ($invitationIds as $invitationId) {
                $this->db()->afterCommit(static function () use ($invitationId): void {
                    try {
                        SendFuneralHouseholdInvitation::dispatch($invitationId);
                    } catch (\Throwable) {
                        Log::warning('community_funeral.household_invitation_pending', ['invitation_id' => $invitationId]);
                    }
                });
            }

            return ['snapshot_id' => $snapshotId, 'eligible_count' => $eligible, 'exempt_count' => $exempt, 'obligation_count' => $obligationCount, 'invitation_count' => count($invitationIds)];
        });
    }

    /** @return array<string, mixed> */
    public function claimHouseholdInvitation(string $token, string $actorId): array
    {
        return $this->db()->transaction(function () use ($token, $actorId): array {
            $invitation = $this->db()->table('community_services.funeral_household_invitations')
                ->where('token_hash', hash('sha256', $token))->lockForUpdate()->first();
            if ($invitation === null) {
                throw ValidationException::withMessages(['invitation' => 'This household invitation is invalid or has expired.']);
            }
            if ($invitation->status === 'claimed') {
                if ($invitation->claimed_by === $actorId) {
                    return $this->claimedInvitationSummary($invitation);
                }
                throw ValidationException::withMessages(['invitation' => 'This household invitation has already been claimed.']);
            }
            if (now()->greaterThan($invitation->expires_at)) {
                $this->db()->table('community_services.funeral_household_invitations')->where('id', $invitation->id)
                    ->update(['status' => 'expired', 'updated_at' => now()]);
                throw ValidationException::withMessages(['invitation' => 'This household invitation has expired. Ask the community manager to send a new invitation.']);
            }
            if (! in_array($invitation->status, ['sent', 'pending', 'failed'], true)) {
                throw ValidationException::withMessages(['invitation' => 'This household invitation is no longer available.']);
            }

            $user = DB::connection('identity')->table('identity.users')->where('id', $actorId)->where('status', 'active')->first(['id', 'actor_type', 'mobile_number']);
            if ($user === null || strtoupper((string) $user->actor_type) !== 'CUSTOMER') {
                throw ValidationException::withMessages(['account' => 'Sign in to an active OleKard customer account to join this household.']);
            }
            $invitedPhone = Crypt::decryptString((string) $invitation->contact_phone_encrypted);
            if (! hash_equals($invitedPhone, (string) $user->mobile_number)) {
                throw ValidationException::withMessages(['phone' => 'Sign in or register using the phone number that received this invitation.']);
            }

            $household = $this->thisHousehold((string) $invitation->household_id);
            if ($household->status !== 'eligible' || $household->contact_consent_at === null) {
                throw ValidationException::withMessages(['household' => 'This household is not eligible to join this collection.']);
            }
            $existing = $this->db()->table('community_services.funeral_representatives')
                ->where('household_id', $household->id)->where('actor_id', $actorId)->first();
            $now = now();
            if ($existing === null) {
                $representativeId = (string) Uuid::uuid7();
                $this->db()->table('community_services.funeral_representatives')->insert([
                    'id' => $representativeId, 'household_id' => $household->id, 'actor_id' => $actorId,
                    'status' => 'verified', 'verification_method' => 'phone_invite',
                    'evidence_reference' => 'phone_invitation:'.$invitation->id,
                    'verified_by' => null, 'verified_at' => $now, 'created_at' => $now, 'updated_at' => $now,
                ]);
            } elseif ($existing->status !== 'verified') {
                $this->db()->table('community_services.funeral_representatives')->where('id', $existing->id)->update([
                    'status' => 'verified', 'verification_method' => 'phone_invite',
                    'evidence_reference' => 'phone_invitation:'.$invitation->id,
                    'verified_by' => null, 'verified_at' => $now, 'updated_at' => $now,
                ]);
            }

            $this->db()->table('community_services.funeral_household_invitations')->where('id', $invitation->id)->update([
                'status' => 'claimed', 'claimed_by' => $actorId, 'claimed_at' => $now, 'updated_at' => $now,
                'token_encrypted' => '',
            ]);
            $this->audit('household.invitation.claimed', $actorId, 'household_invitation', (string) $invitation->id, (string) $invitation->status, 'claimed');

            return $this->claimedInvitationSummary($invitation);
        });
    }

    /** @return array<string, mixed> */
    private function claimedInvitationSummary(object $invitation): array
    {
        $household = $this->thisHousehold((string) $invitation->household_id);
        $collection = $this->collection((string) $invitation->collection_id);
        $community = $this->community((string) $collection->community_id);
        return [
            'household_reference' => (string) $household->private_reference,
            'community_name' => (string) $community->display_name,
            'collection_id' => (string) $collection->id,
            'collection_purpose' => (string) $collection->purpose,
            'amount_minor' => (int) $collection->amount_minor,
            'currency_code' => (string) $collection->currency_code,
            'collection_status' => (string) $collection->status,
        ];
    }

    private function createHouseholdInvitation(object $collection, object $household, string $actorId, mixed $now): string
    {
        $token = bin2hex(random_bytes(32));
        $id = (string) Uuid::uuid7();
        $this->db()->table('community_services.funeral_household_invitations')->insert([
            'id' => $id, 'collection_id' => $collection->id, 'household_id' => $household->id,
            'token_hash' => hash('sha256', $token), 'token_encrypted' => Crypt::encryptString($token),
            'contact_phone_encrypted' => (string) $household->contact_phone_encrypted,
            'status' => 'pending', 'attempt_count' => 0, 'expires_at' => $now->copy()->addDays(30),
            'created_by' => $actorId, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->audit('household.invitation.created', $actorId, 'household_invitation', $id, null, 'pending');

        return $id;
    }

    /** @return array{url:string, expires_at:string} */
    public function householdInvitationLink(string $householdId, string $actorId): array
    {
        $household = $this->thisHousehold($householdId);
        $community = $this->community((string) $household->community_id);
        $this->assertCommunityManager((string) $community->id, $actorId, (string) $community->created_by);
        $invitation = $this->db()->table('community_services.funeral_household_invitations')
            ->where('household_id', $householdId)->whereIn('status', ['pending', 'sending', 'sent', 'failed'])
            ->where('expires_at', '>', now())->orderByDesc('created_at')->first();
        if ($invitation === null || trim((string) $invitation->token_encrypted) === '') {
            throw ValidationException::withMessages(['invitation' => 'There is no active join invitation for this household. Activate an eligible collection with consented contact details first.']);
        }
        $baseUrl = rtrim((string) config('community_funeral.customer_app_url', 'http://localhost:50416'), '/');
        $routePrefix = (bool) config('community_funeral.customer_app_hash_routes', true) ? '/#' : '';
        return [
            'url' => $baseUrl.$routePrefix.'/join-funeral?token='.rawurlencode(Crypt::decryptString((string) $invitation->token_encrypted)),
            'expires_at' => (string) $invitation->expires_at,
        ];
    }

    /** @return list<array<string, mixed>> */
    public function obligationsForActor(string $actorId): array
    {
        $rows = $this->db()->table('community_services.funeral_obligations as o')
            ->join('community_services.funeral_collections as c', 'c.id', '=', 'o.collection_id')
            ->join('community_services.funeral_communities as community', 'community.id', '=', 'c.community_id')
            ->join('community_services.funeral_representatives as r', 'r.household_id', '=', 'o.household_id')
            ->where('r.actor_id', $actorId)->where('r.status', 'verified')
            ->whereIn('c.status', ['active', 'closed'])
            ->select([
                'o.id', 'o.amount_minor', 'o.currency_code', 'o.status', 'o.fulfilment_status',
                'c.id as collection_id', 'c.status as collection_status', 'c.purpose as collection_purpose',
                'community.display_name as community_name', 'community.organisation_id',
            ])
            ->orderByDesc('c.opened_at')->get()->map(static fn (object $r): array => (array) $r)->all();

        $organisationNames = $rows === [] ? collect() : DB::connection('community_services')->table('community_services.funeral_organisations')
            ->whereIn('id', array_values(array_unique(array_column($rows, 'organisation_id'))))
            ->pluck('display_name', 'id');

        return array_map(static function (array $row) use ($organisationNames): array {
            $row['organisation_name'] = (string) ($organisationNames[$row['organisation_id']] ?? 'Organisation');
            return $row;
        }, $rows);
    }

    public function closeCollection(string $collectionId, string $actorId): void
    {
        $this->db()->transaction(function () use ($collectionId, $actorId): void {
            $collection = $this->db()->table('community_services.funeral_collections')->where('id', $collectionId)->lockForUpdate()->first();
            if ($collection === null || $collection->status !== 'active') {
                throw ValidationException::withMessages(['collection' => 'Only an active collection can be closed.']);
            }
            if ($this->db()->table('community_services.funeral_offline_contributions')->where('collection_id', $collectionId)->where('status', 'pending_review')->exists()) {
                throw ValidationException::withMessages(['collection' => 'Review pending offline contributions before closing this collection.']);
            }
            $community = $this->community((string) $collection->community_id);
            $this->assertCommunityManager((string) $community->id, $actorId, (string) $community->created_by);
            $now = now();
            $this->db()->table('community_services.funeral_collections')->where('id', $collectionId)->update(['status' => 'closed', 'closed_at' => $now, 'updated_at' => $now]);
            $this->db()->table('community_services.funeral_closures')->insertOrIgnore([
                'id' => (string) Uuid::uuid7(), 'collection_id' => $collectionId, 'closed_by' => $actorId,
                'closed_at' => $now, 'payout_status' => 'blocked', 'settlement_status' => 'unresolved',
                'created_at' => $now, 'updated_at' => $now,
            ]);
            $this->refreshAggregate($collectionId);
            $this->audit('collection.closed', $actorId, 'collection', $collectionId, 'active', 'closed');
        });
    }

    /** @return array<string, int|string> */
    public function aggregateReport(string $collectionId, string $actorId): array
    {
        $collection = $this->collection($collectionId);
        $community = $this->community((string) $collection->community_id);
        $this->assertCommunityReviewer((string) $community->id, $actorId, (string) $community->created_by);

        return $this->refreshAggregate($collectionId);
    }

    /** @return list<array<string, mixed>> */
    public function offlineContributionOptions(string $collectionId, string $actorId): array
    {
        $collection = $this->collection($collectionId);
        $community = $this->community((string) $collection->community_id);
        $this->assertCommunityManager((string) $community->id, $actorId, (string) $community->created_by);
        return $this->db()->table('community_services.funeral_obligations as obligation')
            ->join('community_services.funeral_households as household', 'household.id', '=', 'obligation.household_id')
            ->where('obligation.collection_id', $collectionId)->where('obligation.status', 'unpaid')
            ->where('household.status', 'eligible')->orderBy('household.private_reference')
            ->get(['household.id as household_id', 'household.private_reference', 'obligation.amount_minor', 'obligation.currency_code'])
            ->map(static fn (object $row): array => (array) $row)->all();
    }

    /** @return array<string, mixed> */
    public function recordOfflineContribution(
        string $collectionId,
        string $householdId,
        int $amountMinor,
        string $reference,
        ?string $evidenceReference,
        ?string $receivedAt,
        string $actorId,
    ): array {
        return $this->db()->transaction(function () use ($collectionId, $householdId, $amountMinor, $reference, $evidenceReference, $receivedAt, $actorId): array {
            $collection = $this->db()->table('community_services.funeral_collections')->where('id', $collectionId)->lockForUpdate()->first();
            abort_if($collection === null, 404);
            if ($collection->status !== 'active') {
                throw ValidationException::withMessages(['collection' => 'Offline contributions can only be recorded while the collection is active.']);
            }
            $community = $this->community((string) $collection->community_id);
            $this->assertCommunityManager((string) $community->id, $actorId, (string) $community->created_by);
            $household = $this->thisHousehold($householdId);
            $obligation = $this->db()->table('community_services.funeral_obligations')->where('collection_id', $collectionId)
                ->where('household_id', $householdId)->lockForUpdate()->first();
            if ($household->community_id !== $community->id || $obligation === null || $obligation->status !== 'unpaid'
                || (int) $obligation->amount_minor !== $amountMinor || (string) $obligation->currency_code !== (string) $collection->currency_code) {
                throw ValidationException::withMessages(['household_id' => 'Select an unpaid household obligation and enter its exact contribution amount.']);
            }
            $open = $this->db()->table('community_services.funeral_offline_contributions')->where('obligation_id', $obligation->id)
                ->whereIn('status', ['pending_review', 'confirmed'])->exists();
            if ($open) {
                throw ValidationException::withMessages(['household_id' => 'This household obligation already has an offline contribution pending review or confirmed.']);
            }
            $intentPending = DB::connection('payment')->table('payment.payment_intents')->where('purpose_type', 'funeral_contribution')
                ->where('purpose_reference', $obligation->id)->whereIn('status', ['pending', 'processing', 'awaiting_action', 'requires_confirmation'])->exists();
            if ($intentPending) {
                throw ValidationException::withMessages(['household_id' => 'Resolve the household payment attempt before recording an offline contribution.']);
            }
            $id = (string) Uuid::uuid7();
            $now = now();
            $this->db()->table('community_services.funeral_offline_contributions')->insert([
                'id' => $id, 'collection_id' => $collectionId, 'obligation_id' => $obligation->id,
                'amount_minor' => $amountMinor, 'currency_code' => $collection->currency_code,
                'reference' => trim($reference), 'evidence_reference' => $evidenceReference === null ? null : trim($evidenceReference),
                'received_at' => $receivedAt ?? $now, 'status' => 'pending_review', 'recorded_by' => $actorId,
                'created_at' => $now, 'updated_at' => $now,
            ]);
            $this->audit('offline_contribution.recorded', $actorId, 'offline_contribution', $id, null, 'pending_review');
            return (array) $this->db()->table('community_services.funeral_offline_contributions')->where('id', $id)->first();
        });
    }

    /** @return array<string, mixed> */
    public function reviewOfflineContribution(string $contributionId, string $decision, ?string $reason, string $reviewerId): array
    {
        return $this->db()->transaction(function () use ($contributionId, $decision, $reason, $reviewerId): array {
            $contribution = $this->db()->table('community_services.funeral_offline_contributions')->where('id', $contributionId)->lockForUpdate()->first();
            abort_if($contribution === null, 404);
            $collection = $this->collection((string) $contribution->collection_id);
            $community = $this->community((string) $collection->community_id);
            $this->assertCommunityReviewer((string) $community->id, $reviewerId, (string) $community->created_by);
            if ($contribution->status !== 'pending_review' || $contribution->recorded_by === $reviewerId
                || ! in_array($decision, ['confirmed', 'rejected'], true)) {
                throw ValidationException::withMessages(['contribution' => 'A different reviewer must confirm or reject a pending offline contribution.']);
            }
            $now = now();
            $this->db()->table('community_services.funeral_offline_contributions')->where('id', $contributionId)->update([
                'status' => $decision, 'reviewed_by' => $reviewerId, 'reviewed_at' => $now,
                'rejection_reason' => $decision === 'rejected' ? trim((string) $reason) : null, 'updated_at' => $now,
            ]);
            if ($decision === 'confirmed') {
                $obligation = $this->db()->table('community_services.funeral_obligations')->where('id', $contribution->obligation_id)->lockForUpdate()->first();
                if ($obligation === null || $obligation->status !== 'unpaid' || $collection->status !== 'active') {
                    throw ValidationException::withMessages(['contribution' => 'The collection or household obligation changed before confirmation.']);
                }
                $this->db()->table('community_services.funeral_obligations')->where('id', $obligation->id)->update([
                    'status' => 'confirmed', 'fulfilment_status' => 'fulfilled', 'fulfilled_at' => $now, 'updated_at' => $now,
                ]);
            }
            $this->audit('offline_contribution.'.($decision === 'confirmed' ? 'confirmed' : 'rejected'), $reviewerId,
                'offline_contribution', $contributionId, 'pending_review', $decision);
            if ($collection->status === 'closed') $this->refreshAggregate((string) $collection->id);
            return (array) $this->db()->table('community_services.funeral_offline_contributions')->where('id', $contributionId)->first();
        });
    }

    /** @return array<string, mixed> */
    public function requestOfflineDisbursement(
        string $collectionId,
        string $recipientActorId,
        int $amountMinor,
        string $reference,
        string $evidenceReference,
        string $actorId,
    ): array {
        return $this->db()->transaction(function () use ($collectionId, $recipientActorId, $amountMinor, $reference, $evidenceReference, $actorId): array {
            $collection = $this->db()->table('community_services.funeral_collections')->where('id', $collectionId)->lockForUpdate()->first();
            if ($collection === null || $collection->status !== 'closed') {
                throw ValidationException::withMessages(['collection' => 'Offline cash handover can only be recorded after collection close.']);
            }
            $community = $this->community((string) $collection->community_id);
            $this->assertCommunityManager((string) $community->id, $actorId, (string) $community->created_by);
            $report = $this->refreshAggregate($collectionId);
            if ((int) $report['pending_payment_count'] > 0 || (int) $report['pending_refund_count'] > 0
                || (int) $report['late_review_count'] > 0 || (int) $report['pending_offline_contribution_count'] > 0) {
                throw ValidationException::withMessages(['disbursement' => 'Resolve open payment and contribution reviews before recording cash handover.']);
            }
            $recipient = $this->db()->table('community_services.funeral_representatives')
                ->where('household_id', $collection->target_household_id)->where('actor_id', $recipientActorId)->where('status', 'verified')->first();
            if ($recipient === null) {
                throw ValidationException::withMessages(['recipient_actor_id' => 'Select a verified representative of the bereaved household.']);
            }
            if ($amountMinor < 1 || $amountMinor > (int) $report['offline_available_for_disbursement_minor']) {
                throw ValidationException::withMessages(['amount_minor' => 'The handover amount exceeds confirmed offline contributions that have not already been allocated.']);
            }
            $id = (string) Uuid::uuid7();
            $now = now();
            $this->db()->table('community_services.funeral_offline_disbursements')->insert([
                'id' => $id, 'collection_id' => $collectionId, 'recipient_actor_id' => $recipientActorId,
                'amount_minor' => $amountMinor, 'currency_code' => $collection->currency_code,
                'reference' => trim($reference), 'evidence_reference' => trim($evidenceReference),
                'status' => 'pending_review', 'recorded_by' => $actorId, 'created_at' => $now, 'updated_at' => $now,
            ]);
            $this->audit('offline_disbursement.recorded', $actorId, 'offline_disbursement', $id, null, 'pending_review');
            return (array) $this->db()->table('community_services.funeral_offline_disbursements')->where('id', $id)->first();
        });
    }

    /** @return array<string, mixed> */
    public function reviewOfflineDisbursement(string $disbursementId, string $decision, ?string $reason, string $reviewerId): array
    {
        return $this->db()->transaction(function () use ($disbursementId, $decision, $reason, $reviewerId): array {
            $disbursement = $this->db()->table('community_services.funeral_offline_disbursements')->where('id', $disbursementId)->lockForUpdate()->first();
            abort_if($disbursement === null, 404);
            $collection = $this->db()->table('community_services.funeral_collections')->where('id', $disbursement->collection_id)->lockForUpdate()->first();
            if ($collection === null || $collection->status !== 'closed') {
                throw ValidationException::withMessages(['collection' => 'The offline handover requires a closed collection.']);
            }
            $community = $this->community((string) $collection->community_id);
            $this->assertCommunityReviewer((string) $community->id, $reviewerId, (string) $community->created_by);
            if ($disbursement->status !== 'pending_review' || $disbursement->recorded_by === $reviewerId
                || ! in_array($decision, ['confirmed', 'rejected'], true)) {
                throw ValidationException::withMessages(['disbursement' => 'A different reviewer must confirm or reject this cash handover.']);
            }
            $now = now();
            $this->db()->table('community_services.funeral_offline_disbursements')->where('id', $disbursementId)->update([
                'status' => $decision, 'reviewed_by' => $reviewerId, 'reviewed_at' => $now,
                'rejection_reason' => $decision === 'rejected' ? trim((string) $reason) : null, 'updated_at' => $now,
            ]);
            $this->audit('offline_disbursement.'.($decision === 'confirmed' ? 'confirmed' : 'rejected'), $reviewerId,
                'offline_disbursement', $disbursementId, 'pending_review', $decision);
            $this->refreshAggregate((string) $collection->id);
            return (array) $this->db()->table('community_services.funeral_offline_disbursements')->where('id', $disbursementId)->first();
        });
    }

    public function requestCarryForward(string $collectionId, string $reference, string $actorId): void
    {
        $this->db()->transaction(function () use ($collectionId, $reference, $actorId): void {
            $collection = $this->db()->table('community_services.funeral_collections')->where('id', $collectionId)->lockForUpdate()->first();
            if ($collection === null || $collection->status !== 'closed') {
                throw ValidationException::withMessages(['collection' => 'Only a closed collection can request a carry-forward.']);
            }
            $community = $this->community((string) $collection->community_id);
            $this->assertCommunityManager((string) $community->id, $actorId, (string) $community->created_by);
            $this->db()->table('community_services.funeral_closures')->where('collection_id', $collectionId)->update([
                'carry_forward_reference' => trim($reference),
                'carry_forward_requested_by' => $actorId,
                'carry_forward_requested_at' => now(),
                'carry_forward_approved_by' => null,
                'carry_forward_approved_at' => null,
                'updated_at' => now(),
            ]);
            $this->audit('closure.carry_forward_requested', $actorId, 'collection', $collectionId, 'closed', 'awaiting_approval');
        });
    }

    public function approveCarryForward(string $collectionId, string $reviewerId): void
    {
        $this->db()->transaction(function () use ($collectionId, $reviewerId): void {
            $collection = $this->collection($collectionId);
            $community = $this->community((string) $collection->community_id);
            $this->assertCommunityReviewer((string) $community->id, $reviewerId, (string) $community->created_by);
            $closure = $this->db()->table('community_services.funeral_closures')->where('collection_id', $collectionId)->lockForUpdate()->first();
            if ($collection->status !== 'closed' || $closure === null || trim((string) $closure->carry_forward_reference) === '' || $closure->carry_forward_requested_by === $reviewerId) {
                throw ValidationException::withMessages(['carry_forward' => 'A separate reviewer must approve the carry-forward record.']);
            }
            $this->db()->table('community_services.funeral_closures')->where('collection_id', $collectionId)->update([
                'carry_forward_approved_by' => $reviewerId, 'carry_forward_approved_at' => now(), 'updated_at' => now(),
            ]);
            $this->audit('closure.carry_forward_approved', $reviewerId, 'collection', $collectionId, 'awaiting_approval', 'approved');
        });
    }

    public function archiveCollection(string $collectionId, string $actorId): void
    {
        $this->db()->transaction(function () use ($collectionId, $actorId): void {
            $collection = $this->db()->table('community_services.funeral_collections')->where('id', $collectionId)->lockForUpdate()->first();
            if ($collection === null || $collection->status !== 'closed') {
                throw ValidationException::withMessages(['collection' => 'Only a closed collection can be archived.']);
            }
            $community = $this->community((string) $collection->community_id);
            $this->assertCommunityManager((string) $community->id, $actorId, (string) $community->created_by);
            $report = $this->refreshAggregate($collectionId);
            $closure = $this->db()->table('community_services.funeral_closures')->where('collection_id', $collectionId)->first();
            if ((int) $report['unresolved_liability_count'] > 0 && ($closure === null || $closure->carry_forward_approved_by === null)) {
                throw ValidationException::withMessages(['liabilities' => 'Unresolved liabilities require an independently approved carry-forward record.']);
            }
            $now = now();
            $this->db()->table('community_services.funeral_closures')->where('collection_id', $collectionId)->update([
                'archived_at' => $now, 'updated_at' => $now,
            ]);
            $this->db()->table('community_services.funeral_collections')->where('id', $collectionId)->update(['status' => 'archived', 'updated_at' => $now]);
            $this->audit('collection.archived', $actorId, 'collection', $collectionId, 'closed', 'archived');
        });
    }

    /** Persist one confirmed Payment event; closed collections are kept as unresolved late reviews. */
    public function recordPaymentConfirmation(array $payload): void
    {
        $obligationId = (string) ($payload['purpose_reference'] ?? '');
        $intentId = (string) ($payload['payment_intent_id'] ?? '');
        if (! Uuid::isValid($obligationId) || ! Uuid::isValid($intentId)) {
            return;
        }
        $this->db()->transaction(function () use ($payload, $obligationId, $intentId): void {
            $initial = $this->db()->table('community_services.funeral_obligations')->where('id', $obligationId)->first();
            if ($initial === null) {
                return;
            }
            $collection = $this->db()->table('community_services.funeral_collections')->where('id', $initial->collection_id)->lockForUpdate()->first();
            $obligation = $this->db()->table('community_services.funeral_obligations')->where('id', $obligationId)->lockForUpdate()->first();
            if ($collection === null || $obligation === null) {
                return;
            }
            $community = $this->community((string) $collection->community_id);
            $intent = DB::connection('payment')->table('payment.payment_intents')->where('id', $intentId)->first();
            $attempt = DB::connection('payment')->table('payment.payment_attempts')
                ->where('id', (string) ($payload['payment_attempt_id'] ?? ''))->where('payment_intent_id', $intentId)->first();
            if ($intent === null || $attempt === null || $intent->purpose_type !== 'funeral_contribution'
                || $intent->purpose_reference !== $obligationId
                || $intent->organisation_id !== $community->organisation_id
                || $intent->accounting_status !== 'ledger_posted'
                || ! in_array($intent->status, ['succeeded', 'refunding', 'partially_refunded', 'refunded'], true)
                || $attempt->status !== 'succeeded'
                || (string) ($payload['organisation_id'] ?? '') !== $intent->organisation_id
                || (string) ($payload['payer_actor_id'] ?? '') !== $intent->payer_actor_id
                || (int) ($payload['amount_minor'] ?? 0) !== (int) $intent->amount_minor
                || (string) ($payload['currency_code'] ?? '') !== (string) $intent->currency_code
                || (int) ($payload['fee_minor'] ?? 0) !== (int) ($attempt->fee_minor ?? 0)) {
                throw new \RuntimeException('Payment confirmation does not match authoritative Payment records.');
            }
            $payerEligible = $this->db()->table('community_services.funeral_representatives')
                ->where('household_id', $obligation->household_id)->where('actor_id', $intent->payer_actor_id)
                ->where('status', 'verified')->exists();
            $matches = (int) ($payload['amount_minor'] ?? 0) === (int) $obligation->amount_minor
                && (string) ($payload['currency_code'] ?? '') === (string) $obligation->currency_code;
            $onTime = $collection->status === 'active' && $matches && $payerEligible && $obligation->status === 'unpaid';
            $duplicateFulfilment = $obligation->status === 'confirmed' || $obligation->fulfilment_status === 'fulfilled';
            $domainStatus = $onTime ? 'confirmed' : 'late_review';
            $now = now();
            $inserted = $this->db()->table('community_services.funeral_payment_receipts')->insertOrIgnore([
                'id' => (string) Uuid::uuid7(), 'obligation_id' => $obligationId, 'payment_intent_id' => $intentId,
                'gross_amount_minor' => (int) ($payload['amount_minor'] ?? 0), 'fee_amount_minor' => max(0, (int) ($payload['fee_minor'] ?? 0)),
                'currency_code' => (string) ($payload['currency_code'] ?? ''), 'domain_status' => $domainStatus,
                'correlation_id' => isset($payload['correlation_id']) ? (string) $payload['correlation_id'] : null,
                'confirmed_at' => $payload['occurred_at'] ?? $now, 'created_at' => $now, 'updated_at' => $now,
            ]);
            if ($inserted !== 1) {
                return;
            }
            if ($onTime) {
                $this->db()->table('community_services.funeral_obligations')->where('id', $obligationId)->update([
                    'status' => 'confirmed', 'fulfilment_status' => 'fulfilled', 'payment_intent_id' => $intentId,
                    'fulfilled_at' => $now, 'updated_at' => $now,
                ]);
                $this->audit('obligation.fulfilled', (string) $intent->payer_actor_id, 'obligation', $obligationId, (string) $obligation->fulfilment_status, 'fulfilled');
            } else {
                $reason = ! $matches ? 'payment_mismatch' : (! $payerEligible ? 'payer_access_changed' : ($collection->status !== 'active' ? 'collection_closed' : ($duplicateFulfilment ? 'duplicate_payment' : 'obligation_not_payable')));
                if (! $duplicateFulfilment) {
                    $this->db()->table('community_services.funeral_obligations')->where('id', $obligationId)->update([
                        'status' => 'late_review', 'fulfilment_status' => 'held_for_review', 'payment_intent_id' => $intentId, 'updated_at' => $now,
                    ]);
                }
                $this->db()->table('community_services.funeral_late_reviews')->insertOrIgnore([
                    'id' => (string) Uuid::uuid7(), 'collection_id' => $collection->id, 'obligation_id' => $obligationId,
                    'payment_intent_id' => $intentId, 'reason' => $reason, 'status' => 'unresolved', 'created_at' => $now, 'updated_at' => $now,
                ]);
                $this->audit('obligation.late_review', (string) $intent->payer_actor_id, 'obligation', $obligationId, (string) $obligation->fulfilment_status, 'held_for_review');
            }
            if ($collection->status === 'closed') {
                $this->refreshAggregate((string) $collection->id);
            }
        });
    }

    /** @return array<string, mixed> */
    private function refreshAggregate(string $collectionId): array
    {
        $base = $this->db()->table('community_services.funeral_payment_receipts as r')
            ->join('community_services.funeral_obligations as o', 'o.id', '=', 'r.obligation_id')
            ->where('o.collection_id', $collectionId);
        $accepted = (clone $base)->where('r.domain_status', 'confirmed')
            ->selectRaw('COALESCE(SUM(r.gross_amount_minor),0) AS gross, COALESCE(SUM(r.fee_amount_minor),0) AS fees')->first();
        $offline = $this->db()->table('community_services.funeral_offline_contributions')->where('collection_id', $collectionId);
        $offlineTotals = (clone $offline)->where('status', 'confirmed')->selectRaw('COALESCE(SUM(amount_minor),0) AS gross, COUNT(*) AS total')->first();
        $pendingOfflineCount = (int) (clone $offline)->where('status', 'pending_review')->count();
        $intentIds = (clone $base)->pluck('r.payment_intent_id')->all();
        $acceptedIntentIds = (clone $base)->where('r.domain_status', 'confirmed')->pluck('r.payment_intent_id')->all();
        $acceptedRefunds = $acceptedIntentIds === [] ? 0 : (int) DB::connection('payment')->table('payment.payment_refunds')
            ->whereIn('payment_intent_id', $acceptedIntentIds)->whereIn('status', ['confirmed', 'succeeded'])->sum('amount_minor');
        $pendingRefundCount = $intentIds === [] ? 0 : (int) DB::connection('payment')->table('payment.payment_refunds')
            ->whereIn('payment_intent_id', $intentIds)->whereIn('status', ['requested', 'pending_approval', 'processing', 'submitted', 'pending', 'unknown'])->count();
        $obligationIds = $this->db()->table('community_services.funeral_obligations')->where('collection_id', $collectionId)->pluck('id')->all();
        $pendingPaymentCount = $obligationIds === [] ? 0 : (int) DB::connection('payment')->table('payment.payment_intents')
            ->where('purpose_type', 'funeral_contribution')->whereIn('purpose_reference', $obligationIds)
            ->where(function ($query): void {
                $query->whereIn('status', ['pending', 'processing', 'awaiting_action', 'requires_confirmation'])
                    ->orWhere('accounting_status', 'pending_ledger');
            })->count();
        $lateReviewCount = (int) $this->db()->table('community_services.funeral_late_reviews')
            ->where('collection_id', $collectionId)->where('status', 'unresolved')->count();
        $lateGross = (int) (clone $base)->where('r.domain_status', 'late_review')->sum('r.gross_amount_minor');
        $gross = (int) ($accepted->gross ?? 0);
        $fees = (int) ($accepted->fees ?? 0);
        $disbursed = (int) $this->db()->table('community_services.funeral_disbursements')
            ->where('collection_id', $collectionId)->where('status', 'paid')->sum('amount_minor');
        $digitalNet = (int) ($accepted->gross ?? 0) - (int) ($accepted->fees ?? 0) - $acceptedRefunds - $disbursed;
        $offlineGross = (int) ($offlineTotals->gross ?? 0);
        $offlineDisbursements = $this->db()->table('community_services.funeral_offline_disbursements')->where('collection_id', $collectionId);
        $offlineDisbursed = (int) (clone $offlineDisbursements)->where('status', 'confirmed')->sum('amount_minor');
        $offlinePendingDisbursementCount = (int) (clone $offlineDisbursements)->where('status', 'pending_review')->count();
        $offlineAvailable = max(0, $offlineGross - $offlineDisbursed - (int) (clone $offlineDisbursements)->where('status', 'pending_review')->sum('amount_minor'));
        $offlineDisbursementRows = (clone $offlineDisbursements)->orderByDesc('created_at')->get()->map(static fn (object $row): array => (array) $row)->all();
        $net = $digitalNet + $offlineGross - $offlineDisbursed;
        $payoutLiabilityOpen = $digitalNet > 0 ? 1 : 0;
        $offlineDistributionOpen = $offlineAvailable > 0 ? 1 : 0;
        $unresolved = $pendingPaymentCount + $pendingRefundCount + $lateReviewCount + $pendingOfflineCount + $offlinePendingDisbursementCount + $payoutLiabilityOpen + $offlineDistributionOpen;
        $confirmedCount = (int) (clone $base)->where('r.domain_status', 'confirmed')->count();
        $disbursement = $this->db()->table('community_services.funeral_disbursements')->where('collection_id', $collectionId)->first();
        $result = ['collection_id' => $collectionId, 'confirmed_gross_minor' => $gross + $offlineGross, 'digital_gross_minor' => $gross,
            'offline_gross_minor' => $offlineGross, 'offline_contribution_count' => (int) ($offlineTotals->total ?? 0),
            'offline_disbursed_minor' => $offlineDisbursed, 'offline_available_for_disbursement_minor' => $offlineAvailable,
            'pending_offline_disbursement_count' => $offlinePendingDisbursementCount, 'offline_disbursements' => $offlineDisbursementRows,
            'confirmed_contribution_count' => $confirmedCount + (int) ($offlineTotals->total ?? 0), 'digital_payout_available_minor' => max(0, $digitalNet),
            'pending_offline_contribution_count' => $pendingOfflineCount, 'fee_total_minor' => $fees,
            'confirmed_refunds_minor' => $acceptedRefunds, 'net_support_minor' => $net, 'late_review_gross_minor' => $lateGross, 'unresolved_liability_count' => $unresolved,
            'pending_payment_count' => $pendingPaymentCount, 'pending_refund_count' => $pendingRefundCount,
            'late_review_count' => $lateReviewCount, 'payout_liability_open' => $payoutLiabilityOpen,
            'settlement_status' => $net === 0 && $pendingPaymentCount === 0 && $pendingRefundCount === 0 && $lateReviewCount === 0 && $pendingOfflineCount === 0 && $offlinePendingDisbursementCount === 0 ? 'settled' : 'unresolved',
            'payout_status' => $net === 0 && ($disbursed + $offlineDisbursed) > 0 ? 'paid' : (string) ($disbursement->status ?? (($pendingPaymentCount + $pendingRefundCount + $lateReviewCount + $pendingOfflineCount) > 0 || $digitalNet < 1 ? 'blocked' : 'ready')),
            'disbursement' => $disbursement === null ? null : (array) $disbursement];
        $this->db()->table('community_services.funeral_closures')->where('collection_id', $collectionId)->update([
            'confirmed_gross_minor' => $gross + $offlineGross, 'fee_total_minor' => $fees, 'confirmed_refunds_minor' => $acceptedRefunds,
            'net_support_minor' => $net, 'unresolved_liability_count' => $unresolved, 'updated_at' => now(),
            'late_review_gross_minor' => $lateGross,
            'payout_status' => $result['payout_status'], 'settlement_status' => $result['settlement_status'],
        ]);

        return $result;
    }

    /** @return array<string, mixed> */
    public function requestDisbursement(string $collectionId, string $actorId, string $recipientActorId, string $destinationType = 'wallet', ?string $beneficiaryId = null): array
    {
        $this->assertLocalPayoutEnabled();
        return $this->db()->transaction(function () use ($collectionId, $recipientActorId, $actorId, $destinationType, $beneficiaryId): array {
            $collection = $this->db()->table('community_services.funeral_collections')->where('id', $collectionId)->lockForUpdate()->first();
            if ($collection === null || $collection->status !== 'closed') {
                throw ValidationException::withMessages(['collection' => 'Only a closed collection can request beneficiary disbursement.']);
            }
            $community = $this->community((string) $collection->community_id);
            $this->assertCommunityManager((string) $community->id, $actorId, (string) $community->created_by);
            $report = $this->refreshAggregate($collectionId);
            if ((int) $report['pending_payment_count'] > 0 || (int) $report['pending_refund_count'] > 0 || (int) $report['late_review_count'] > 0
                || (int) $report['pending_offline_contribution_count'] > 0) {
                throw ValidationException::withMessages(['disbursement' => 'Resolve pending payments, refunds, offline contribution reviews, and late-review receipts before requesting payout.']);
            }
            if (! in_array($destinationType, ['wallet', 'bank_transfer'], true)) {
                throw ValidationException::withMessages(['destination_type' => 'Choose an available beneficiary payout destination.']);
            }
            if ((int) $report['digital_payout_available_minor'] < 1) {
                throw ValidationException::withMessages(['disbursement' => 'There are no digitally settled funds available for payout. Offline contributions are reported separately and are not credited to the platform ledger.']);
            }
            $representative = $this->db()->table('community_services.funeral_representatives')
                ->where('household_id', $collection->target_household_id)->where('actor_id', $recipientActorId)->where('status', 'verified')->first();
            if ($representative === null) {
                throw ValidationException::withMessages(['recipient_actor_id' => 'The payout recipient must be a verified representative of the bereaved household.']);
            }
            if ($destinationType === 'wallet') {
                $walletId = $this->wallet->findPrimaryWalletId($recipientActorId);
                if ($walletId === null || ! $this->wallet->isActive($walletId) || ! $this->wallet->pocketExists($walletId, (string) $collection->currency_code)) {
                    throw ValidationException::withMessages(['recipient_actor_id' => 'The verified household representative needs an active wallet with a matching currency pocket.']);
                }
                $beneficiaryId = null;
            } else {
                if ($beneficiaryId === null) {
                    throw ValidationException::withMessages(['beneficiary_id' => 'Select a verified organisation bank account for this payout.']);
                }
                $this->assertVerifiedBankPayoutBeneficiary($beneficiaryId, (string) $community->organisation_id, (string) $collection->currency_code, (string) $collection->beneficiary_id);
            }
            $payout = $this->db()->table('community_services.funeral_disbursements')->where('collection_id', $collectionId)->lockForUpdate()->first();
            if ($payout !== null && in_array($payout->status, ['awaiting_approval', 'processing', 'paid'], true)) {
                throw ValidationException::withMessages(['disbursement' => 'A disbursement for this collection is already open or complete.']);
            }
            $id = $payout?->id ?? (string) Uuid::uuid7();
            $now = now();
            $values = [
                'beneficiary_id' => $beneficiaryId,
                'recipient_actor_id' => $recipientActorId,
                'destination_type' => $destinationType,
                'amount_minor' => (int) $report['digital_payout_available_minor'],
                'currency_code' => $collection->currency_code,
                'status' => 'awaiting_approval', 'requested_by' => $actorId, 'requested_at' => $now,
                'approved_by' => null, 'approved_at' => null, 'rejected_by' => null, 'rejection_reason' => null,
                'provider_reference' => null, 'receipt_reference' => null, 'ledger_journal_id' => null,
                'paid_at' => null, 'updated_at' => $now,
            ];
            if ($payout === null) {
                $this->db()->table('community_services.funeral_disbursements')->insert(array_merge([
                    'id' => $id, 'collection_id' => $collectionId, 'created_at' => $now,
                ], $values));
            } else {
                $this->db()->table('community_services.funeral_disbursements')->where('id', $id)->update($values);
            }
            $this->audit('disbursement.requested', $actorId, 'disbursement', $id, $payout->status ?? null, 'awaiting_approval');
            return (array) $this->db()->table('community_services.funeral_disbursements')->where('id', $id)->first();
        });
    }

    /** @return array<string, mixed> */
    public function approveDisbursement(string $collectionId, string $reviewerId): array
    {
        $this->assertLocalPayoutEnabled();
        $payout = $this->db()->table('community_services.funeral_disbursements as payout')
            ->join('community_services.funeral_collections as collection', 'collection.id', '=', 'payout.collection_id')
            ->where('payout.collection_id', $collectionId)->first(['payout.*', 'collection.community_id']);
        abort_if($payout === null, 404);
        $community = $this->community((string) $payout->community_id);
        $this->assertCommunityReviewer((string) $community->id, $reviewerId, (string) $community->created_by);
        if ($payout->recipient_actor_id === null) {
            throw ValidationException::withMessages(['disbursement' => 'This legacy request is not linked to a verified representative of the bereaved household. Reject it and submit a new payout request.']);
        }
        if ($payout->requested_by === $reviewerId) {
            throw ValidationException::withMessages(['disbursement' => 'A different reviewer must approve a pending disbursement.']);
        }
        if ($payout->status === 'awaiting_approval') {
            $this->db()->table('community_services.funeral_disbursements')->where('id', $payout->id)->update([
                'status' => 'processing', 'approved_by' => $reviewerId, 'approved_at' => now(), 'updated_at' => now(),
            ]);
            $this->audit('disbursement.approved', $reviewerId, 'disbursement', (string) $payout->id, 'awaiting_approval', 'processing');
            $payout->approved_by = $reviewerId;
            $payout->status = 'processing';
        } elseif ($payout->status !== 'processing' || $payout->approved_by !== $reviewerId) {
            throw ValidationException::withMessages(['disbursement' => 'Only the recorded independent approver can retry a processing payout.']);
        }

        try {
            $collection = $this->collection($collectionId);
            $recipient = $this->db()->table('community_services.funeral_representatives')
                ->where('household_id', $collection->target_household_id)->where('actor_id', $payout->recipient_actor_id)->where('status', 'verified')->first();
            if ($recipient === null) throw ValidationException::withMessages(['recipient_actor_id' => 'The household payout representative is no longer verified.']);
            $walletId = null;
            if ($payout->destination_type === 'wallet') {
                $walletId = $this->wallet->findPrimaryWalletId((string) $payout->recipient_actor_id);
                if ($walletId === null || ! $this->wallet->isActive($walletId) || ! $this->wallet->pocketExists($walletId, (string) $payout->currency_code)) {
                    throw ValidationException::withMessages(['recipient_actor_id' => 'The household payout wallet is no longer active.']);
                }
            } elseif ($payout->destination_type === 'bank_transfer') {
                $this->assertVerifiedBankPayoutBeneficiary((string) $payout->beneficiary_id, (string) $community->organisation_id, (string) $payout->currency_code, (string) $collection->beneficiary_id);
            } else {
                throw ValidationException::withMessages(['destination_type' => 'This payout destination is not supported.']);
            }
            $journalId = $this->postDisbursementJournal($collection, $payout, $walletId);
            $receipt = 'FUNERAL-PAYOUT-'.strtoupper(substr(str_replace('-', '', (string) $payout->id), 0, 16));
            $providerReference = $payout->destination_type === 'bank_transfer'
                ? 'MOCK-BANK-FUNERAL-'.strtoupper(substr(str_replace('-', '', (string) $payout->id), 0, 16))
                : null;
            $this->db()->table('community_services.funeral_disbursements')->where('id', $payout->id)->update([
                'status' => 'paid', 'ledger_journal_id' => $journalId, 'provider_reference' => $providerReference,
                'receipt_reference' => $receipt, 'paid_at' => now(), 'updated_at' => now(),
            ]);
            $this->audit('disbursement.paid', $reviewerId, 'disbursement', (string) $payout->id, 'processing', 'paid');
            return (array) $this->db()->table('community_services.funeral_disbursements')->where('id', $payout->id)->first();
        } catch (\Throwable $exception) {
            $this->db()->table('community_services.funeral_disbursements')->where('id', $payout->id)->update([
                'status' => 'failed', 'updated_at' => now(),
            ]);
            $this->audit('disbursement.failed', $reviewerId, 'disbursement', (string) $payout->id, 'processing', 'failed');
            throw $exception;
        }
    }

    public function rejectDisbursement(string $collectionId, string $reason, string $reviewerId): array
    {
        $payout = $this->db()->table('community_services.funeral_disbursements as payout')
            ->join('community_services.funeral_collections as collection', 'collection.id', '=', 'payout.collection_id')
            ->where('payout.collection_id', $collectionId)->first(['payout.*', 'collection.community_id']);
        abort_if($payout === null, 404);
        $community = $this->community((string) $payout->community_id);
        $this->assertCommunityReviewer((string) $community->id, $reviewerId, (string) $community->created_by);
        if ($payout->requested_by === $reviewerId || $payout->status !== 'awaiting_approval') {
            throw ValidationException::withMessages(['disbursement' => 'A different reviewer can reject only a pending disbursement.']);
        }
        $this->db()->table('community_services.funeral_disbursements')->where('id', $payout->id)->update([
            'status' => 'rejected', 'rejected_by' => $reviewerId, 'rejection_reason' => trim($reason), 'updated_at' => now(),
        ]);
        $this->audit('disbursement.rejected', $reviewerId, 'disbursement', (string) $payout->id, 'awaiting_approval', 'rejected');
        return (array) $this->db()->table('community_services.funeral_disbursements')->where('id', $payout->id)->first();
    }

    private function assertLocalPayoutEnabled(): void
    {
        if (! app()->environment('local', 'development', 'testing') || config('payment.mock_bank.local_funeral_ledger_enabled') !== true) {
            abort(503, 'Funeral household payout requires the local demo ledger configuration. No external wallet or bank transfer is sent by this demo flow.');
        }
    }

    private function postDisbursementJournal(object $collection, object $payout, ?string $walletId): string
    {
        $suspenseRef = Uuid::uuid5(Uuid::NAMESPACE_URL,
            'olekard.local/mock-bank/funeral-contribution-suspense/'.$this->community((string) $collection->community_id)->organisation_id.'/'.$collection->currency_code)->toString();
        $amount = (int) $payout->amount_minor;
        if ($amount < 1 || $this->ledger->getBalance($suspenseRef) < $amount) {
            throw ValidationException::withMessages(['disbursement' => 'The funeral contribution suspense ledger does not have enough posted funds.']);
        }
        $lines = [['ledger_account_reference' => $suspenseRef, 'direction' => 'debit', 'amount' => $amount]];
        if ($payout->destination_type === 'wallet') {
            $walletRef = $walletId === null ? null : $this->wallet->getPocketLedgerAccountRef($walletId, (string) $payout->currency_code);
            if ($walletRef === null) throw ValidationException::withMessages(['recipient_actor_id' => 'The household payout pocket could not be resolved.']);
            $lines[] = ['ledger_account_reference' => $walletRef, 'direction' => 'credit', 'amount' => $amount];
        } else {
            $bankClearingRef = Uuid::uuid5(Uuid::NAMESPACE_URL,
                'olekard.local/mock-bank/funeral-beneficiary-clearing/'.$payout->beneficiary_id.'/'.$payout->currency_code)->toString();
            $lines[] = ['ledger_account_reference' => $bankClearingRef, 'direction' => 'credit', 'amount' => $amount];
        }
        $key = 'funeral:disbursement:'.$payout->id;
        $journalId = $this->ledger->postEntry([
            'idempotency_key' => $key, 'entry_type' => 'debit', 'currency_code' => (string) $payout->currency_code,
            'transaction_reference' => (string) $payout->id, 'correlation_id' => (string) $payout->id,
            'actor_id' => (string) $payout->approved_by, 'description' => 'Local Funeral Assistance beneficiary disbursement '.$payout->destination_type,
            'lines' => $lines,
        ]);
        $evidence = $this->ledger->findPostedJournalEvidence($key);
        if ($evidence === null || $evidence->journalId !== $journalId || $evidence->status !== 'posted'
            || $evidence->currencyCode !== $payout->currency_code) {
            throw new \RuntimeException('Ledger did not return matching posted funeral disbursement evidence.');
        }
        return $journalId;
    }

    /** @return list<array<string, mixed>> */
    public function transactionHistory(string $collectionId, string $actorId): array
    {
        $collection = $this->collection($collectionId);
        $community = $this->community((string) $collection->community_id);
        $this->assertCommunityReviewer((string) $community->id, $actorId, (string) $community->created_by);
        $obligations = $this->db()->table('community_services.funeral_obligations as o')
            ->leftJoin('community_services.funeral_payment_receipts as r', 'r.obligation_id', '=', 'o.id')
            ->leftJoin('community_services.funeral_late_reviews as lr', 'lr.payment_intent_id', '=', 'r.payment_intent_id')
            ->where('o.collection_id', $collectionId)
            ->get(['o.id as obligation_id', 'o.household_id', 'r.payment_intent_id', 'r.gross_amount_minor', 'r.fee_amount_minor', 'r.currency_code', 'r.domain_status', 'r.confirmed_at', 'r.correlation_id', 'lr.reason as review_reason']);
        $receipts = $obligations->filter(static fn (object $row): bool => $row->payment_intent_id !== null)
            ->map(static fn (object $row): array => [
                'obligation_id' => $row->obligation_id, 'payment_intent_id' => $row->payment_intent_id,
                'reference' => $row->correlation_id ?: $row->payment_intent_id,
                'channel' => 'in_app',
                'amount_minor' => (int) $row->gross_amount_minor, 'fee_minor' => (int) $row->fee_amount_minor,
                'currency_code' => $row->currency_code, 'status' => $row->domain_status === 'confirmed' ? 'succeeded' : 'late_review',
                'review_reason' => $row->review_reason, 'occurred_at' => $row->confirmed_at,
            ])->values()->all();
        $receiptIntentIds = array_column($receipts, 'payment_intent_id');
        if ($receiptIntentIds !== []) {
            $intentStatus = DB::connection('payment')->table('payment.payment_intents')->whereIn('id', $receiptIntentIds)->pluck('status', 'id');
            $attemptIds = DB::connection('payment')->table('payment.payment_attempts')->whereIn('payment_intent_id', $receiptIntentIds)->pluck('id', 'payment_intent_id');
            $reversedIntentIds = $attemptIds->isEmpty() ? [] : DB::connection('payment')->table('payment.payment_dispute_cases')
                ->whereIn('payment_attempt_id', $attemptIds->values())->where('case_type', 'reversal')->where('status', 'closed_reversed')
                ->get(['payment_attempt_id'])->map(static fn (object $case): string => (string) $attemptIds->search($case->payment_attempt_id))->filter()->values()->all();
            $refundRows = DB::connection('payment')->table('payment.payment_refunds')->whereIn('payment_intent_id', $receiptIntentIds)
                ->get(['payment_intent_id', 'amount_minor', 'status'])->groupBy('payment_intent_id');
            foreach ($receipts as &$receipt) {
                if ($receipt['status'] !== 'late_review') {
                    $refundsForIntent = $refundRows->get($receipt['payment_intent_id'], collect());
                    $reversed = in_array($receipt['payment_intent_id'], $reversedIntentIds, true)
                        || $refundsForIntent->contains(static fn (object $refund): bool => $refund->status === 'reversed');
                    $refundedMinor = (int) $refundsForIntent->whereIn('status', ['confirmed', 'succeeded', 'settled'])->sum('amount_minor');
                    $hasPendingRefund = $refundsForIntent->contains(static fn (object $refund): bool => in_array($refund->status, ['requested', 'pending_approval', 'processing', 'submitted', 'pending', 'unknown'], true));
                    $receipt['status'] = $reversed ? 'reversed'
                        : ((string) ($intentStatus[$receipt['payment_intent_id']] ?? '') === 'refunded' || ($refundedMinor >= (int) $receipt['amount_minor'] && $refundedMinor > 0) ? 'refunded'
                            : ((string) ($intentStatus[$receipt['payment_intent_id']] ?? '') === 'partially_refunded' || $refundedMinor > 0 ? 'partially_refunded'
                                : ($hasPendingRefund ? 'refund_pending' : (string) ($intentStatus[$receipt['payment_intent_id']] ?? $receipt['status']))));
                }
            }
            unset($receipt);
        }
        $known = array_column($receipts, 'payment_intent_id');
        $intentRows = $this->db()->table('community_services.funeral_obligations as o')
            ->join('payment.payment_intents as pi', 'pi.purpose_reference', '=', 'o.id')
            ->where('o.collection_id', $collectionId)->where('pi.purpose_type', 'funeral_contribution')
            ->whereNotIn('pi.id', $known === [] ? ['00000000-0000-0000-0000-000000000000'] : $known)
            ->orderByDesc('pi.created_at')->get(['o.id as obligation_id', 'pi.id as payment_intent_id', 'pi.amount_minor', 'pi.currency_code', 'pi.status', 'pi.created_at']);
        foreach ($intentRows as $row) {
            $receipts[] = ['obligation_id' => $row->obligation_id, 'payment_intent_id' => $row->payment_intent_id,
                'reference' => $row->payment_intent_id, 'channel' => 'in_app', 'amount_minor' => (int) $row->amount_minor, 'fee_minor' => 0,
                'currency_code' => $row->currency_code, 'status' => (string) $row->status, 'review_reason' => null,
                'occurred_at' => $row->created_at];
        }
        $offlineRows = $this->db()->table('community_services.funeral_offline_contributions as offline')
            ->join('community_services.funeral_obligations as obligation', 'obligation.id', '=', 'offline.obligation_id')
            ->where('offline.collection_id', $collectionId)->orderByDesc('offline.received_at')
            ->get(['offline.id', 'offline.obligation_id', 'offline.reference', 'offline.amount_minor', 'offline.currency_code',
                'offline.status', 'offline.evidence_reference', 'offline.rejection_reason', 'offline.received_at']);
        foreach ($offlineRows as $row) {
            $receipts[] = ['id' => (string) $row->id, 'obligation_id' => (string) $row->obligation_id, 'payment_intent_id' => null,
                'reference' => (string) $row->reference, 'channel' => 'offline', 'amount_minor' => (int) $row->amount_minor,
                'fee_minor' => 0, 'currency_code' => (string) $row->currency_code, 'status' => (string) $row->status,
                'review_reason' => $row->rejection_reason, 'evidence_reference' => $row->evidence_reference,
                'occurred_at' => $row->received_at];
        }
        usort($receipts, static fn (array $a, array $b): int => strcmp((string) $b['occurred_at'], (string) $a['occurred_at']));
        return $receipts;
    }

    private function assertVerifiedBeneficiary(string $beneficiaryId, string $organisationId): void
    {
        $beneficiary = PayoutBeneficiaryModel::query()->where('id', $beneficiaryId)->first();
        if ($beneficiary === null || $beneficiary->status !== PayoutBeneficiaryStatus::Verified || $beneficiary->organisation_id !== $organisationId) {
            throw ValidationException::withMessages(['beneficiary_id' => 'Beneficiary must be verified and belong to this organisation.']);
        }
    }

    private function assertVerifiedBankPayoutBeneficiary(string $beneficiaryId, string $organisationId, string $currencyCode, string $collectionBeneficiaryId): void
    {
        $beneficiary = PayoutBeneficiaryModel::query()->where('id', $beneficiaryId)->first();
        if ($beneficiary === null || $beneficiary->status !== PayoutBeneficiaryStatus::Verified
            || $beneficiary->organisation_id !== $organisationId || $beneficiary->account_type !== 'bank_account'
            || $beneficiary->currency_code !== $currencyCode || $beneficiary->id === $collectionBeneficiaryId) {
            throw ValidationException::withMessages(['beneficiary_id' => 'Choose a verified bank account for this organisation and currency, separate from the collection receiving account.']);
        }
    }

    private function audit(string $action, ?string $actorId, string $resourceType, string $resourceId, ?string $from, string $to): void
    {
        $auditId = (string) Uuid::uuid7();
        $this->db()->table('community_services.funeral_audit_events')->insert([
            'id' => $auditId, 'action' => $action, 'actor_id' => $actorId,
            'resource_type' => $resourceType, 'resource_id' => $resourceId,
            'from_status' => $from, 'to_status' => $to, 'occurred_at' => now(),
        ]);
        $this->db()->afterCommit(static function () use ($auditId, $action, $actorId, $resourceType, $resourceId, $from, $to): void {
            app(AuditServiceInterface::class)->record(new AuditEventData(
                action: 'community_funeral.'.str_replace('.', '_', $action),
                actorType: $actorId === null ? 'system' : 'user',
                resourceType: $resourceType,
                correlationId: $auditId,
                outcome: 'success',
                actorId: $actorId,
                resourceId: $resourceId,
                beforeState: $from === null ? null : ['status' => $from],
                afterState: ['status' => $to],
            ));
        });
    }

    private function assertCommunityManager(string $communityId, string $actorId, string $ownerId): void
    {
        $community = $this->community($communityId);
        $this->organisationMembership->assertActiveStaffAffiliation($actorId, (string) $community->organisation_id);
        if ($ownerId !== $actorId && ! $this->db()->table('community_services.funeral_community_staff')->where('community_id', $communityId)->where('actor_id', $actorId)->where('role', 'manager')->where('status', 'active')->exists()) {
            abort(403, 'Community access is not authorised.');
        }
    }

    private function assertCommunityReviewer(string $communityId, string $actorId, string $ownerId): void
    {
        $community = $this->community($communityId);
        $this->organisationMembership->assertActiveStaffAffiliation($actorId, (string) $community->organisation_id);
        if ($ownerId !== $actorId && ! $this->db()->table('community_services.funeral_community_staff')->where('community_id', $communityId)->where('actor_id', $actorId)->whereIn('role', ['manager', 'reviewer'])->where('status', 'active')->exists()) {
            abort(403, 'Community review access is not authorised.');
        }
    }

    private function community(string $id): object
    {
        $community = $this->db()->table('community_services.funeral_communities')->where('id', $id)->first();
        abort_if($community === null, 404);

        return $community;
    }

    private function collection(string $id): object
    {
        $collection = $this->db()->table('community_services.funeral_collections')->where('id', $id)->first();
        abort_if($collection === null, 404);

        return $collection;
    }

    private function thisHousehold(string $id): object
    {
        $household = $this->db()->table('community_services.funeral_households')->where('id', $id)->first();
        abort_if($household === null, 404);

        return $household;
    }
}
