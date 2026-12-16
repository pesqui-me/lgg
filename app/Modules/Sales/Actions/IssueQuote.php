<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Modules\Catalog\Contracts\Offers;
use App\Modules\Catalog\Data\PriceQuote;
use App\Modules\Clients\Contracts\Clients;
use App\Modules\Identity\Contracts\StaffApprovals;
use App\Modules\Identity\Contracts\StaffDirectory;
use App\Modules\Identity\Enums\Role;
use App\Modules\Inventory\Contracts\Stock;
use App\Modules\Inventory\Data\SellableProduct;
use App\Modules\Sales\Data\InvoiceCustomer;
use App\Modules\Sales\Data\NewQuote;
use App\Modules\Sales\Data\QuoteContent;
use App\Modules\Sales\Exceptions\SaleRefused;
use App\Modules\Sales\Models\SaleQuote;
use App\Modules\Sales\Presenters\AmountInWords;
use App\Modules\Sales\Queries\BranchClock;
use App\Modules\Sales\Queries\DiscountLimits;
use App\Modules\Sales\Queries\Invoices;
use App\Modules\Sales\Queries\QuoteRules;
use App\Support\I18n\Translate;
use App\Support\Money\Money;
use App\Support\Offers\OfferHolders;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Fait un pro-forma depuis le ticket de la caisse : les prix du jour pour ce client (meilleur prix,
 * frais d'inscription, remise accordée), au nom d'une entreprise, valable 30 jours. Rien n'est
 * encaissé, la caisse ne bouge pas, aucun droit n'est ouvert ; le panier est gardé pour
 * « Transformer en vente ». Numéro suivant de la salle pour l'année : CAL-P-2026-0012.
 */
final readonly class IssueQuote
{
    public function __construct(
        private Offers $offers,
        private Stock $stock,
        private Clients $clients,
        private DiscountLimits $limits,
        private StaffApprovals $approvals,
        private StaffDirectory $staff,
        private BranchClock $clock,
        private Invoices $invoices,
        private EmailQuote $email,
        private QuoteRules $rules,
    ) {}

    public function handle(NewQuote $quote, InvoiceCustomer $customer, ?int $by): SaleQuote
    {
        IssueInvoice::check($customer);
        $content = $this->draft($quote, $by);
        $branchId = $quote->sale->branchId;
        $today = CarbonImmutable::parse($this->clock->today($branchId));

        $saved = DB::transaction(fn (): SaleQuote => SaleQuote::query()->create([
            'branch_id' => $branchId,
            'year' => $today->year,
            'number' => (int) SaleQuote::query()->withoutGlobalScope('branch')
                ->where('branch_id', $branchId)->where('year', $today->year)
                ->lockForUpdate()->max('number') + 1,
            'person_id' => $quote->sale->personId,
            'valid_until' => $today->addDays($this->rules->days($branchId))->toDateString(),
            'prices_held' => $this->rules->holdsPrices($branchId),
            'customer_name' => $customer->name,
            'customer_tax_id' => $customer->taxId,
            'customer_address' => $customer->address,
            'customer_email' => $customer->email,
            'beneficiary' => $content->beneficiary,
            'lines' => $content->lines,
            'total_minor' => $content->totalMinor,
            'currency' => $content->currency,
            'words' => $content->words,
            'issuer' => $content->issuer,
            'cart' => $content->cart,
            'locale' => $content->locale,
            'created_by' => $by,
        ]));
        $this->email->handle($saved);

        return $saved;
    }

    /**
     * Ce que sera le pro-forma (aperçu avant de le faire) : les prix du jour, vérifiés comme à
     * l'encaissement. Refusé avec la raison si le ticket ne peut pas devenir un pro-forma.
     */
    public function draft(NewQuote $quote, ?int $by): QuoteContent
    {
        $input = $quote->sale;
        $personId = $input->personId;
        if ($personId !== null && $this->clients->findById($personId)?->id !== $personId) {
            throw SaleRefused::because('unknown_client');
        }
        if ($personId === null && $input->lines !== []) {
            throw SaleRefused::because('offer_needs_client');
        }
        if ($input->lines === [] && $input->products === []) {
            throw SaleRefused::because('no_lines');
        }
        // Un pro-forma se paie plus tard : ni formule offerte, ni changement de formule, ni ardoise.
        if ($input->gift || $input->tabId !== null) {
            throw SaleRefused::because('quote_not_gift');
        }
        foreach ($input->lines as $line) {
            if ($line->changesPlan) {
                throw SaleRefused::because('quote_not_change');
            }
        }

        $locale = $this->invoices->localeOf($input->branchId);
        $t = fn (string $key, array $replace = []): string => Translate::text('sales::sales.'.$key, $replace, $locale);
        $currency = null;
        $subtotal = 0;
        $lines = [];
        /** @var list<PriceQuote> $quotes */
        $quotes = [];
        foreach ($personId !== null ? $input->lines : [] as $line) {
            $price = $this->offers->quote($line->offerPublicId, $input->branchId, $personId, $locale, $input->promoCode);
            if ($price === null) {
                throw SaleRefused::because($this->offers->find($line->offerPublicId, $input->branchId, $locale) !== null ? 'offer_reserved' : 'offer_not_sold');
            }
            $currency ??= $price->price->currency->code;
            if ($price->price->currency->code !== $currency) {
                throw SaleRefused::because('mixed_currencies');
            }
            $quotes[] = $price;
            $subtotal += $price->price->amountMinor;
            $lines[] = ['label' => $price->offer->name, 'detail' => $price->isReduced() && $price->label !== '' ? [$price->label] : [], 'amount_minor' => $price->price->amountMinor];
        }

        $wanted = [];
        foreach ($input->products as $item) {
            $wanted[$item->productPublicId] = ($wanted[$item->productPublicId] ?? 0) + $item->quantity;
        }
        $priced = $wanted !== [] ? $this->stock->priced(array_keys($wanted), $input->branchId, $locale) : [];
        foreach ($wanted as $publicId => $quantity) {
            $product = $priced[$publicId] ?? null;
            if ($quantity < 1 || $quantity > RecordSale::MAX_QUANTITY) {
                throw SaleRefused::because('quantity_invalid', ['max' => RecordSale::MAX_QUANTITY]);
            }
            if ($product === null) {
                throw SaleRefused::because('product_not_sold');
            }
            $currency ??= $product->price->currency->code;
            if ($product->price->currency->code !== $currency) {
                throw SaleRefused::because('mixed_currencies');
            }
            $amount = $product->price->amountMinor * $quantity;
            $subtotal += $amount;
            $lines[] = [
                'label' => $product->name,
                'detail' => $quantity > 1 ? [$t('show.qty_unit', ['qty' => $quantity, 'price' => $product->price->format($locale)])] : [],
                'amount_minor' => $amount,
            ];
        }
        /** @var string $currency */

        // Les frais d'inscription d'un nouveau client, comme à l'encaissement (sauf si l'accueil ne les compte pas).
        $fee = $personId !== null && $quotes !== [] && app()->bound(OfferHolders::class)
            && app(OfferHolders::class)->standing($personId, $this->clock->today($input->branchId))->isNew
            ? $this->offers->registrationFee($input->branchId, $quotes, $locale) : null;
        $feeDue = $fee !== null && ! $input->skipFee && $fee->amount->currency->code === $currency ? $fee->due()->amountMinor : 0;
        if ($feeDue > 0) {
            $lines[] = ['label' => $fee->label, 'detail' => [], 'amount_minor' => $feeDue];
        }

        // La remise : mêmes règles qu'à l'encaissement (plafond, motif, code du gérant au-delà de la part de l'accueil).
        $discount = $input->discountMinor;
        $reason = trim((string) $input->discountReason);
        $granter = null;
        if ($discount < 0 || $discount > $subtotal) {
            throw SaleRefused::because('discount_invalid');
        }
        if ($discount > 0) {
            $max = $this->limits->max($input->branchId);
            if ($discount * 100 > $subtotal * $max) {
                throw SaleRefused::because('discount_too_high', ['max' => $max]);
            }
            if (mb_strlen($reason) < 3) {
                throw SaleRefused::because('discount_reason_required');
            }
            $free = $this->limits->free($input->branchId);
            if ($by !== null && $discount * 100 > $subtotal * $free) {
                $granter = $input->discountApprovedBy ?? $by;
                if (! $this->approvals->allows($granter, $input->branchId, 'sales.discount')) {
                    throw SaleRefused::because('discount_needs_manager', ['free' => $free]);
                }
            }
            $lines[] = ['label' => $t('invoice.discount_pct', ['pct' => $quote->discountPercent]), 'detail' => [], 'amount_minor' => -$discount];
        }
        if ($input->broughtBy !== null && ! in_array($input->broughtBy, $this->staff->activeIdsWithRole(Role::Coach, $input->branchId), true)) {
            throw SaleRefused::because('brought_by_unknown');
        }
        $total = $subtotal + $feeDue - $discount;
        if ($total <= 0) {
            throw SaleRefused::because('quote_nothing');
        }

        $client = $personId !== null ? $this->clients->findById($personId) : null;

        return new QuoteContent(
            lines: $lines,
            totalMinor: $total,
            currency: $currency,
            words: AmountInWords::sentence(Money::of($total, $currency), $locale, 'sales::sales.quote.words'),
            issuer: $this->invoices->issuer($input->branchId, $locale),
            beneficiary: $client !== null ? mb_substr($client->name.' ('.$client->code.')', 0, 160) : null,
            locale: $locale,
            cart: [
                'lines' => array_map(fn (int $i): array => [
                    'offer' => $input->lines[$i]->offerPublicId,
                    'follow' => $quote->follow[$i] ?? true,
                    'starts_on' => $input->lines[$i]->startsOn->toDateString(),
                ], array_keys($input->lines)),
                'products' => $wanted,
                'discount_percent' => $discount > 0 ? $quote->discountPercent : 0,
                'discount_reason' => $discount > 0 ? $reason : null,
                'discount_approved_by' => $granter,
                'promo_code' => $input->promoCode,
                'skip_fee' => $input->skipFee,
                'brought_by' => $input->broughtBy,
                'note' => $input->note !== null && trim($input->note) !== '' ? trim($input->note) : null,
                // Les prix du jour du pro-forma, repris à l'encaissement s'ils sont garantis.
                'held' => [
                    'offers' => array_combine(
                        array_map(fn (PriceQuote $p): string => $p->offer->publicId, $quotes),
                        array_map(fn (PriceQuote $p): array => ['price_minor' => $p->price->amountMinor, 'rule' => $p->rule, 'label' => $p->label], $quotes),
                    ),
                    'products' => array_map(fn (SellableProduct $p): int => $p->price->amountMinor, array_intersect_key($priced, $wanted)),
                    'fee_minor' => $feeDue > 0 ? $feeDue : null,
                ],
            ],
        );
    }
}
