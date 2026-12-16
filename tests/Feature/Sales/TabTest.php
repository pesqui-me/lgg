<?php

declare(strict_types=1);

use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Clients\Actions\IssueCardToken;
use App\Modules\Clients\Actions\MergeClients;
use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Inventory\Actions\ReceiveStock;
use App\Modules\Inventory\Actions\SaveProduct;
use App\Modules\Inventory\Data\ProductInput;
use App\Modules\Inventory\Data\ReceiptInput;
use App\Modules\Inventory\Enums\ProductCategory;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Queries\StockLevels;
use App\Modules\Notifications\Models\StaffNotification;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Sales\Actions\AddSalePayment;
use App\Modules\Sales\Actions\CancelTab;
use App\Modules\Sales\Actions\PayTab;
use App\Modules\Sales\Actions\PutOnTab;
use App\Modules\Sales\Actions\RecordSale;
use App\Modules\Sales\Actions\RemoveTabLine;
use App\Modules\Sales\Actions\SaveTabRule;
use App\Modules\Sales\Actions\SendTabReminders;
use App\Modules\Sales\Data\NewSale;
use App\Modules\Sales\Data\PaymentInput;
use App\Modules\Sales\Data\SaleLineInput;
use App\Modules\Sales\Data\SaleProductInput;
use App\Modules\Sales\Enums\PaymentMethod;
use App\Modules\Sales\Enums\RefundReason;
use App\Modules\Sales\Enums\SaleStatus;
use App\Modules\Sales\Exceptions\SaleRefused;
use App\Modules\Sales\Journal\SalesAlerts;
use App\Modules\Sales\Journal\SalesJournal;
use App\Modules\Sales\Livewire\SaleDesk;
use App\Modules\Sales\Livewire\SaleShow;
use App\Modules\Sales\Livewire\SalesSettings;
use App\Modules\Sales\Livewire\TabBoard;
use App\Modules\Sales\Mail\SaleReceiptMail;
use App\Modules\Sales\Mail\TabMail;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Models\SaleLine;
use App\Modules\Sales\Models\SaleTab;
use App\Modules\Sales\Models\SaleTabPayment;
use App\Modules\Sales\Queries\SaleHistory;
use App\Modules\Sales\Queries\TabRules;
use App\Modules\Sales\Queries\Tabs;
use App\Modules\Sales\Queries\TabStatement;
use App\Support\Branches\BranchContext;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    Mail::fake();
    useLicence(['max_branches' => 2]);
    // Mardi 15 décembre, 9 h 42 à Calavi.
    CarbonImmutable::setTestNow('2026-12-15 08:42:00');
    $this->branch = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'));
    $this->other = app(CreateBranch::class)->handle(new NewBranch('FID', 'Club Démo Fidjrossè', 'Africa/Porto-Novo'));
    $this->monthly = offerOnSale('Mensuel musculation', OfferKind::Membership, [$this->branch->id => '17500'], 1, DurationUnit::Month);
    $this->person = app(RegisterClient::class)->handle(new ClientInput('Fafa', 'Démo', '+229 01 97 00 02 31', 'fafa@example.test'));
    $this->quiet = app(RegisterClient::class)->handle(new ClientInput('Sènan', 'Démo', '+229 01 97 00 02 32'));
    $this->water = app(SaveProduct::class)->handle(new ProductInput('Eau minérale 50 cl', ProductCategory::Drink, '300', 2));
    $this->bar = app(SaveProduct::class)->handle(new ProductInput('Barre protéinée', ProductCategory::Supplement, '1000', 2));
    $this->shaker = app(SaveProduct::class)->handle(new ProductInput('Shaker 600 ml', ProductCategory::Accessory, '2500', 1));
    foreach ([[$this->water, 10], [$this->bar, 5], [$this->shaker, 3]] as [$product, $quantity]) {
        app(ReceiveStock::class)->handle(new ReceiptInput($this->branch->id, $product->public_id, $quantity, '100'));
    }
    $this->manager = app(InviteStaff::class)->handle(new NewStaff('Rachid Démo', 'gerant@example.test', Role::Manager, $this->branch->id));
    $this->reception = app(InviteStaff::class)->handle(new NewStaff('Aïcha Démo', 'accueil@example.test', Role::Reception, $this->branch->id));
    $this->director = app(InviteStaff::class)->handle(new NewStaff('Direction Démo', 'direction@example.test', Role::Director));
    openDrawer($this->manager->id, $this->branch->id);
    openDrawer($this->reception->id, $this->branch->id);
    app(BranchContext::class)->set($this->branch->id);
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

