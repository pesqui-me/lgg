<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Modules\Inventory\Contracts\Stock;
use App\Modules\Sales\Data\NewSale;
use App\Modules\Sales\Exceptions\SaleRefused;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Models\SaleTab;
use App\Modules\Sales\Queries\TabRules;
use App\Modules\Sales\Queries\Tabs;
use App\Support\Money\Money;
use Illuminate\Support\Facades\DB;

/**
 * Met des produits sur l'ardoise d'un client : une vente non payée qui sort du stock tout de suite
 * et porte l'ardoise ouverte du client dans la salle (ouverte à ce moment s'il n'en a pas). Les
 * formules ne vont jamais sur l'ardoise. Au-delà du plafond de la salle, l'ajout est refusé et le
 * gérant est prévenu (une fois par jour et par ardoise).
 */
final readonly class PutOnTab
{
    public function __construct(
        private RecordSale $record,
        private TabRules $rules,
        private Tabs $tabs,
        private Stock $stock,
        private ReportTabLimit $report,
    ) {}

    public function handle(NewSale $input, ?int $by = null): Sale
    {
        $personId = $input->personId;
        if (! $this->rules->enabled($input->branchId)) {
            throw SaleRefused::because('tab_disabled');
        }
        if ($personId === null) {
            throw SaleRefused::because('tab_needs_client');
        }
        if ($input->lines !== [] || $input->gift) {
            throw SaleRefused::because('tab_products_only');
        }
        if ($input->products === []) {
            throw SaleRefused::because('no_lines');
        }
        [$currency, $amount] = $this->basket($input);
        $limit = $this->rules->limit($input->branchId, $currency);

        $refused = null;
        $sale = DB::transaction(function () use ($input, $personId, $by, $currency, $amount, $limit, &$refused): ?Sale {
            // Un client à la fois : deux caisses n'ouvrent pas deux ardoises, ni ne passent le plafond ensemble.
            SaleTab::query()->withoutGlobalScope('branch')
                ->where('branch_id', $input->branchId)->where('person_id', $personId)
                ->lockForUpdate()->get();
            $tab = $this->tabs->open($personId, $input->branchId);
            $due = $tab?->due() ?? Money::zero($currency);
            if ($due->plus($amount)->greaterThan($limit)) {
                $refused = [$tab, $due];

                return null;
            }
            $tab ??= SaleTab::query()->create([
                'branch_id' => $input->branchId,
                'person_id' => $personId,
                'currency' => $currency,
                'created_by' => $by,
            ]);

            return $this->record->handle(new NewSale(
                personId: $personId,
                branchId: $input->branchId,
                lines: [],
                payments: [],
                discountMinor: $input->discountMinor,
                discountReason: $input->discountReason,
                note: $input->note,
                products: $input->products,
                discountApprovedBy: $input->discountApprovedBy,
                broughtBy: $input->broughtBy,
                tabId: $tab->id,
            ), $by);
        });

        if ($sale === null) {
            /** @var array{0: SaleTab|null, 1: Money} $refused */
            [$tab, $due] = $refused;
            $this->report->handle($tab, $personId, $input->branchId, $due, $limit, $amount, $by);
            $locale = app()->getLocale();

            throw SaleRefused::because('tab_over_limit', [
                'limit' => $limit->format($locale),
                'left' => Money::of(max(0, $limit->amountMinor - $due->amountMinor), $currency)->format($locale),
            ]);
        }

        return $sale;
    }

    /**
     * Ce que coûte le panier (remise déduite), au prix du jour, dans la devise des produits.
     *
     * @return array{0: string, 1: Money}
     */
    private function basket(NewSale $input): array
    {
        $priced = $this->stock->priced(array_values(array_unique(array_map(fn ($p): string => $p->productPublicId, $input->products))), $input->branchId, app()->getLocale());
        $currency = null;
        $total = 0;
        foreach ($input->products as $item) {
            $product = $priced[$item->productPublicId] ?? null;
            if ($product === null) {
                throw SaleRefused::because('product_not_sold');
            }
            $currency ??= $product->price->currency->code;
            $total += $product->price->amountMinor * max(0, $item->quantity);
        }
        /** @var string $currency */

        return [$currency, Money::of(max(0, $total - max(0, $input->discountMinor)), $currency)];
    }
}
