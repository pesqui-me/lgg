<?php

declare(strict_types=1);

use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Actions\SetStationPin;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Inventory\Actions\ReceiveStock;
use App\Modules\Inventory\Actions\SaveProduct;
use App\Modules\Inventory\Data\ProductInput;
use App\Modules\Inventory\Data\ReceiptInput;
use App\Modules\Inventory\Enums\ProductCategory;
use App\Modules\Notifications\Models\StaffNotification;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Actions\UpdateSetting;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Organization\Enums\SettingScope;
use App\Modules\Sales\Actions\CloseCashSession;
use App\Modules\Sales\Actions\OpenCashSession;
use App\Modules\Sales\Actions\RecordCashOut;
use App\Modules\Sales\Actions\RecordSale;
use App\Modules\Sales\Actions\RefundSaleLines;
use App\Modules\Sales\Actions\RemindOpenCashSessions;
use App\Modules\Sales\Data\CashCount;
use App\Modules\Sales\Data\CashOutInput;
use App\Modules\Sales\Data\NewSale;
use App\Modules\Sales\Data\PaymentInput;
use App\Modules\Sales\Data\RefundRequest;
use App\Modules\Sales\Data\SaleProductInput;
use App\Modules\Sales\Enums\CashGapReason;
use App\Modules\Sales\Enums\CashOutCategory;
use App\Modules\Sales\Enums\PaymentMethod;
use App\Modules\Sales\Enums\RefundReason;
use App\Modules\Sales\Exceptions\SaleRefused;
use App\Modules\Sales\Livewire\CashDrawerPage;
use App\Modules\Sales\Livewire\SaleDesk;
use App\Modules\Sales\Livewire\SaleShow;
use App\Modules\Sales\Models\CashClosing;
use App\Modules\Sales\Models\CashOut;
use App\Modules\Sales\Models\CashSession;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Models\SalePayment;
use App\Modules\Sales\Queries\CashDrawers;
use App\Support\Branches\BranchContext;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    Mail::fake();
    Storage::fake('local');
    useLicence(['max_branches' => 2]);
    // Mardi 15 décembre, 9 h 42 à Calavi.
    CarbonImmutable::setTestNow('2026-12-15 08:42:00');
    $this->branch = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'));
    $this->other = app(CreateBranch::class)->handle(new NewBranch('FID', 'Club Démo Fidjrossè', 'Africa/Porto-Novo'));
    $this->water = app(SaveProduct::class)->handle(new ProductInput('Eau minérale 50 cl', ProductCategory::Drink, '300', 2));
    app(ReceiveStock::class)->handle(new ReceiptInput($this->branch->id, $this->water->public_id, 50, '100'));
    $this->manager = app(InviteStaff::class)->handle(new NewStaff('Rachid Démo', 'gerant@example.test', Role::Manager, $this->branch->id));
    $this->reception = app(InviteStaff::class)->handle(new NewStaff('Aïcha Démo', 'accueil@example.test', Role::Reception, $this->branch->id));
    $this->desk2 = app(InviteStaff::class)->handle(new NewStaff('Bio Démo', 'accueil2@example.test', Role::Reception, $this->branch->id));
    $this->director = app(InviteStaff::class)->handle(new NewStaff('Direction Démo', 'direction@example.test', Role::Director));
    app(SetStationPin::class)->handle($this->manager, '2580');
    app(BranchContext::class)->set($this->branch->id);
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
    RateLimiter::clear('identity:approval-pin:'.test()->manager->id);
});

function cashMoney(int $amount): string
{
    return Money::of($amount, 'XOF')->format('fr');
}

/** Une vente de passage (des bouteilles d'eau à 300 F), payée par la personne qui vend. */
function cashSale(object $test, int $bottles, int $by, PaymentMethod $method = PaymentMethod::Cash): Sale
{
    return app(RecordSale::class)->handle(new NewSale(
        null,
        $test->branch->id,
        [],
        [new PaymentInput($method, 300 * $bottles)],
        products: [new SaleProductInput($test->water->public_id, $bottles)],
    ), $by);
}

