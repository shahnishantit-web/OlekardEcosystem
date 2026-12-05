<?php

declare(strict_types=1);

namespace App\Modules\Agent\Providers;

use App\Modules\Agent\Domain\Contracts\AgentDocumentStorageContract;
use App\Modules\Agent\Domain\Contracts\AgentKycProviderContract;
use App\Modules\Agent\Domain\Contracts\VirusScannerContract;
use App\Modules\Agent\Infrastructure\Stubs\LaravelDiskAgentDocumentStorage;
use App\Modules\Agent\Infrastructure\Stubs\NullVirusScanner;
use App\Modules\Agent\Infrastructure\Stubs\StubAgentKycProvider;
use App\Modules\Agent\Infrastructure\Listeners\ActivateAgentCustomerAfterKycApprovalListener;
use App\Modules\Platform\Domain\Contracts\ConfigurationServiceInterface;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

final class AgentServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(AgentKycProviderContract::class, function ($app): AgentKycProviderContract {
            $providerName = $app->make(ConfigurationServiceInterface::class)->getOrDefault('agent.kyc.provider', 'stub');
            if (is_string($providerName) && class_exists($providerName) && is_a($providerName, AgentKycProviderContract::class, true)) {
                return $app->make($providerName);
            }
            return $app->make(StubAgentKycProvider::class);
        });
        $this->app->bind(AgentDocumentStorageContract::class, LaravelDiskAgentDocumentStorage::class);
        $this->app->bind(VirusScannerContract::class, NullVirusScanner::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../Infrastructure/Migrations');
        $this->loadRoutesFrom(base_path('routes/modules/agent.php'));
        Event::listen('Kyc.Case.Approved', ActivateAgentCustomerAfterKycApprovalListener::class);
    }
}
