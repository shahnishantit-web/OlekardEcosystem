<?php

declare(strict_types=1);

namespace App\Modules\Kyc\Infrastructure\Providers;

use App\Modules\Kyc\Domain\Contracts\KycVerificationProvider;
use App\Modules\Kyc\Domain\Enums\KycVerificationOutcome;
use App\Modules\Kyc\Domain\ValueObjects\VerificationOutcome;
use App\Modules\Kyc\Infrastructure\Models\KycCaseModel;
use App\Modules\Platform\Domain\Contracts\ConfigurationServiceInterface;
use Illuminate\Support\Str;

/** Deterministic POC simulator. It does not inspect or validate identity documents. */
final class DemoKycVerificationProvider implements KycVerificationProvider
{
    public function __construct(private readonly ConfigurationServiceInterface $configuration) {}

    public function verify(KycCaseModel $case): VerificationOutcome
    {
        if (app()->environment('production') || ! filter_var($this->configuration->getOrDefault('kyc.demo.enabled', false), FILTER_VALIDATE_BOOLEAN)) {
            return new VerificationOutcome(KycVerificationOutcome::ManualReviewRequired, 'demo-disabled', ['simulated' => true]);
        }

        $configured = (string) $this->configuration->getOrDefault('kyc.demo.outcome', 'manual_review_required');
        $outcome = KycVerificationOutcome::tryFrom($configured) ?? KycVerificationOutcome::ManualReviewRequired;

        return new VerificationOutcome(
            outcome: $outcome,
            providerReference: 'DEMO-KYC-'.Str::upper(Str::random(12)),
            rawResponse: ['simulated' => true, 'case_id' => $case->id, 'outcome' => $outcome->value],
            confidenceScore: null,
        );
    }

    public function providerName(): string
    {
        return 'demo_identity_simulator';
    }
}