/** @param  array<string, int>|null  $coins */
function cashClose(CashSession $session, int $counted, int $by, int $left = 0, ?int $handedTo = null, ?CashGapReason $why = null, ?array $coins = null, ?int $first = null): CashClosing
{
    return app(CloseCashSession::class)->handle($session, new CashCount(
        countedMinor: $counted,
        coins: $coins,
        leftMinor: $left,
        handedTo: $handedTo,
        gapReason: $why,
        firstCountedMinor: $first,
    ), $by);
}

/** @return list<int> */
function cashAlerted(string $rule): array
{
    return StaffNotification::query()->where('rule_code', $rule)->pluck('staff_id')->map(intval(...))->all();
}

describe('ouvrir la caisse', function (): void {
    it('ouvre avec le fond, propose ensuite le fond laissé, et prévient le gérant quand il diffère', function (): void {
        $open = app(OpenCashSession::class);
        $session = $open->handle($this->branch->id, null, $this->reception->id, 20000);

        expect($session->float_minor)->toBe(20000)
            ->and($session->proposed_minor)->toBeNull()
            // Une seule caisse ouverte à la fois : rouvrir rend la même.
            ->and($open->handle($this->branch->id, null, $this->reception->id, 5000)->id)->toBe($session->id)
            ->and(app(CashDrawers::class)->here($this->branch->id, $this->reception->id)?->id)->toBe($session->id)
            ->and(app(CashDrawers::class)->here($this->branch->id, $this->desk2->id))->toBeNull();

        cashClose($session, 20000, $this->reception->id, left: 15000, handedTo: $this->manager->id);
        expect(app(CashDrawers::class)->here($this->branch->id, $this->reception->id))->toBeNull();

        // Le lendemain matin, le même fond : rien à signaler.
        $same = $open->handle($this->branch->id, null, $this->reception->id, 15000);
        expect($same->proposed_minor)->toBe(15000)
            ->and(cashAlerted('sales.cash_float_differs.manager'))->toBe([]);
        cashClose($same, 15000, $this->reception->id, left: 15000);

        // Un fond différent est signalé au gérant.
        $less = $open->handle($this->branch->id, null, $this->reception->id, 10000);
        expect($less->proposed_minor)->toBe(15000)
            ->and(cashAlerted('sales.cash_float_differs.manager'))->toBe([$this->manager->id]);

        expect(fn () => $open->handle($this->branch->id, null, $this->desk2->id, -1))
            ->toThrow(SaleRefused::class, 'fond de caisse');
    });

    it('attache à la caisse les paiements de la personne qui l\'a ouverte, et calcule l\'attendu', function (): void {
        $session = openDrawer($this->reception->id, $this->branch->id, 20000);
        $cash = cashSale($this, 2, $this->reception->id);
        cashSale($this, 1, $this->reception->id, PaymentMethod::MobileMoney);
        $theirs = cashSale($this, 3, $this->desk2->id);

        expect(SalePayment::query()->where('sale_id', $cash->id)->value('cash_session_id'))->toBe($session->id)
            ->and(SalePayment::query()->where('sale_id', $theirs->id)->value('cash_session_id'))->toBeNull();

        // Une bouteille rendue en espèces sort du tiroir.
        $line = $cash->lines()->firstOrFail();
        app(RefundSaleLines::class)->handle($cash, new RefundRequest([$line->id => 1], RefundReason::Unhappy, '', PaymentMethod::Cash, approvedBy: $this->manager->id), $this->reception->id);
        app(RecordCashOut::class)->handle($session, new CashOutInput(1000, CashOutCategory::Transport, 'Zém pour la banque'), $this->reception->id);

        $summary = app(CashDrawers::class)->summary($session->fresh() ?? $session);
        expect($summary->cashIn->amountMinor)->toBe(600)
            ->and($summary->cashBack->amountMinor)->toBe(300)
            ->and($summary->outs->amountMinor)->toBe(1000)
            ->and($summary->sales)->toBe(2)
            ->and($summary->cashSales)->toBe(1)
            ->and($summary->refundCount)->toBe(1)
            ->and($summary->others['mobile_money']['amount']->amountMinor)->toBe(300)
            // 20 000 + 600 − 300 − 1 000
            ->and($summary->expected()->amountMinor)->toBe(19300);
    });
});

