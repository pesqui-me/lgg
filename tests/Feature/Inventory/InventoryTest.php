<?php

declare(strict_types=1);

use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Inventory\Actions\ArchiveProduct;
use App\Modules\Inventory\Actions\ChangeProductPhoto;
use App\Modules\Inventory\Actions\CheckStockAlerts;
use App\Modules\Inventory\Actions\CountStock;
use App\Modules\Inventory\Actions\ReceiveStock;
use App\Modules\Inventory\Actions\RestoreProduct;
use App\Modules\Inventory\Actions\SaveProduct;
use App\Modules\Inventory\Data\CountLine;
use App\Modules\Inventory\Data\ProductInput;
use App\Modules\Inventory\Data\ReceiptInput;
use App\Modules\Inventory\Enums\CountReason;
use App\Modules\Inventory\Enums\MovementKind;
use App\Modules\Inventory\Enums\ProductCategory;
use App\Modules\Inventory\Exceptions\StockRefused;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Queries\ProductHistory;
use App\Modules\Inventory\Queries\StockBoard;
use App\Modules\Inventory\Queries\StockLevels;
use App\Modules\Notifications\Models\StaffNotification;
use App\Modules\Notifications\Queries\StaffInbox;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Support\Branches\BranchContext;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Mail::fake();
    useLicence(['max_branches' => 2]);
    CarbonImmutable::setTestNow('2026-12-16 09:00:00');
    $this->cal = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'))->id;
    $this->fid = app(CreateBranch::class)->handle(new NewBranch('FID', 'Club Démo Fidjrossè', 'Africa/Porto-Novo'))->id;
    $this->owner = app(InviteStaff::class)->handle(new NewStaff('Propriétaire Démo', 'owner@example.test', Role::Owner));
    $this->manager = app(InviteStaff::class)->handle(new NewStaff('Rachid Démo', 'gerant@example.test', Role::Manager, $this->cal));
    $this->otherManager = app(InviteStaff::class)->handle(new NewStaff('Gérant Fidjrossè', 'gerant.fid@example.test', Role::Manager, $this->fid));
    $this->save = app(SaveProduct::class);
});

afterEach(fn () => CarbonImmutable::setTestNow());

function stockProduct(string $name, string $price = '1000', int $threshold = 0, ProductCategory $category = ProductCategory::Drink, ?string $barcode = null): Product
{
    return app(SaveProduct::class)->handle(new ProductInput($name, $category, $price, $threshold, $barcode));
}

function stockReceive(int $branchId, Product $product, int $qty, string $cost, ?string $supplier = null): StockMovement
{
    return app(ReceiveStock::class)->handle(new ReceiptInput($branchId, $product->public_id, $qty, $cost, $supplier));
}

