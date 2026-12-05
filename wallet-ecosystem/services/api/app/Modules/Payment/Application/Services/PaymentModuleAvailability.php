<?php

declare(strict_types=1);

namespace App\Modules\Payment\Application\Services;

use App\Modules\Payment\Infrastructure\Models\PaymentModuleConfigModel;

/** Runtime read model for Admin-managed payment-module availability. */
final class PaymentModuleAvailability
{
    /**
     * Missing rows preserve legacy behavior; an explicitly disabled row blocks new payment options.
     */
    public function isDisabled(string $moduleKey): bool
    {
        if ($moduleKey === '') return false;
        $module = PaymentModuleConfigModel::on('payment')->where('module_key', $moduleKey)->first(['is_enabled']);
        return $module !== null && ! (bool) $module->is_enabled;
    }
}