/**
 * Des produits sur l'ardoise du client, comme à la caisse.
 *
 * @param  array<string, int>  $products  identifiant public → quantité
 */
function onTab(object $test, array $products, ?int $personId = null): Sale
{
    $items = [];
    foreach ($products as $publicId => $quantity) {
        $items[] = new SaleProductInput($publicId, $quantity);
    }

    return app(PutOnTab::class)->handle(new NewSale($personId ?? $test->person->id, $test->branch->id, [], [], products: $items), $test->reception->id);
}

function openTab(object $test, ?int $personId = null): ?SaleTab
{
    return app(Tabs::class)->open($personId ?? $test->person->id, $test->branch->id);
}

function tabStock(object $test, Product $product): int
{
    return app(StockLevels::class)->in($test->branch->id, [$product->id])[$product->id] ?? 0;
}

function tabMoney(int $amount): string
{
    return Money::of($amount, 'XOF')->format('fr');
}

function tabLine(Sale $sale, string $label): SaleLine
{
    return $sale->lines()->get()->firstOrFail(fn (SaleLine $l): bool => $l->label === $label);
}

describe('mettre sur l\'ardoise', function (): void {
    it('ouvre l\'ardoise du client au premier produit : une vente non payée, le stock sort tout de suite', function (): void {
        $sale = onTab($this, [$this->water->public_id => 2, $this->bar->public_id => 1]);

        $tab = openTab($this);
        expect($sale->tab_id)->toBe($tab?->id)
            ->and($sale->total_minor)->toBe(1600)
            ->and($sale->fresh()?->load('payments', 'refunds')->status())->toBe(SaleStatus::Unpaid)
            ->and($tab?->due()->amountMinor)->toBe(1600)
            ->and(tabStock($this, $this->water))->toBe(8)
            ->and(tabStock($this, $this->bar))->toBe(4);

        // Le lendemain, un shaker : même ardoise.
        CarbonImmutable::setTestNow('2026-12-16 09:00:00');
        $next = onTab($this, [$this->shaker->public_id => 1]);
        expect($next->tab_id)->toBe($tab?->id)
            ->and(openTab($this)?->due()->amountMinor)->toBe(4100)
            ->and(SaleTab::query()->count())->toBe(1);
        // Pas de reçu de vente par e-mail : c'est le relevé de l'ardoise qui part au règlement.
        Mail::assertNotSent(SaleReceiptMail::class);
    });

    it('refuse les formules, le client de passage, et une salle où l\'ardoise est coupée', function (): void {
        $refused = function (Closure $put, string $error): void {
            try {
                $put();
                $this->fail('refus attendu');
            } catch (SaleRefused $e) {
                expect($e->getMessage())->toBe(__('sales::sales.errors.'.$error));
            }
        };
        $refused(fn () => app(PutOnTab::class)->handle(new NewSale($this->person->id, $this->branch->id, [new SaleLineInput($this->monthly->public_id, CarbonImmutable::parse('2026-12-15'))], [], products: [new SaleProductInput($this->water->public_id, 1)])), 'tab_products_only');
        $refused(fn () => app(PutOnTab::class)->handle(new NewSale(null, $this->branch->id, [], [], products: [new SaleProductInput($this->water->public_id, 1)])), 'tab_needs_client');
        // Même sans passer par PutOnTab : une vente d'ardoise ne porte ni formule ni paiement.
        $tab = SaleTab::query()->create(['branch_id' => $this->branch->id, 'person_id' => $this->person->id, 'currency' => 'XOF']);
        $refused(fn () => app(RecordSale::class)->handle(new NewSale($this->person->id, $this->branch->id, [], [new PaymentInput(PaymentMethod::Cash, 300)], products: [new SaleProductInput($this->water->public_id, 1)], tabId: $tab->id)), 'tab_products_only');

        app(SaveTabRule::class)->handle($this->branch->id, 'enabled', false, $this->director->id);
        $refused(fn () => onTab($this, [$this->water->public_id => 1]), 'tab_disabled');
        expect(Sale::query()->count())->toBe(0)
            ->and(tabStock($this, $this->water))->toBe(10);
    });

    it('refuse au-delà du plafond, n\'écrit rien, et prévient le gérant une fois par jour', function (): void {
        onTab($this, [$this->bar->public_id => 9]);

        $over = fn () => onTab($this, [$this->bar->public_id => 2]);
        expect($over)->toThrow(SaleRefused::class, __('sales::sales.errors.tab_over_limit', ['limit' => tabMoney(10000), 'left' => tabMoney(1000)]));
        expect($over)->toThrow(SaleRefused::class);

        $alerts = fn (): array => StaffNotification::query()->where('rule_code', 'sales.tab_limit_reached.manager')->pluck('staff_id')->map(intval(...))->all();
        expect(Sale::query()->count())->toBe(1)
            ->and(openTab($this)?->due()->amountMinor)->toBe(9000)
            ->and(tabStock($this, $this->bar))->toBe(-4)
            ->and($alerts())->toBe([$this->manager->id]);

        // Le lendemain, un nouveau refus prévient à nouveau.
        CarbonImmutable::setTestNow('2026-12-16 09:00:00');
        expect($over)->toThrow(SaleRefused::class)
            ->and($alerts())->toBe([$this->manager->id, $this->manager->id]);
        // Juste au plafond : c'est accepté.
        expect(onTab($this, [$this->bar->public_id => 1])->total_minor)->toBe(1000)
            ->and(openTab($this)?->due()->amountMinor)->toBe(10000);
    });
});

