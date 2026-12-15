<?php

declare(strict_types=1);

namespace App\Modules\Sales\Livewire;

use App\Modules\Clients\Contracts\Clients;
use App\Modules\Clients\Data\ClientCard;
use App\Modules\Inventory\Contracts\Stock;
use App\Modules\Inventory\Data\SellableProduct;
use App\Modules\Organization\Contracts\Settings;
use App\Modules\Sales\Actions\CancelTab;
use App\Modules\Sales\Actions\PayTab;
use App\Modules\Sales\Actions\PutOnTab;
use App\Modules\Sales\Actions\RemoveTabLine;
use App\Modules\Sales\Actions\ReportTabLimit;
use App\Modules\Sales\Data\NewSale;
use App\Modules\Sales\Data\PaymentInput;
use App\Modules\Sales\Data\SaleProductInput;
use App\Modules\Sales\Enums\PaymentMethod;
use App\Modules\Sales\Enums\RefundReason;
use App\Modules\Sales\Exceptions\SaleRefused;
use App\Modules\Sales\Jobs\SendTabMail;
use App\Modules\Sales\Models\SaleTab;
use App\Modules\Sales\Queries\AcceptedMethods;
use App\Modules\Sales\Queries\BranchClock;
use App\Modules\Sales\Queries\CashDrawers;
use App\Modules\Sales\Queries\ReceiptSettings;
use App\Modules\Sales\Queries\TabRules;
use App\Modules\Sales\Queries\Tabs;
use App\Modules\Sales\Queries\TabStatement;
use App\Support\Branches\BranchContext;
use App\Support\Clients\ClientStatuses;
use App\Support\I18n\Translate;
use App\Support\Money\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Ardoises (accueil) : les clients qui paieront plus tard leurs boissons et accessoires. En haut,
 * les ardoises ouvertes de la salle ; dessous, celle choisie : ce que le client a pris (retirer une
 * ligne demande un motif), ce qu'il doit sur le plafond, « Régler l'ardoise » (tout ou partie, par
 * un moyen) et « Ajouter un produit ». Le gérant seul annule toute une ardoise.
 */
#[Layout('layouts::admin')]
final class TabBoard extends Component
{
    /** Tuiles de produits montrées sans recherche. */
    private const int TILES = 8;

    /** Montants ronds proposés pour un règlement en partie, en unités de la devise (franc CFA). */
    private const array PARTS = [20_000, 10_000, 5_000, 2_000, 1_000];

    #[Url(as: 'ardoise')]
    public string $selected = '';

    /** idle, add (ajouter des produits), pay (régler), cancel (le gérant annule l'ardoise). */
    public string $mode = 'idle';

    /** @var array<string, int> produits à mettre sur l'ardoise (identifiant public → quantité) */
    public array $adding = [];

    public string $productSearch = '';

    public string $addError = '';

    /** « all », un montant en unités mineures, ou « other » (montant tapé). */
    public string $part = 'all';

    public string $other = '';

    public string $method = 'cash';

    public string $reference = '';

    /** Espèces données par le client (pour la monnaie à rendre), facultatif. */
    public string $given = '';

    public string $payError = '';

    /** La ligne dont on choisit le motif de retrait. */
    public ?int $asking = null;

    public string $removeError = '';

    public string $cancelWhy = '';

    public string $cancelError = '';

    /** Ce qui vient de se passer, affiché en haut de l'ardoise (« 5 000 F encaissés »). */
    public string $done = '';

    public function mount(): void
    {
        abort_unless(Gate::allows('sales.sell'), 403);
    }

    public function select(string $publicId): void
    {
        $this->selected = $publicId;
        $this->reset('mode', 'adding', 'productSearch', 'addError', 'part', 'other', 'method', 'reference', 'given', 'payError', 'asking', 'removeError', 'cancelWhy', 'cancelError', 'done');
    }

    public function toIdle(): void
    {
        $this->reset('mode', 'adding', 'productSearch', 'addError', 'payError', 'cancelWhy', 'cancelError', 'given');
    }

    public function toAdd(): void
    {
        $this->toIdle();
        $this->done = '';
        $this->mode = 'add';
    }

