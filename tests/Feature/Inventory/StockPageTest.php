<?php

declare(strict_types=1);

use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Inventory\Actions\ReceiveStock;
use App\Modules\Inventory\Actions\SaveProduct;
use App\Modules\Inventory\Data\ProductInput;
use App\Modules\Inventory\Data\ReceiptInput;
use App\Modules\Inventory\Enums\ProductCategory;
use App\Modules\Inventory\Livewire\StockPage;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\StockCount;
use App\Modules\Inventory\Queries\StockLevels;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Support\Branches\BranchContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    Mail::fake();
    useLicence(['max_branches' => 2]);
    CarbonImmutable::setTestNow('2026-12-16 09:00:00');
    $this->cal = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'))->id;
    $this->fid = app(CreateBranch::class)->handle(new NewBranch('FID', 'Club Démo Fidjrossè', 'Africa/Porto-Novo'))->id;
    $this->owner = app(InviteStaff::class)->handle(new NewStaff('Propriétaire Démo', 'owner@example.test', Role::Owner));
    $this->manager = app(InviteStaff::class)->handle(new NewStaff('Rachid Démo', 'gerant@example.test', Role::Manager, $this->cal));
    $this->desk = app(InviteStaff::class)->handle(new NewStaff('Aïcha Démo', 'accueil@example.test', Role::Reception, $this->cal));
    $this->water = app(SaveProduct::class)->handle(new ProductInput('Eau minérale 50 cl', ProductCategory::Drink, '300', 12));
    $this->bar = app(SaveProduct::class)->handle(new ProductInput('Barre protéinée', ProductCategory::Supplement, '1000', 6));
    app(ReceiveStock::class)->handle(new ReceiptInput($this->cal, $this->water->public_id, 34, '175'));
    app(ReceiveStock::class)->handle(new ReceiptInput($this->cal, $this->bar->public_id, 4, '650'));
    app(ReceiveStock::class)->handle(new ReceiptInput($this->fid, $this->bar->public_id, 50, '650'));
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
    app(BranchContext::class)->set(null);
});

it('montre au gérant le stock de sa salle, ce qui est bas en tête, sans les gestes de la direction', function (): void {
    app(BranchContext::class)->set($this->cal);
    Livewire::actingAs($this->manager)->test(StockPage::class, ['branch' => $this->fid])
        ->assertSet('branch', $this->cal)
        ->assertSeeHtmlInOrder(['Produits et stock', 'Club Démo Calavi', '2 produits', 'Barre protéinée : plus que 4', 'Saisir la réception', 'Eau minérale 50 cl', 'PRD-0001', 'Barre protéinée'])
        ->assertSee('Inventaire')
        ->assertDontSee('Nouveau produit')
        ->assertSee('Prix, photos et nouvelles fiches sont tenus par la direction.');
});

it('refuse l\'écran à l\'accueil', function (): void {
    app(BranchContext::class)->set($this->cal);
    Livewire::actingAs($this->desk)->test(StockPage::class)->assertForbidden();
});

it('entre une réception avec le coût repris de la dernière livraison', function (): void {
    app(BranchContext::class)->set($this->cal);
    Livewire::actingAs($this->manager)->test(StockPage::class)
        ->call('openReceive', $this->bar->public_id)
        ->assertSet('receiveCost', '650')
        ->assertSee('Réception de marchandise')
        ->set('receiveQty', '24')
        ->set('receiveCost', '620')
        ->assertSeeHtmlInOrder(['Stock', '4 → 28', 'Marge à ce coût', '38 %', 'Entrer 24 en stock'])
        ->call('receive')
        ->assertHasNoErrors()
        ->assertSet('drawer', '')
        ->assertSee('Réception enregistrée : +24 Barre protéinée. En stock : 28.');

    expect(app(StockLevels::class)->of($this->cal, $this->bar->id))->toBe(28);
});