describe('régler l\'ardoise', function (): void {
    it('répartit le règlement sur les ventes, la plus ancienne d\'abord, puis une nouvelle ardoise s\'ouvre', function (): void {
        $first = onTab($this, [$this->water->public_id => 2, $this->bar->public_id => 1]);
        $second = onTab($this, [$this->shaker->public_id => 1]);
        $tab = openTab($this);

        $row = app(PayTab::class)->handle($tab, new PaymentInput(PaymentMethod::Cash, 2000), $this->reception->id);

        $first = $first->fresh()?->load('payments', 'refunds');
        $second = $second->fresh()?->load('payments', 'refunds');
        expect($row->amount_minor)->toBe(2000)
            ->and($row->parts()->pluck('amount_minor')->all())->toBe([1600, 400])
            ->and($first?->status())->toBe(SaleStatus::Paid)
            ->and($second?->status())->toBe(SaleStatus::Partial)
            ->and($second?->payments->first()?->tab_payment_id)->toBe($row->id)
            ->and(openTab($this)?->due()->amountMinor)->toBe(2100);

        app(PayTab::class)->handle(openTab($this), new PaymentInput(PaymentMethod::MobileMoney, 2100, 'MM-4471'), $this->reception->id);
        expect(openTab($this))->toBeNull()
            ->and(SaleTabPayment::query()->latest('id')->first()?->reference)->toBe('MM-4471');

        $new = onTab($this, [$this->water->public_id => 1]);
        expect($new->tab_id)->not->toBe($tab?->id)
            ->and(SaleTab::query()->count())->toBe(2);
    });

    it('refuse un montant nul, le paiement en ligne, plus que le dû, et une ardoise soldée', function (): void {
        onTab($this, [$this->bar->public_id => 1]);
        $pay = fn (PaymentMethod $method, int $amount) => fn () => app(PayTab::class)->handle(SaleTab::query()->firstOrFail(), new PaymentInput($method, $amount), $this->reception->id);

        expect($pay(PaymentMethod::Cash, 0))->toThrow(SaleRefused::class, __('sales::sales.errors.payment_invalid'))
            ->and($pay(PaymentMethod::Online, 500))->toThrow(SaleRefused::class, __('sales::sales.errors.payment_invalid'))
            ->and($pay(PaymentMethod::Cash, 1500))->toThrow(SaleRefused::class, __('sales::sales.errors.tab_overpaid', ['due' => tabMoney(1000)]));
        $pay(PaymentMethod::Cash, 1000)();
        expect($pay(PaymentMethod::Cash, 100))->toThrow(SaleRefused::class, __('sales::sales.errors.tab_settled'));
    });

    it('ne laisse pas encaisser une vente d\'ardoise ailleurs que sur l\'ardoise', function (): void {
        $sale = onTab($this, [$this->bar->public_id => 1]);

        expect(fn () => app(AddSalePayment::class)->handle($sale, new PaymentInput(PaymentMethod::Cash, 1000)))
            ->toThrow(SaleRefused::class, __('sales::sales.errors.tab_pay_on_tab'));
    });

    it('envoie au client le relevé par e-mail après chaque règlement', function (): void {
        onTab($this, [$this->water->public_id => 2, $this->bar->public_id => 1]);

        app(PayTab::class)->handle(openTab($this), new PaymentInput(PaymentMethod::Cash, 1000), $this->reception->id);
        Mail::assertSent(TabMail::class, fn (TabMail $m): bool => $m->hasTo('fafa@example.test') && $m->kind === 'paid'
            && $m->paid === tabMoney(1000) && $m->due === tabMoney(600)
            && $m->envelope()->subject === 'NOGYM · '.tabMoney(1000).' réglés sur votre ardoise');

        app(PayTab::class)->handle(openTab($this), new PaymentInput(PaymentMethod::Cash, 600), $this->reception->id);
        Mail::assertSent(TabMail::class, fn (TabMail $m): bool => $m->envelope()->subject === 'NOGYM · votre ardoise est soldée'
            && $m->statement->stamp === 'SOLDÉE');
        Mail::assertSent(TabMail::class, 2);
    });
});