    public function toPay(AcceptedMethods $methods, BranchContext $context): void
    {
        $this->toIdle();
        $this->done = '';
        $this->reset('part', 'other', 'reference');
        // Le moyen proposé d'abord : les espèces si la salle les prend.
        if (! in_array(PaymentMethod::tryFrom($this->method), $methods->forBranch($context->id()), true)) {
            $this->method = $methods->first($context->id())->value;
        }
        $this->mode = 'pay';
    }

    public function toCancel(): void
    {
        abort_unless(Gate::allows('sales.refund'), 403);
        $this->toIdle();
        $this->done = '';
        $this->mode = 'cancel';
    }

    /**
     * Un produit de plus pour l'ardoise. Au-delà du plafond, il est refusé sur place et le gérant
     * est prévenu.
     */
    public function addProduct(string $publicId, Tabs $tabs, Stock $stock, TabRules $rules, BranchContext $context, ReportTabLimit $report): void
    {
        abort_unless(Gate::allows('sales.sell'), 403);
        $this->addError = '';
        $tab = $this->tab($tabs, $context);
        $product = $tab !== null ? ($stock->priced([$publicId], $tab->branch_id, app()->getLocale())[$publicId] ?? null) : null;
        if ($tab === null || $product === null) {
            return;
        }
        $pending = $this->pending($stock, $tab->branch_id);
        $limit = $rules->limit($tab->branch_id, $tab->currency);
        $due = $tab->due();
        if ($due->plus($pending)->plus($product->price)->greaterThan($limit)) {
            $id = auth()->id();
            $report->handle($tab, $tab->person_id, $tab->branch_id, $due, $limit, $pending->plus($product->price), is_int($id) ? $id : null);
            $this->addError = Translate::text('sales::sales.tab.refused', [
                'limit' => $limit->format(app()->getLocale()),
                'left' => Money::of(max(0, $limit->amountMinor - $due->amountMinor - $pending->amountMinor), $tab->currency)->format(app()->getLocale()),
            ]);

            return;
        }
        $this->adding[$publicId] = ($this->adding[$publicId] ?? 0) + 1;
    }

    public function lessProduct(string $publicId): void
    {
        $this->addError = '';
        if (! isset($this->adding[$publicId])) {
            return;
        }
        $this->adding[$publicId]--;
        if ($this->adding[$publicId] <= 0) {
            unset($this->adding[$publicId]);
        }
    }

    /** « Mettre sur l'ardoise » : les produits choisis partent du stock, le client les doit. */
    public function confirmAdd(PutOnTab $put, Tabs $tabs, BranchContext $context): void
    {
        abort_unless(Gate::allows('sales.sell'), 403);
        $tab = $this->tab($tabs, $context);
        if ($tab === null || $this->adding === []) {
            return;
        }
        $products = [];
        foreach ($this->adding as $publicId => $quantity) {
            $products[] = new SaleProductInput((string) $publicId, $quantity);
        }
        try {
            $sale = $put->handle(new NewSale($tab->person_id, $tab->branch_id, [], [], products: $products), $this->actor());
        } catch (SaleRefused $e) {
            $this->addError = $e->getMessage();

            return;
        }
        $this->toIdle();
        $this->done = Translate::text('sales::sales.tab.added', ['amount' => $sale->total()->format(app()->getLocale())]);
    }

    public function pickPart(string $part): void
    {
        $this->payError = '';
        $this->part = $part === 'all' || $part === 'other' || ctype_digit($part) ? $part : 'all';
    }

    public function pickMethod(string $method, AcceptedMethods $methods, BranchContext $context): void
    {
        $picked = PaymentMethod::tryFrom($method);
        if ($picked !== null && in_array($picked, $methods->forBranch($context->id()), true)) {
            $this->method = $picked->value;
        }
    }

