<?php

declare(strict_types=1);

namespace App\Modules\Identity\Domain\Services;

use App\Modules\Identity\Domain\Contracts\OtpChallengeRepositoryInterface;
use App\Modules\Identity\Domain\Contracts\OtpDeliveryContract;
use App\Modules\Identity\Domain\Contracts\OtpServiceContract;
use App\Modules\Identity\Domain\Exceptions\OtpInvalidOrExpiredException;
use App\Modules\Identity\Domain\Exceptions\OtpRateLimitException;
use App\Modules\Identity\Domain\ValueObjects\OtpChallengeType;
use App\Modules\Identity\Infrastructure\Cache\IdentityRedisKeys;
use App\Modules\Identity\Infrastructure\Models\OtpChallenge;
use App\Modules\Notification\Application\Services\NotificationAuditLogService;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Log;

final class OtpService implements OtpServiceContract
{
    public function __construct(
        private readonly OtpChallengeRepositoryInterface $challenges,
        private readonly OtpDeliveryContract $delivery,
        private readonly ConfigurationSecurityService $config,
        private readonly IdentityMetrics $metrics,
        private readonly NotificationAuditLogService $notificationAudit,
    ) {}

    /**
     * Generate a new OTP challenge, invalidating any existing pending challenge of the same type.
     * Registration and PIN recovery can use deterministic POC codes only in
     * explicitly allowed nonproduction environments. Other challenge types
     * always use a cryptographically secure random code.
     */
    public function generate(
        string $identifier,
        OtpChallengeType $challengeType,
        ?string $userId,
        string $correlationId,
    ): OtpChallenge {
        $this->enforceHourlySendLimit($identifier);

        // One active challenge per type+identifier at a time
        $this->challenges->invalidateExisting($identifier, $challengeType->value);

        $plainOtp = $this->generatePlainOtp($challengeType);
        $otpHash  = hash('sha256', $plainOtp);
        $ttl      = $this->config->getOtpTtl();
        $expiresAt = now()->addSeconds($ttl);

        $challenge = $this->challenges->create([
            'user_id'        => $userId,
            'challenge_type' => $challengeType->value,
            'identifier'     => $identifier,
            'otp_hash'       => $otpHash,
            'status'         => 'pending',
            'attempt_count'  => 0,
            'resend_count'   => 0,
            'expires_at'     => $expiresAt,
        ]);

        $channelType = $this->resolveChannelType($identifier);
        try {
            $deliveryResult = $this->delivery->deliver($identifier, $plainOtp, $channelType, $correlationId);
        } catch (\Throwable $exception) {
            $this->writeOtpAudit($identifier, $userId, $challengeType->value, $channelType, $correlationId, null, failed: true);
            throw $exception;
        }
        $this->writeOtpAudit($identifier, $userId, $challengeType->value, $channelType, $correlationId, $deliveryResult);
        $this->metrics->otpSent($channelType, $challengeType->value);

        // Plaintext OTP is no longer referenced after delivery
        $this->incrementHourlySendCounter($identifier);

        return $challenge;
    }

    /**
     * Verify a submitted OTP code against the stored hash.
     * T056: increments attempt count, enforces max_attempts, marks challenge consumed.
     */
    public function verify(string $challengeId, string $otpInput): OtpChallenge
    {
        $challenge = $this->challenges->findById($challengeId);

        if ($challenge === null || $challenge->status !== 'pending') {
            throw OtpInvalidOrExpiredException::challengeNotFound();
        }

        if ($challenge->expires_at < now()) {
            $challenge->update(['status' => 'expired']);
            throw OtpInvalidOrExpiredException::expired();
        }

        $this->challenges->incrementAttempt($challengeId);
        $challenge->refresh();

        $maxAttempts = $this->config->getOtpMaxAttempts();
        if ($challenge->attempt_count >= $maxAttempts) {
            $challenge->update(['status' => 'expired']);
            throw OtpInvalidOrExpiredException::maxAttemptsReached();
        }

        $inputHash = hash('sha256', $otpInput);
        if (!hash_equals($challenge->otp_hash, $inputHash)) {
            throw OtpInvalidOrExpiredException::invalidCode();
        }

        return $this->challenges->verifyAndConsume($challengeId);
    }

    /**
     * Return the user_id associated with a pending challenge without consuming it.
     * Used by AuthenticationService to enforce account lockout before OTP verification.
     * Returns null if the challenge does not exist or is not pending.
     */
    public function peekUserId(string $challengeId): ?string
    {
        $challenge = $this->challenges->findById($challengeId);

        if ($challenge === null || $challenge->status !== 'pending') {
            return null;
        }

        return $challenge->user_id;
    }

