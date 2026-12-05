<?php

declare(strict_types=1);

namespace App\Modules\Notification\Application\Listeners;

use App\Modules\Agent\Domain\Events\AgentApprovedEvent;
use App\Modules\Agent\Domain\Events\AgentReactivatedEvent;
use App\Modules\Agent\Domain\Events\AgentRejectedEvent;
use App\Modules\Agent\Domain\Events\AgentSuspendedEvent;
use App\Modules\Kyc\Domain\Events\KycCaseApprovedEvent;
use App\Modules\Kyc\Domain\Events\KycCaseInfoRequestedEvent;
use App\Modules\Kyc\Domain\Events\KycCaseRejectedEvent;
use App\Modules\Notification\Application\Services\NotificationService;
use App\Modules\Notification\Domain\DTO\CreateNotificationCommand;
use App\Modules\Notification\Domain\Enums\NotificationCategory;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

final class LifecycleStatusNotificationListener
{
    public function __construct(private readonly NotificationService $notifications) {}

    /** Stable outbox event names are dispatched with decoded payload arrays. */
    public function kycApproved(array $event): void
    {
        $caseId = (string) ($event['case_id'] ?? '');
        $userId = (string) ($event['user_id'] ?? '');
        if ($caseId !== '' && $userId !== '') {
            $this->send($caseId, 'kyc.case.approved', $userId, ['case_id' => $caseId], (string) ($event['correlation_id'] ?? ''));
        }
    }

    public function kycRejected(array $event): void
    {
        $caseId = (string) ($event['case_id'] ?? '');
        $userId = (string) ($event['user_id'] ?? '');
        if ($caseId !== '' && $userId !== '') {
            $this->send($caseId, 'kyc.case.rejected', $userId, ['case_id' => $caseId], (string) ($event['correlation_id'] ?? ''));
        }
    }

    public function kycInfoRequested(array $event): void
    {
        $caseId = (string) ($event['case_id'] ?? '');
        $userId = (string) ($event['user_id'] ?? '');
        if ($caseId !== '' && $userId !== '') {
            $this->send($caseId, 'kyc.case.info_requested', $userId, ['case_id' => $caseId], (string) ($event['correlation_id'] ?? ''));
        }
    }

    public function agentApproved(array $event): void
    {
        $applicationId = (string) ($event['application_id'] ?? '');
        $userId = (string) ($event['user_id'] ?? '');
        if ($applicationId !== '' && $userId !== '') {
            $this->send($applicationId, 'agent.application.approved', $userId, ['agent_id' => (string) ($event['agent_id'] ?? '')], (string) ($event['correlation_id'] ?? ''));
        }
    }

    public function agentRejected(array $event): void
    {
        $applicationId = (string) ($event['application_id'] ?? '');
        $userId = $applicationId !== '' ? DB::connection('platform')->table('agent.agent_applications')->where('id', $applicationId)->value('user_id') : null;
        if (is_string($userId) && $userId !== '') {
            $this->send($applicationId, 'agent.application.rejected', $userId, ['application_id' => $applicationId], (string) ($event['correlation_id'] ?? ''));
        }
    }

    public function agentSuspended(array $event): void
    {
        $agentId = (string) ($event['agent_id'] ?? '');
        $userId = $agentId !== '' ? DB::connection('platform')->table('agent.agents')->where('id', $agentId)->value('user_id') : null;
        if (is_string($userId) && $userId !== '') {
            $this->send($agentId, 'agent.status.suspended', $userId, ['agent_id' => $agentId], (string) ($event['correlation_id'] ?? ''));
        }
    }

    public function agentReactivated(array $event): void
    {
        $agentId = (string) ($event['agent_id'] ?? '');
        $userId = $agentId !== '' ? DB::connection('platform')->table('agent.agents')->where('id', $agentId)->value('user_id') : null;
        if (is_string($userId) && $userId !== '') {
            $this->send($agentId, 'agent.status.reactivated', $userId, ['agent_id' => $agentId], (string) ($event['correlation_id'] ?? ''));
        }
    }

    private function send(string $sourceId, string $type, string $recipientId, array $variables, string $correlationId): void
    {
        $this->notifications->createFromEvent(new CreateNotificationCommand(
            sourceEventId: Uuid::uuid5(Uuid::NAMESPACE_URL, $type.':'.$sourceId)->toString(),
            sourceEventType: $type,
            notificationType: $type,
            category: NotificationCategory::Operational,
            mandatory: true,
            recipientId: $recipientId,
            variables: $variables,
            correlationId: $correlationId,
        ));
    }
}
