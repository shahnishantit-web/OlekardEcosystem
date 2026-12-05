<?php

declare(strict_types=1);

namespace App\Modules\Kyc\Infrastructure\Http\Controllers;

use App\Modules\Kyc\Application\Services\KycVerificationService;
use App\Modules\Kyc\Domain\Contracts\KycCaseRepositoryInterface;
use App\Modules\Kyc\Domain\Enums\KycCaseStatus;
use App\Modules\Kyc\Infrastructure\Http\Resources\KycCaseResource;
use App\Modules\Platform\Domain\Contracts\ConfigurationServiceInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class RunDemoVerificationController
{
    public function __construct(
        private readonly KycVerificationService $verification,
        private readonly KycCaseRepositoryInterface $cases,
        private readonly ConfigurationServiceInterface $configuration,
    ) {}

    public function __invoke(Request $request, string $id): JsonResponse
    {
        $correlationId = $request->header('X-Correlation-ID', (string) \Illuminate\Support\Str::uuid());
        $case = $this->cases->findById($id);
        if ($case === null) return response()->json(['success' => false, 'error' => ['code' => 'NOT_FOUND', 'message' => 'KYC case not found.']], 404);

        $enabled = filter_var($this->configuration->getOrDefault('kyc.demo.enabled', false), FILTER_VALIDATE_BOOLEAN);
        if (app()->environment('production') || $this->configuration->getOrDefault('kyc.provider', null) !== 'demo' || ! $enabled) {
            return response()->json(['success' => false, 'error' => ['code' => 'DEMO_VERIFICATION_DISABLED', 'message' => 'Enable the demo provider and demo flag in Configuration before running a simulated check.']], 409);
        }
        if ($case->status !== KycCaseStatus::UnderReview) {
            return response()->json(['success' => false, 'error' => ['code' => 'INVALID_CASE_STATUS', 'message' => 'Only cases under review can run a demo provider check.']], 409);
        }

        $this->verification->performVerification($id);
        $updated = $this->cases->findById($id);
        if ($updated !== null) $updated->load(['personalInfo', 'documents', 'verificationResults']);

        return response()->json([
            'success' => true,
            'data' => $updated ? (new KycCaseResource($updated))->toArray($request) : null,
            'meta' => ['simulated' => true, 'provider' => 'demo_identity_simulator'],
        ], 200, ['X-Correlation-ID' => $correlationId]);
    }
}
