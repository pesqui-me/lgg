<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Livewire;

use App\Modules\Inventory\Actions\ArchiveProduct;
use App\Modules\Inventory\Actions\ChangeProductPhoto;
use App\Modules\Inventory\Actions\CountStock;
use App\Modules\Inventory\Actions\ReceiveStock;
use App\Modules\Inventory\Actions\RestoreProduct;
use App\Modules\Inventory\Actions\SaveProduct;
use App\Modules\Inventory\Data\CountLine;
use App\Modules\Inventory\Data\ProductInput;
use App\Modules\Inventory\Data\ReceiptInput;
use App\Modules\Inventory\Enums\CountReason;
use App\Modules\Inventory\Enums\ProductCategory;
use App\Modules\Inventory\Exceptions\StockRefused;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Queries\ProductHistory;
use App\Modules\Inventory\Queries\StockBoard;
use App\Modules\Inventory\Queries\StockLevels;
use App\Modules\Organization\Contracts\Branches;
use App\Support\Branches\BranchContext;
use App\Support\I18n\Translate;
use App\Support\Money\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * « Produits et stock » d'une salle. Le gérant reçoit la marchandise, fait l'inventaire et voit ce
 * qu'il faut commander ; la direction tient en plus le catalogue (fiches, prix, photos).
 * Le stock n'est jamais tapé : il se lit, et chaque geste laisse une trace dans l'historique.
 */
#[Layout('layouts::admin')]
final class StockPage extends Component
{
    use WithFileUploads;

    #[Url(as: 'salle')]
    public ?int $branch = null;

    #[Url(as: 'filtre', except: 'all')]
    public string $filter = 'all';

    /** Tiroir ouvert : receive, product, history ou rien. */
    public string $drawer = '';

    public string $receiveProduct = '';

    public string $receiveQty = '';

    public string $receiveCost = '';

    public string $receiveSupplier = '';

    public string $receiveSearch = '';

    /** Mode inventaire : le tableau devient une feuille de comptage. */
    public bool $counting = false;

    /** @var array<string, string> produit → nombre compté, tel que tapé */
    public array $counted = [];

    /** @var array<string, string> produit → motif de l'écart */
    public array $reasons = [];

    /** Fiche produit ouverte : '' = nouveau produit. */
    public string $productId = '';

    public string $pName = '';

    public string $pCategory = 'drink';

    public string $pPrice = '';

    public string $pThreshold = '';

    public string $pBarcode = '';

    public ?TemporaryUploadedFile $pPhoto = null;

    public bool $pRemovePhoto = false;

    public string $historyId = '';

    public string $notice = '';

    public string $error = '';

    public function mount(BranchContext $context, Branches $branches): void
    {
        abort_unless(Gate::allows('inventory.view'), 403);
        if (! in_array($this->filter, StockBoard::FILTERS, true) || ($this->filter === 'archived' && ! Gate::allows('inventory.manage'))) {
            $this->filter = 'all';
        }
        $allowed = $this->branchIds($context, $branches);
        if (! in_array($this->branch, $allowed, true)) {
            $this->branch = $context->id() ?? ($allowed[0] ?? null);
        }
    }

    public function showBranch(int $branchId, BranchContext $context, Branches $branches): void
    {
        if (in_array($branchId, $this->branchIds($context, $branches), true) && ! $this->counting) {
            $this->branch = $branchId;
            $this->reset('notice', 'error');
        }
    }

    public function pick(string $filter): void
    {
        $ok = in_array($filter, StockBoard::FILTERS, true) && ($filter !== 'archived' || Gate::allows('inventory.manage'));
        $this->filter = $ok ? $filter : 'all';
    }

    public function close(): void
    {
        $this->drawer = '';
        $this->resetValidation();
        $this->reset('pPhoto', 'pRemovePhoto', 'error');
    }

    // Réception -------------------------------------------------------------------------------

