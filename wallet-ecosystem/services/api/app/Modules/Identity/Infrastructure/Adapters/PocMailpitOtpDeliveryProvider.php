<?php

declare(strict_types=1);

namespace App\Modules\Identity\Infrastructure\Adapters;

use App\Modules\Identity\Domain\Contracts\OtpDeliveryContract;
use App\Modules\Identity\Domain\Contracts\OtpDeliveryResult;
use App\Modules\Identity\Domain\Exceptions\OtpDeliveryException;
use App\Modules\Identity\Infrastructure\Stubs\StubOtpDeliveryProvider;
use App\Modules\Notification\Infrastructure\Channels\PocMailpitSmsChannel;
use Illuminate\Support\Facades\Log;

/** Sends only explicitly mapped demo SMS OTPs to their private Mailpit instances. */
final class PocMailpitOtpDeliveryProvider implements OtpDeliveryContract
{
    public function __construct(
        private readonly PocMailpitSmsChannel $mailpit,
        private readonly StubOtpDeliveryProvider $fallback,
    ) {}

    public function deliver(string $destination, string $otp, string $channelType, string $correlationId): OtpDeliveryResult
    {
        if ($channelType !== 'sms' || ! $this->enabledForPocEnvironment() || $this->mailpit->routeFor($destination) === null) {
            return $this->fallback->deliver($destination, $otp, $channelType, $correlationId);
        }

        $result = $this->mailpit->send($destination, 'Your OleKard verification code is '.$otp.'. Do not share this code.');
        if (! $result->success) {
            Log::warning('identity.poc_mailpit_otp.delivery_failed', [
                'correlation_id' => $correlationId,
                'error_code' => $result->errorCode,
            ]);
            throw new OtpDeliveryException('The verification message could not be delivered.');
        }

        return new OtpDeliveryResult(
            delivered: true,
            providerReference: (string) $result->providerRef,
            failureReason: null,
        );
    }

    private function enabledForPocEnvironment(): bool
    {
        $allowed = (array) config('mailpit_sms.allowed_environments', []);

        return (bool) config('mailpit_sms.enabled', false)
            && ! app()->environment('production')
            && app()->environment($allowed);
    }
}