describe('les sorties d\'argent', function (): void {
    it('note une sortie avec son motif ; au-delà du seuil, un gérant l\'accorde', function (): void {
        $session = openDrawer($this->reception->id, $this->branch->id, 20000);
        $record = app(RecordCashOut::class);

        $out = $record->handle($session, new CashOutInput(1500, CashOutCategory::Transport, '  Zém pour la banque '), $this->reception->id);
        expect($out->reason)->toBe('Zém pour la banque')
            ->and($out->approved_by)->toBeNull()
            ->and($out->category)->toBe(CashOutCategory::Transport);

        expect(fn () => $record->handle($session, new CashOutInput(1500, CashOutCategory::Other, 'ab'), $this->reception->id))
            ->toThrow(SaleRefused::class, 'motif')
            ->and(fn () => $record->handle($session, new CashOutInput(0, CashOutCategory::Other, 'Rien du tout'), $this->reception->id))
            ->toThrow(SaleRefused::class, 'montant')
            // 7 000 F : au-delà de 5 000 F, le gérant accorde ; un collègue de l'accueil ne peut pas.
            ->and(fn () => $record->handle($session, new CashOutInput(7000, CashOutCategory::Supplies, 'Produit vitres'), $this->reception->id))
            ->toThrow(SaleRefused::class, 'gérant')
            ->and(fn () => $record->handle($session, new CashOutInput(7000, CashOutCategory::Supplies, 'Produit vitres', approvedBy: $this->desk2->id), $this->reception->id))
            ->toThrow(SaleRefused::class, 'gérant');

        expect($record->handle($session, new CashOutInput(7000, CashOutCategory::Supplies, 'Produit vitres', approvedBy: $this->manager->id), $this->reception->id)->approved_by)
            ->toBe($this->manager->id);
        // Une sortie accordée par le code du gérant : la direction la voit ; pas celle de 1 500 F.
        expect(cashAlerted('sales.cash_out_large.direction'))->toBe([$this->director->id])
            ->and(StaffNotification::query()->where('rule_code', 'sales.cash_out_large.direction')->sole()->data)
            ->toMatchArray(['staff' => 'Aïcha Démo', 'approver' => 'Rachid Démo', 'amount_minor' => 7000, 'reason' => 'Produit vitres']);

        // Le gérant s'accorde lui-même ses sorties.
        $his = openDrawer($this->manager->id, $this->branch->id, 10000);
        expect($record->handle($his, new CashOutInput(8000, CashOutCategory::StaffAdvance, 'Avance sur salaire'), $this->manager->id)->approved_by)
            ->toBe($this->manager->id);

        // Rien ne sort d'une caisse fermée.
        cashClose($his, 2000, $this->manager->id, left: 2000);
        expect(fn () => $record->handle($his, new CashOutInput(500, CashOutCategory::Other, 'Après fermeture'), $this->manager->id))
            ->toThrow(SaleRefused::class, 'fermée');
    });

    it('réduit la photo du justificatif et ne la montre qu\'à qui l\'a prise et au gérant', function (): void {
        $session = openDrawer($this->reception->id, $this->branch->id, 20000);
        $photo = UploadedFile::fake()->image('ticket.jpg', 2400, 1800);
        $out = app(RecordCashOut::class)->handle($session, new CashOutInput(2500, CashOutCategory::SmallPurchase, 'Ampoules', photo: (string) $photo->get()), $this->reception->id);

        expect($out->photo_path)->toStartWith('cash/outs/'.$session->public_id.'/');
        $stored = (string) Storage::disk('local')->get((string) $out->photo_path);
        $size = getimagesizefromstring($stored);
        expect($size)->not->toBeFalse()
            ->and($size[0] ?? 0)->toBe(1600)
            ->and($size['mime'] ?? '')->toBe('image/jpeg');

        $url = route('drawer.out_photo', ['out' => $out->public_id]);
        $this->actingAs($this->reception)->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->actingAs($this->manager)->get($url)->assertOk();
        $this->actingAs($this->desk2)->get($url)->assertForbidden();
    });

    it('à l\'écran : la sortie au-delà du seuil demande le code du gérant', function (): void {
        openDrawer($this->reception->id, $this->branch->id, 20000);

        $page = Livewire::actingAs($this->reception)->test(CashDrawerPage::class)
            ->call('openOut')
            ->assertSet('outOpen', true)
            ->call('pickOutAmount', 7500)
            ->assertSet('outAmount', '7500')
            ->call('pickCategory', CashOutCategory::Upkeep->value)
            ->set('outReason', 'Réparation du robinet')
            ->set('outPhoto', UploadedFile::fake()->image('facture.png', 800, 600))
            ->call('saveOut')
            ->assertSet('approvalError', 'Choisissez qui confirme.')
            ->set('approverId', (string) $this->manager->id)
            ->set('approverPin', '0000')
            ->call('saveOut')
            ->assertNotSet('approvalError', '');
        expect(CashOut::query()->count())->toBe(0);

        $page->set('approverPin', '2580')
            ->call('saveOut')
            ->assertSet('outOpen', false)
            ->assertSet('notice', cashMoney(7500).' sortis du tiroir.')
            ->assertSee('Réparation du robinet')
            ->assertSee('accordée par Rachid Démo')
            ->assertSee('Justificatif');

        $out = CashOut::query()->sole();
        expect($out->approved_by)->toBe($this->manager->id)
            ->and($out->category)->toBe(CashOutCategory::Upkeep)
            ->and($out->photo_path)->not->toBeNull();
    });
});