describe('le catalogue des produits', function (): void {
    it('génère un code qui ne sert qu\'une fois et garde les autres langues du nom', function (): void {
        $water = stockProduct('Eau minérale 50 cl', '300', 12);
        $bar = stockProduct('  Barre   protéinée ', '1 000', 6, ProductCategory::Supplement);
        expect($water->code)->toBe('PRD-0001')
            ->and($bar->code)->toBe('PRD-0002')
            ->and($bar->name->in())->toBe('Barre protéinée')
            ->and($bar->price_minor)->toBe(1000)
            ->and($bar->currency)->toBe('XOF')
            ->and($bar->low_stock_threshold)->toBe(6);

        // Un produit archivé garde son code : le suivant prend le numéro d'après.
        app(ArchiveProduct::class)->handle($bar);
        expect(stockProduct('Shaker 600 ml', '2500')->code)->toBe('PRD-0003');

        $water->forceFill(['name' => ['fr' => 'Eau minérale 50 cl', 'en' => 'Mineral water 50 cl']])->save();
        $this->save->handle(new ProductInput('Eau minérale 33 cl', ProductCategory::Drink, '250', 10), $water->refresh());
        expect($water->refresh()->name->values)->toBe(['fr' => 'Eau minérale 33 cl', 'en' => 'Mineral water 50 cl'])
            ->and($water->code)->toBe('PRD-0001')
            ->and($water->price_minor)->toBe(250);
    });

    it('refuse un nom vide ou déjà pris, un prix nul et un code-barres en double', function (): void {
        $water = stockProduct('Eau minérale 50 cl', '300', barcode: '6 1234 5678 9012');
        expect($water->barcode)->toBe('6123456789012');

        expect(fn () => stockProduct('   '))->toThrow(StockRefused::class, 'Donnez un nom au produit')
            ->and(fn () => stockProduct('eau MINÉRALE 50 cl'))->toThrow(StockRefused::class, 'Un produit en vente s\'appelle déjà « eau MINÉRALE 50 cl ».')
            ->and(fn () => stockProduct('Barre', '0'))->toThrow(StockRefused::class, 'Tapez un prix de vente')
            ->and(fn () => stockProduct('Barre', 'mille'))->toThrow(StockRefused::class, 'Tapez un prix de vente')
            ->and(fn () => stockProduct('Barre', '1000', 10000))->toThrow(StockRefused::class, 'Le seuil est un nombre')
            ->and(fn () => stockProduct('Barre', barcode: '6123456789012'))->toThrow(StockRefused::class, 'Ce code-barres est déjà celui de « Eau minérale 50 cl ».')
            ->and(fn () => stockProduct('Barre', barcode: 'ab'))->toThrow(StockRefused::class, 'Ce code-barres n\'est pas valable');

        // Le même code-barres reste à lui quand on enregistre sa propre fiche.
        $this->save->handle(new ProductInput('Eau minérale 50 cl', ProductCategory::Drink, '350', 0, '6123456789012'), $water);
        expect($water->refresh()->price_minor)->toBe(350);
    });

    it('retire un produit de la vente puis le remet, sauf si son nom a été repris', function (): void {
        $towel = stockProduct('Serviette microfibre', '3500', category: ProductCategory::Accessory);
        app(ArchiveProduct::class)->handle($towel);
        expect(Product::query()->count())->toBe(0);

        app(RestoreProduct::class)->handle($towel);
        expect(Product::query()->count())->toBe(1);

        app(ArchiveProduct::class)->handle($towel);
        stockProduct('Serviette microfibre', '4000');
        expect(fn () => app(RestoreProduct::class)->handle($towel))->toThrow(StockRefused::class, 's\'appelle déjà');
    });

    it('refait la photo en carré blanc, sur le disque privé, et efface l\'ancienne', function (): void {
        Storage::fake('local');
        $shaker = stockProduct('Shaker 600 ml', '2500');
        $image = imagecreatetruecolor(300, 600);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 20, 20, 20));
        ob_start();
        imagepng($image);
        $png = (string) ob_get_clean();

        app(ChangeProductPhoto::class)->handle($shaker, $png);
        $first = (string) $shaker->photo_path;
        expect($first)->toStartWith('products/photos/'.$shaker->public_id.'/')
            ->and(getimagesizefromstring((string) Storage::disk('local')->get($first)))->toMatchArray([0 => 480, 1 => 480, 2 => IMAGETYPE_JPEG]);

        app(ChangeProductPhoto::class)->handle($shaker, $png);
        Storage::disk('local')->assertMissing($first);

        app(ChangeProductPhoto::class)->handle($shaker, null);
        expect($shaker->refresh()->photo_path)->toBeNull();

        expect(fn () => app(ChangeProductPhoto::class)->handle($shaker, 'pas une image'))->toThrow(StockRefused::class, 'Cette image ne peut pas servir');
    });
});