    /** « Encaisser » : tout ou partie de l'ardoise, par le moyen choisi ; le reçu part par e-mail. */
    public function pay(PayTab $pay, Tabs $tabs, BranchContext $context, TabStatement $statement, CashDrawers $drawers): void
    {
        abort_unless(Gate::allows('sales.sell'), 403);
        $this->payError = '';
        $tab = $this->tab($tabs, $context);
        if ($tab === null) {
            return;
        }
        // Des espèces entrent dans le tiroir : la caisse de la personne doit être ouverte.
        if ($this->method === PaymentMethod::Cash->value && $drawers->idFor($tab->branch_id, $this->actor()) === null) {
            $this->payError = Translate::text('sales::sales.errors.drawer_needed');

            return;
        }
        try {
            $amount = $this->amount($tab);
            if ($amount === null) {
                $this->payError = Translate::text('sales::sales.tab.amount_needed');

                return;
            }
            $row = $pay->handle($tab, new PaymentInput(PaymentMethod::from($this->method), $amount->amountMinor, $this->reference), $this->actor());
        } catch (SaleRefused $e) {
            $this->payError = $e->getMessage();

            return;
        } catch (InvalidArgumentException) {
            $this->payError = Translate::text('sales::sales.errors.amount_unreadable');

            return;
        }
        $this->toIdle();
        $this->reset('part', 'other', 'reference');
        $tab = $tabs->find($tab->public_id, $tab->branch_id);
        $locale = app()->getLocale();
        $left = $tab?->due() ?? Money::zero($row->currency);
        $this->done = $left->isPositive()
            ? Translate::text('sales::sales.tab.paid', ['amount' => $row->amount()->format($locale), 'left' => $left->format($locale)])
            : Translate::text('sales::sales.tab.paid_all', ['amount' => $row->amount()->format($locale)]);
    }

    public function ask(int $lineId): void
    {
        $this->removeError = '';
        $this->asking = $this->asking === $lineId ? null : $lineId;
    }

    /** Retirer une ligne, avec son motif : le produit revient en stock, le client ne le doit plus. */
    public function removeLine(int $lineId, string $why, RemoveTabLine $remove, Tabs $tabs, BranchContext $context): void
    {
        abort_unless(Gate::allows('sales.sell'), 403);
        $this->removeError = '';
        $tab = $this->tab($tabs, $context);
        $reason = RefundReason::tryFrom($why);
        if ($tab === null || $reason === null) {
            return;
        }
        try {
            $refund = $remove->handle($tab, $lineId, $reason, $this->actor());
        } catch (SaleRefused $e) {
            $this->removeError = $e->getMessage();

            return;
        }
        $this->asking = null;
        $this->done = Translate::text('sales::sales.tab.removed', ['amount' => $refund->value()->format(app()->getLocale())]);
    }

    public function pickCancelWhy(string $why): void
    {
        $reason = RefundReason::tryFrom($why);
        $this->cancelWhy = $reason !== null && in_array($reason, RefundReason::forTabCancel(), true) ? $reason->value : '';
    }

    /** Le gérant annule toute l'ardoise. */
    public function cancelTab(CancelTab $cancel, Tabs $tabs, BranchContext $context): void
    {
        abort_unless(Gate::allows('sales.refund'), 403);
        $this->cancelError = '';
        $tab = $this->tab($tabs, $context);
        $reason = RefundReason::tryFrom($this->cancelWhy);
        if ($tab === null) {
            return;
        }
        if ($reason === null) {
            $this->cancelError = Translate::text('sales::sales.errors.refund_why_required');

            return;
        }
        $due = $tab->due();
        try {
            $cancel->handle($tab, $reason, $this->actor());
        } catch (SaleRefused $e) {
            $this->cancelError = $e->getMessage();

            return;
        }
        $this->toIdle();
        $this->done = Translate::text('sales::sales.tab.cancelled', ['amount' => $due->format(app()->getLocale())]);
    }