describe('fermer la caisse', function (): void {
    it('compte à l\'aveugle : l\'attendu n\'apparaît qu\'après le comptage', function (): void {
        openDrawer($this->reception->id, $this->branch->id, 20000);
        cashSale($this, 2, $this->reception->id);

        $page = Livewire::actingAs($this->reception)->test(CashDrawerPage::class)
            ->assertSee('Ma caisse')
            ->assertSee('Ouverte à 09:42 · service du matin')
            ->assertSeeText('Le montant attendu dans le tiroir n\'apparaît qu\'après votre comptage.')
            ->assertDontSee(cashMoney(20600))
            ->assertDontSee('Les caisses de la salle aujourd\'hui')
            ->call('startCount')
            ->assertSet('step', 'count')
            ->assertDontSee(cashMoney(20600))
            ->call('reveal', ['b10000' => 2, 'p500' => 1, 'p100' => 1], null)
            ->assertSet('step', 'reveal')
            ->assertSee(cashMoney(20600))
            ->assertSee('La caisse tombe juste.')
            ->call('pickLeave', '15000')
            ->set('handedTo', (string) $this->manager->id)
            ->call('close')
            ->assertSet('error', '')
            ->assertNotSet('closingId', '')
            ->assertSee('Imprimer le rapport');

        $closing = CashClosing::query()->sole();
        expect($closing->counted_minor)->toBe(20600)
            ->and($closing->expected_minor)->toBe(20600)
            ->and($closing->gap()->isZero())->toBeTrue()
            ->and($closing->coins)->toBe(['b10000' => 2, 'p500' => 1, 'p100' => 1])
            ->and($closing->left_minor)->toBe(15000)
            ->and($closing->handed_minor)->toBe(5600)
            ->and($closing->handed_to)->toBe($this->manager->id)
            ->and($closing->first_counted_minor)->toBeNull();

        // La caisse suivante propose d'ouvrir avec le fond laissé.
        $page->call('backFromReport')
            ->assertSee('Ouvrez votre caisse')
            ->assertSee('Ouvrir avec '.cashMoney(15000))
            ->call('openDrawer')
            ->assertSet('notice', 'Caisse ouverte avec '.cashMoney(15000).'.');
        expect(CashSession::query()->latest('id')->firstOrFail()->float_minor)->toBe(15000);
    });

    it('garde le premier comptage quand on recompte après avoir vu l\'attendu', function (): void {
        openDrawer($this->reception->id, $this->branch->id, 20000);
        cashSale($this, 2, $this->reception->id);

        Livewire::actingAs($this->reception)->test(CashDrawerPage::class)
            ->call('startCount')
            ->call('reveal', null, '20 000')
            ->assertSet('firstCount', 20000)
            ->assertSee('Il manque de l\'argent : une explication est demandée.')
            ->call('recount')
            ->assertSet('step', 'count')
            ->call('reveal', null, '20600')
            ->assertSet('firstCount', 20000)
            ->call('pickLeave', '20000')
            ->set('handedTo', (string) $this->manager->id)
            ->call('close')
            ->assertSet('error', '');

        $closing = CashClosing::query()->sole();
        expect($closing->counted_minor)->toBe(20600)
            ->and($closing->first_counted_minor)->toBe(20000)
            ->and($closing->coins)->toBeNull();
    });

    it('demande une explication au-delà de l\'écart toléré, prévient le gérant, et la direction au-delà du seuil', function (): void {
        $small = openDrawer($this->manager->id, $this->branch->id, 10000);
        // 300 F de moins : toléré (500 F), personne n'est prévenu.
        cashClose($small, 9700, $this->manager->id, left: 9700);
        expect(cashAlerted('sales.cash_gap.manager'))->toBe([]);

        $session = openDrawer($this->reception->id, $this->branch->id, 20000);
        cashSale($this, 2, $this->reception->id);
        expect(fn () => cashClose($session, 19000, $this->reception->id, left: 10000, handedTo: $this->manager->id))
            ->toThrow(SaleRefused::class);

        $closing = cashClose($session, 19000, $this->reception->id, left: 10000, handedTo: $this->manager->id, why: CashGapReason::Change);
        expect($closing->gap()->amountMinor)->toBe(-1600)
            ->and($closing->gap_reason)->toBe(CashGapReason::Change)
            ->and(cashAlerted('sales.cash_gap.manager'))->toBe([$this->manager->id])
            ->and(cashAlerted('sales.cash_gap_large.direction'))->toBe([]);

        // 6 000 F de trop : la direction aussi.
        $big = openDrawer($this->desk2->id, $this->branch->id, 10000);
        cashClose($big, 16000, $this->desk2->id, left: 10000, handedTo: $this->manager->id, why: CashGapReason::UnrecordedSale);
        expect(cashAlerted('sales.cash_gap.manager'))->toBe([$this->manager->id, $this->manager->id])
            ->and(cashAlerted('sales.cash_gap_large.direction'))->toBe([$this->director->id]);
    });

    it('refuse un comptage incohérent, un fond laissé plus grand que le compté, et une deuxième fermeture', function (): void {
        $session = openDrawer($this->reception->id, $this->branch->id, 20000);

        expect(fn () => cashClose($session, 20000, $this->reception->id, coins: ['b10000' => 1]))
            ->toThrow(SaleRefused::class)
            ->and(fn () => cashClose($session, 20000, $this->reception->id, left: 25000))
            ->toThrow(SaleRefused::class)
            // L'argent se remet à un gérant, pas à un collègue de l'accueil.
            ->and(fn () => cashClose($session, 20000, $this->reception->id, left: 10000, handedTo: $this->desk2->id))
            ->toThrow(SaleRefused::class);

        cashClose($session, 20000, $this->reception->id, left: 20000, coins: ['b10000' => 2]);
        expect(fn () => cashClose($session, 20000, $this->reception->id, left: 20000))
            ->toThrow(SaleRefused::class, 'fermée')
            ->and(CashClosing::query()->count())->toBe(1);
    });

    it('montre le rapport à qui a fermé et au gérant, pas à un autre de l\'accueil', function (): void {
        $session = openDrawer($this->reception->id, $this->branch->id, 20000);
        $closing = cashClose($session, 19000, $this->reception->id, left: 10000, handedTo: $this->manager->id, why: CashGapReason::Unknown);

        $url = route('drawer.report', ['closing' => $closing->public_id]);
        $this->actingAs($this->reception)->get($url)->assertOk()
            ->assertSee('Aïcha Démo')
            ->assertSee(cashMoney(19000))
            ->assertSee(cashMoney(10000));
        $this->actingAs($this->manager)->get($url)->assertOk();
        $this->actingAs($this->desk2)->get($url)->assertForbidden();

        Livewire::actingAs($this->desk2)->test(CashDrawerPage::class, ['closingId' => $closing->public_id])
            ->assertDontSee('Imprimer le rapport')
            ->assertSee('Ouvrez votre caisse');
    });
});