    public function openReceive(?string $publicId = null): void
    {
        abort_unless(Gate::allows('inventory.receive'), 403);
        $this->reset('receiveProduct', 'receiveQty', 'receiveCost', 'receiveSupplier', 'receiveSearch', 'notice', 'error');
        $this->resetValidation();
        $this->drawer = 'receive';
        if ($publicId !== null) {
            $this->pickReceiveProduct($publicId);
        }
    }

    public function pickReceiveProduct(string $publicId): void
    {
        $product = Product::query()->where('public_id', $publicId)->first();
        if ($product === null || $this->branch === null) {
            return;
        }
        $this->receiveProduct = $product->public_id;
        $last = app(StockLevels::class)->lastReceipt($this->branch, $product->id);
        $this->receiveCost = $last !== null ? (string) $last['cost'] : '';
        if ($last !== null && $last['supplier'] !== null && $this->receiveSupplier === '') {
            $this->receiveSupplier = $last['supplier'];
        }
        $this->resetValidation('receiveProduct');
    }

    public function receive(ReceiveStock $receive, StockLevels $levels): void
    {
        abort_unless(Gate::allows('inventory.receive'), 403);
        $this->resetValidation();
        if ($this->branch === null) {
            return;
        }
        if ($this->receiveProduct === '') {
            $this->addError('receiveProduct', Translate::text('inventory::inventory.errors.product_missing'));

            return;
        }
        $qty = ctype_digit(trim($this->receiveQty)) ? (int) trim($this->receiveQty) : 0;
        try {
            $movement = $receive->handle(new ReceiptInput($this->branch, $this->receiveProduct, $qty, $this->receiveCost, $this->receiveSupplier, $this->actorId()));
        } catch (StockRefused $e) {
            $this->addError(match ($e->field) {
                'quantity' => 'receiveQty',
                'cost' => 'receiveCost',
                default => 'receiveProduct',
            }, $e->getMessage());

            return;
        }
        $product = $movement->product;
        $this->drawer = '';
        $this->notice = Translate::text('inventory::inventory.receive.done', [
            'qty' => (string) $movement->quantity,
            'name' => $product->name->in(),
            'stock' => (string) $levels->of($this->branch, $product->id),
        ]);
    }

    // Inventaire ------------------------------------------------------------------------------

    public function startCount(): void
    {
        abort_unless(Gate::allows('inventory.count'), 403);
        $this->reset('counted', 'reasons', 'notice', 'error', 'drawer');
        $this->counting = true;
        if ($this->filter === 'archived') {
            $this->filter = 'all';
        }
    }

    /** « Juste » : le compté est ce que NOGYM attend, d'un seul geste. */
    public function confirmExpected(string $publicId, StockLevels $levels): void
    {
        $product = Product::query()->where('public_id', $publicId)->first();
        if (! $this->counting || $product === null || $this->branch === null) {
            return;
        }
        $this->counted[$publicId] = (string) max(0, $levels->of($this->branch, $product->id));
        unset($this->reasons[$publicId]);
    }

    public function pickReason(string $publicId, string $reason): void
    {
        if ($this->counting && CountReason::tryFrom($reason) !== null) {
            $this->reasons[$publicId] = $reason;
            $this->resetValidation('reasons.'.$publicId);
        }
    }

    public function cancelCount(): void
    {
        $this->reset('counting', 'counted', 'reasons', 'error');
        $this->resetValidation();
    }

