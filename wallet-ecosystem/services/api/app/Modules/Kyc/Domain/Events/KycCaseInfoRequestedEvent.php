<?php

declare(strict_types=1);

namespace App\Modules\Kyc\Domain\Events;

use App\Modules\Platform\Domain\Events\BaseIntegrationEvent;

final class KycCaseInfoRequestedEvent extends BaseIntegrationEvent
{
    public function __construct(string $caseId, ?string $actorId, string $correlationId, private readonly string $userId)
    { parent::__construct($caseId, $actorId, $correlationId); }
    public function eventName(): string { return 'Kyc.Case.InfoRequested'; }
    public function payload(): array { return ['case_id' => $this->aggregateId(), 'user_id' => $this->userId]; }
    public function aggregateType(): string { return 'Kyc.Case'; }
}
