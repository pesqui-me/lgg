<?php

declare(strict_types=1);

use App\Modules\Inventory\Actions\ArchiveProduct;
use App\Modules\Inventory\Actions\ReceiveStock;
use App\Modules\Inventory\Actions\SaveProduct;
use App\Modules\Inventory\Contracts\Stock;
use App\Modules\Inventory\Data\ProductInput;
use App\Modules\Inventory\Data\ReceiptInput;
use App\Modules\Inventory\Data\SellableProduct;
use App\Modules\Inventory\Enums\MovementKind;
use App\Modules\Inventory\Enums\ProductCategory;
use App\Modules\Inventory\Exceptions\StockRefused;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\StockAlert;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Queries\ProductHistory;
use App\Modules\Inventory\Queries\StockBoard;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Support\Branches\BranchContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;

beforeEach(function (): void {
    Mail::fake();
    useLicence(['max_branches' => 2]);
    CarbonImmutable::setTestNow('2026-12-16 09:00:00');
    $this->cal = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'))->id;
    $this->fid = app(CreateBranch::class)->handle(new NewBranch('FID', 'Club Démo Fidjrossè', 'Africa/Porto-Novo'))->id;
    app(BranchContext::class)->set($this->cal);
    $this->stock = app(Stock::class);
    $this->water = saleStockProduct('Eau minérale 50 cl', '300', 6, ProductCategory::Drink, '6150000000017');
    $this->bar = saleStockProduct('Barre protéinée', '1000', 0, ProductCategory::Supplement);
    $this->towel = saleStockProduct('Serviette microfibre', '3500', 0, ProductCategory::Accessory);
    $this->juice = saleStockProduct('Jus de bissap', '500', 0, ProductCategory::Drink);
    foreach ([$this->water, $this->bar, $this->towel, $this->juice] as $product) {
        app(ReceiveStock::class)->handle(new ReceiptInput($this->cal, $product->public_id, 20, '100'));
    }
});

afterEach(fn () => CarbonImmutable::setTestNow());

function saleStockProduct(string $name, string $price, int $threshold, ProductCategory $category, ?string $barcode = null): Product
{
    return app(SaveProduct::class)->handle(new ProductInput($name, $category, $price, $threshold, $barcode));
}

/**
 * @param  list<SellableProduct>  $products
 * @return list<string>
 */
function saleStockNames(array $products): array
{
    return array_map(fn (SellableProduct $p): string => $p->name, $products);
}

it('montre d\'abord les produits les plus vendus sur 30 jours, puis par rayon et par nom', function (): void {
    // Avant toute vente : par rayon (boissons, compléments, accessoires), puis par nom.
    expect(saleStockNames($this->stock->sellable($this->cal, 'fr')))
        ->toBe(['Eau minérale 50 cl', 'Jus de bissap', 'Barre protéinée', 'Serviette microfibre']);

    $this->stock->withdraw($this->cal, [$this->towel->public_id => 4, $this->bar->public_id => 2], 'CAL-000001', '01JTESTSALE000000000000001');
    $this->stock->withdraw($this->cal, [$this->bar->public_id => 1], 'CAL-000002', '01JTESTSALE000000000000002');
    // Une vente remboursée ne compte plus ; une vente de l'autre salle non plus.
    $this->stock->putBack($this->cal, [$this->towel->public_id => 4], 'CAL-000001', '01JTESTSALE000000000000001');
    app(BranchContext::class)->set($this->fid);
    $this->stock->withdraw($this->fid, [$this->juice->public_id => 9], 'FID-000001', '01JTESTSALE000000000000003');
    app(BranchContext::class)->set($this->cal);
    // Une vente d'il y a plus de 30 jours non plus.
    CarbonImmutable::setTestNow('2026-11-10 09:00:00');
    $this->stock->withdraw($this->cal, [$this->water->public_id => 5], 'CAL-000000', '01JTESTSALE000000000000004');
    CarbonImmutable::setTestNow('2026-12-16 09:00:00');

    $products = $this->stock->sellable($this->cal, 'fr');
    expect(saleStockNames($products))->toBe(['Barre protéinée', 'Eau minérale 50 cl', 'Jus de bissap', 'Serviette microfibre'])
        ->and($products[0]->soldRecently)->toBe(3)
        ->and($products[0]->stock)->toBe(17)
        ->and($products[0]->price->amountMinor)->toBe(1000)
        ->and($products[0]->categoryLabel)->toBe('Compléments')
        ->and($products[1]->stock)->toBe(15)
        ->and($products[1]->soldRecently)->toBe(0)
        ->and($products[3]->stock)->toBe(20);
});