describe('retirer une ligne, annuler l\'ardoise', function (): void {
    it('retire une ligne non payée avec un motif : elle revient en stock et sort de l\'ardoise', function (): void {
        $sale = onTab($this, [$this->water->public_id => 2, $this->bar->public_id => 1]);
        $tab = openTab($this);
        // 700 F réglés : la barre (1 000 F) n'est plus entièrement due, l'eau (600 F) oui.
        app(PayTab::class)->handle($tab, new PaymentInput(PaymentMethod::Cash, 700), $this->reception->id);

        expect(fn () => app(RemoveTabLine::class)->handle(openTab($this), tabLine($sale, 'Barre protéinée')->id, RefundReason::Returned, $this->reception->id))
            ->toThrow(SaleRefused::class, __('sales::sales.errors.tab_line_paid'))
            ->and(fn () => app(RemoveTabLine::class)->handle(openTab($this), tabLine($sale, 'Eau minérale 50 cl')->id, RefundReason::WrittenOff, $this->reception->id))
            ->toThrow(SaleRefused::class, __('sales::sales.errors.refund_why_required'));

        $refund = app(RemoveTabLine::class)->handle(openTab($this), tabLine($sale, 'Eau minérale 50 cl')->id, RefundReason::NotTaken, $this->reception->id);

        expect($refund->isTabRemoval())->toBeTrue()
            ->and($refund->value_minor)->toBe(600)
            ->and($refund->amount_minor)->toBe(0)
            ->and(tabStock($this, $this->water))->toBe(10)
            ->and(openTab($this)?->due()->amountMinor)->toBe(300);
        $history = collect(app(SaleHistory::class)->for($sale->fresh(), 'Africa/Porto-Novo', 'fr'))->pluck('text')->all();
        expect($history)->toContain('Mise sur l\'ardoise par Aïcha Démo.')
            ->toContain('Réglé '.tabMoney(700).' en espèces sur l\'ardoise, reçu par Aïcha Démo.')
            ->toContain('Retiré de l\'ardoise par Aïcha Démo : 2 × Eau minérale 50 cl (remis en stock). Motif : Pas pris finalement.');
    });

    it('laisse le seul gérant annuler toute l\'ardoise : erreur, produits rendus, ou abandon', function (): void {
        $first = onTab($this, [$this->water->public_id => 2]);
        $second = onTab($this, [$this->shaker->public_id => 1]);

        expect(fn () => app(CancelTab::class)->handle(openTab($this), RefundReason::Mistake, $this->reception->id))
            ->toThrow(SaleRefused::class, __('sales::sales.errors.tab_cancel_manager'));

        expect(app(CancelTab::class)->handle(openTab($this), RefundReason::Returned, $this->manager->id))->toBe(2)
            ->and(openTab($this))->toBeNull()
            ->and($first->fresh()?->load('payments', 'refunds')->status())->toBe(SaleStatus::Cancelled)
            ->and($second->fresh()?->load('payments', 'refunds')->status())->toBe(SaleStatus::Cancelled)
            ->and(tabStock($this, $this->water))->toBe(10)
            ->and(tabStock($this, $this->shaker))->toBe(3);
    });

    it('abandonne le reste d\'une ardoise réglée en partie, sans rien remettre en stock', function (): void {
        $first = onTab($this, [$this->water->public_id => 2]);
        $second = onTab($this, [$this->shaker->public_id => 1]);
        app(PayTab::class)->handle(openTab($this), new PaymentInput(PaymentMethod::Cash, 1000), $this->reception->id);

        expect(fn () => app(CancelTab::class)->handle(openTab($this), RefundReason::Mistake, $this->manager->id))
            ->toThrow(SaleRefused::class, __('sales::sales.errors.tab_cancel_paid'));

        expect(app(CancelTab::class)->handle(openTab($this), RefundReason::WrittenOff, $this->manager->id))->toBe(1)
            ->and(openTab($this))->toBeNull()
            ->and($first->fresh()?->load('payments', 'refunds')->status())->toBe(SaleStatus::Paid)
            ->and($second->fresh()?->load('payments', 'refunds')->status())->toBe(SaleStatus::WrittenOff)
            ->and(tabStock($this, $this->shaker))->toBe(2);
        expect(collect(app(SaleHistory::class)->for($second->fresh(), 'Africa/Porto-Novo', 'fr'))->pluck('text')->all())
            ->toContain('Ardoise abandonnée par Rachid Démo : '.tabMoney(2100).' ne seront pas payés. Motif : Ne sera pas payée.');
    });
});