    public function render(Tabs $tabs, TabStatement $statement, TabRules $rules, Clients $clients, BranchContext $context, Stock $stock, ReceiptSettings $receipts): View
    {
        $branchId = $context->id();
        $locale = app()->getLocale();
        if ($branchId === null) {
            return view('sales::livewire.tabs', ['branchId' => null])->title(Translate::text('sales::sales.tab.title'));
        }
        $board = $tabs->board($branchId);
        $people = $clients->findMany(array_values(array_unique(array_map(fn (SaleTab $t): int => $t->person_id, $board->all()))));
        $tab = $this->selected !== '' ? $tabs->find($this->selected, $branchId) : $board->first();
        if ($tab !== null && ! isset($people[$tab->person_id])) {
            $people += $clients->findMany([$tab->person_id]);
        }
        $currency = $tab->currency ?? ($board->first()->currency ?? (string) app(Settings::class)->get('organization.currency'));
        $limit = $rules->limit($branchId, $currency);
        $remindDays = $rules->remindDays($branchId);

        $cards = [];
        $total = Money::zero($currency);
        foreach ($board as $open) {
            $due = $open->due();
            $total = $total->plus($due);
            $age = $statement->age($open);
            $cards[] = [
                'id' => $open->public_id,
                'client' => $people[$open->person_id] ?? null,
                'due' => $due,
                'age' => $age,
                'near' => $limit->isPositive() && $due->amountMinor * 10 >= $limit->amountMinor * 9,
                'late' => $age >= $remindDays,
                'reminded' => $open->reminded_at !== null,
            ];
        }

        return view('sales::livewire.tabs', [
            'branchId' => $branchId,
            'locale' => $locale,
            'enabled' => $rules->enabled($branchId),
            'cards' => $cards,
            'total' => $total,
            'limit' => $limit,
            'tab' => $tab,
            'canCancel' => Gate::allows('sales.refund'),
            ...$this->detail($tab, $people, $statement, $rules, $stock, $receipts, $limit, $remindDays, $locale),
        ])->title(Translate::text('sales::sales.tab.title'));
    }

    /**
     * Ce qu'on montre de l'ardoise choisie.
     *
     * @param  array<int, ClientCard>  $people
     * @return array<string, mixed>
     */
    private function detail(?SaleTab $tab, array $people, TabStatement $statement, TabRules $rules, Stock $stock, ReceiptSettings $receipts, Money $limit, int $remindDays, string $locale): array
    {
        if ($tab === null) {
            return ['client' => null];
        }
        $client = $people[$tab->person_id] ?? null;
        $due = $tab->due();
        $percent = $limit->isPositive() ? (int) min(100, intdiv($due->amountMinor * 100, $limit->amountMinor)) : 100;
        $amount = null;
        try {
            $amount = $this->mode === 'pay' ? $this->amount($tab) : null;
        } catch (InvalidArgumentException) {
            $amount = null;
        }
        $given = null;
        if ($this->method === 'cash' && trim($this->given) !== '' && $amount !== null) {
            try {
                $given = Money::fromDecimal(trim($this->given), $tab->currency);
            } catch (InvalidArgumentException) {
                $given = null;
            }
        }
        $email = $client?->email;
        $status = $client !== null && app()->bound(ClientStatuses::class)
            ? (app(ClientStatuses::class)->for([$client->id], $tab->branch_id)[$client->id] ?? null)
            : null;

        return [
            'client' => $client,
            'status' => $status,
            'rows' => $statement->rows($tab, $locale),
            'history' => $statement->payments($tab, $locale),
            'due' => $due,
            'percent' => $percent,
            'age' => $statement->age($tab),
            'opened' => $statement->opened($tab, $locale),
            'late' => $due->isPositive() && $statement->age($tab) >= $remindDays,
            'remindDays' => $remindDays,
            'remindedOn' => $tab->reminded_at?->setTimezone(app(BranchClock::class)->timezone($tab->branch_id))->settings(['locale' => $locale])->isoFormat('dddd D MMM'),
            'parts' => $this->parts($due),
            'amount' => $amount,
            'change' => $given !== null && $given->greaterThan($amount) ? $given->minus($amount) : null,
            'methods' => app(AcceptedMethods::class)->forBranch($tab->branch_id),
            'products' => $this->mode === 'add' ? $this->tiles($stock, $tab->branch_id, $locale) : [],
            'pendingRows' => $this->mode === 'add' ? $this->pendingRows($stock, $tab->branch_id, $locale) : [],
            'pendingTotal' => $this->mode === 'add' ? $this->pending($stock, $tab->branch_id) : null,
            'removeReasons' => RefundReason::forTab(),
            'cancelReasons' => RefundReason::forTabCancel(),
            'emailTo' => SendTabMail::reachable($email) && $receipts->emailAuto($tab->branch_id) ? $email : null,
            'printUrl' => route('tabs.statement', ['tab' => $tab->public_id, 'imprimer' => 1]),
            'whatsApp' => $statement->whatsApp($tab, $locale),
            'sellUrl' => $client !== null ? route('sales.create', ['client' => $client->publicId]) : null,
            'clientUrl' => $client !== null ? route('clients.show', $client->publicId) : null,
        ];
    }

