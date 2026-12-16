<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Modules\Catalog\Contracts\Offers;
use App\Modules\Catalog\Data\PriceQuote;
use App\Modules\Catalog\Data\RegistrationFee;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Catalog\Exceptions\InvalidOffer;
use App\Modules\Clients\Contracts\Clients;
use App\Modules\Entitlements\Contracts\Entitlements;
use App\Modules\Entitlements\Data\GrantInput;
use App\Modules\Entitlements\Enums\EntitlementSource;
use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Identity\Contracts\StaffApprovals;
use App\Modules\Identity\Contracts\StaffDirectory;
use App\Modules\Identity\Enums\Role;
use App\Modules\Inventory\Contracts\Stock;
use App\Modules\Inventory\Data\SellableProduct;
use App\Modules\Inventory\Exceptions\StockRefused;
use App\Modules\Organization\Contracts\Settings;
use App\Modules\Sales\Data\NewSale;
use App\Modules\Sales\Data\PaymentInput;
use App\Modules\Sales\Data\PlanChangeQuote;
use App\Modules\Sales\Enums\PaymentMethod;
use App\Modules\Sales\Events\DiscountGranted;
use App\Modules\Sales\Events\SaleRecorded;
use App\Modules\Sales\Exceptions\SaleRefused;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Models\SaleLine;
use App\Modules\Sales\Models\SalePayment;
use App\Modules\Sales\Models\SalePlanChange;
use App\Modules\Sales\Models\SaleQuote;
use App\Modules\Sales\Queries\AcceptedMethods;
use App\Modules\Sales\Queries\BranchClock;
use App\Modules\Sales\Queries\BranchCodes;
use App\Modules\Sales\Queries\CashDrawers;
use App\Modules\Sales\Queries\DiscountLimits;
use App\Modules\Sales\Queries\HeldPrices;
use App\Modules\Sales\Queries\PlanChanges;
use App\Support\Money\Money;
use App\Support\Offers\OfferHolders;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Enregistre une vente au comptoir : chaque offre vendue ouvre un droit d'accès,
 * les encaissements sont inscrits en ajout seul. Tout ou rien. Un nouveau client qui prend un
 * abonnement ou un carnet paie les frais d'inscription de la succursale, sur une ligne à part.
 * Une formule offerte en entier (direction) est une vente à 0 F : 100 % de remise avec un motif,
 * sans frais ni paiement ; le plafond de remise de l'accueil ne s'y applique pas.
 * Un changement de formule (gérant, ou accueil avec son code) arrête l'abonnement en cours et
 * déduit du total ses jours payés restants : l'avoir.
 * Le panier mêle offres et produits (boissons, compléments, accessoires) : les produits sortent du
 * stock de la salle, sans jamais bloquer la vente. Sans fiche client (client de passage), seuls des
 * produits se vendent, payés en entier. Des produits mis sur l'ardoise d'un client (PutOnTab)
 * sortent du stock tout de suite et se paient plus tard.
 */
