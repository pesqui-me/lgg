<?php

declare(strict_types=1);

namespace App\Modules\Sales\Queries;

use App\Modules\Organization\Contracts\Settings;
use App\Modules\Sales\Enums\PaymentMethod;

/**
 * Les moyens de paiement acceptés au comptoir de chaque salle (Réglages › Caisse, direction) :
 * espèces, Mobile Money, carte, virement. Tous par défaut ; il en reste toujours au moins un.
 * Le paiement en ligne ne passe pas par le comptoir : il n'est pas concerné.
 */
final readonly class AcceptedMethods
{
    public const string PREFIX = 'sales.accept_';

    public function __construct(private Settings $settings) {}

    public static function key(PaymentMethod $method): string
    {
        return self::PREFIX.$method->value;
    }

    /**
     * Les moyens proposés à la caisse de la salle, dans l'ordre habituel (sans salle : tous).
     *
     * @return list<PaymentMethod>
     */
    public function forBranch(?int $branchId): array
    {
        if ($branchId === null) {
            return PaymentMethod::desk();
        }

        return array_values(array_filter(PaymentMethod::desk(), fn (PaymentMethod $m): bool => (bool) $this->settings->get(self::key($m), $branchId)));
    }

    public function accepts(int $branchId, PaymentMethod $method): bool
    {
        return $method === PaymentMethod::Online || in_array($method, $this->forBranch($branchId), true);
    }

    /** Le moyen proposé d'abord : les espèces si la salle les prend, sinon le premier accepté. */
    public function first(?int $branchId): PaymentMethod
    {
        return $this->forBranch($branchId)[0] ?? PaymentMethod::Cash;
    }

    /** Le moyen proposé pour un deuxième paiement : Mobile Money si la salle le prend, sinon un autre que le premier. */
    public function second(?int $branchId): PaymentMethod
    {
        $list = $this->forBranch($branchId);
        if (in_array(PaymentMethod::MobileMoney, $list, true)) {
            return PaymentMethod::MobileMoney;
        }

        return $list[1] ?? $this->first($branchId);
    }
}
