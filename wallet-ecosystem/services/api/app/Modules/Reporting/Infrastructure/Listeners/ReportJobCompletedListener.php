<?php

declare(strict_types=1);

namespace App\Modules\Reporting\Infrastructure\Listeners;

use App\Modules\Notification\Application\Services\NotificationService;
use App\Modules\Notification\Domain\DTO\CreateNotificationCommand;
use App\Modules\Notification\Domain\Enums\NotificationCategory;
use App\Modules\Reporting\Domain\Events\ReportJobCompletedEvent;
use App\Modules\Reporting\Infrastructure\Models\ReportScheduleModel;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Ramsey\Uuid\Uuid;

final class ReportJobCompletedListener implements ShouldQueue
{
    public function __construct(
        private readonly NotificationService $notificationService,
    ) {
        $this->onQueue('notifications');
    }

    /** Outbox events are dispatched by their stable event-name string as payload arrays. */
    public function handle(array $event): void
    {
        $jobId = (string) ($event['job_id'] ?? '');
        if ($jobId === '') {
            return;
        }
        $run = DB::connection('platform')
            ->table('reporting.schedule_runs')
            ->where('job_id', $jobId)
            ->first();

        if ($run === null) {
            return;
        }

        $schedule = ReportScheduleModel::find($run->schedule_id);
        if ($schedule === null) {
            Log::warning('reporting.notification.schedule_not_found', [
                'job_id'         => $jobId,
                'schedule_run_id' => $run->id,
                'correlation_id' => $event->correlationId,
            ]);
            return;
        }

        if (! $schedule->email_notification_enabled) {
            return;
        }

        $recipients = $schedule->recipients ?? [];
        foreach ($recipients as $recipient) {
            $userId = $recipient['user_id'] ?? null;
            if ($userId === null) {
                continue;
            }

            $this->notificationService->createFromEvent(new CreateNotificationCommand(
                sourceEventId:    Uuid::uuid5(Uuid::NAMESPACE_URL, 'report-completed:'.$jobId.':'.$userId)->toString(),
                sourceEventType:  ReportJobCompletedEvent::class,
                notificationType: 'report.job.completed',
                category:         NotificationCategory::Operational,
                mandatory:        false,
                recipientId:      $userId,
                variables:        [
                    'report_type' => (string) ($event['report_type'] ?? ''),
                    'row_count'   => (int) ($event['row_count'] ?? 0),
                    'as_of_at'    => (string) ($event['as_of_at'] ?? ''),
                    'job_id'      => $jobId,
                ],
                correlationId: (string) ($event['correlation_id'] ?? ''),
            ));
        }
    }
}
