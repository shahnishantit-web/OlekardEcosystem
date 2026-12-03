<?php

declare(strict_types=1);

namespace App\Modules\Notification\Infrastructure\Channels;

use App\Modules\Notification\Domain\Contracts\SmsChannelInterface;
use App\Modules\Notification\Domain\DTO\SmsDeliveryResult;
use Illuminate\Support\Facades\Log;
use Ramsey\Uuid\Uuid;
use Symfony\Component\Mailer\Mailer as SymfonyMailer;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mime\Email;

/** POC OTP SMS transport. Routes only configured demo destinations to private Mailpit SMTP. */
final class PocMailpitSmsChannel implements SmsChannelInterface
{
    /** @return array{instance:string,host:string,port:int,recipient:string,subject?:string}|null */
    public function routeFor(string $phoneNumber): ?array
    {
        $route = config('mailpit_sms.routes.'.$phoneNumber);
        if (! is_array($route)) {
            return null;
        }

        $instance = $route['instance'] ?? null;
        $host = $route['host'] ?? null;
        $port = filter_var($route['port'] ?? null, FILTER_VALIDATE_INT);
        $recipient = $route['recipient'] ?? null;
        if (! is_string($instance) || ! preg_match('/^[a-z0-9][a-z0-9-]{0,47}$/', $instance)
            || ! is_string($host) || ! preg_match('/^[a-zA-Z0-9.-]+$/', $host)
            || $port === false || $port < 1 || $port > 65535
            || ! is_string($recipient) || filter_var($recipient, FILTER_VALIDATE_EMAIL) === false) {
            return null;
        }

        return [
            'instance' => $instance,
            'host' => $host,
            'port' => $port,
            'recipient' => $recipient,
            'subject' => is_string($route['subject'] ?? null) ? $route['subject'] : (string) config('mailpit_sms.subject'),
        ];
    }

    public function send(string $phoneNumber, string $body): SmsDeliveryResult
    {
        $route = $this->routeFor($phoneNumber);
        if ($route === null) {
            return new SmsDeliveryResult(success: false, errorCode: 'POC_SMS_DESTINATION_NOT_CONFIGURED');
        }

        try {
            $transport = new EsmtpTransport($route['host'], $route['port']);
            $transport->setTimeout((float) config('mailpit_sms.timeout_seconds', 5));
            $mailer = new SymfonyMailer($transport);
            $message = (new Email())
                ->from((string) config('mailpit_sms.sender'))
                ->to($route['recipient'])
                ->subject($route['subject'])
                ->text($body);
            $mailer->send($message);

            return new SmsDeliveryResult(success: true, providerRef: 'mailpit-'.$route['instance'].'-'.Uuid::uuid7());
        } catch (\Throwable $exception) {
            // Never include message body, OTP, or raw destination in logs.
            Log::warning('notification.poc_mailpit_sms.failed', [
                'instance' => $route['instance'],
                'exception_class' => $exception::class,
            ]);

            return new SmsDeliveryResult(success: false, errorCode: 'POC_MAILPIT_UNAVAILABLE');
        }
    }
}