it('fait l\'inventaire : « Juste », un écart demande son motif, les vides ne bougent pas', function (): void {
    app(BranchContext::class)->set($this->cal);
    $page = Livewire::actingAs($this->manager)->test(StockPage::class)
        ->call('startCount')
        ->assertSet('counting', true)
        ->assertSee('Inventaire en cours')
        ->call('confirmExpected', $this->bar->public_id)
        ->assertSet('counted.'.$this->bar->public_id, '4')
        ->set('counted.'.$this->water->public_id, '31')
        ->assertSeeHtmlInOrder(['2 produits comptés', '· 1 écart', '· 1 motif à choisir'])
        // En trop : pas de motif à choisir, et la réception oubliée est proposée.
        ->set('counted.'.$this->bar->public_id, '6')
        ->assertSeeHtmlInOrder(['+2', 'En trop : noté comme erreur de comptage.', 'Réception oubliée ?'])
        ->assertSeeHtmlInOrder(['2 produits comptés', '· 2 écarts', '· 1 motif à choisir'])
        ->set('counted.'.$this->bar->public_id, '4')
        ->call('validateCount')
        ->assertHasErrors('reasons.'.$this->water->public_id);
    expect(StockCount::query()->count())->toBe(0);

    $page->call('pickReason', $this->water->public_id, 'breakage')
        ->call('validateCount')
        ->assertSet('counting', false)
        ->assertSee('Inventaire validé : 2 produits comptés. 1 écart noté avec son motif.');

    expect(app(StockLevels::class)->in($this->cal))->toBe([$this->water->id => 31, $this->bar->id => 4]);
});

it('laisse la direction créer un produit avec sa photo, puis le retirer de la vente', function (): void {
    Storage::fake('local');
    Livewire::actingAs($this->owner)->test(StockPage::class)
        ->assertSet('branch', $this->cal)
        ->call('showBranch', $this->fid)
        ->assertSet('branch', $this->fid)
        ->assertSee('Nouveau produit')
        ->call('newProduct')
        ->set('pName', 'Shaker 600 ml')
        ->set('pCategory', 'accessory')
        ->set('pPrice', '2 500')
        ->set('pThreshold', '3')
        ->set('pBarcode', '3017620422003')
        ->set('pPhoto', UploadedFile::fake()->image('shaker.jpg', 400, 600))
        ->call('saveProduct')
        ->assertHasNoErrors()
        ->assertSee('Produit créé : Shaker 600 ml (PRD-0003).');

    $shaker = Product::query()->where('code', 'PRD-0003')->sole();
    expect($shaker->price_minor)->toBe(2500)
        ->and($shaker->barcode)->toBe('3017620422003')
        ->and($shaker->category)->toBe(ProductCategory::Accessory)
        ->and($shaker->photo_path)->not->toBeNull();
    Storage::disk('local')->assertExists((string) $shaker->photo_path);

    Livewire::actingAs($this->owner)->test(StockPage::class)
        ->call('editProduct', $shaker->public_id)
        ->assertSet('pPrice', '2500')
        ->set('pBarcode', $this->water->barcode ?? '')
        ->set('pPrice', '0')
        ->call('saveProduct')
        ->assertHasErrors('pPrice')
        ->call('archiveProduct', $shaker->public_id)
        ->assertSee('Produit retiré de la vente : Shaker 600 ml.')
        ->call('pick', 'archived')
        ->assertSee('Remettre en vente')
        ->call('restoreProduct', $shaker->public_id)
        ->assertSee('Produit remis en vente : Shaker 600 ml.');
});

it('raconte l\'historique d\'un produit dans un tiroir', function (): void {
    app(BranchContext::class)->set($this->cal);
    Livewire::actingAs($this->manager)->test(StockPage::class)
        ->call('openHistory', $this->water->public_id)
        ->assertSeeHtmlInOrder(['Eau minérale 50 cl', 'PRD-0001', 'en stock : 34', '+34', 'Réception', 'Après', '34']);
});

it('ouvre la page depuis le menu et sert la photo à l\'équipe seulement', function (): void {
    Storage::fake('local');
    $this->water->forceFill(['photo_path' => 'products/photos/x/eau.jpg'])->save();
    Storage::disk('local')->put('products/photos/x/eau.jpg', 'jpeg');

    $this->actingAs($this->manager)->get(route('inventory.photo', $this->water->public_id))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    $this->actingAs($this->owner)->get(route('inventory.index'))->assertOk()->assertSee('Produits et stock');
});
