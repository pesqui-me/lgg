<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Modules\Catalog\Contracts\Offers;
use App\Modules\Entitlements\Contracts\Entitlements;
use App\Modules\Identity\Contracts\StaffApprovals;
use App\Modules\Inventory\Contracts\Stock;
use App\Modules\Sales\Data\RefundRequest;
use App\Modules\Sales\Data\ReturnableLine;
use App\Modules\Sales\Enums\PaymentMethod;
use App\Modules\Sales\Enums\RefundReason;
use App\Modules\Sales\Events\SaleCancelled;
use App\Modules\Sales\Events\SaleRefunded;
use App\Modules\Sales\Exceptions\SaleRefused;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Models\SalePayment;
use App\Modules\Sales\Models\SalePlanChange;
use App\Modules\Sales\Models\SaleRefund;
use App\Modules\Sales\Models\SaleRefundLine;
use App\Modules\Sales\Queries\BranchCodes;
use App\Modules\Sales\Queries\CashDrawers;
use App\Modules\Sales\Queries\SaleReturns;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Rend tout ou partie d'une vente, ligne par ligne : la remise est reprise sur chaque ligne,
 * l'argent rendu est un encaissement négatif (rien n'est effacé), les formules rendues sont
 * annulées, les produits reviennent en stock (sauf s'ils sont abîmés). À l'accueil, il faut le
 * code d'un gérant ; le gérant n'a rien à taper.
 *
 * Une annulation (par le vendeur, dans les 15 minutes : voir CancelSale) rend tout, par les
 * moyens payés, sans code. Un retrait d'ardoise (RemoveTabLine, CancelTab) ne rend jamais
 * d'argent : seul ce qui n'est pas encore réglé se retire, sans code.
 */
final readonly class RefundSaleLines
{
    public function __construct(
        private SaleReturns $returns,
        private Entitlements $entitlements,
        private BranchCodes $branches,
        private Offers $offers,
        private Stock $stock,
        private StaffApprovals $approvals,
        private CashDrawers $drawers,
    ) {}

    /**
     * @param  'cancel'|'refund'|'tab'  $kind  SaleRefund::CANCEL, REFUND ou TAB
     */
    public function handle(Sale $sale, RefundRequest $request, ?int $by = null, string $kind = SaleRefund::REFUND): SaleRefund
    {
        $cancel = $kind === SaleRefund::CANCEL;
        $tab = $kind === SaleRefund::TAB;
        $sale->load(['payments', 'lines', 'planChange', 'refunds.lines']);
        if ($sale->refunded_at !== null) {
            throw SaleRefused::because('already_refunded');
        }
        $lines = $this->returns->lines($sale);
        $picked = $this->picked($lines, $request->quantities);
        $text = trim($request->reasonText);
        if ($request->reason === RefundReason::Other && mb_strlen($text) < 5) {
            throw SaleRefused::because('reason_required');
        }
        if ($kind === SaleRefund::REFUND && $by !== null && ! $this->approvals->allows($request->approvedBy ?? $by, $sale->branch_id, 'sales.refund')) {
            throw SaleRefused::because('refund_needs_manager');
        }
        $this->checkRights($sale, $lines, $picked);

        $value = 0;
        $values = [];
        foreach ($picked as $id => $quantity) {
            $values[$id] = $this->returns->valueOf($lines[$id], $quantity, $sale->currency);
            $value += $values[$id];
        }
        $out = $this->returns->moneyOut($sale, $value);
        if ($tab && $out > 0) {
            // Déjà réglé, même en partie : ce n'est plus un retrait d'ardoise, c'est un remboursement.
            throw SaleRefused::because('tab_line_paid');
        }
        $outs = $cancel ? $this->paidBy($sale) : ($out > 0 ? [$this->method($request->method)->value => $out] : []);
        $method = $cancel ? (count($outs) === 1 ? PaymentMethod::from((string) array_key_first($outs)) : null) : ($out > 0 ? $request->method : null);
        $reference = $method !== null && $method !== PaymentMethod::Cash ? mb_substr(trim($request->reference), 0, 60) : '';

        return DB::transaction(function () use ($sale, $request, $by, $kind, $cancel, $tab, $lines, $picked, $values, $value, $outs, $method, $reference, $text): SaleRefund {
            $refund = SaleRefund::query()->create([
                'sale_id' => $sale->id,
                'branch_id' => $sale->branch_id,
                'kind' => $kind,
                'value_minor' => $value,
                'amount_minor' => array_sum($outs),
                'currency' => $sale->currency,
                'method' => $method,
                'reference' => $reference !== '' ? $reference : null,
                'reason_key' => $request->reason,
                'reason' => $request->reason === RefundReason::Other ? mb_substr($text, 0, 255) : null,
                'approved_by' => ! $cancel && $request->approvedBy !== null && $request->approvedBy !== $by ? $request->approvedBy : null,
                'created_by' => $by,
            ]);
            // L'argent rendu sort de la caisse ouverte ici.
            $drawer = $outs !== [] ? $this->drawers->idFor($sale->branch_id, $by) : null;
            foreach ($outs as $paidBy => $minor) {
                SalePayment::query()->create([
                    'sale_id' => $sale->id,
                    'branch_id' => $sale->branch_id,
                    'method' => $paidBy,
                    'amount_minor' => -$minor,
                    'currency' => $sale->currency,
                    'reference' => $reference !== '' ? $reference : null,
                    'sale_refund_id' => $refund->id,
                    'cash_session_id' => $drawer,
                    'created_by' => $by,
                ]);
            }

            $reasonText = $refund->reasonText((string) config('app.locale'));
            $restock = [];
            $offerBack = false;
            foreach ($picked as $id => $quantity) {
                $line = $lines[$id];
                $back = $line->product && ! in_array($id, $request->damaged, true);
                SaleRefundLine::query()->create([
                    'sale_refund_id' => $refund->id,
                    'sale_line_id' => $id,
                    'quantity' => $quantity,
                    'value_minor' => $values[$id],
                    'restocked' => $back,
                ]);
                if ($line->entitlementId !== null) {
                    $this->entitlements->cancel($line->entitlementId, $reasonText, $by);
                    $offerBack = true;
                }
                if ($back && $line->productRef !== null) {
                    $restock[$line->productRef] = ($restock[$line->productRef] ?? 0) + $quantity;
                }
            }
            $change = $sale->planChange;
            if ($offerBack && $change !== null && $change->entitlement_id !== null) {
                $this->entitlements->undoChange($change->entitlement_id, $sale->public_id, $by);
            }
            $saleRef = $sale->reference($this->branches->code($sale->branch_id));
            if ($restock !== []) {
                // La vente reste la source : l'historique du produit renvoie vers elle.
                $this->stock->putBack($sale->branch_id, $restock, $saleRef, $sale->public_id, $by);
            }

            $sale->load('refunds.lines');
            $offersLeft = collect($this->returns->lines($sale))->contains(fn (ReturnableLine $l): bool => $l->offer && ! $l->isDone());
            if ($offerBack && ! $offersLeft) {
                // Les places prises sur une promotion limitée sont rendues avec la dernière formule.
                $this->offers->releasePromotions($sale->public_id);
            }
            if ($this->returns->allReturned($sale)) {
                $sale->forceFill(['refunded_at' => CarbonImmutable::now(), 'refund_reason' => $reasonText, 'refunded_by' => $by])->save();
            }

            $amount = Money::of($refund->amount_minor, $sale->currency);
            if ($tab) {
                // Retiré de l'ardoise : rien n'était payé, personne à prévenir.
                return $refund->load('lines');
            }
            if ($cancel) {
                SaleCancelled::dispatch($sale->id, $sale->branch_id, $saleRef, $amount->format((string) config('app.locale')), $amount->amountMinor, $reasonText, $by);
            } else {
                SaleRefunded::dispatch($sale->id, $sale->branch_id, $saleRef, $amount->format((string) config('app.locale')), $amount->amountMinor, $reasonText, $by);
            }

            return $refund->load('lines');
        });
    }

    /**
     * Les quantités demandées, vérifiées : au moins une ligne, des lignes de cette vente, jamais
     * plus que ce qui reste, et une formule se rend en entier.
     *
     * @param  array<int, ReturnableLine>  $lines
     * @param  array<int, int>  $quantities
     * @return array<int, int>
     */
    private function picked(array $lines, array $quantities): array
    {
        $picked = [];
        foreach ($quantities as $id => $quantity) {
            if ($quantity <= 0) {
                continue;
            }
            $line = $lines[$id] ?? null;
            if ($line === null || $quantity > $line->left() || (! $line->product && $quantity !== $line->left())) {
                throw SaleRefused::because('refund_quantity_invalid');
            }
            $picked[$id] = $quantity;
        }
        if ($picked === []) {
            throw SaleRefused::because('refund_nothing_picked');
        }

        return $picked;
    }

    /**
     * Une formule qui a servi d'avoir à un changement ne se rend qu'après celui-ci ; une formule
     * transférée par la direction ne se rend plus.
     *
     * @param  array<int, ReturnableLine>  $lines
     * @param  array<int, int>  $picked
     */
    private function checkRights(Sale $sale, array $lines, array $picked): void
    {
        $rights = [];
        foreach (array_keys($picked) as $id) {
            if ($lines[$id]->entitlementId !== null) {
                $rights[] = $lines[$id]->entitlementId;
            }
        }
        if ($rights === []) {
            return;
        }
        $later = SalePlanChange::query()
            ->with(['sale' => fn ($q) => $q->withoutGlobalScope('branch')])
            ->whereIn('entitlement_id', $rights)
            ->where('sale_id', '!=', $sale->id)
            ->whereHas('sale', fn ($q) => $q->withoutGlobalScope('branch')->whereNull('refunded_at'))
            ->first();
        if ($later !== null) {
            throw SaleRefused::because('refund_changed_later', ['reference' => $later->sale->reference($this->branches->code($later->sale->branch_id))]);
        }
        if ($this->entitlements->transferred($rights)) {
            throw SaleRefused::because('refund_transferred');
        }
    }

    private function method(?PaymentMethod $method): PaymentMethod
    {
        if ($method === null || $method === PaymentMethod::Online) {
            throw SaleRefused::because('refund_method_required');
        }

        return $method;
    }

    /**
     * Une annulation rend l'argent par où il est entré : espèces, mobile money…
     *
     * @return array<string, int>
     */
    private function paidBy(Sale $sale): array
    {
        $by = [];
        foreach ($sale->payments as $payment) {
            $by[$payment->method->value] = ($by[$payment->method->value] ?? 0) + $payment->amount_minor;
        }

        return array_filter($by, fn (int $minor): bool => $minor > 0);
    }
}