    /**
     * « Tout », puis deux montants ronds sous ce qui est dû, puis « Autre ».
     *
     * @return list<array{key: string, label: string}>
     */
    private function parts(Money $due): array
    {
        if (! $due->isPositive()) {
            return [];
        }
        $locale = app()->getLocale();
        $unit = 10 ** $due->currency->minorDigits;
        $parts = [['key' => 'all', 'label' => Translate::text('sales::sales.tab.part_all')]];
        foreach (self::PARTS as $major) {
            $minor = $due->currency->minorDigits === 0 ? $major : intdiv($major, 100) * $unit;
            if ($minor < $due->amountMinor && count($parts) < 3) {
                $parts[] = ['key' => (string) $minor, 'label' => Money::of($minor, $due->currency)->format($locale)];
            }
        }
        $parts[] = ['key' => 'other', 'label' => Translate::text('sales::sales.tab.part_other')];

        return $parts;
    }

    /** Le montant à encaisser, d'après la part choisie (null : rien de lisible). */
    private function amount(SaleTab $tab): ?Money
    {
        $due = $tab->due();

        return match (true) {
            $this->part === 'all' => $due,
            $this->part === 'other' => trim($this->other) === '' ? null : Money::fromDecimal(trim($this->other), $tab->currency),
            default => Money::of(min((int) $this->part, $due->amountMinor), $tab->currency),
        };
    }

    /** Ce que coûtent les produits choisis, pas encore sur l'ardoise. */
    private function pending(Stock $stock, int $branchId): Money
    {
        $priced = $this->adding !== [] ? $stock->priced(array_map('strval', array_keys($this->adding)), $branchId, app()->getLocale()) : [];
        $currency = null;
        $sum = 0;
        foreach ($this->adding as $publicId => $quantity) {
            $product = $priced[$publicId] ?? null;
            if ($product !== null) {
                $currency ??= $product->price->currency->code;
                $sum += $product->price->amountMinor * $quantity;
            }
        }

        return Money::of($sum, $currency ?? (string) app(Settings::class)->get('organization.currency'));
    }

    /**
     * @return list<array{id: string, label: string, amount: Money}>
     */
    private function pendingRows(Stock $stock, int $branchId, string $locale): array
    {
        $priced = $this->adding !== [] ? $stock->priced(array_map('strval', array_keys($this->adding)), $branchId, $locale) : [];
        $rows = [];
        foreach ($this->adding as $publicId => $quantity) {
            $product = $priced[$publicId] ?? null;
            if ($product !== null) {
                $rows[] = ['id' => (string) $publicId, 'label' => ($quantity > 1 ? $quantity.' × ' : '').$product->name, 'amount' => $product->price->times($quantity)];
            }
        }

        return $rows;
    }

    /**
     * Les produits proposés : les plus vendus d'abord, ou ceux qui répondent à la recherche.
     *
     * @return list<SellableProduct>
     */
    private function tiles(Stock $stock, int $branchId, string $locale): array
    {
        $all = $stock->sellable($branchId, $locale);
        $term = mb_strtolower(trim($this->productSearch));
        if ($term === '') {
            return array_slice($all, 0, self::TILES);
        }

        return array_values(array_filter($all, fn (SellableProduct $p): bool => str_contains(mb_strtolower($p->name), $term)
            || str_contains(mb_strtolower($p->code), $term)
            || ($p->barcode !== null && $p->barcode === trim($this->productSearch))));
    }

    private function tab(Tabs $tabs, BranchContext $context): ?SaleTab
    {
        $branchId = $context->id();
        if ($branchId === null) {
            return null;
        }
        if ($this->selected !== '') {
            return $tabs->find($this->selected, $branchId);
        }
        $first = $tabs->board($branchId)->first();
        if ($first !== null) {
            $this->selected = $first->public_id;
        }

        return $first;
    }

    private function actor(): ?int
    {
        $id = auth()->id();

        return is_int($id) ? $id : null;
    }
}