final readonly class RecordSale
{
    /** Quantité d'un même produit dans un panier. */
    public const int MAX_QUANTITY = 999;

    public function __construct(
        private Clients $clients,
        private Offers $offers,
        private Entitlements $entitlements,
        private Settings $settings,
        private PlanChanges $planChanges,
        private StaffApprovals $approvals,
        private BranchClock $clock,
        private Stock $stock,
        private BranchCodes $codes,
        private DiscountLimits $limits,
        private StaffDirectory $staff,
        private CashDrawers $drawers,
        private AcceptedMethods $methods,
    ) {}

    public function handle(NewSale $input, ?int $by = null): Sale
    {
        $personId = $input->personId;
        if ($personId !== null) {
            $client = $this->clients->findById($personId);
            if ($client === null || $client->id !== $personId) {
                throw SaleRefused::because('unknown_client');
            }
        } elseif ($input->lines !== []) {
            // Une formule ouvre un droit d'accès : elle demande la fiche du client.
            throw SaleRefused::because('offer_needs_client');
        }
        if ($input->lines === [] && $input->products === []) {
            throw SaleRefused::because('no_lines');
        }
        // Sur l'ardoise : des produits seulement, pour un client connu, sans rien encaisser.
        if ($input->tabId !== null && ($personId === null || $input->lines !== [] || $input->gift || $input->payments !== [])) {
            throw SaleRefused::because('tab_products_only');
        }

        $locale = (string) config('app.locale');
        // Un pro-forma à prix garantis, encore valable : ses prix tiennent.
        $held = $input->quoteId !== null
            ? HeldPrices::of(SaleQuote::query()->withoutGlobalScope('branch')->whereKey($input->quoteId)->where('branch_id', $input->branchId)->first(), $this->clock->today($input->branchId))
            : null;
        /** @var list<PriceQuote> $quotes */
        $quotes = [];
        $currency = null;
        $subtotal = 0;
        foreach ($personId !== null ? $input->lines : [] as $line) {
            // Le client paie le plus bas des prix auxquels il a droit : prix public, promotion ou tarif réservé.
            $quote = $this->offers->quote($line->offerPublicId, $input->branchId, $personId, $locale, $input->promoCode);
            if ($quote === null) {
                throw SaleRefused::because($this->offers->find($line->offerPublicId, $input->branchId, $locale) !== null ? 'offer_reserved' : 'offer_not_sold');
            }
            $quote = $held?->offer($quote) ?? $quote;
            $currency ??= $quote->price->currency->code;
            if ($quote->price->currency->code !== $currency) {
                throw SaleRefused::because('mixed_currencies');
            }
            $quotes[] = $quote;
            $subtotal += $quote->price->amountMinor;
        }
        $items = $this->products($input, $locale, $held);
        foreach ($items as $item) {
            $currency ??= $item['product']->price->currency->code;
            if ($item['product']->price->currency->code !== $currency) {
                throw SaleRefused::because('mixed_currencies');
            }
            $subtotal += $item['price']->amountMinor * $item['quantity'];
        }
        if ($input->gift && $items !== []) {
            throw SaleRefused::because('gift_offers_only');
        }
        /** @var string $currency */
        $fee = $personId !== null ? $this->fee($personId, $input, $quotes, $locale) : null;
        if ($fee !== null && $fee->amount->currency->code !== $currency) {
            throw SaleRefused::because('mixed_currencies');
        }
        $feeDue = $fee !== null && ! $input->skipFee && ! $input->gift ? $fee->due()->amountMinor : 0;
        $feeDue = $held?->fee($feeDue) ?? $feeDue;

        // La remise de l'accueil porte sur les offres et les produits, pas sur les frais d'inscription.
        $discount = $input->gift ? $subtotal : $input->discountMinor;
        $reason = trim((string) $input->discountReason);
        if ($discount < 0 || $discount > $subtotal) {
            throw SaleRefused::because('discount_invalid');
        }
        if ($input->gift && mb_strlen($reason) < 3) {
            throw SaleRefused::because('gift_reason_required');
        }
        $granter = null;
        if ($discount > 0 && ! $input->gift) {
            $max = $this->limits->max($input->branchId);
            if ($discount * 100 > $subtotal * $max) {
                throw SaleRefused::because('discount_too_high', ['max' => $max]);
            }
            if (mb_strlen($reason) < 3) {
                throw SaleRefused::because('discount_reason_required');
            }
            // Au-delà de ce que l'accueil accorde seule : le gérant (code de poste) ou un vendeur qui en a le droit.
            $free = $this->limits->free($input->branchId);
            if ($by !== null && $discount * 100 > $subtotal * $free) {
                $granter = $input->discountApprovedBy ?? $by;
                if (! $this->approvals->allows($granter, $input->branchId, 'sales.discount')) {
                    throw SaleRefused::because('discount_needs_manager', ['free' => $free]);
                }
            }
        }
        $broughtBy = $input->broughtBy;
        if ($broughtBy !== null && ! in_array($broughtBy, $this->staff->activeIdsWithRole(Role::Coach, $input->branchId), true)) {
            throw SaleRefused::because('brought_by_unknown');
        }
        $subtotal += $feeDue;
        [$change, $approver] = $this->planChange($input, $quotes, $by);
        $credit = $change !== null ? $change->credit->amountMinor : 0;
        $total = $subtotal - $discount - $credit;
        if ($total < 0) {
            throw SaleRefused::because('change_credit_too_high');
        }

        foreach ($input->gift ? [] : $input->payments as $payment) {
            $this->accepted($input->branchId, $payment->method);
        }
        $payments = $input->gift ? [] : $this->withoutChange($input->payments, $total);
        // La monnaie rendue : ce que le client a donné au-delà du total, en espèces (le reçu l'affiche).
        $given = $input->gift ? 0 : array_sum(array_map(fn (PaymentInput $p): int => $p->amountMinor, $input->payments));
        $changeGiven = max(0, $given - $total);
        $paid = array_sum(array_map(fn (PaymentInput $p): int => $p->amountMinor, $payments));
        if ($paid < $total && $personId === null) {
            // Personne à qui faire crédit : le client de passage paie tout.
            throw SaleRefused::because('walk_in_pays_in_full');
        }
        if ($paid < $total && $input->tabId === null && ! (bool) $this->settings->get('sales.allow_credit', $input->branchId)) {
            throw SaleRefused::because('must_pay_in_full');
        }

        $sale = DB::transaction(function () use ($input, $personId, $by, $quotes, $items, $currency, $subtotal, $discount, $reason, $total, $payments, $fee, $feeDue, $change, $approver, $changeGiven, $granter, $broughtBy): Sale {
            if ($input->quoteId !== null) {
                $this->checkQuote($input);
            }
            $number = (int) Sale::query()->withoutGlobalScope('branch')
                ->where('branch_id', $input->branchId)->lockForUpdate()->max('number') + 1;

            $sale = Sale::query()->create([
                'branch_id' => $input->branchId,
                'number' => $number,
                'person_id' => $personId,
                'tab_id' => $input->tabId,
                'currency' => $currency,
                'subtotal_minor' => $subtotal,
                'discount_minor' => $discount,
                'total_minor' => $total,
                'change_minor' => $changeGiven,
                'discount_reason' => $discount > 0 ? $reason : null,
                'discount_approved_by' => $granter,
                'note' => $input->note !== null && trim($input->note) !== '' ? trim($input->note) : null,
                'created_by' => $by,
                'brought_by' => $broughtBy,
                'quote_id' => $input->quoteId,
            ]);

            // L'abonnement remplacé s'arrête hier, avant que la nouvelle formule ne commence aujourd'hui.
            if ($change !== null) {
                $this->endCurrent($change, $sale, $approver, $by);
            }

            // Les formules ouvrent un droit d'accès : seulement avec la fiche du client.
            if ($personId !== null) {
                foreach ($input->lines as $i => $line) {
                    $quote = $quotes[$i];
                    $offer = $quote->offer;
                    try {
                        $entitlementId = $this->entitlements->grant(new GrantInput(
                            $personId,
                            $offer->publicId,
                            $input->branchId,
                            $line->startsOn,
                            EntitlementSource::Desk,
                            $sale->public_id,
                        ), $by);
                    } catch (EntitlementRefused $e) {
                        // Ex. une découverte déjà utilisée : la vente entière est annulée, avec la raison.
                        throw new SaleRefused($e->getMessage(), previous: $e);
                    }

                    SaleLine::query()->create([
                        'sale_id' => $sale->id,
                        'offer_code' => $offer->code,
                        'label' => $offer->name,
                        'quantity' => 1,
                        'unit_price_minor' => $quote->price->amountMinor,
                        'list_price_minor' => $offer->price->amountMinor,
                        'price_rule' => $quote->rule,
                        'price_label' => $quote->isReduced() ? mb_substr($quote->label, 0, 190) : null,
                        'total_minor' => $quote->price->amountMinor,
                        'starts_on' => $line->startsOn->toDateString(),
                        'entitlement_id' => $entitlementId,
                    ]);
                }
            }

            if ($fee !== null) {
                SaleLine::query()->create([
                    'sale_id' => $sale->id,
                    'offer_code' => '',
                    'label' => mb_substr($fee->label, 0, 190),
                    'quantity' => 1,
                    'unit_price_minor' => $feeDue,
                    'list_price_minor' => $fee->amount->amountMinor,
                    'price_rule' => match (true) {
                        $input->skipFee => SaleLine::FEE_SKIPPED,
                        $fee->isOffered() => SaleLine::FEE.':promo:'.$fee->promotion,
                        default => SaleLine::FEE,
                    },
                    'price_label' => match (true) {
                        $input->skipFee => mb_substr(__('sales::sales.desk.fee_skipped_label'), 0, 190),
                        $fee->isOffered() => mb_substr($fee->offeredLabel, 0, 190),
                        default => null,
                    },
                    'total_minor' => $feeDue,
                    'starts_on' => null,
                    'entitlement_id' => null,
                ]);
            }

            // Les produits, au prix du jour, sortent du stock de la salle (jamais bloqué : le gérant est prévenu).
            if ($items !== []) {
                $quantities = [];
                foreach ($items as $item) {
                    $product = $item['product'];
                    SaleLine::query()->create([
                        'sale_id' => $sale->id,
                        'offer_code' => '',
                        'label' => mb_substr($product->name, 0, 190),
                        'quantity' => $item['quantity'],
                        'unit_price_minor' => $item['price']->amountMinor,
                        'list_price_minor' => $product->price->amountMinor,
                        'total_minor' => $item['price']->amountMinor * $item['quantity'],
                        'starts_on' => null,
                        'entitlement_id' => null,
                        'product_ref' => $product->publicId,
                        'product_code' => $product->code,
                    ]);
                    $quantities[$product->publicId] = $item['quantity'];
                }
                try {
                    $this->stock->withdraw($input->branchId, $quantities, $sale->reference($this->codes->code($input->branchId)), $sale->public_id, $by);
                } catch (StockRefused $e) {
                    throw new SaleRefused($e->getMessage(), previous: $e);
                }
            }

            // Une place par vente et par promotion (la limite compte des ventes, pas des lignes) ;
            // elle tient même si deux caisses vendent la dernière en même temps.
            $promotions = array_unique(array_filter(array_map(fn (PriceQuote $q): ?string => $q->promotion, $quotes)));
            foreach ($personId !== null ? $promotions : [] as $promotion) {
                try {
                    $this->offers->claimPromotion($promotion, $input->branchId, $personId, 'sale', $sale->public_id);
                } catch (InvalidOffer $e) {
                    throw new SaleRefused($e->getMessage(), previous: $e);
                }
            }

            // Chaque encaissement entre dans la caisse ouverte ici (poste, ou la personne hors poste).
            $drawer = $this->drawers->idFor($input->branchId, $by);
            foreach ($payments as $payment) {
                SalePayment::query()->create([
                    'sale_id' => $sale->id,
                    'branch_id' => $input->branchId,
                    'method' => $payment->method,
                    'amount_minor' => $payment->amountMinor,
                    'currency' => $currency,
                    'reference' => $payment->reference !== null && trim($payment->reference) !== '' ? trim($payment->reference) : null,
                    'cash_session_id' => $drawer,
                    'created_by' => $by,
                ]);
            }

            SaleRecorded::dispatch($sale->id, $input->branchId);

            return $sale->load(['lines', 'payments', 'planChange']);
        });
        if ($granter !== null) {
            $this->reportDiscount($sale, $granter, $by, $reason);
        }

        return $sale;
    }

    /** Une remise au-delà de ce que l'accueil accorde seule : la direction la voit. */
    private function reportDiscount(Sale $sale, int $granter, ?int $by, string $reason): void
    {
        $locale = (string) config('app.locale');
        $discount = Money::of($sale->discount_minor, $sale->currency);
        DiscountGranted::dispatch(
            $sale->branch_id,
            $sale->reference($this->codes->code($sale->branch_id)),
            $discount->format($locale),
            $discount->amountMinor,
            $sale->subtotal_minor > 0 ? (int) round($sale->discount_minor * 100 / $sale->subtotal_minor) : 0,
            $reason,
            $this->staff->names([$granter])[$granter] ?? '',
            route('sales.show', $sale->public_id, false),
            $by,
        );
    }

    /**
     * Le changement de formule demandé par une ligne, vérifié : un seul, sur un abonnement qui
     * commence aujourd'hui, pas avec une formule offerte, confirmé par quelqu'un qui en a le droit.
     *
     * @param  list<PriceQuote>  $quotes
     * @return array{0: PlanChangeQuote|null, 1: int|null} le changement et qui l'a confirmé
     */
    private function planChange(NewSale $input, array $quotes, ?int $by): array
    {
        $index = null;
        foreach ($input->lines as $i => $line) {
            if ($line->changesPlan) {
                if ($index !== null) {
                    throw SaleRefused::because('change_one_line');
                }
                $index = $i;
            }
        }
        if ($index === null) {
            return [null, null];
        }
        if ($input->gift) {
            throw SaleRefused::because('change_not_with_gift');
        }
        $quote = $quotes[$index];
        if ($quote->offer->kind !== OfferKind::Membership) {
            throw SaleRefused::because('change_membership_only');
        }
        if ($input->lines[$index]->startsOn->toDateString() !== $this->clock->today($input->branchId)) {
            throw SaleRefused::because('change_starts_today');
        }
        if ($input->personId === null) {
            throw SaleRefused::because('offer_needs_client');
        }
        $change = $this->planChanges->quote($input->personId, $input->branchId, $quote->price);
        if ($change === null) {
            throw SaleRefused::because('change_nothing');
        }
        if ($change->refusal !== null) {
            throw SaleRefused::because('change_'.$change->refusal, [
                'offer' => $change->right->offerName,
                'price' => $change->paid?->format((string) config('app.locale')) ?? '',
            ]);
        }
        $approver = $input->approvedBy ?? $by;
        if ($approver === null || ! $this->approvals->allows($approver, $input->branchId, 'sales.change_plan')) {
            throw SaleRefused::because('change_needs_manager');
        }

        return [$change, $approver];
    }

    /** Arrête l'abonnement remplacé (vérifié de nouveau sous verrou) et garde l'avoir avec la vente. */
    private function endCurrent(PlanChangeQuote $change, Sale $sale, ?int $approver, ?int $by): void
    {
        try {
            $applied = $this->entitlements->endForChange($change->right->id, $sale->public_id, $by);
        } catch (EntitlementRefused $e) {
            throw new SaleRefused($e->getMessage(), previous: $e);
        }
        // Une pause ou un jour offert a pu passer entre l'écran et l'encaissement : l'avoir affiché ne vaut plus.
        if ($applied->creditDays !== $change->right->creditDays || $applied->paidDays !== $change->right->paidDays) {
            throw SaleRefused::because('change_stale');
        }
        /** @var Money $paid */
        $paid = $change->paid;
        SalePlanChange::query()->create([
            'sale_id' => $sale->id,
            'entitlement_id' => $change->right->id,
            'offer_name' => mb_substr($change->right->offerName, 0, 190),
            'paid_minor' => $paid->amountMinor,
            'paid_days' => $change->right->paidDays,
            'credit_days' => $change->right->creditDays,
            'credit_minor' => $change->credit->amountMinor,
            'approved_by' => $approver,
        ]);
    }

    /**
     * Les frais d'inscription de cette vente : seulement pour un nouveau client (jamais eu
     * d'abonnement ni de carnet), regardé avant que la vente ne lui en ouvre un.
     *
     * @param  list<PriceQuote>  $quotes
     */
    private function fee(int $personId, NewSale $input, array $quotes, string $locale): ?RegistrationFee
    {
        $fee = $this->offers->registrationFee($input->branchId, $quotes, $locale);
        if ($fee === null || ! app()->bound(OfferHolders::class)) {
            return null;
        }

        return app(OfferHolders::class)->standing($personId, CarbonImmutable::now()->toDateString())->isNew ? $fee : null;
    }

    /**
     * Les produits du panier, au prix du jour (ou à celui d'un pro-forma garanti) : une ligne par
     * produit (les doublons s'additionnent).
     *
     * @return list<array{product: SellableProduct, quantity: int, price: Money}>
     */
    private function products(NewSale $input, string $locale, ?HeldPrices $held = null): array
    {
        $wanted = [];
        foreach ($input->products as $item) {
            $wanted[$item->productPublicId] = ($wanted[$item->productPublicId] ?? 0) + $item->quantity;
        }
        foreach ($wanted as $quantity) {
            if ($quantity < 1 || $quantity > self::MAX_QUANTITY) {
                throw SaleRefused::because('quantity_invalid', ['max' => self::MAX_QUANTITY]);
            }
        }
        $priced = $this->stock->priced(array_keys($wanted), $input->branchId, $locale);
        $items = [];
        foreach ($wanted as $publicId => $quantity) {
            if (! isset($priced[$publicId])) {
                throw SaleRefused::because('product_not_sold');
            }
            $product = $priced[$publicId];
            $items[] = ['product' => $product, 'quantity' => $quantity, 'price' => $held?->product($publicId, $product->price) ?? $product->price];
        }

        return $items;
    }

    /**
     * Les espèces reçues au-delà du total sont de la monnaie rendue : on n'inscrit que ce qui
     * reste en caisse. Un trop-perçu par un autre moyen est refusé.
     *
     * @param  list<PaymentInput>  $payments
     * @return list<PaymentInput>
     */
    private function withoutChange(array $payments, int $total): array
    {
        $paid = 0;
        $cash = 0;
        foreach ($payments as $payment) {
            if ($payment->amountMinor <= 0 || $payment->method === PaymentMethod::Online) {
                throw SaleRefused::because('payment_invalid');
            }
            $paid += $payment->amountMinor;
            $cash += $payment->method === PaymentMethod::Cash ? $payment->amountMinor : 0;
        }
        $change = $paid - $total;
        if ($change <= 0) {
            return $payments;
        }
        if ($change > $cash) {
            throw SaleRefused::because('overpaid');
        }

        $kept = [];
        foreach (array_reverse($payments) as $payment) {
            if ($change > 0 && $payment->method === PaymentMethod::Cash) {
                $cut = min($change, $payment->amountMinor);
                $change -= $cut;
                if ($payment->amountMinor - $cut > 0) {
                    $kept[] = new PaymentInput($payment->method, $payment->amountMinor - $cut, $payment->reference);
                }

                continue;
            }
            $kept[] = $payment;
        }

        return array_reverse($kept);
    }

    /**
     * Le pro-forma transformé : de cette salle, pour ce client, et pas déjà vendu (deux caisses qui
     * le transforment en même temps : la seconde attend, puis voit la première vente).
     */
    private function checkQuote(NewSale $input): void
    {
        $quote = SaleQuote::query()->withoutGlobalScope('branch')->whereKey($input->quoteId)->lockForUpdate()->first();
        if ($quote === null || $quote->branch_id !== $input->branchId || ($quote->person_id !== null && $quote->person_id !== $input->personId)) {
            throw SaleRefused::because('quote_unknown');
        }
        $sold = Sale::query()->withoutGlobalScope('branch')->where('quote_id', $quote->id)->first();
        if ($sold !== null) {
            throw SaleRefused::because('quote_sold', ['reference' => $sold->reference($this->codes->code($sold->branch_id))]);
        }
    }

    /** Un moyen que la salle ne prend plus au comptoir est refusé (Réglages › Caisse). */
    private function accepted(int $branchId, PaymentMethod $method): void
    {
        if (! $this->methods->accepts($branchId, $method)) {
            throw SaleRefused::because('method_not_accepted', ['method' => $method->label()]);
        }
    }
}