describe('le stock d\'une salle', function (): void {
    it('est la somme des mouvements ; le coût moyen est pondéré par les quantités reçues', function (): void {
        $bar = stockProduct('Barre protéinée', '1000', 6, ProductCategory::Supplement);
        stockReceive($this->cal, $bar, 20, '600', ' Nutri   Bénin ');
        stockReceive($this->cal, $bar, 10, '700');
        stockReceive($this->fid, $bar, 5, '650');

        $levels = app(StockLevels::class);
        expect($levels->of($this->cal, $bar->id))->toBe(30)
            ->and($levels->of($this->fid, $bar->id))->toBe(5)
            // (20 × 600 + 10 × 700) / 30 = 633,3
            ->and($levels->averageCosts($this->cal)[$bar->id])->toBe(633)
            ->and($levels->lastReceipt($this->cal, $bar->id))->toBe(['cost' => 700, 'supplier' => null])
            ->and(StockMovement::query()->where('branch_id', $this->cal)->first()?->supplier)->toBe('Nutri Bénin');

        expect(fn () => stockReceive($this->cal, $bar, 0, '600'))->toThrow(StockRefused::class, 'Tapez la quantité reçue')
            ->and(fn () => stockReceive($this->cal, $bar, 5, ''))->toThrow(StockRefused::class, 'Tapez le coût d\'achat')
            ->and(fn () => stockReceive($this->cal, $bar, 5, '-3'))->toThrow(StockRefused::class, 'Tapez le coût d\'achat');
    });

    it('fait l\'inventaire : les écarts deviennent des mouvements avec leur motif', function (): void {
        $water = stockProduct('Eau minérale 50 cl', '300', 12);
        $bar = stockProduct('Barre protéinée', '1000', 6, ProductCategory::Supplement);
        $towel = stockProduct('Serviette microfibre', '3500', 4, ProductCategory::Accessory);
        stockReceive($this->cal, $water, 34, '175');
        stockReceive($this->cal, $bar, 10, '650');
        stockReceive($this->cal, $towel, 9, '2100');

        // Un écart sans motif est refusé, rien n'est enregistré.
        expect(fn () => app(CountStock::class)->handle($this->cal, [new CountLine($water->public_id, 31)], $this->manager->id))
            ->toThrow(StockRefused::class, 'Choisissez pourquoi « Eau minérale 50 cl » a un écart.');
        expect(StockMovement::query()->where('kind', MovementKind::Count)->count())->toBe(0);

        $count = app(CountStock::class)->handle($this->cal, [
            new CountLine($water->public_id, 31, CountReason::Breakage),
            new CountLine($bar->public_id, 10, CountReason::Theft),
            // En trop : toujours une erreur de comptage, même si un motif de perte traîne encore.
            new CountLine($towel->public_id, 11, CountReason::Theft),
        ], $this->manager->id);

        expect($count->products_counted)->toBe(3)
            ->and($count->gaps)->toBe(2)
            ->and(app(StockLevels::class)->in($this->cal))->toBe([$water->id => 31, $bar->id => 10, $towel->id => 11]);
        // Compté juste : un mouvement à 0, sans motif, pour savoir quand il a été vérifié.
        $barCount = StockMovement::query()->where('product_id', $bar->id)->where('kind', MovementKind::Count)->sole();
        expect($barCount->quantity)->toBe(0)->and($barCount->reason)->toBeNull()->and($barCount->counted)->toBe(10);
        $towelCount = StockMovement::query()->where('product_id', $towel->id)->where('kind', MovementKind::Count)->sole();
        expect($towelCount->quantity)->toBe(2)->and($towelCount->reason)->toBe(CountReason::Error);

        expect(fn () => app(CountStock::class)->handle($this->cal, []))->toThrow(StockRefused::class, 'Comptez au moins un produit');
    });

    it('raconte l\'histoire d\'un produit avec le stock après chaque mouvement', function (): void {
        $water = stockProduct('Eau minérale 50 cl', '300', 12);
        stockReceive($this->cal, $water, 24, '175', 'Possotomè');
        app(CountStock::class)->handle($this->cal, [new CountLine($water->public_id, 22, CountReason::Breakage)], $this->manager->id);

        $history = app(ProductHistory::class)->handle($water, $this->cal, 'fr');
        expect($history['stock'])->toBe(22)
            ->and(array_column($history['rows'], 'label'))->toBe(['Inventaire : écart', 'Réception'])
            ->and(array_column($history['rows'], 'quantity'))->toBe([-2, 24])
            ->and(array_column($history['rows'], 'after'))->toBe([22, 24])
            ->and($history['rows'][0]['detail'])->toBe('22 comptés · Casse')
            ->and($history['rows'][0]['by'])->toBe('Rachid Démo')
            ->and($history['rows'][1]['detail'])->toBe(Money::of(175, 'XOF')->format('fr')." l'unité · Possotomè")
            ->and($history['rows'][1]['when'])->toBe('16 déc., 10:00');
    });

    it('montre en tête le stock négatif puis le stock bas, et la valeur du stock au coût', function (): void {
        $water = stockProduct('Eau minérale 50 cl', '300', 12);
        $bar = stockProduct('Barre protéinée', '1000', 6, ProductCategory::Supplement);
        $towel = stockProduct('Serviette microfibre', '3500', 4, ProductCategory::Accessory);
        $old = stockProduct('Gourde', '1500', category: ProductCategory::Accessory);
        app(ArchiveProduct::class)->handle($old);
        stockReceive($this->cal, $water, 34, '175');
        stockReceive($this->cal, $bar, 4, '650');
        // Vendu sans stock (les ventes arrivent avec la caisse) : le stock passe sous zéro.
        StockMovement::query()->create(['branch_id' => $this->cal, 'product_id' => $towel->id, 'kind' => MovementKind::Count, 'quantity' => -2, 'counted' => 0]);

        $board = app(StockBoard::class)->handle($this->cal, 'all', 'fr', withArchived: true);
        expect(array_column($board['alerts'], 'name'))->toBe(['Serviette microfibre', 'Barre protéinée'])
            ->and(array_column($board['rows'], 'name'))->toBe(['Eau minérale 50 cl', 'Barre protéinée', 'Serviette microfibre'])
            ->and(array_column($board['rows'], 'state'))->toBe(['ok', 'low', 'negative'])
            ->and($board['rows'][1]['margin'])->toBe(35)
            ->and($board['products'])->toBe(3)
            // 34 × 175 + 4 × 650
            ->and($board['value'])->toBe(Money::of(8550, 'XOF')->format('fr'))
            ->and(array_column($board['chips'], 'key'))->toBe(['all', 'reorder', 'drink', 'supplement', 'accessory', 'archived']);

        expect(array_column(app(StockBoard::class)->handle($this->cal, 'reorder', 'fr')['rows'], 'name'))->toBe(['Barre protéinée', 'Serviette microfibre'])
            ->and(array_column(app(StockBoard::class)->handle($this->cal, 'archived', 'fr', withArchived: true)['rows'], 'name'))->toBe(['Gourde'])
            ->and(app(StockLevels::class)->alertCount($this->cal))->toBe(2)
            ->and(app(StockLevels::class)->alertCount($this->fid))->toBe(3);
    });

    it('garde le stock de chaque salle à part', function (): void {
        $water = stockProduct('Eau minérale 50 cl', '300');
        stockReceive($this->cal, $water, 10, '175');
        stockReceive($this->fid, $water, 3, '175');

        app(BranchContext::class)->set($this->fid);
        expect(StockMovement::query()->count())->toBe(1)
            ->and(app(StockLevels::class)->of($this->cal, $water->id))->toBe(0)
            ->and(app(StockLevels::class)->of($this->fid, $water->id))->toBe(3);
        app(BranchContext::class)->set(null);
    });
});