describe('le rappel au client', function (): void {
    it('part par e-mail après 7 jours, entre 8 h et 20 h, puis tous les 7 jours, jamais sans e-mail', function (): void {
        onTab($this, [$this->bar->public_id => 1]);
        onTab($this, [$this->water->public_id => 1], $this->quiet->id);
        $remind = fn (string $at): int => app(SendTabReminders::class)->handle(CarbonImmutable::parse($at));

        expect($remind('2026-12-21 09:00:00'))->toBe(0)
            // 7 h 30 à Calavi : trop tôt.
            ->and($remind('2026-12-22 06:30:00'))->toBe(0)
            ->and($remind('2026-12-22 09:00:00'))->toBe(1)
            ->and($remind('2026-12-22 15:00:00'))->toBe(0)
            ->and($remind('2026-12-28 09:00:00'))->toBe(0)
            ->and($remind('2026-12-29 09:00:00'))->toBe(1)
            // 20 h 30 à Calavi : trop tard.
            ->and($remind('2027-01-05 19:30:00'))->toBe(0);
        Mail::assertSent(TabMail::class, fn (TabMail $m): bool => $m->hasTo('fafa@example.test') && $m->kind === 'reminder'
            && $m->envelope()->subject === 'NOGYM · votre ardoise : '.tabMoney(1000).' à régler');
        Mail::assertSent(TabMail::class, 2);
        expect(openTab($this, $this->quiet->id)?->reminded_at)->toBeNull();
        // Le gérant sait qu'un rappel est parti, à chaque fois ; rien pour le client sans e-mail.
        $told = StaffNotification::query()->where('rule_code', 'sales.tab_reminded.manager')->get();
        expect($told->pluck('staff_id')->map(intval(...))->all())->toBe([$this->manager->id, $this->manager->id])
            ->and($told->first()?->data)->toMatchArray(['due_minor' => 1000, 'days' => 7]);
    });

    it('suit le délai de la salle et passe par la commande planifiée', function (): void {
        onTab($this, [$this->bar->public_id => 1]);
        app(SaveTabRule::class)->handle($this->branch->id, 'remind', 3, $this->director->id);

        CarbonImmutable::setTestNow('2026-12-18 09:00:00');
        $this->artisan('sales:remind-tabs')->assertSuccessful();

        Mail::assertSent(TabMail::class, 1);
        expect(openTab($this)?->reminded_at?->toDateTimeString())->toBe('2026-12-18 09:00:00');
    });
});