    public function validateCount(CountStock $count): void
    {
        abort_unless(Gate::allows('inventory.count'), 403);
        $this->resetValidation();
        $this->error = '';
        if (! $this->counting || $this->branch === null) {
            return;
        }
        $lines = [];
        foreach ($this->counted as $publicId => $typed) {
            $typed = trim((string) $typed);
            if ($typed === '') {
                continue;
            }
            if (! ctype_digit($typed)) {
                $this->addError('counted.'.$publicId, Translate::text('inventory::inventory.errors.counted_short'));

                return;
            }
            $lines[] = new CountLine((string) $publicId, (int) $typed, CountReason::tryFrom($this->reasons[$publicId] ?? ''));
        }
        try {
            $result = $count->handle($this->branch, $lines, $this->actorId());
        } catch (StockRefused $e) {
            if ($e->field !== '') {
                $this->addError($e->field, $e->getMessage());
            }
            $this->error = $e->getMessage();

            return;
        }
        $this->reset('counting', 'counted', 'reasons');
        $this->notice = trans_choice('inventory::inventory.count.done', $result->products_counted, ['count' => $result->products_counted])
            .' '.trans_choice('inventory::inventory.count.done_gaps', $result->gaps, ['count' => $result->gaps]);
    }

    // Fiche produit (direction) -----------------------------------------------------------------

    public function newProduct(): void
    {
        abort_unless(Gate::allows('inventory.manage'), 403);
        $this->reset('productId', 'pName', 'pPrice', 'pThreshold', 'pBarcode', 'pPhoto', 'pRemovePhoto', 'notice', 'error');
        $this->pCategory = $this->filter !== 'all' && ProductCategory::tryFrom($this->filter) !== null ? $this->filter : ProductCategory::Drink->value;
        $this->resetValidation();
        $this->drawer = 'product';
    }

    public function editProduct(string $publicId): void
    {
        abort_unless(Gate::allows('inventory.manage'), 403);
        $product = Product::withTrashed()->where('public_id', $publicId)->first();
        if ($product === null) {
            return;
        }
        $locale = (string) config('app.locale');
        $this->reset('pPhoto', 'pRemovePhoto', 'notice', 'error');
        $this->resetValidation();
        $this->productId = $product->public_id;
        $this->pName = $product->name->values[$locale] ?? $product->name->in($locale);
        $this->pCategory = $product->category->value;
        $this->pPrice = $product->price->toDecimalString();
        $this->pThreshold = $product->low_stock_threshold > 0 ? (string) $product->low_stock_threshold : '';
        $this->pBarcode = (string) $product->barcode;
        $this->drawer = 'product';
    }

