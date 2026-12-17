<?php

declare(strict_types=1);

namespace App\Modules\Identity\Domain\Services;

use App\Modules\Identity\Application\Commands\RegisterUserCommand;
use App\Modules\Identity\Application\Commands\ResendOtpCommand;
use App\Modules\Identity\Application\Commands\VerifyOtpCommand;
use App\Modules\Identity\Application\Services\PhoneNumberNormalizer;
use App\Modules\Identity\Domain\Contracts\OtpChallengeRepositoryInterface;
use App\Modules\Identity\Domain\Contracts\UserRepositoryInterface;
use App\Modules\Identity\Domain\Repositories\RoleRepositoryInterface;
use App\Modules\Identity\Domain\Events\RegistrationOtpRequestedEvent;
use App\Modules\Identity\Domain\Events\RegistrationOtpResendRequestedEvent;
use App\Modules\Identity\Domain\Events\UserRegisteredEvent;
use App\Modules\Identity\Domain\Exceptions\IdentifierAlreadyRegisteredException;
use App\Modules\Identity\Domain\Exceptions\OtpInvalidOrExpiredException;
use App\Modules\Identity\Domain\ValueObjects\OtpChallengeType;
use App\Modules\Identity\Domain\ValueObjects\CredentialType;
use App\Modules\Identity\Infrastructure\Models\OtpChallenge;
use App\Modules\Platform\Domain\Contracts\AuditServiceInterface;
use App\Modules\Platform\Domain\Contracts\EventPublisherInterface;
use App\Modules\Platform\Domain\ValueObjects\AuditEventData;
use App\Modules\Platform\Infrastructure\Security\PiiMasker;
use Illuminate\Support\Facades\DB;

final class RegistrationService
{
    public function __construct(
        private readonly UserRepositoryInterface $users,
        private readonly OtpChallengeRepositoryInterface $challenges,
        private readonly OtpService $otpService,
        private readonly EventPublisherInterface $events,
        private readonly AuditServiceInterface $audit,
        private readonly RoleRepositoryInterface $roles,
        private readonly PhoneNumberNormalizer $phoneNumbers,
    ) {}

    /**
     * Initiate registration: create a pending user record and send OTP.
     * Identifier uniqueness is validated without disclosing which identifier triggered the conflict (BR-014).
     */
    public function initiateRegistration(RegisterUserCommand $cmd): OtpChallenge
    {
        $mobileNumber = $cmd->mobileNumber !== null ? $this->phoneNumbers->normalize($cmd->mobileNumber) : null;
        $email = $cmd->email !== null ? mb_strtolower(trim($cmd->email)) : null;

        return DB::connection('platform')->transaction(function () use ($cmd, $mobileNumber, $email): OtpChallenge {
            // Uniqueness check inside the transaction prevents TOCTOU race conditions (BR-014).
            if ($mobileNumber !== null) {
                $normalizationConflict = DB::connection('identity')->table('identity.mobile_number_conflicts')
                    ->where('normalized_number', $mobileNumber)->exists();
                if ($normalizationConflict || $this->users->findByMobile($mobileNumber) !== null) {
                    throw IdentifierAlreadyRegisteredException::make();
                }
            }
            if ($email !== null && $this->users->findByEmail($email) !== null) {
                throw IdentifierAlreadyRegisteredException::make();
            }

            $identifier = $mobileNumber ?? $email;

            // Unapproved Agent applicants receive a restricted role. The full
            // operational `agent` role is granted only by AgentLifecycleService
            // after the existing review/approval gates pass.
            $defaultRoleSlug = strtoupper($cmd->actorType) === 'AGENT' ? 'agent_applicant' : 'customer';
            $defaultRole = $this->roles->findBySlug($defaultRoleSlug);

            $user = $this->users->create([
                'mobile_number'   => $mobileNumber,
                'email'           => $email,
                'status'          => 'pending_verification',
                'actor_type'      => $cmd->actorType,
                'default_role_id' => $defaultRole?->id,
            ]);

            $challenge = $this->otpService->generate(
                identifier:    $identifier,
                challengeType: OtpChallengeType::REGISTRATION,
                userId:        $user->id,
                correlationId: $cmd->correlationId,
            );

            $maskedIdentifier = $this->maskIdentifier($identifier);

            $this->events->publishAll([
                new UserRegisteredEvent(
                    userId:           $user->id,
                    actorId:          null,
                    correlationId:    $cmd->correlationId,
                    actorType:        $cmd->actorType,
                    maskedIdentifier: $maskedIdentifier,
                    status:           'pending_verification',
                ),
                new RegistrationOtpRequestedEvent(
                    userId:            $user->id,
                    actorId:           null,
                    correlationId:     $cmd->correlationId,
                    challengeId:       $challenge->id,
                    channelType:       str_contains($identifier, '@') ? 'email' : 'sms',
                    maskedDestination: $maskedIdentifier,
                ),
            ]);

            $this->audit->record(new AuditEventData(
                action:        'identity.user.registered',
                actorType:     $cmd->actorType,
                resourceType:  'identity.user',
                correlationId: $cmd->correlationId,
                outcome:       'success',
                resourceId:    $user->id,
                afterState:    ['status' => 'pending_verification', 'masked_identifier' => $maskedIdentifier],
                ipAddress:     $cmd->ipHash,
            ));

            return $challenge;
        });
    }

