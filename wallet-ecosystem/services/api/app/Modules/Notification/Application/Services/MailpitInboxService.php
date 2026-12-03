<?php

declare(strict_types=1);

namespace App\Modules\Notification\Application\Services;

use Illuminate\Support\Facades\Http;

final class MailpitInboxService
{
    public function messages(int $page, int $perPage, ?string $query): array
    {
        $start = ($page - 1) * $perPage;
        $response = $this->request()->get($this->url('/api/v1/messages'), array_filter([
            'start' => $start,
            'limit' => $perPage,
            'query' => $query,
        ], static fn ($value): bool => $value !== null && $value !== ''));
        $response->throw();

        $payload = $response->json();
        $rows = is_array($payload) && is_array($payload['messages'] ?? null) ? $payload['messages'] : [];
        $total = max(0, (int) ($payload['total'] ?? count($rows)));

        return [
            'data' => array_map(fn (array $row): array => $this->summary($row), $rows),
            'meta' => [
                'current_page' => $page,
                'last_page' => max(1, (int) ceil($total / $perPage)),
                'total' => $total,
            ],
        ];
    }

    public function message(string $id): array
    {
        $response = $this->request()->get($this->url('/api/v1/message/'.rawurlencode($id)));
        $response->throw();
        $message = $response->json();

        abort_unless(is_array($message), 502, 'Mailpit returned an invalid message response.');

        return [
            'id' => (string) ($message['ID'] ?? $message['id'] ?? $id),
            'message_id' => $message['MessageID'] ?? $message['messageId'] ?? null,
            'from' => $this->address($message['From'] ?? $message['from'] ?? null),
            'to' => $this->addresses($message['To'] ?? $message['to'] ?? []),
            'cc' => $this->addresses($message['Cc'] ?? $message['cc'] ?? []),
            'bcc' => $this->addresses($message['Bcc'] ?? $message['bcc'] ?? []),
            'subject' => (string) ($message['Subject'] ?? $message['subject'] ?? '(no subject)'),
            'created_at' => $message['Created'] ?? $message['created'] ?? null,
            'size' => (int) ($message['Size'] ?? $message['size'] ?? 0),
            'text' => $message['Text'] ?? $message['text'] ?? null,
            'html' => $message['HTML'] ?? $message['html'] ?? null,
            'snippet' => $message['Snippet'] ?? $message['snippet'] ?? null,
            'attachments' => $message['Attachments'] ?? $message['attachments'] ?? [],
        ];
    }

    private function summary(array $row): array
    {
        return [
            'id' => (string) ($row['ID'] ?? $row['id'] ?? ''),
            'from' => $this->address($row['From'] ?? $row['from'] ?? null),
            'to' => $this->addresses($row['To'] ?? $row['to'] ?? []),
            'subject' => (string) ($row['Subject'] ?? $row['subject'] ?? '(no subject)'),
            'created_at' => $row['Created'] ?? $row['created'] ?? null,
            'size' => (int) ($row['Size'] ?? $row['size'] ?? 0),
            'snippet' => (string) ($row['Snippet'] ?? $row['snippet'] ?? ''),
        ];
    }

    private function addresses(mixed $addresses): array
    {
        if (! is_array($addresses)) {
            return $addresses === null || $addresses === '' ? [] : [$this->address($addresses)];
        }

        return array_values(array_filter(array_map(fn ($address): ?string => $this->address($address), $addresses)));
    }

    private function address(mixed $address): ?string
    {
        if (is_string($address)) {
            return $address;
        }
        if (! is_array($address)) {
            return null;
        }

        $email = $address['Address'] ?? $address['address'] ?? $address['Email'] ?? $address['email'] ?? null;
        $name = $address['Name'] ?? $address['name'] ?? null;
        if (is_array($email)) {
            $email = $email['Address'] ?? $email['address'] ?? null;
        }
        if (! is_string($email) || $email === '') {
            return is_string($name) ? $name : null;
        }

        return is_string($name) && $name !== '' ? $name.' <'.$email.'>' : $email;
    }

    private function request()
    {
        $request = Http::acceptJson()->timeout(max(1, (int) config('mailpit.timeout_seconds', 5)));
        $username = config('mailpit.username');
        $password = config('mailpit.password');
        if (is_string($username) && $username !== '' && is_string($password)) {
            $request = $request->withBasicAuth($username, $password);
        }

        return $request;
    }

    private function url(string $path): string
    {
        return (string) config('mailpit.base_url', 'http://127.0.0.1:8025').$path;
    }
}