    public function updatedPPhoto(): void
    {
        $this->pRemovePhoto = false;
        $this->validateOnly('pPhoto', ['pPhoto' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:8192']]);
    }

    public function removePhoto(): void
    {
        $this->pPhoto = null;
        $this->pRemovePhoto = true;
    }

    public function saveProduct(SaveProduct $save, ChangeProductPhoto $photo): void
    {
        abort_unless(Gate::allows('inventory.manage'), 403);
        $this->resetValidation();
        $this->validate(['pPhoto' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:8192']]);
        $existing = $this->productId !== '' ? Product::withTrashed()->where('public_id', $this->productId)->first() : null;
        $threshold = trim($this->pThreshold);
        try {
            $product = $save->handle(new ProductInput(
                $this->pName,
                ProductCategory::tryFrom($this->pCategory) ?? ProductCategory::Other,
                $this->pPrice,
                $threshold === '' ? 0 : (ctype_digit($threshold) ? (int) $threshold : -1),
                $this->pBarcode,
            ), $existing);
            if ($this->pPhoto !== null) {
                $photo->handle($product, (string) $this->pPhoto->get());
            } elseif ($this->pRemovePhoto) {
                $photo->handle($product, null);
            }
        } catch (StockRefused $e) {
            $this->addError(match ($e->field) {
                'price' => 'pPrice',
                'threshold' => 'pThreshold',
                'barcode' => 'pBarcode',
                'photo' => 'pPhoto',
                default => 'pName',
            }, $e->getMessage());

            return;
        }
        $this->drawer = '';
        $this->reset('pPhoto', 'pRemovePhoto');
        $this->notice = Translate::text($existing === null ? 'inventory::inventory.product.created' : 'inventory::inventory.product.saved', ['name' => $product->name->in(), 'code' => $product->code]);
    }

    public function archiveProduct(string $publicId, ArchiveProduct $archive): void
    {
        abort_unless(Gate::allows('inventory.manage'), 403);
        $product = Product::query()->where('public_id', $publicId)->first();
        if ($product === null) {
            return;
        }
        $archive->handle($product);
        $this->drawer = '';
        $this->notice = Translate::text('inventory::inventory.product.archived', ['name' => $product->name->in()]);
    }

    public function restoreProduct(string $publicId, RestoreProduct $restore): void
    {
        abort_unless(Gate::allows('inventory.manage'), 403);
        $product = Product::onlyTrashed()->where('public_id', $publicId)->first();
        if ($product === null) {
            return;
        }
        $this->reset('notice', 'error');
        try {
            $restore->handle($product);
        } catch (StockRefused $e) {
            $this->error = $e->getMessage();

            return;
        }
        $this->notice = Translate::text('inventory::inventory.product.restored', ['name' => $product->name->in()]);
    }

    // Historique ------------------------------------------------------------------------------

    public function openHistory(string $publicId): void
    {
        $this->reset('notice', 'error');
        $this->historyId = $publicId;
        $this->drawer = 'history';
    }

    public function render(StockBoard $board, StockLevels $levels, ProductHistory $history, BranchContext $context, Branches $branches): View
    {
        $locale = app()->getLocale();
        $allowed = $this->branchIds($context, $branches);
        $canManage = Gate::allows('inventory.manage');
        $data = $this->branch !== null
            ? $board->handle($this->branch, $this->counting && $this->filter === 'archived' ? 'all' : $this->filter, $locale, $canManage)
            : ['rows' => [], 'alerts' => [], 'chips' => [], 'products' => 0, 'value' => '', 'currency' => null];

        return view('inventory::livewire.stock', [
            ...$data,
            'locale' => $locale,
            'branchName' => $this->branch !== null ? ($branches->names([$this->branch])[$this->branch] ?? '') : '',
            'branches' => count($allowed) > 1 ? $branches->names($allowed) : [],
            'canManage' => $canManage,
            'canReceive' => Gate::allows('inventory.receive'),
            'canCount' => Gate::allows('inventory.count'),
            'reasonsList' => CountReason::cases(),
            'categories' => ProductCategory::cases(),
            'countSummary' => $this->counting ? $this->countSummary($data['rows']) : null,
            'receive' => $this->drawer === 'receive' ? $this->receivePreview($levels, $locale) : null,
            'product' => $this->drawer === 'product' ? $this->productSheet($locale) : null,
            'history' => $this->drawer === 'history' ? $this->historySheet($history, $locale) : null,
        ])->title(Translate::text('inventory::inventory.title'));
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{counted: int, gaps: int, missing: int}
     */
    private function countSummary(array $rows): array
    {
        $stock = [];
        foreach ($rows as $row) {
            $stock[(string) $row['publicId']] = (int) $row['stock'];
        }
        $counted = 0;
        $gaps = 0;
        $missing = 0;
        foreach ($this->counted as $publicId => $typed) {
            $typed = trim((string) $typed);
            if ($typed === '' || ! ctype_digit($typed)) {
                continue;
            }
            $counted++;
            if (array_key_exists($publicId, $stock) && (int) $typed !== $stock[$publicId]) {
                $gaps++;
                // Un surplus est noté comme erreur de comptage : seul un manque attend son motif.
                if ((int) $typed < $stock[$publicId] && CountReason::tryFrom($this->reasons[$publicId] ?? '') === null) {
                    $missing++;
                }
            }
        }

        return ['counted' => $counted, 'gaps' => $gaps, 'missing' => $missing];
    }

    /**
     * Ce que la réception va changer, lu avant de valider : stock, coût moyen, marge.
     *
     * @return array<string, mixed>
     */
    private function receivePreview(StockLevels $levels, string $locale): array
    {
        $search = mb_strtolower(Str::squish($this->receiveSearch));
        $choices = [];
        foreach (Product::query()->get() as $p) {
            $name = $p->name->in($locale);
            if ($search !== '' && ! str_contains(mb_strtolower($name), $search) && ! str_contains(mb_strtolower($p->code), $search) && $p->barcode !== $this->receiveSearch) {
                continue;
            }
            $choices[] = ['publicId' => $p->public_id, 'name' => $name, 'code' => $p->code];
        }
        usort($choices, fn (array $a, array $b): int => strcmp(mb_strtolower($a['name']), mb_strtolower($b['name'])));

        $preview = null;
        $product = $this->receiveProduct !== '' ? Product::query()->where('public_id', $this->receiveProduct)->first() : null;
        if ($product !== null && $this->branch !== null) {
            $stock = $levels->of($this->branch, $product->id);
            $qty = ctype_digit(trim($this->receiveQty)) ? (int) trim($this->receiveQty) : 0;
            $totals = $levels->receiptTotals($this->branch, $product->id);
            $costTyped = str_replace([' ', "\u{00A0}", "\u{202F}"], '', trim($this->receiveCost));
            $cost = ctype_digit($costTyped) ? (int) $costTyped : null;
            $avgBefore = $totals['units'] > 0 ? (int) round($totals['spent'] / $totals['units']) : null;
            $avgAfter = $cost !== null && $qty > 0 ? (int) round(($totals['spent'] + $qty * $cost) / ($totals['units'] + $qty)) : $avgBefore;
            $money = fn (?int $minor): ?string => $minor !== null ? Money::of($minor, $product->currency)->format($locale) : null;
            $preview = [
                'name' => $product->name->in($locale),
                'stock' => $stock,
                'after' => $stock + $qty,
                'qty' => $qty,
                'avgBefore' => $money($avgBefore),
                'avgAfter' => $money($avgAfter),
                'price' => $product->price->format($locale),
                'margin' => $cost !== null && $product->price_minor > 0 ? (int) round(($product->price_minor - $cost) * 100 / $product->price_minor) : null,
                'total' => $cost !== null && $qty > 0 ? $money($cost * $qty) : null,
            ];
        }

        return ['choices' => $choices, 'preview' => $preview];
    }

    /**
     * @return array{code: string|null, photo: string|null, archived: bool, icon: string, exists: bool}
     */
    private function productSheet(string $locale): array
    {
        $product = $this->productId !== '' ? Product::withTrashed()->where('public_id', $this->productId)->first() : null;
        $category = ProductCategory::tryFrom($this->pCategory) ?? ProductCategory::Other;
        $photo = null;
        if ($this->pPhoto !== null && $this->pPhoto->isPreviewable()) {
            $photo = $this->pPhoto->temporaryUrl();
        } elseif ($product?->photo_path !== null && ! $this->pRemovePhoto) {
            $photo = route('inventory.photo', ['product' => $product->public_id, 'v' => substr(md5((string) $product->photo_path), 0, 8)]);
        }

        return [
            'code' => $product?->code,
            'photo' => $photo,
            'archived' => $product?->deleted_at !== null,
            'icon' => $category->icon(),
            'exists' => $product !== null,
        ];
    }

    /**
     * @return array{name: string, code: string, stock: int, rows: list<array<string, mixed>>, more: bool}|null
     */
    private function historySheet(ProductHistory $history, string $locale): ?array
    {
        $product = Product::withTrashed()->where('public_id', $this->historyId)->first();
        if ($product === null || $this->branch === null) {
            return null;
        }

        return ['name' => $product->name->in($locale), 'code' => $product->code] + $history->handle($product, $this->branch, $locale);
    }

    /**
     * La direction voit chaque salle ; un gérant, la sienne.
     *
     * @return list<int>
     */
    private function branchIds(BranchContext $context, Branches $branches): array
    {
        if ($context->id() !== null) {
            return [$context->id()];
        }

        return Gate::allows('inventory.manage') ? $branches->activeIds() : [];
    }

    private function actorId(): ?int
    {
        $id = auth()->id();

        return is_int($id) ? $id : null;
    }
}
