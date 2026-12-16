<?php

declare(strict_types=1);

use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Inventory\Actions\ArchiveProduct;
use App\Modules\Inventory\Actions\ReceiveStock;
use App\Modules\Inventory\Actions\SaveProduct;
use App\Modules\Inventory\Data\ProductInput;
use App\Modules\Inventory\Data\ReceiptInput;
use App\Modules\Inventory\Enums\MovementKind;
use App\Modules\Inventory\Enums\ProductCategory;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\StockAlert;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Queries\StockLevels;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Actions\UpdateSetting;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Organization\Enums\SettingScope;
use App\Modules\Sales\Actions\RecordSale;
use App\Modules\Sales\Actions\RefundSale;
use App\Modules\Sales\Data\NewSale;
use App\Modules\Sales\Data\PaymentInput;
use App\Modules\Sales\Data\SaleLineInput;
use App\Modules\Sales\Data\SaleProductInput;
use App\Modules\Sales\Enums\PaymentMethod;
use App\Modules\Sales\Exceptions\SaleRefused;
use App\Modules\Sales\Livewire\SaleDesk;
use App\Modules\Sales\Livewire\SaleList;
use App\Modules\Sales\Models\Sale;
use App\Support\Branches\BranchContext;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    Mail::fake();
    useLicence(['max_branches' => 2]);
    CarbonImmutable::setTestNow('2026-12-10 10:00:00');
    $this->branch = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'));
    $this->other = app(CreateBranch::class)->handle(new NewBranch('FID', 'Club Démo Fidjrossè', 'Africa/Porto-Novo'));
    $this->monthly = offerOnSale('Mensuel', OfferKind::Membership, [$this->branch->id => '15000'], 1, DurationUnit::Month);
    $this->person = app(RegisterClient::class)->handle(new ClientInput('Awa', 'Démo', '+229 01 97 00 00 01'));
    $this->water = basketProduct('Eau minérale 50 cl', '500', 2, ProductCategory::Drink, '6150000000017');
    $this->bar = basketProduct('Barre protéinée', '1500', 2, ProductCategory::Supplement);
    basketReceive($this->branch->id, $this->water, 10);
    basketReceive($this->branch->id, $this->bar, 4);
    basketReceive($this->other->id, $this->water, 50);
    $this->cashier = app(InviteStaff::class)->handle(new NewStaff('Caisse Démo', 'caisse@example.test', Role::Reception, $this->branch->id));
    openDrawer($this->cashier->id, $this->branch->id);
    app(BranchContext::class)->set($this->branch->id);
});

afterEach(fn () => CarbonImmutable::setTestNow());

function basketProduct(string $name, string $price, int $threshold, ProductCategory $category, ?string $barcode = null): Product
{
    return app(SaveProduct::class)->handle(new ProductInput($name, $category, $price, $threshold, $barcode));
}

function basketReceive(int $branchId, Product $product, int $qty): void
{
    app(ReceiveStock::class)->handle(new ReceiptInput($branchId, $product->public_id, $qty, '200'));
}

function basketStock(int $branchId, Product $product): int
{
    return app(StockLevels::class)->in($branchId, [$product->id])[$product->id] ?? 0;
}

/**
 * @param  list<SaleProductInput>  $products
 * @param  list<SaleLineInput>  $lines
 */
function basketSell(object $test, array $products, int $paid, ?int $personId = null, array $lines = [], int $discount = 0, ?string $reason = null, bool $gift = false): Sale
{
    return app(RecordSale::class)->handle(new NewSale(
        $personId,
        $test->branch->id,
        $lines,
        $paid > 0 ? [new PaymentInput(PaymentMethod::Cash, $paid)] : [],
        $discount,
        $reason,
        gift: $gift,
        products: $products,
    ));
}

function basketMoney(int $amount): string
{
    return Money::of($amount, 'XOF')->format('fr');
}