describe('les réglages de l\'ardoise', function (): void {
    it('se règlent pour toutes les salles, puis une salle peut faire autrement', function (): void {
        $rules = app(TabRules::class);
        $save = app(SaveTabRule::class);
        expect($rules->effective($this->branch->id))->toBe(['enabled' => true, 'limit' => 10000, 'remind' => 7]);

        $save->handle(null, 'limit', 20000, $this->director->id);
        $save->handle($this->branch->id, 'remind', 14, $this->director->id);
        $save->handle($this->other->id, 'enabled', false, $this->director->id);
        expect($rules->effective($this->branch->id))->toBe(['enabled' => true, 'limit' => 20000, 'remind' => 14])
            ->and($rules->effective($this->other->id))->toBe(['enabled' => false, 'limit' => 20000, 'remind' => 7])
            ->and(fn () => $save->handle($this->branch->id, 'remind', 0, $this->director->id))->toThrow(SaleRefused::class, __('sales::sales.errors.tab_rule_invalid'))
            ->and(fn () => $save->handle($this->branch->id, 'limit', -5, $this->director->id))->toThrow(SaleRefused::class);

        $save->forget($this->branch->id, $this->director->id);
        expect($rules->effective($this->branch->id)['remind'])->toBe(7);
    });

    it('s\'affichent dans Réglages › Caisse pour la direction', function (): void {
        Livewire::actingAs($this->director)->test(SalesSettings::class)
            ->assertSee('Ardoise')
            ->assertSee('Plafond par client')
            ->call('pickTabRule', 'limit', 20000)
            ->assertSet('notice', 'Enregistré')
            ->call('pick', $this->branch->id)
            ->call('switchTab')
            ->assertSee('Le bouton « Produits sur l\'ardoise » disparaît de la caisse.')
            ->assertDontSee('Plafond par client')
            ->assertSee('Reprendre les réglages de toutes les salles')
            ->call('forget')
            ->assertSee('Plafond par client');

        expect(app(TabRules::class)->limit($this->branch->id, 'XOF')->amountMinor)->toBe(20000)
            ->and(app(TabRules::class)->enabled($this->branch->id))->toBeTrue();
    });
});

