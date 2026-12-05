<?php

declare(strict_types=1);

namespace App\Modules\Agent\Infrastructure\Stubs;

use App\Modules\Agent\Domain\Contracts\VirusScannerContract;
use App\Modules\Agent\Domain\ValueObjects\VirusScanResult;
use App\Modules\Platform\Domain\Contracts\ConfigurationServiceInterface;
use Illuminate\Http\UploadedFile;

final class NullVirusScanner implements VirusScannerContract
{
    public function __construct(private readonly ConfigurationServiceInterface $configuration) {}

    public function scan(UploadedFile $file): VirusScanResult
    {
        // No real scanner is bound yet. Production must fail closed; non-production
        // environments can choose a deterministic result in Admin Configuration.
        if (app()->environment('production')) {
            return new VirusScanResult(clean: false, threatName: 'REAL_SCANNER_NOT_CONFIGURED');
        }
        $stubResult = $this->configuration->getOrDefault('agent.document.demo_scan_result', 'clean');
        if (app()->environment('testing')) {
            $stubResult = env('AGENT_VIRUS_SCAN_STUB_RESULT', $stubResult);
        }

        if ($stubResult === 'infected') {
            return new VirusScanResult(clean: false, threatName: 'DEMO_THREAT');
        }

        if ($stubResult !== 'clean') {
            return new VirusScanResult(clean: false, threatName: 'DEMO_SCAN_CONFIGURATION_INVALID');
        }

        return new VirusScanResult(clean: true);
    }
}