describe('le rappel du soir', function (): void {
    it('prévient le gérant une seule fois quand une caisse est encore ouverte à 23 h', function (): void {
        openDrawer($this->reception->id, $this->branch->id, 20000);
        $remind = app(RemindOpenCashSessions::class);

        // 22 h à Calavi (21 h UTC) : trop tôt.
        expect($remind->handle(CarbonImmutable::parse('2026-12-15 21:00:00')))->toBe(0)
            ->and($remind->handle(CarbonImmutable::parse('2026-12-15 22:05:00')))->toBe(1)
            ->and($remind->handle(CarbonImmutable::parse('2026-12-15 22:20:00')))->toBe(0)
            ->and(cashAlerted('sales.cash_left_open.manager'))->toBe([$this->manager->id]);

        $this->artisan('sales:remind-cash')->assertSuccessful();
    });
});

describe('la caisse à l\'accueil', function (): void {
    it('demande d\'ouvrir la caisse avant d\'encaisser des espèces, sans quitter la vente', function (): void {
        $desk = Livewire::actingAs($this->desk2)->test(SaleDesk::class)
            ->assertSee('Caisse pas encore ouverte')
            ->call('passBy')
            ->call('addProduct', $this->water->public_id)
            ->set('payments.0.amount', '300')
            ->assertSee('Ouvrez d\'abord votre caisse')
            ->call('save')
            ->assertSet('error', 'Ouvrez d\'abord votre caisse pour encaisser des espèces.');
        expect(Sale::query()->count())->toBe(0);

        $desk->call('pickDrawerFloat', 15000)
            ->call('openDrawer')
            ->assertSee('Caisse ouverte · fond '.cashMoney(15000))
            ->call('save')
            ->assertSet('error', '');

        $session = CashSession::query()->sole();
        expect($session->staff_id)->toBe($this->desk2->id)
            ->and($session->float_minor)->toBe(15000)
            ->and(SalePayment::query()->sole()->cash_session_id)->toBe($session->id);
    });

    it('encaisse sans caisse ouverte quand rien n\'est payé en espèces', function (): void {
        Livewire::actingAs($this->desk2)->test(SaleDesk::class)
            ->call('passBy')
            ->call('addProduct', $this->water->public_id)
            ->set('payments.0.method', PaymentMethod::MobileMoney->value)
            ->set('payments.0.amount', '300')
            ->set('payments.0.reference', 'MM-0001')
            ->call('save')
            ->assertSet('error', '');

        expect(Sale::query()->count())->toBe(1)
            ->and(CashSession::query()->count())->toBe(0);
    });

    it('refuse les espèces sur la page d\'une vente sans caisse ouverte', function (): void {
        // Une cliente connue qui paiera plus tard (vente à crédit permise dans la salle).
        app(UpdateSetting::class)->handle('sales.allow_credit', true, SettingScope::Branch, $this->branch->id);
        $fafa = app(RegisterClient::class)->handle(new ClientInput('Fafa', 'Démo', '+229 01 97 00 02 31'));
        $sale = app(RecordSale::class)->handle(new NewSale($fafa->id, $this->branch->id, [], [], products: [new SaleProductInput($this->water->public_id, 2)]), $this->desk2->id);

        Livewire::actingAs($this->desk2)->test(SaleShow::class, ['sale' => $sale->public_id])
            ->set('method', PaymentMethod::Cash->value)
            ->set('amount', '600')
            ->call('pay')
            ->assertSet('error', 'Ouvrez d\'abord votre caisse (Ma caisse) pour recevoir ou rendre des espèces.');
        expect(SalePayment::query()->count())->toBe(0);

        openDrawer($this->desk2->id, $this->branch->id);
        Livewire::actingAs($this->desk2)->test(SaleShow::class, ['sale' => $sale->public_id])
            ->set('method', PaymentMethod::Cash->value)
            ->set('amount', '600')
            ->call('pay')
            ->assertSet('error', '');
        expect(SalePayment::query()->count())->toBe(1);
    });
});

