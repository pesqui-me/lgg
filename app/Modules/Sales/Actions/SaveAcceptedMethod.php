<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Modules\Organization\Actions\UpdateSetting;
use App\Modules\Organization\Enums\SettingScope;
use App\Modules\Sales\Enums\PaymentMethod;
use App\Modules\Sales\Exceptions\SaleRefused;
use App\Modules\Sales\Queries\AcceptedMethods;

/**
 * Réglages › Caisse › Moyens de paiement acceptés (direction) : une salle prend ou ne prend plus un
 * moyen au comptoir. Il en reste toujours au moins un. Ce qui est déjà encaissé ne change pas, et un
 * remboursement peut toujours rendre l'argent par le moyen qui a servi à payer.
 */
final readonly class SaveAcceptedMethod
{
    public function __construct(
        private AcceptedMethods $methods,
        private UpdateSetting $update,
    ) {}

    public function handle(int $branchId, PaymentMethod $method, bool $accepted, ?int $by = null): void
    {
        if (! in_array($method, PaymentMethod::desk(), true)) {
            throw SaleRefused::because('method_invalid');
        }
        $now = $this->methods->forBranch($branchId);
        if (! $accepted && $now === [$method]) {
            throw SaleRefused::because('method_last');
        }
        $this->update->handle(AcceptedMethods::key($method), $accepted, SettingScope::Branch, $branchId, $by);
    }
}