    /**
     * Reissue a registration OTP for an existing customer who has not yet
     * completed verification and has no PIN credential. This recovers expired
     * registration/setup tokens without allowing a registered customer to
     * restart onboarding or replace credentials.
     */
    public function reinitiatePendingRegistration(
        string $mobileNumber,
        string $correlationId,
        string $ipHash,
    ): OtpChallenge {
        $user = $this->users->findByMobile($mobileNumber);
        if ($user === null
            || $user->actor_type !== 'CUSTOMER'
            || $user->status !== 'pending_verification'
            || DB::connection('identity')->table('identity.credentials')
                ->where('user_id', $user->id)
                ->where('credential_type', CredentialType::PIN->value)
                ->exists()) {
            throw IdentifierAlreadyRegisteredException::make();
        }

        return DB::connection('platform')->transaction(function () use ($user, $mobileNumber, $correlationId, $ipHash): OtpChallenge {
            $challenge = $this->otpService->generate(
                identifier: $mobileNumber,
                challengeType: OtpChallengeType::REGISTRATION,
                userId: $user->id,
                correlationId: $correlationId,
            );
            $maskedDestination = $this->maskIdentifier($mobileNumber);

            $this->events->publish(new RegistrationOtpRequestedEvent(
                userId: $user->id,
                actorId: null,
                correlationId: $correlationId,
                challengeId: $challenge->id,
                channelType: 'sms',
                maskedDestination: $maskedDestination,
            ));

            $this->audit->record(new AuditEventData(
                action: 'identity.registration.otp-reissued',
                actorType: 'CUSTOMER',
                resourceType: 'identity.user',
                correlationId: $correlationId,
                outcome: 'success',
                resourceId: $user->id,
                afterState: ['status' => 'pending_verification', 'masked_identifier' => $maskedDestination],
                ipAddress: $ipHash,
            ));

            return $challenge;
        });
    }

    /**
     * Send the same generic verification challenge to a phone already in use.
     * The caller must not disclose why a challenge was sent until it is verified.
     */
    public function initiateExistingAccountVerification(
        string $mobileNumber,
        string $userId,
        string $actorType,
        string $correlationId,
        string $ipHash,
    ): OtpChallenge {
        return DB::connection('platform')->transaction(function () use ($mobileNumber, $userId, $actorType, $correlationId, $ipHash): OtpChallenge {
            $challenge = $this->otpService->generate(
                identifier: $mobileNumber,
                challengeType: OtpChallengeType::REGISTRATION,
                userId: $userId,
                correlationId: $correlationId,
            );
            $masked = $this->maskIdentifier($mobileNumber);

            $this->events->publish(new RegistrationOtpRequestedEvent(
                userId: $userId,
                actorId: null,
                correlationId: $correlationId,
                challengeId: $challenge->id,
                channelType: 'sms',
                maskedDestination: $masked,
            ));
            $this->audit->record(new AuditEventData(
                action: 'identity.registration.existing-account-verification-requested',
                actorType: $actorType,
                resourceType: 'identity.user',
                correlationId: $correlationId,
                outcome: 'success',
                resourceId: $userId,
                afterState: ['masked_identifier' => $masked],
                ipAddress: $ipHash,
            ));

            return $challenge;
        });
    }

    /** Reissue OTP for an Admin-invited Agent applicant without creating a second identity. */
    public function reinitiatePendingAgentRegistration(string $mobileNumber, string $correlationId, string $ipHash): OtpChallenge
    {
        $user = $this->users->findByMobile($mobileNumber);
        if ($user === null || $user->actor_type !== 'AGENT' || $user->status !== 'pending_verification'
            || DB::connection('identity')->table('identity.credentials')->where('user_id', $user->id)->where('credential_type', CredentialType::PIN->value)->exists()
            || ! DB::connection('platform')->table('agent.agent_applications')->where('user_id', $user->id)->where('status', '!=', 'rejected')->exists()) {
            throw IdentifierAlreadyRegisteredException::make();
        }

        return DB::connection('platform')->transaction(function () use ($user, $mobileNumber, $correlationId, $ipHash): OtpChallenge {
            $challenge = $this->otpService->generate($mobileNumber, OtpChallengeType::REGISTRATION, $user->id, $correlationId);
            $masked = $this->maskIdentifier($mobileNumber);
            $this->events->publish(new RegistrationOtpRequestedEvent(
                userId: $user->id, actorId: null, correlationId: $correlationId, challengeId: $challenge->id,
                channelType: 'sms', maskedDestination: $masked,
            ));
            $this->audit->record(new AuditEventData(
                action: 'identity.agent.onboarding.otp-reissued', actorType: 'AGENT', resourceType: 'identity.user',
                correlationId: $correlationId, outcome: 'success', resourceId: $user->id,
                afterState: ['status' => 'pending_verification', 'masked_identifier' => $masked], ipAddress: $ipHash,
            ));
            return $challenge;
        });
    }

