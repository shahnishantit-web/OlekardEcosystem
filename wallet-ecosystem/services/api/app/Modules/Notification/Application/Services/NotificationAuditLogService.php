<?php

declare(strict_types=1);

namespace App\Modules\Notification\Application\Services;

use App\Modules\Identity\Domain\Contracts\OtpDeliveryResult;
use App\Modules\Notification\Domain\Enums\DeliveryStatus;
use App\Modules\Notification\Domain\Enums\NotificationCategory;
use App\Modules\Notification\Domain\Enums\NotificationStatus;
use App\Modules\Notification\Infrastructure\Models\NotificationDeliveryModel;
use App\Modules\Notification\Infrastructure\Models\NotificationModel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

/** Writes safe audit records, with optional encrypted and expiring POC message previews. */
final class NotificationAuditLogService
{
    public function recordOtpAttempt(
        string $destination,
        ?string $userId,
        string $challengeType,
        string $channel,
        string $correlationId,
        ?OtpDeliveryResult $result,
        bool $failed = false,
        ?string $demoCode = null,
    ): void {
        $delivered = ! $failed && $result?->delivered === true;
        $type = 'identity.otp.'.str_replace('-', '_', $challengeType);
        $preview = $this->pocPreviewEnabled() && $demoCode !== null
            ? [
                'subject' => 'OleKard verification code',
                'body' => 'Your OleKard verification code is '.$demoCode.'. Use it to complete the requested verification. If you did not request it, ignore this message.',
                'label' => strtoupper($channel).' POC message preview',
            ]
            : null;
        $this->record(
            notificationType: $type,
            sourceEventType: 'Identity.OtpChallenge',
            recipientId: $userId,
            recipientLabel: self::maskDestination($destination),
            channel: $channel,
            correlationId: $correlationId,
            status: $delivered ? DeliveryStatus::Delivered : DeliveryStatus::Failed,
            providerReference: $result?->providerReference,
            errorCode: $delivered ? null : 'OTP_DELIVERY_FAILED',
            errorMessage: $delivered ? null : 'The verification message could not be delivered.',
            subject: 'Verification code delivery',
            body: 'A verification code delivery attempt was recorded. The code and message content are excluded from this log.',
            pocContent: $preview,
        );
    }

    public function recordTemporaryPinIssued(string $customerId, string $correlationId, ?string $temporaryPin = null): void
    {
        $preview = $this->pocPreviewEnabled() && $temporaryPin !== null
            ? [
                'subject' => 'OleKard temporary sign-in PIN',
                'body' => 'Your temporary OleKard PIN is '.$temporaryPin.'. Sign in and change it after your first login.',
                'label' => 'Temporary PIN POC preview (not delivered)',
            ]
            : null;
        $this->record(
            notificationType: 'identity.temporary_pin_issued',
            sourceEventType: 'Agent.CustomerRegistration',
            recipientId: $customerId,
            recipientLabel: 'Customer onboarding via agent',
            channel: 'in_app',
            correlationId: $correlationId,
            status: DeliveryStatus::Delivered,
            providerReference: null,
            errorCode: null,
            errorMessage: null,
            subject: 'Temporary sign-in PIN issued',
            body: 'A temporary sign-in PIN was issued for a newly registered customer and displayed once to the registering agent. The PIN value is not recorded.',
            sourceEventId: $customerId,
            pocContent: $preview,
        );
    }

    private function record(
        string $notificationType,
        string $sourceEventType,
        ?string $recipientId,
        ?string $recipientLabel,
        string $channel,
        string $correlationId,
        DeliveryStatus $status,
        ?string $providerReference,
        ?string $errorCode,
        ?string $errorMessage,
        string $subject,
        string $body,
        ?string $sourceEventId = null,
        ?array $pocContent = null,
    ): void {
        DB::connection('notification')->transaction(function () use (
            $notificationType, $sourceEventType, $recipientId, $recipientLabel, $channel,
            $correlationId, $status, $providerReference, $errorCode, $errorMessage,
            $subject, $body, $sourceEventId,
            $pocContent,
        ): void {
            $now = now();
            $notification = NotificationModel::create([
                'id' => (string) Str::uuid(),
                'source_event_id' => $sourceEventId ?? (string) Str::uuid(),
                'source_event_type' => $sourceEventType,
                'notification_type' => $notificationType,
                'category' => NotificationCategory::Security->value,
                'mandatory' => true,
                'recipient_id' => $recipientId,
                'recipient_label' => $recipientLabel,
                'audit_only' => true,
                'subject' => $subject,
                'body' => $body,
                'status' => $status === DeliveryStatus::Delivered ? NotificationStatus::Delivered->value : NotificationStatus::Failed->value,
                'correlation_id' => $correlationId,
                ...$this->encryptedPocContent($pocContent),
            ]);

            NotificationDeliveryModel::create([
                'id' => (string) Str::uuid(),
                'notification_id' => $notification->id,
                'channel' => $channel,
                'status' => $status->value,
                'attempt_count' => 1,
                'last_attempt_at' => $now,
                'provider_ref' => $providerReference,
                'error_code' => $errorCode,
                'error_message' => $errorMessage,
            ]);
        });
    }

    private function pocPreviewEnabled(): bool
    {
        return (bool) config('notification_audit.poc_auth_message_preview_enabled', false)
            && ! app()->environment('production');
    }

    private function encryptedPocContent(?array $content): array
    {
        if ($content === null || ! $this->pocPreviewEnabled()) {
            return [];
        }

        $ttl = max(30, (int) config('notification_audit.poc_auth_message_preview_ttl_seconds', 300));

        return [
            'poc_content_ciphertext' => Crypt::encryptString(json_encode($content, JSON_THROW_ON_ERROR)),
            'poc_content_expires_at' => now()->addSeconds($ttl),
        ];
    }

    private static function maskDestination(string $destination): string
    {
        if (str_contains($destination, '@')) {
            [$local, $domain] = explode('@', $destination, 2);
            $visible = mb_substr($local, 0, 1);
            return $visible.str_repeat('*', max(3, mb_strlen($local) - 1)).'@'.$domain;
        }

        $digits = preg_replace('/\D+/', '', $destination) ?? '';
        return '****'.mb_substr($digits, -4);
    }
}