describe('une vente avec des produits', function (): void {
    it('vend une formule et des produits sur le même ticket, et sort les produits du stock de la salle', function (): void {
        $sale = basketSell($this, [
            new SaleProductInput($this->water->public_id, 2),
            new SaleProductInput($this->bar->public_id),
            // Un doublon s'additionne à la même ligne.
            new SaleProductInput($this->water->public_id),
        ], 18000, $this->person->id, [new SaleLineInput($this->monthly->public_id, CarbonImmutable::parse('2026-12-10'))]);

        $lines = $sale->lines()->orderBy('id')->get();
        expect($sale->person_id)->toBe($this->person->id)
            ->and($sale->total()->amountMinor)->toBe(15000 + 3 * 500 + 1500)
            ->and($sale->paid()->amountMinor)->toBe(18000)
            ->and($lines)->toHaveCount(3)
            ->and($lines[0]->isProduct())->toBeFalse()
            ->and($lines[0]->entitlement_id)->not->toBeNull()
            ->and($lines[1]->isProduct())->toBeTrue()
            ->and($lines[1]->label)->toBe('Eau minérale 50 cl')
            ->and($lines[1]->quantity)->toBe(3)
            ->and($lines[1]->unit_price_minor)->toBe(500)
            ->and($lines[1]->total_minor)->toBe(1500)
            ->and($lines[1]->product_ref)->toBe($this->water->public_id)
            ->and($lines[1]->product_code)->toBe($this->water->code)
            ->and($lines[1]->entitlement_id)->toBeNull()
            ->and($lines[2]->product_ref)->toBe($this->bar->public_id);

        // Le stock bouge dans la salle de la vente seulement, avec la référence de la vente.
        expect(basketStock($this->branch->id, $this->water))->toBe(7)
            ->and(basketStock($this->branch->id, $this->bar))->toBe(3)
            ->and((int) StockMovement::query()->withoutGlobalScope('branch')->where('branch_id', $this->other->id)->sum('quantity'))->toBe(50);
        $movement = StockMovement::query()->where('kind', MovementKind::Sale)->where('product_id', $this->water->id)->sole();
        expect($movement->quantity)->toBe(-3)
            ->and($movement->reference)->toBe('CAL-000001')
            ->and($movement->source_id)->toBe($sale->public_id);
    });

    it('vend des produits seuls à un client de passage, payés en entier', function (): void {
        $sale = basketSell($this, [new SaleProductInput($this->water->public_id, 2)], 1000);

        expect($sale->person_id)->toBeNull()
            ->and($sale->total()->amountMinor)->toBe(1000)
            ->and(basketStock($this->branch->id, $this->water))->toBe(8);

        // Personne à qui faire crédit, même quand la salle l'autorise.
        app(UpdateSetting::class)->handle('sales.allow_credit', true, SettingScope::Branch, $this->branch->id);
        expect(fn () => basketSell($this, [new SaleProductInput($this->bar->public_id)], 1000))
            ->toThrow(SaleRefused::class, 'Un client de passage paie tout de suite : encaissez le total.');
        expect(basketStock($this->branch->id, $this->bar))->toBe(4);
    });

    it('demande la fiche du client pour une formule', function (): void {
        expect(fn () => basketSell($this, [new SaleProductInput($this->water->public_id)], 15500, null, [new SaleLineInput($this->monthly->public_id, CarbonImmutable::parse('2026-12-10'))]))
            ->toThrow(SaleRefused::class, 'Une formule demande la fiche du client.');
        expect(fn () => basketSell($this, [], 0))->toThrow(SaleRefused::class);
        expect(Sale::query()->count())->toBe(0);
    });

    it('applique la remise de l\'accueil aux produits aussi', function (): void {
        // 10 % de 15 000 + 2 × 1 500 = 1 800.
        $sale = basketSell($this, [new SaleProductInput($this->bar->public_id, 2)], 16200, $this->person->id,
            [new SaleLineInput($this->monthly->public_id, CarbonImmutable::parse('2026-12-10'))], 1800, 'Fidèle depuis 2 ans');

        expect($sale->discount_minor)->toBe(1800)
            ->and($sale->total()->amountMinor)->toBe(16200);
    });

    it('refuse une quantité hors limites, un produit retiré de la vente et un produit dans une vente offerte', function (): void {
        expect(fn () => basketSell($this, [new SaleProductInput($this->water->public_id, 0)], 0))
            ->toThrow(SaleRefused::class, 'Une quantité va de 1 à 999.')
            ->and(fn () => basketSell($this, [new SaleProductInput($this->water->public_id, 1000)], 500_000))
            ->toThrow(SaleRefused::class, 'Une quantité va de 1 à 999.');

        app(ArchiveProduct::class)->handle($this->bar);
        expect(fn () => basketSell($this, [new SaleProductInput($this->bar->public_id)], 1500))
            ->toThrow(SaleRefused::class, 'Un produit du panier n\'est plus en vente : retirez-le.');

        expect(fn () => basketSell($this, [new SaleProductInput($this->water->public_id)], 0, $this->person->id,
            [new SaleLineInput($this->monthly->public_id, CarbonImmutable::parse('2026-12-10'))], reason: 'Cadeau de fin d\'année', gift: true))
            ->toThrow(SaleRefused::class, 'Une vente offerte ne contient que des formules : retirez les produits.');

        expect(Sale::query()->count())->toBe(0)
            ->and(StockMovement::query()->where('kind', MovementKind::Sale)->count())->toBe(0);
    });

    it('vend même sans stock, et prévient le gérant une fois', function (): void {
        basketSell($this, [new SaleProductInput($this->bar->public_id, 5)], 7500);

        expect(basketStock($this->branch->id, $this->bar))->toBe(-1)
            ->and(StockAlert::query()->where('product_id', $this->bar->id)->where('kind', 'negative')->count())->toBe(1);

        basketSell($this, [new SaleProductInput($this->bar->public_id)], 1500);
        expect(basketStock($this->branch->id, $this->bar))->toBe(-2)
            ->and(StockAlert::query()->where('product_id', $this->bar->id)->count())->toBe(1);
    });

    it('remet les produits en stock quand la vente est remboursée', function (): void {
        $sale = basketSell($this, [new SaleProductInput($this->water->public_id, 3), new SaleProductInput($this->bar->public_id)], 3000);
        expect(basketStock($this->branch->id, $this->water))->toBe(7);

        app(RefundSale::class)->handle($sale, PaymentMethod::Cash, 'Erreur de caisse');

        expect(basketStock($this->branch->id, $this->water))->toBe(10)
            ->and(basketStock($this->branch->id, $this->bar))->toBe(4);
        $back = StockMovement::query()->where('kind', MovementKind::Return)->where('product_id', $this->water->id)->sole();
        expect($back->quantity)->toBe(3)
            ->and($back->reference)->toBe('CAL-000001')
            ->and($back->source_id)->toBe($sale->public_id);
    });
});

