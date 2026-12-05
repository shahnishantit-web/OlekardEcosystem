<?php

declare(strict_types=1);

namespace App\Modules\Agent\Infrastructure\Stubs;

use App\Modules\Agent\Domain\Contracts\AgentKycProviderContract;
use App\Modules\Agent\Domain\ValueObjects\AgentKycPayload;
use App\Modules\Agent\Domain\ValueObjects\AgentKycResult;
use App\Modules\Platform\Domain\Contracts\ConfigurationServiceInterface;
use Ramsey\Uuid\Uuid;

final class StubAgentKycProvider implements AgentKycProviderContract
{
    public function __construct(
        private readonly ConfigurationServiceInterface $config,
    ) {}

    public function verify(AgentKycPayload $payload): AgentKycResult
    {
        if (app()->environment('production')) {
            return new AgentKycResult(false, 'REAL_AGENT_KYC_PROVIDER_NOT_CONFIGURED', 'REAL_PROVIDER_REQUIRED');
        }
        $stubResult = $this->config->getOrDefault('agent.kyc.stub_result', 'passed');
        $passed     = in_array($stubResult, ['passed', 'pass', true, 1, '1'], true);

        return new AgentKycResult(
            passed:        $passed,
            reference:     'DEMO-KYC-' . (string) Uuid::uuid7(),
            failureReason: $passed ? null : 'DEMO_KYC_FAILURE',
        );
    }

    public function providerName(): string
    {
        return 'demo_identity_simulator';
    }
}