    /**
     * Start phone verification for an account pre-created by an Agent.
     * This deliberately accepts only uncredentialed pending_kyc customers with
     * an Agent relationship; normal duplicate registrations remain rejected.
     */
    public function initiateAgentCustomerActivation(
        string $mobileNumber,
        string $correlationId,
        string $ipHash,
    ): OtpChallenge {
        $user = $this->users->findByMobile($mobileNumber);
        if ($user === null
            || $user->actor_type !== 'CUSTOMER'
            || $user->status !== 'pending_kyc'
            || DB::connection('identity')->table('identity.credentials')
                ->where('user_id', $user->id)
                ->where('credential_type', CredentialType::PIN->value)
                ->exists()
            || ! DB::connection('platform')->table('agent.agent_customer_relationships')
                ->where('customer_id', $user->id)
                ->exists()) {
            throw IdentifierAlreadyRegisteredException::make();
        }

        return DB::connection('platform')->transaction(function () use ($user, $mobileNumber, $correlationId, $ipHash): OtpChallenge {
            $challenge = $this->otpService->generate(
                identifier: $mobileNumber,
                challengeType: OtpChallengeType::REGISTRATION,
                userId: $user->id,
                correlationId: $correlationId,
            );

            $this->events->publish(new RegistrationOtpRequestedEvent(
                userId: $user->id,
                actorId: null,
                correlationId: $correlationId,
                challengeId: $challenge->id,
                channelType: 'sms',
                maskedDestination: $this->maskIdentifier($mobileNumber),
            ));

            $this->audit->record(new AuditEventData(
                action: 'identity.agent-customer.activation-otp-requested',
                actorType: 'CUSTOMER',
                resourceType: 'identity.user',
                correlationId: $correlationId,
                outcome: 'success',
                resourceId: $user->id,
                afterState: ['status' => 'pending_kyc', 'masked_identifier' => $this->maskIdentifier($mobileNumber)],
                ipAddress: $ipHash,
            ));

            return $challenge;
        });
    }

    /**
     * Verify OTP to complete the registration step.
     * Returns the OTP challenge on success; does NOT issue access tokens (PIN must be set next).
     */
    public function verifyOtp(VerifyOtpCommand $cmd): OtpChallenge
    {
        return $this->otpService->verify($cmd->challengeId, $cmd->otp);
    }

    /**
     * Resend OTP for an existing pending registration challenge.
     */
    public function resendOtp(ResendOtpCommand $cmd): OtpChallenge
    {
        $challenge = $this->challenges->findById($cmd->challengeId);

        if ($challenge === null || $challenge->status !== 'pending') {
            throw OtpInvalidOrExpiredException::challengeNotFound();
        }

        return DB::connection('platform')->transaction(function () use ($cmd, $challenge): OtpChallenge {
            $updated = $this->otpService->resend($cmd->challengeId, $cmd->correlationId);

            $maskedDestination = $this->maskIdentifier($challenge->identifier);

            $this->events->publish(new RegistrationOtpResendRequestedEvent(
                userId:            (string) ($challenge->user_id ?? '00000000-0000-0000-0000-000000000000'),
                actorId:           null,
                correlationId:     $cmd->correlationId,
                challengeId:       $updated->id,
                channelType:       str_contains($challenge->identifier, '@') ? 'email' : 'sms',
                maskedDestination: $maskedDestination,
            ));

            // identity.otp.sent: justified extension (FR-E01-003) — tracks OTP delivery for resend auditing; not in Section 16 18-action table.
            $this->audit->record(new AuditEventData(
                action:        'identity.otp.sent',
                actorType:     'CUSTOMER',
                resourceType:  'identity.otp_challenge',
                correlationId: $cmd->correlationId,
                outcome:       'success',
                resourceId:    $updated->id,
                afterState:    ['challenge_type' => $challenge->challenge_type, 'masked_destination' => $maskedDestination],
                ipAddress:     $cmd->ipHash,
            ));

            return $updated;
        });
    }

    private function maskIdentifier(string $identifier): string
    {
        return str_contains($identifier, '@')
            ? PiiMasker::maskEmail($identifier)
            : PiiMasker::maskPhone($identifier);
    }
}
