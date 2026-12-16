<?php

declare(strict_types=1);

namespace App\Modules\Sales\Queries;

use App\Modules\Sales\Data\ReturnableLine;
use App\Modules\Sales\Enums\PaymentMethod;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Models\SaleLine;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;

/**
 * Ce qu'on peut rendre d'une vente et ce que cela vaut. La remise est reprise ligne par ligne,
 * au prorata ; l'avoir d'un changement de formule reste sur la formule. Rendre une partie d'une
 * ligne s'arrondit à la pièce (5 F en franc CFA) ; rendre ce qui reste d'une ligne rend
 * exactement son solde, si bien que tout rendre rend exactement ce qui a été payé.
 */
final readonly class SaleReturns
{
    /** Le vendeur annule sa vente sans code pendant ce temps. */
    public const int CANCEL_MINUTES = 15;

    /**
     * Les lignes qu'un retour peut concerner (pas les frais d'inscription non comptés), par id.
     *
     * @return array<int, ReturnableLine>
     */
    public function lines(Sale $sale): array
    {
        $sale->loadMissing(['lines', 'refunds.lines', 'planChange']);
        $nets = $this->nets($sale);
        $done = [];
        $doneMinor = [];
        foreach ($sale->refunds as $refund) {
            foreach ($refund->lines as $back) {
                $done[$back->sale_line_id] = ($done[$back->sale_line_id] ?? 0) + $back->quantity;
                $doneMinor[$back->sale_line_id] = ($doneMinor[$back->sale_line_id] ?? 0) + $back->value_minor;
            }
        }

        $lines = [];
        foreach ($sale->lines as $line) {
            $net = $nets[$line->id] ?? 0;
            if ($net <= 0 && $line->entitlement_id === null && ! $line->isProduct()) {
                continue;
            }
            $lines[$line->id] = new ReturnableLine(
                id: $line->id,
                label: $line->label,
                quantity: max(1, $line->quantity),
                returned: $done[$line->id] ?? 0,
                netMinor: $net,
                returnedMinor: $doneMinor[$line->id] ?? 0,
                unitPriceMinor: $line->unit_price_minor,
                product: $line->isProduct(),
                offer: $line->entitlement_id !== null,
                fee: $line->isRegistrationFee(),
                startsOn: $line->starts_on,
                entitlementId: $line->entitlement_id,
                productRef: $line->product_ref,
            );
        }

        return $lines;
    }

    /** Ce que valent ces unités d'une ligne : le solde exact pour les dernières, sinon arrondi à la pièce. */
    public function valueOf(ReturnableLine $line, int $quantity, string $currency): int
    {
        $quantity = max(0, min($quantity, $line->left()));
        if ($quantity === 0) {
            return 0;
        }
        $rest = $line->netMinor - $line->returnedMinor;
        if ($quantity === $line->left()) {
            return max(0, $rest);
        }
        $step = self::cashStep($currency);
        $raw = intdiv($line->netMinor * $quantity * 2 + $line->quantity, $line->quantity * 2);
        $rounded = intdiv($raw * 2 + $step, $step * 2) * $step;

        return max(0, min($rest, $rounded));
    }

    /**
     * Ce que valent ces unités rendues (ligne → quantité).
     *
     * @param  array<int, int>  $quantities
     */
    public function value(Sale $sale, array $quantities): int
    {
        $value = 0;
        foreach ($this->lines($sale) as $id => $line) {
            $value += $this->valueOf($line, $quantities[$id] ?? 0, $sale->currency);
        }

        return min($value, max(0, $sale->total_minor - $sale->returned()->amountMinor));
    }

    /**
     * L'argent qui sort pour un retour de cette valeur : ce qui a été payé au-delà de ce que le
     * client doit encore pour ce qu'il garde (rien, si la vente n'était pas soldée).
     */
    public function moneyOut(Sale $sale, int $value): int
    {
        $sale->loadMissing('payments');
        $stillDue = $sale->total_minor - $sale->returned()->amountMinor - $value;

        return max(0, $sale->paid()->amountMinor - max(0, $stillDue));
    }

    /** Tout ce qui pouvait être rendu l'est (avec ce retour, s'il est donné). */
    public function allReturned(Sale $sale): bool
    {
        foreach ($this->lines($sale) as $line) {
            if (! $line->isDone()) {
                return false;
            }
        }

        return true;
    }

    /** Jusqu'à quand le vendeur peut annuler sa vente sans code. */
    public function cancelUntil(Sale $sale): CarbonImmutable
    {
        return $sale->created_at->addMinutes(self::CANCEL_MINUTES);
    }

    /**
     * Pourquoi ce membre ne peut pas annuler la vente maintenant (null : il peut).
     */
    public function cancelRefusal(Sale $sale, ?int $staffId, ?CarbonImmutable $now = null): ?string
    {
        $sale->loadMissing(['payments', 'refunds']);

        return match (true) {
            $sale->refunded_at !== null || $sale->refunds->isNotEmpty() => 'cancel_after_refund',
            $staffId === null || $sale->created_by !== $staffId => 'cancel_not_seller',
            ($now ?? CarbonImmutable::now())->greaterThanOrEqualTo($this->cancelUntil($sale)) => 'cancel_too_late',
            $sale->payments->contains(fn ($p): bool => $p->method === PaymentMethod::Online) => 'cancel_online',
            default => null,
        };
    }

    /** Le pas des pièces : 5 F pour le franc CFA, l'unité ailleurs. */
    public static function cashStep(string $currency): int
    {
        return in_array($currency, ['XOF', 'XAF'], true) ? 5 : 1;
    }

    /**
     * La valeur de chaque ligne, remise et avoir déduits, sans perdre une unité : la remise se
     * répartit sur les formules et les produits (pas sur les frais d'inscription), l'avoir d'un
     * changement de formule sur la formule.
     *
     * @return array<int, int>
     */
    private function nets(Sale $sale): array
    {
        $nets = [];
        foreach ($sale->lines as $line) {
            $nets[$line->id] = $line->total_minor;
        }
        $this->take($nets, $sale->discount_minor, $sale->lines->reject(fn (SaleLine $l): bool => $l->isRegistrationFee()), $sale->currency);
        $credit = $sale->planChange->credit_minor ?? 0;
        $left = $this->take($nets, $credit, $sale->lines->filter(fn (SaleLine $l): bool => $l->entitlement_id !== null), $sale->currency);
        $this->take($nets, $left, $sale->lines, $sale->currency);

        return $nets;
    }

    /**
     * Retire ce montant des lignes données, au prorata de ce qu'elles valent encore ; rend ce qui
     * n'a pas pu être retiré.
     *
     * @param  array<int, int>  $nets
     * @param  iterable<SaleLine>  $lines
     */
    private function take(array &$nets, int $amount, iterable $lines, string $currency): int
    {
        $ids = [];
        $weights = [];
        foreach ($lines as $line) {
            if (($nets[$line->id] ?? 0) > 0) {
                $ids[] = $line->id;
                $weights[] = $nets[$line->id];
            }
        }
        if ($amount <= 0 || $weights === []) {
            return max(0, $amount);
        }
        $taken = min($amount, array_sum($weights));
        foreach (Money::of($taken, $currency)->allocate($weights) as $i => $share) {
            $nets[$ids[$i]] -= $share->amountMinor;
        }

        return $amount - $taken;
    }
}