describe('le panier à la caisse', function (): void {
    it('vend à un client de passage : tuile, code-barres, une de moins, encaissement', function (): void {
        $desk = Livewire::actingAs($this->cashier)->test(SaleDesk::class)
            ->assertSee('Produits · les plus vendus d\'abord')
            ->assertSee('Eau minérale 50 cl')
            ->assertSee('10 en stock')
            ->call('save')
            ->assertSet('error', 'Choisissez le client, ou « Client de passage » pour des produits seuls.');

        $desk->call('passBy')
            ->assertSet('walkIn', true)
            ->assertSee('Pour une boisson ou un accessoire, pas besoin de fiche.')
            // Les formules demandent la fiche : leurs tuiles ne s'ouvrent pas.
            ->call('pickOffer', $this->monthly->offer->public_id)
            ->assertSet('lines.0.offer', '')
            ->call('addProduct', $this->bar->public_id)
            ->call('addProduct', $this->bar->public_id)
            // La douchette envoie le code-barres, l'accueil tape parfois le code du produit.
            ->set('offerSearch', '6150000000017')
            ->call('scan')
            ->assertSet('offerSearch', '')
            ->set('offerSearch', strtolower($this->bar->code))
            ->call('scan')
            ->assertSet('basket', [$this->bar->public_id => 3, $this->water->public_id => 1])
            ->assertSee('Plus que 1 en stock après la vente')
            ->call('lessProduct', $this->bar->public_id)
            ->assertSet('basket.'.$this->bar->public_id, 2)
            ->assertSee(basketMoney(1500).' l\'unité')
            ->assertSee('Plus que 2 en stock après la vente')
            // Au téléphone, le total du ticket reste en bas de l'écran.
            ->assertSee('3 articles')
            ->assertSee('Voir le ticket')
            ->assertSee('Encaisser '.basketMoney(3500))
            ->call('save')
            ->assertSet('error', '')
            ->assertSee('Vente CAL-000001 enregistrée.');

        $sale = Sale::query()->sole();
        expect($sale->person_id)->toBeNull()
            ->and($sale->paid()->amountMinor)->toBe(3500)
            ->and($sale->created_by)->toBe($this->cashier->id)
            ->and(basketStock($this->branch->id, $this->bar))->toBe(2);

        // Ticket suivant : on repart de zéro.
        $desk->call('newSale')->assertSet('walkIn', false)->assertSet('basket', []);
    });

    it('prévient avant de vendre sous zéro et dit quand un code ne mène à rien', function (): void {
        Livewire::actingAs($this->cashier)->test(SaleDesk::class)
            ->call('passBy')
            ->set('basket', [$this->bar->public_id => 6])
            ->assertSee('Stock à −2 après la vente : la vente passe, le gérant est prévenu.')
            ->set('offerSearch', 'inconnu-9')
            ->call('scan')
            ->assertSet('scanMessage', 'Aucune offre ni aucun produit ne porte le code INCONNU-9.')
            ->set('offerSearch', $this->monthly->code)
            ->call('scan')
            ->assertSet('scanMessage', 'Une formule demande la fiche du client.')
            ->assertSet('lines.0.offer', '');
    });

    it('met formule et produits sur le ticket d\'un client, et garde l\'offert aux formules', function (): void {
        $owner = app(InviteStaff::class)->handle(new NewStaff('Direction Démo', 'direction@example.test', Role::Owner));

        Livewire::actingAs($owner)->test(SaleDesk::class, ['clientRef' => $this->person->code])
            ->call('pickOffer', $this->monthly->offer->public_id)
            ->call('addProduct', $this->water->public_id)
            ->assertSee('Encaisser '.basketMoney(15500))
            ->call('toggleGift')
            ->assertSet('gift', false)
            ->assertSet('error', 'Une vente offerte ne contient que des formules : retirez les produits.')
            ->call('removeProduct', $this->water->public_id)
            ->call('toggleGift')
            ->assertSet('gift', true)
            // Une vente offerte ne prend pas de produit.
            ->call('addProduct', $this->water->public_id)
            ->assertSet('basket', [])
            ->assertSet('scanMessage', 'Une vente offerte ne contient que des formules : retirez les produits.');
    });

    it('montre le client de passage sur la vente, le reçu et la liste', function (): void {
        $sale = basketSell($this, [new SaleProductInput($this->water->public_id, 2)], 1000);

        $this->actingAs($this->cashier)->get(route('sales.show', $sale->public_id))->assertOk()
            ->assertSee('Client de passage')
            ->assertSee('Eau minérale 50 cl')
            ->assertSee('2 × '.basketMoney(500));
        $this->actingAs($this->cashier)->get(route('sales.receipt', $sale->public_id))->assertOk()
            ->assertSee('Client de passage')
            ->assertSee('2 × '.basketMoney(500));
        Livewire::actingAs($this->cashier)->test(SaleList::class)->assertSee('Client de passage')->assertSee('CAL-000001');
    });
});