describe('l\'écran Caisses du gérant', function (): void {
    it('montre au gérant toutes les caisses de la salle du jour, et le lien vers les ardoises', function (): void {
        openDrawer($this->reception->id, $this->branch->id, 20000);
        cashSale($this, 2, $this->reception->id);
        $theirs = openDrawer($this->desk2->id, $this->branch->id, 10000);
        $closing = cashClose($theirs, 8000, $this->desk2->id, left: 5000, handedTo: $this->manager->id, why: CashGapReason::Unknown);
        // Une caisse d'une autre salle n'apparaît pas.
        app(BranchContext::class)->set($this->other->id);
        openDrawer($this->director->id, $this->other->id, 5000);
        app(BranchContext::class)->set($this->branch->id);

        Livewire::actingAs($this->manager)->test(CashDrawerPage::class)
            ->assertSee('Caisses')
            ->assertSeeText('Ma caisse · Pas encore ouverte')
            ->assertSee('Ardoises')
            ->assertSee('Les caisses de la salle aujourd\'hui')
            ->assertSee('Aïcha Démo')
            ->assertSee(cashMoney(20600).' attendus')
            ->assertSee('Bio Démo')
            ->assertSee('Écart − '.cashMoney(2000))
            ->assertDontSee('Direction Démo')
            ->call('$set', 'closingId', $closing->public_id)
            ->assertSee('Imprimer le rapport');

        // Sa propre caisse ouverte se compte à l'aveugle, même pour le gérant.
        $mine = openDrawer($this->manager->id, $this->branch->id, 7000);
        cashSale($this, 1, $this->manager->id);
        Livewire::actingAs($this->manager)->test(CashDrawerPage::class)
            ->assertSee('Rachid Démo')
            ->assertDontSee(cashMoney(7300));
        expect(app(CashDrawers::class)->summary($mine)->expected()->amountMinor)->toBe(7300);

        $this->actingAs($this->manager)->get(route('drawer.index'))->assertOk()->assertSee('Caisses');
        $this->actingAs($this->reception)->get(route('drawer.index'))->assertOk()->assertSee('Ma caisse')->assertDontSee('Les caisses de la salle aujourd&#039;hui', false);
    });

    it('cloisonne les caisses par salle', function (): void {
        $session = openDrawer($this->reception->id, $this->branch->id, 20000);
        $closing = cashClose($session, 20000, $this->reception->id, left: 20000);
        $far = app(InviteStaff::class)->handle(new NewStaff('Gérant Démo', 'gerant2@example.test', Role::Manager, $this->other->id));

        app(BranchContext::class)->set($this->other->id);
        expect(CashSession::query()->count())->toBe(0)
            ->and(CashClosing::query()->count())->toBe(0);
        $this->actingAs($far)->get(route('drawer.report', ['closing' => $closing->public_id]))->assertNotFound();
    });

    it('n\'ouvre pas Ma caisse à un coach', function (): void {
        $coach = app(InviteStaff::class)->handle(new NewStaff('Koffi Coach', 'coach@example.test', Role::Coach, $this->branch->id));
        $this->actingAs($coach)->get(route('drawer.index'))->assertForbidden();
    });
});