    /**
     * Resend OTP for an existing pending challenge, subject to cooldown and hourly limits.
     */
    public function resend(string $challengeId, string $correlationId): OtpChallenge
    {
        $challenge = $this->challenges->findById($challengeId);

        if ($challenge === null || $challenge->status !== 'pending') {
            throw OtpInvalidOrExpiredException::challengeNotFound();
        }

        if ($challenge->expires_at < now()) {
            throw OtpInvalidOrExpiredException::expired();
        }

        $this->enforceResendCooldown($challenge);
        $this->enforceHourlySendLimit($challenge->identifier);

        $plainOtp = $this->generatePlainOtp(OtpChallengeType::from($challenge->challenge_type));
        $otpHash  = hash('sha256', $plainOtp);
        $ttl      = $this->config->getOtpTtl();
        $newExpiry = new \DateTimeImmutable('+'.$ttl.' seconds');

        $updated = $this->challenges->updateForResend($challengeId, $otpHash, $newExpiry);

        $channelType = $this->resolveChannelType($challenge->identifier);
        try {
            $deliveryResult = $this->delivery->deliver($challenge->identifier, $plainOtp, $channelType, $correlationId);
        } catch (\Throwable $exception) {
            $this->writeOtpAudit($challenge->identifier, $challenge->user_id, $challenge->challenge_type, $channelType, $correlationId, null, failed: true);
            throw $exception;
        }
        $this->writeOtpAudit($challenge->identifier, $challenge->user_id, $challenge->challenge_type, $channelType, $correlationId, $deliveryResult);
        $this->metrics->otpSent($channelType, $challenge->challenge_type);

        $this->incrementHourlySendCounter($challenge->identifier);

        return $updated;
    }

    public function isExpired(string $challengeId): bool
    {
        $challenge = $this->challenges->findById($challengeId);
        return $challenge === null || $challenge->expires_at?->isPast() === true;
    }

    private function generatePlainOtp(OtpChallengeType $challengeType): string
    {
        $length = $this->config->getPinLength();
        $pocOtp = match ($challengeType) {
            OtpChallengeType::REGISTRATION => [
                'code' => (string) config('identity_poc.registration_otp', '999999'),
                'environments' => (array) config('identity_poc.registration_otp_environments', []),
            ],
            OtpChallengeType::PIN_RESET => [
                'code' => (string) config('identity_poc.pin_reset_otp', '999999'),
                'environments' => (array) config('identity_poc.pin_reset_otp_environments', []),
            ],
            default => null,
        };

        if ($pocOtp !== null
            && in_array(app()->environment(), $pocOtp['environments'], true)
            && strlen($pocOtp['code']) === $length
            && preg_match('/^\d+$/', $pocOtp['code']) === 1) {
            return $pocOtp['code'];
        }

        $max    = (int) (10 ** $length) - 1;
        return str_pad((string) random_int(0, $max), $length, '0', STR_PAD_LEFT);
    }

    private function resolveChannelType(string $identifier): string
    {
        return str_contains($identifier, '@') ? 'email' : 'sms';
    }

    private function writeOtpAudit(string $identifier, ?string $userId, string $challengeType, string $channel, string $correlationId, ?\App\Modules\Identity\Domain\Contracts\OtpDeliveryResult $result, bool $failed = false): void
    {
        try {
            $this->notificationAudit->recordOtpAttempt($identifier, $userId, $challengeType, $channel, $correlationId, $result, $failed);
        } catch (\Throwable $exception) {
            // The notification store may be temporarily unavailable; keep authentication usable
            // and emit only safe metadata so the missing audit write can be investigated.
            Log::error('identity.otp.delivery_audit_failed', [
                'challenge_type' => $challengeType,
                'channel' => $channel,
                'correlation_id' => $correlationId,
                'exception_class' => $exception::class,
            ]);
        }
    }

    private function enforceHourlySendLimit(string $identifier): void
    {
        $key   = IdentityRedisKeys::otpRate($identifier);
        $count = (int) Redis::connection(IdentityRedisKeys::REDIS_CONNECTION)->get($key);

        if ($count >= $this->config->getOtpMaxSendsPerHour()) {
            throw OtpRateLimitException::hourlySendLimitReached();
        }
    }

    private function incrementHourlySendCounter(string $identifier): void
    {
        $key   = IdentityRedisKeys::otpRate($identifier);
        $redis = Redis::connection(IdentityRedisKeys::REDIS_CONNECTION);
        $redis->incr($key);
        $redis->expireat($key, now()->addHour()->timestamp);
    }

    private function enforceResendCooldown(OtpChallenge $challenge): void
    {
        if ($challenge->last_resent_at === null) {
            return;
        }

        $cooldown  = $this->config->getOtpResendCooldown();
        $nextAllowed = \Carbon\Carbon::parse($challenge->last_resent_at)->addSeconds($cooldown);

        if (now()->lessThan($nextAllowed)) {
            $remaining = (int) now()->diffInSeconds($nextAllowed);
            throw OtpRateLimitException::resendCooldown($remaining);
        }
    }
}