describe('l\'écran Ardoises', function (): void {
    it('montre les ardoises ouvertes et laisse l\'accueil ajouter, régler et retirer', function (): void {
        onTab($this, [$this->water->public_id => 2]);
        $tab = openTab($this);

        $board = Livewire::actingAs($this->reception)->test(TabBoard::class)
            ->assertSee('1 ouverte')
            ->assertSee('Fafa Démo')
            ->call('select', $tab?->public_id)
            ->assertSee('Ce que Fafa a pris')
            ->assertSee(tabMoney(600))
            ->call('toAdd')
            ->call('addProduct', $this->bar->public_id)
            ->call('addProduct', $this->bar->public_id)
            ->call('confirmAdd')
            ->assertSet('done', tabMoney(2000).' ajoutés à l\'ardoise.');
        expect(openTab($this)?->due()->amountMinor)->toBe(2600)
            ->and(tabStock($this, $this->bar))->toBe(3);

        $line = Sale::query()->latest('id')->firstOrFail()->lines()->firstOrFail();
        $board->call('ask', $line->id)
            ->assertSee('Pourquoi ?')
            ->call('removeLine', $line->id, RefundReason::Mistake->value)
            ->assertSet('done', 'Ligne retirée : '.tabMoney(2000).' en moins sur l\'ardoise.');
        expect(openTab($this)?->due()->amountMinor)->toBe(600)
            ->and(tabStock($this, $this->bar))->toBe(5);

        $board->call('toPay')
            ->call('pickPart', 'other')
            ->set('other', '400')
            ->call('pickMethod', 'cash')
            ->set('given', '1000')
            ->assertSee('Monnaie à rendre')
            ->assertSee(tabMoney(600))
            ->call('pay')
            ->assertSet('done', tabMoney(400).' encaissés. Il reste '.tabMoney(200).' sur l\'ardoise.');
        expect(openTab($this)?->due()->amountMinor)->toBe(200);

        // L'accueil n'annule pas toute l'ardoise.
        $board->call('toCancel')->assertForbidden();
    });

    it('refuse sur place un produit au-delà du plafond, et le gérant annule', function (): void {
        onTab($this, [$this->bar->public_id => 9]);
        $tab = openTab($this);

        Livewire::actingAs($this->reception)->test(TabBoard::class, ['selected' => $tab?->public_id])
            ->call('toAdd')
            ->call('addProduct', $this->shaker->public_id)
            ->assertSee('Plafond de '.tabMoney(10000).' dépassé')
            ->assertSet('adding', []);
        expect(StaffNotification::query()->where('rule_code', 'sales.tab_limit_reached.manager')->count())->toBe(1);

        Livewire::actingAs($this->manager)->test(TabBoard::class, ['selected' => $tab?->public_id])
            ->call('toCancel')
            ->call('pickCancelWhy', RefundReason::WrittenOff->value)
            ->assertSee('rien ne revient en stock')
            ->call('cancelTab')
            ->assertSet('done', 'Ardoise annulée : '.tabMoney(9000).' ne seront plus réclamés.');
        expect(openTab($this))->toBeNull();
    });

    it('n\'est pas pour les coachs, et ne montre pas l\'ardoise d\'une autre salle', function (): void {
        onTab($this, [$this->water->public_id => 1]);
        $coach = app(InviteStaff::class)->handle(new NewStaff('Koffi Coach', 'coach@example.test', Role::Coach, $this->branch->id));
        $this->actingAs($coach)->get(route('tabs.index'))->assertForbidden();
        $this->actingAs($this->reception)->get(route('tabs.index'))->assertOk()->assertSee('Ardoises');

        $elsewhere = app(InviteStaff::class)->handle(new NewStaff('Bio Démo', 'fid@example.test', Role::Reception, $this->other->id));
        app(BranchContext::class)->set($this->other->id);
        Livewire::actingAs($elsewhere)->test(TabBoard::class, ['selected' => openTab($this)?->public_id ?? SaleTab::query()->withoutGlobalScope('branch')->value('public_id')])
            ->assertDontSee('Fafa Démo')
            ->assertSee('Aucune ardoise ouverte');
    });

    it('imprime le relevé et l\'ouvre en ligne par un lien signé', function (): void {
        onTab($this, [$this->water->public_id => 2]);
        $tab = openTab($this);

        $this->actingAs($this->reception)->get(route('tabs.statement', $tab?->public_id))->assertOk()->assertSee('RELEVÉ D\'ARDOISE')->assertSeeText('Scannez pour suivre votre ardoise en ligne.');
        $this->get(app(TabStatement::class)->link($tab))->assertOk()->assertSee('Eau minérale 50 cl')->assertSee(tabMoney(600));
        $this->get(route('tabs.public', $tab?->public_id))->assertForbidden();
    });
});

describe('à la caisse', function (): void {
    it('met les produits d\'un client connu sur son ardoise', function (): void {
        onTab($this, [$this->bar->public_id => 1]);

        $desk = Livewire::actingAs($this->reception)->test(SaleDesk::class, ['clientRef' => $this->person->code])
            ->assertSee('ardoise '.tabMoney(1000).' sur '.tabMoney(10000))
            ->call('addProduct', $this->water->public_id)
            ->assertSee('Produits sur l\'ardoise')
            ->call('putOnTab')
            ->assertSet('error', '')
            ->assertSee('Sur l\'ardoise de Fafa Démo')
            ->assertSee('À régler : '.tabMoney(1300).' sur '.tabMoney(10000));

        $sale = Sale::query()->where('public_id', $desk->get('sold'))->firstOrFail();
        expect($sale->tab_id)->toBe(openTab($this)?->id)
            ->and(openTab($this)?->due()->amountMinor)->toBe(1300);
    });

    it('ne propose pas l\'ardoise avec une formule ni pour un client de passage', function (): void {
        Livewire::actingAs($this->reception)->test(SaleDesk::class, ['clientRef' => $this->person->code])
            ->call('pickOffer', $this->monthly->offer->public_id)
            ->call('addProduct', $this->water->public_id)
            ->assertDontSee('Produits sur l\'ardoise')
            ->call('putOnTab')
            ->assertSet('error', __('sales::sales.errors.tab_products_only'))
            ->assertSet('sold', '');

        Livewire::actingAs($this->reception)->test(SaleDesk::class)
            ->call('passBy')
            ->call('addProduct', $this->water->public_id)
            ->assertDontSee('Produits sur l\'ardoise');
    });
});