it('trouve un produit par son code-barres ou son code, et ignore ce qui n\'est plus en vente', function (): void {
    expect($this->stock->find('6150000000017', $this->cal, 'fr')?->publicId)->toBe($this->water->public_id)
        ->and($this->stock->find(' '.strtolower($this->bar->code).' ', $this->cal, 'fr')?->publicId)->toBe($this->bar->public_id)
        ->and($this->stock->find('PRD-9999', $this->cal, 'fr'))->toBeNull()
        ->and($this->stock->find('  ', $this->cal, 'fr'))->toBeNull();

    app(ArchiveProduct::class)->handle($this->bar);
    expect($this->stock->find($this->bar->code, $this->cal, 'fr'))->toBeNull()
        ->and(array_keys($this->stock->priced([$this->bar->public_id, $this->water->public_id], $this->cal, 'fr')))->toBe([$this->water->public_id])
        ->and($this->stock->priced([], $this->cal, 'fr'))->toBe([]);
});

it('sort du stock ce qu\'une vente emporte, même sous zéro, et prévient le gérant', function (): void {
    $this->stock->withdraw($this->cal, [$this->water->public_id => 15], 'CAL-000001', '01JTESTSALE000000000000001', null);
    expect(StockAlert::query()->where('product_id', $this->water->id)->where('kind', 'low')->count())->toBe(1);

    $this->stock->withdraw($this->cal, [$this->water->public_id => 7], 'CAL-000002', '01JTESTSALE000000000000002', null);
    $water = $this->stock->priced([$this->water->public_id], $this->cal, 'fr')[$this->water->public_id];
    expect($water->stock)->toBe(-2)
        ->and($water->lowAfter(0))->toBeTrue()
        ->and(StockAlert::query()->where('product_id', $this->water->id)->where('kind', 'negative')->count())->toBe(1);

    expect(fn () => $this->stock->withdraw($this->cal, [$this->water->public_id => 0], 'CAL-000003', '01JTESTSALE000000000000003'))
        ->toThrow(StockRefused::class, 'Tapez une quantité vendue de 1 à 9 999.')
        ->and(fn () => $this->stock->withdraw($this->cal, [$this->water->public_id => 10_000], 'CAL-000003', '01JTESTSALE000000000000003'))
        ->toThrow(StockRefused::class)
        ->and(fn () => $this->stock->withdraw($this->cal, ['01JINCONNU0000000000000000' => 1], 'CAL-000003', '01JTESTSALE000000000000003'))
        ->toThrow(StockRefused::class)
        ->and(fn () => $this->stock->putBack($this->cal, [], 'CAL-000003', '01JTESTSALE000000000000003'))
        ->toThrow(StockRefused::class);

    // Un produit retiré de la vente depuis se rembourse quand même.
    app(ArchiveProduct::class)->handle($this->water);
    $this->stock->putBack($this->cal, [$this->water->public_id => 7], 'CAL-000002', '01JTESTSALE000000000000002');
    expect((int) StockMovement::query()->where('product_id', $this->water->id)->sum('quantity'))->toBe(5);
});

it('compte les ventes des 30 jours dans le tableau du stock et relie l\'historique à la vente', function (): void {
    $this->stock->withdraw($this->cal, [$this->water->public_id => 3], 'CAL-000007', '01JTESTSALE000000000000007');
    $this->stock->putBack($this->cal, [$this->water->public_id => 1], 'CAL-000007', '01JTESTSALE000000000000007');

    $rows = collect(app(StockBoard::class)->handle($this->cal, 'all', 'fr')['rows'])->keyBy('name');
    expect($rows['Eau minérale 50 cl']['sold'])->toBe(2)
        ->and($rows['Barre protéinée']['sold'])->toBe(0);

    $history = app(ProductHistory::class)->handle($this->water, $this->cal, 'fr');
    expect(array_column($history['rows'], 'label'))->toBe(['Remboursement', 'Vente', 'Réception'])
        ->and(array_column($history['rows'], 'quantity'))->toBe([1, -3, 20])
        ->and(array_column($history['rows'], 'after'))->toBe([18, 17, 20])
        ->and($history['rows'][1]['detail'])->toBe('CAL-000007')
        ->and($history['rows'][1]['link'])->toBe(route('sales.show', '01JTESTSALE000000000000007'))
        ->and($history['rows'][2]['link'])->toBeNull();
    expect(StockMovement::query()->where('kind', MovementKind::Sale)->sole()->source_id)->toBe('01JTESTSALE000000000000007');
});