describe('les alertes au gérant', function (): void {
    it('prévient le gérant de la salle quand un produit passe sous le seuil, une fois par jour', function (): void {
        $bar = stockProduct('Barre protéinée', '1000', 6, ProductCategory::Supplement);
        stockReceive($this->cal, $bar, 10, '650');
        stockReceive($this->fid, $bar, 10, '650');

        app(CountStock::class)->handle($this->cal, [new CountLine($bar->public_id, 5, CountReason::Theft)], $this->manager->id);
        $notified = StaffNotification::query()->where('event_key', 'inventory.stock_low')->get();
        expect($notified->pluck('staff_id')->all())->toBe([$this->manager->id]);

        $item = app(StaffInbox::class)->latest($this->manager->id)[0];
        expect($item->title)->toBe('Barre protéinée : plus que 5')
            ->and($item->body)->toBe('À Club Démo Calavi, sous le seuil d\'alerte (6). Pensez à commander.')
            ->and($item->link)->toBe('/admin/produits?salle='.$this->cal.'&filtre=reorder');

        // Le même jour, un nouveau recomptage ne redérange pas le gérant.
        app(CountStock::class)->handle($this->cal, [new CountLine($bar->public_id, 4, CountReason::Breakage)], $this->manager->id);
        expect(StaffNotification::query()->where('event_key', 'inventory.stock_low')->count())->toBe(1);

        // Le lendemain, si c'est toujours bas, une nouvelle alerte part.
        CarbonImmutable::setTestNow('2026-12-17 08:00:00');
        app(CountStock::class)->handle($this->cal, [new CountLine($bar->public_id, 4)], $this->manager->id);
        expect(StaffNotification::query()->where('event_key', 'inventory.stock_low')->count())->toBe(2);
    });

    it('signale un stock négatif plutôt que bas', function (): void {
        $towel = stockProduct('Serviette microfibre', '3500', 4, ProductCategory::Accessory);
        StockMovement::query()->create(['branch_id' => $this->cal, 'product_id' => $towel->id, 'kind' => MovementKind::Count, 'quantity' => -2, 'counted' => 0]);

        expect(app(CheckStockAlerts::class)->handle($this->cal, [$towel->id]))->toBe(['negative:'.$towel->id])
            ->and(app(CheckStockAlerts::class)->handle($this->cal, [$towel->id]))->toBe([]);
        $item = app(StaffInbox::class)->latest($this->manager->id)[0];
        expect($item->title)->toBe('Serviette microfibre : stock à -2')
            ->and($item->body)->toContain('Une réception a sans doute été oubliée.');
        expect(StaffNotification::query()->where('event_key', 'inventory.stock_negative')->pluck('staff_id')->all())->toBe([$this->manager->id]);
    });
});