describe('ailleurs dans NOGYM', function (): void {
    it('montre l\'ardoise sur la fiche, la vente et le journal', function (): void {
        $sale = onTab($this, [$this->water->public_id => 2]);
        app(PayTab::class)->handle(openTab($this), new PaymentInput(PaymentMethod::Cash, 300), $this->reception->id);

        $alerts = app(SalesAlerts::class)->alerts($this->person->id);
        expect($alerts)->toHaveCount(1)
            ->and($alerts[0]->title)->toBe('Ardoise : '.tabMoney(300).' à régler')
            ->and($alerts[0]->detail)->toBe('Ouverte aujourd\'hui')
            ->and($alerts[0]->actionUrl)->toBe(route('tabs.index', ['ardoise' => openTab($this)?->public_id]));

        $texts = collect(app(SalesJournal::class)->entries($this->person->id, 20))->pluck('text')->all();
        expect($texts)->toContain('Sur l\'ardoise : '.tabMoney(600).' · CAL-000001')
            ->toContain('Ardoise réglée : '.tabMoney(300).' en espèces');

        Livewire::actingAs($this->reception)->test(SaleShow::class, ['sale' => $sale->public_id])
            ->assertSee('Voir l\'ardoise')
            ->assertSee('Sur l\'ardoise de Fafa Démo')
            ->assertDontSee(__('sales::sales.show.collect'));
    });

    it('rappelle l\'ardoise en retard sur la fiche, avec ou sans e-mail', function (): void {
        onTab($this, [$this->water->public_id => 1], $this->quiet->id);
        CarbonImmutable::setTestNow('2026-12-23 09:00:00');

        $alert = app(SalesAlerts::class)->alerts($this->quiet->id)[0];
        expect($alert->tone)->toBe('warning')
            ->and($alert->detail)->toBe('Ouverte depuis 8 jours (mar. 15 déc.) · pas d\'e-mail pour le rappel');
    });

    it('montre « Mon ardoise » et « Mes reçus » sur le téléphone du client', function (): void {
        onTab($this, [$this->water->public_id => 2, $this->bar->public_id => 1]);
        app(PayTab::class)->handle(openTab($this), new PaymentInput(PaymentMethod::Cash, 1000), $this->reception->id);
        $token = app(IssueCardToken::class)->handle($this->person);

        $this->get(route('clients.card.phone', $token))->assertOk()
            ->assertSee('Mon ardoise')
            ->assertSee(tabMoney(600))
            ->assertSee('Ce que j\'ai pris')
            ->assertSee('Barre protéinée')
            ->assertSee('Mes reçus')
            ->assertSee('CAL-000001');
        // Sans ardoise ouverte : rien.
        $quietToken = app(IssueCardToken::class)->handle($this->quiet);
        $this->get(route('clients.card.phone', $quietToken))->assertOk()->assertDontSee('Mon ardoise');
    });

    it('passe les ventes et l\'ardoise sur la fiche gardée quand deux clients sont fusionnés', function (): void {
        $sale = onTab($this, [$this->water->public_id => 1], $this->quiet->id);

        app(MergeClients::class)->handle($this->person, $this->quiet, $this->manager->id);

        expect($sale->fresh()?->person_id)->toBe($this->person->id)
            ->and(openTab($this)?->due()->amountMinor)->toBe(300)
            ->and(openTab($this, $this->quiet->id))->toBeNull();
    });
});
