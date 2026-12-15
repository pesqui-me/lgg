<?php

declare(strict_types=1);

use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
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
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Sales\Actions\EmailSaleReceipt;
use App\Modules\Sales\Actions\RecordReceiptPrint;
use App\Modules\Sales\Actions\RecordSale;
use App\Modules\Sales\Actions\SaveReceiptSetting;
use App\Modules\Sales\Data\NewSale;
use App\Modules\Sales\Data\PaymentInput;
use App\Modules\Sales\Data\SaleLineInput;
use App\Modules\Sales\Data\SaleProductInput;
use App\Modules\Sales\Enums\PaymentMethod;
use App\Modules\Sales\Enums\ReceiptFormat;
use App\Modules\Sales\Exceptions\SaleRefused;
use App\Modules\Sales\Jobs\SendSaleReceipt;
use App\Modules\Sales\Livewire\SaleDesk;
use App\Modules\Sales\Livewire\SaleShow;
use App\Modules\Sales\Livewire\SalesSettings;
use App\Modules\Sales\Mail\SaleReceiptMail;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Presenters\AmountInWords;
use App\Modules\Sales\Queries\ReceiptSettings;
use App\Modules\Sales\Queries\ReceiptSheet;
use App\Support\Branches\BranchContext;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    Mail::fake();
    useLicence(['max_branches' => 2]);
    CarbonImmutable::setTestNow('2026-12-10 10:00:00');
    $this->branch = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'));
    $this->other = app(CreateBranch::class)->handle(new NewBranch('FID', 'Club Démo Fidjrossè', 'Africa/Porto-Novo'));
    $this->monthly = offerOnSale('Mensuel', OfferKind::Membership, [$this->branch->id => '15000', $this->other->id => '15000'], 1, DurationUnit::Month);
    $this->person = app(RegisterClient::class)->handle(new ClientInput('Awa', 'Démo', '+229 01 97 00 00 01', 'awa@example.test'));
    $this->silent = app(RegisterClient::class)->handle(new ClientInput('Koffi', 'Démo', '+229 01 97 00 00 02'));
    $this->water = receiptProduct('Eau minérale 50 cl', '500');
    app(ReceiveStock::class)->handle(new ReceiptInput($this->branch->id, $this->water->public_id, 20, '200'));
    $this->cashier = app(InviteStaff::class)->handle(new NewStaff('Aïcha Démo', 'caisse@example.test', Role::Reception, $this->branch->id));
    $this->manager = app(InviteStaff::class)->handle(new NewStaff('Gérant Démo', 'gerant@example.test', Role::Manager, $this->branch->id));
    $this->director = app(InviteStaff::class)->handle(new NewStaff('Direction Démo', 'direction@example.test', Role::Director));
    openDrawer($this->cashier->id, $this->branch->id);
    app(BranchContext::class)->set($this->branch->id);
});

afterEach(fn () => CarbonImmutable::setTestNow());

function receiptProduct(string $name, string $price): Product
{
    return app(SaveProduct::class)->handle(new ProductInput($name, ProductCategory::Drink, $price, 2));
}

/**
 * @param  list<PaymentInput>  $payments
 * @param  list<SaleProductInput>  $products
 * @param  list<SaleLineInput>  $lines
 */
function receiptSale(object $test, array $payments, array $products = [], ?int $personId = null, array $lines = [], ?int $branchId = null): Sale
{
    return app(RecordSale::class)->handle(new NewSale($personId, $branchId ?? $test->branch->id, $lines, $payments, 0, null, products: $products), $test->cashier->id);
}

function receiptMoney(int $amount): string
{
    return Money::of($amount, 'XOF')->format('fr');
}

describe('le ticket', function (): void {
    it('garde la monnaie rendue et l\'écrit sur le reçu, avec le total en lettres', function (): void {
        $sale = receiptSale($this, [new PaymentInput(PaymentMethod::Cash, 2000)], [new SaleProductInput($this->water->public_id, 3)]);

        // La vente garde ce qu'elle a vraiment encaissé ; la monnaie rendue est notée à part.
        expect($sale->paid()->amountMinor)->toBe(1500)
            ->and($sale->change_minor)->toBe(500)
            ->and($sale->change()->amountMinor)->toBe(500);

        $r = app(ReceiptSheet::class)->for($sale, 'fr');
        expect($r->reference)->toBe('CAL-000001')
            ->and($r->cashier)->toBe('Aïcha D.')
            ->and($r->client)->toBe('Client de passage')
            ->and($r->lines)->toBe([['label' => 'Eau minérale 50 cl', 'amount' => receiptMoney(1500), 'sub' => ['3 × '.receiptMoney(500)]]])
            ->and($r->total)->toBe(receiptMoney(1500))
            ->and($r->payments)->toBe([
                ['label' => 'Espèces reçues', 'amount' => receiptMoney(2000)],
                ['label' => 'Rendu', 'amount' => '−'.receiptMoney(500)],
            ])
            ->and($r->words)->toBe('Arrêté à la somme de mille cinq cents francs CFA.')
            ->and($r->isCopy())->toBeFalse()
            ->and($r->layout->format)->toBe(ReceiptFormat::Thermal80)
            ->and($r->layout->name)->toBe('NOGYM')
            ->and($r->layout->place)->toBe('Club Démo Calavi')
            ->and($r->layout->footer)->toBe('Merci et bon entraînement !');
    });

    it('ne note pas de monnaie quand le client paie juste, ni sur une vente par mobile money', function (): void {
        $exact = receiptSale($this, [new PaymentInput(PaymentMethod::Cash, 500)], [new SaleProductInput($this->water->public_id)]);
        $momo = receiptSale($this, [new PaymentInput(PaymentMethod::MobileMoney, 500, 'MM-0001')], [new SaleProductInput($this->water->public_id)]);

        expect($exact->change_minor)->toBe(0)->and($momo->change_minor)->toBe(0);
        expect(array_column(app(ReceiptSheet::class)->for($exact, 'fr')->payments, 'label'))->toBe(['Espèces']);
    });

    it('écrit le montant en lettres dans chaque langue, et seulement pour un montant rond', function (): void {
        expect(AmountInWords::sentence(Money::of(16235, 'XOF'), 'fr'))->toBe('Arrêté à la somme de seize mille deux cent trente-cinq francs CFA.')
            ->and(AmountInWords::sentence(Money::of(16235, 'XOF'), 'en'))->toBe('Amount in words: sixteen thousand two hundred thirty-five CFA francs.')
            ->and(AmountInWords::sentence(Money::of(1000, 'EUR'), 'fr'))->toBe('Arrêté à la somme de dix euros.')
            // Des centimes : pas de phrase approximative.
            ->and(AmountInWords::sentence(Money::of(1050, 'EUR'), 'fr'))->toBeNull()
            ->and(AmountInWords::sentence(Money::of(0, 'XOF'), 'fr'))->toBeNull();
    });

    it('imprime l\'original puis des duplicatas, et le note sur la vente', function (): void {
        $sale = receiptSale($this, [new PaymentInput(PaymentMethod::Cash, 500)], [new SaleProductInput($this->water->public_id)]);

        $this->actingAs($this->cashier)->get(route('sales.receipt', [$sale->public_id, 'imprimer' => 1]))->assertOk()
            ->assertSee('data-printed="0"', false)
            ->assertSee('data-auto="1"', false)
            ->assertSee('Imprimer le ticket');

        $this->actingAs($this->cashier)->postJson(route('sales.receipt.printed', $sale->public_id))->assertOk()->assertExactJson(['duplicate' => false]);
        $this->actingAs($this->cashier)->postJson(route('sales.receipt.printed', $sale->public_id))->assertOk()->assertExactJson(['duplicate' => true]);

        $prints = $sale->prints()->get();
        expect($prints)->toHaveCount(2)
            ->and($prints[0]->duplicate)->toBeFalse()
            ->and($prints[1]->duplicate)->toBeTrue()
            ->and($prints[0]->printed_by)->toBe($this->cashier->id);

        // Le reçu suivant sort marqué « DUPLICATA », et la vente dit quand il a été imprimé.
        $this->actingAs($this->cashier)->get(route('sales.receipt', $sale->public_id))->assertOk()
            ->assertSee('data-printed="1"', false)
            ->assertViewHas('r', fn ($r): bool => $r->isCopy())
            ->assertSee('Réimprimer (duplicata)');
        $this->actingAs($this->cashier)->get(route('sales.show', $sale->public_id))->assertOk()
            ->assertSee('Imprimé 2 fois, la dernière le 10 déc., 11:00');
    });

    it('note l\'impression par une action, sans toucher à une vente d\'une autre salle', function (): void {
        app(BranchContext::class)->set($this->other->id);
        $theirs = receiptSale($this, [new PaymentInput(PaymentMethod::Cash, 15000)], [], $this->silent->id, [new SaleLineInput($this->monthly->public_id, CarbonImmutable::parse('2026-12-10'))], $this->other->id);
        app(BranchContext::class)->set($this->branch->id);

        $this->actingAs($this->cashier)->postJson(route('sales.receipt.printed', $theirs->public_id))->assertNotFound();
        $this->actingAs($this->cashier)->get(route('sales.receipt', $theirs->public_id))->assertNotFound();

        expect(app(RecordReceiptPrint::class)->handle($theirs)->duplicate)->toBeFalse()
            ->and(app(RecordReceiptPrint::class)->handle($theirs)->duplicate)->toBeTrue();
    });
});

describe('le reçu en ligne', function (): void {
    it('s\'ouvre sans compte avec le lien signé, et refuse un lien modifié', function (): void {
        $sale = receiptSale($this, [new PaymentInput(PaymentMethod::Cash, 15000)], [], $this->person->id, [new SaleLineInput($this->monthly->public_id, CarbonImmutable::parse('2026-12-10'))]);
        $link = app(ReceiptSheet::class)->link($sale);
        auth()->logout();

        $this->get($link)->assertOk()
            ->assertSee('Reçu CAL-000001')
            ->assertSee('Awa Démo')
            ->assertSee('Mensuel')
            ->assertSee('noindex', false)
            // Pas de bouton qui note une impression côté accueil.
            ->assertDontSee('data-print-url', false);

        $this->get(route('sales.receipt.public', $sale->public_id))->assertForbidden();
        $this->get(str_replace($sale->public_id, strrev($sale->public_id), $link))->assertForbidden();
    });

    it('met le lien du reçu dans le message WhatsApp, prêt à envoyer', function (): void {
        $sale = receiptSale($this, [new PaymentInput(PaymentMethod::Cash, 1000)], [new SaleProductInput($this->water->public_id, 2)], $this->person->id);
        $sheet = app(ReceiptSheet::class);

        $wa = $sheet->whatsApp($sale, 'fr');
        parse_str((string) parse_url($wa, PHP_URL_QUERY), $query);
        expect($wa)->toStartWith('https://wa.me/22901970000')
            ->and($query['text'])->toContain('Bonjour Awa, voici votre reçu CAL-000001')
            ->and($query['text'])->toContain($sheet->link($sale));

        // Client de passage : le message part sans numéro, l'accueil choisit le contact.
        $walkIn = receiptSale($this, [new PaymentInput(PaymentMethod::Cash, 500)], [new SaleProductInput($this->water->public_id)]);
        expect($sheet->whatsApp($walkIn, 'fr'))->toStartWith('https://wa.me/?text=Bonjour%2C%20voici%20votre%20re%C3%A7u%20CAL-000002');
    });
});

describe('le reçu par e-mail', function (): void {
    it('part tout seul au client qui a une adresse, une fois la vente enregistrée', function (): void {
        $sale = receiptSale($this, [new PaymentInput(PaymentMethod::Cash, 15000)], [], $this->person->id, [new SaleLineInput($this->monthly->public_id, CarbonImmutable::parse('2026-12-10'))]);

        Mail::assertSent(SaleReceiptMail::class, fn (SaleReceiptMail $mail): bool => $mail->hasTo('awa@example.test')
            && $mail->receipt->reference === 'CAL-000001'
            && $mail->envelope()->subject === 'Votre reçu CAL-000001 · NOGYM');
        expect($sale->refresh()->receipt_emailed_at?->toDateTimeString())->toBe('2026-12-10 10:00:00');
    });

    it('ne part pas pour un client de passage ni pour une fiche sans e-mail', function (): void {
        receiptSale($this, [new PaymentInput(PaymentMethod::Cash, 500)], [new SaleProductInput($this->water->public_id)]);
        receiptSale($this, [new PaymentInput(PaymentMethod::Cash, 500)], [new SaleProductInput($this->water->public_id)], $this->silent->id);

        Mail::assertNotSent(SaleReceiptMail::class);
    });

    it('attend le bouton quand la salle ne l\'envoie pas toute seule', function (): void {
        Queue::fake();
        app(SaveReceiptSetting::class)->handle($this->branch->id, 'email', false, 'fr');
        $sale = receiptSale($this, [new PaymentInput(PaymentMethod::Cash, 500)], [new SaleProductInput($this->water->public_id)], $this->person->id);
        Queue::assertNothingPushed();

        expect(app(EmailSaleReceipt::class)->handle($sale))->toBeNull()
            ->and(app(EmailSaleReceipt::class)->handle($sale, asked: true))->toBe('awa@example.test');
        Queue::assertPushed(SendSaleReceipt::class, 1);
    });

    it('se renvoie depuis la vente', function (): void {
        app(SaveReceiptSetting::class)->handle(null, 'email', false, 'fr');
        $sale = receiptSale($this, [new PaymentInput(PaymentMethod::Cash, 500)], [new SaleProductInput($this->water->public_id)], $this->person->id);
        Mail::assertNotSent(SaleReceiptMail::class);

        Livewire::actingAs($this->cashier)->test(SaleShow::class, ['sale' => $sale->public_id])
            ->assertSee('Envoyer par e-mail')
            ->call('emailReceipt')
            ->assertSet('emailedTo', 'awa@example.test')
            ->assertSee('Le reçu part par e-mail à awa@example.test dans la minute.');
        Mail::assertSent(SaleReceiptMail::class, 1);
    });
});

describe('l\'écran « Encaissé »', function (): void {
    it('dit combien rendre, et propose imprimer, WhatsApp et la vente', function (): void {
        Livewire::actingAs($this->cashier)->test(SaleDesk::class)
            ->call('passBy')
            ->call('addProduct', $this->water->public_id)
            ->call('addProduct', $this->water->public_id)
            ->set('payments.0.amount', '2000')
            ->call('save')
            ->assertSet('error', '')
            ->assertSee('Vente CAL-000001 enregistrée.')
            ->assertSee('À rendre : '.receiptMoney(1000))
            ->assertSee('Imprimer le ticket')
            ->assertSee('Envoyer sur WhatsApp')
            ->assertSee('https://wa.me/?text=', false)
            ->assertSee('Voir la vente CAL-000001')
            // Le reçu s'affiche à côté, tel qu'il sortira.
            ->assertSee('Espèces reçues')
            ->assertDontSee('Envoyer par e-mail');
    });

    it('annonce l\'e-mail parti au client', function (): void {
        Livewire::actingAs($this->cashier)->test(SaleDesk::class, ['clientRef' => $this->person->code])
            ->call('addProduct', $this->water->public_id)
            ->call('save')
            ->assertSet('error', '')
            ->assertSee('Le reçu part par e-mail à awa@example.test.')
            ->assertDontSee('À rendre');
    });
});

describe('Réglages › Caisse', function (): void {
    it('reprend les valeurs de toutes les salles quand la salle laisse un champ vide', function (): void {
        $save = app(SaveReceiptSetting::class);
        $settings = app(ReceiptSettings::class);
        $save->handle(null, 'name', '  Club   Démo  ', 'fr');
        $save->handle(null, 'taxId', '32019abc 0001', 'fr');
        $save->handle(null, 'format', 'a4', 'fr');
        $save->handle($this->other->id, 'taxId', '3201900000002', 'fr');
        $save->handle($this->other->id, 'phone', '+229 01 00 00 00 09', 'fr');

        $cal = $settings->for($this->branch->id, 'fr');
        $fid = $settings->for($this->other->id, 'fr');
        expect($cal->name)->toBe('Club Démo')
            ->and($cal->taxId)->toBe('32019ABC 0001')
            ->and($cal->format)->toBe(ReceiptFormat::A4)
            ->and($fid->name)->toBe('Club Démo')
            ->and($fid->taxId)->toBe('3201900000002')
            ->and($fid->phone)->toBe('+229 01 00 00 00 09')
            ->and($fid->format)->toBe(ReceiptFormat::A4);

        expect($settings->own($this->other->id, 'fr'))->toMatchArray(['name' => '', 'taxId' => '3201900000002', 'format' => null])
            ->and($settings->inherited($this->other->id, 'fr'))->toMatchArray(['name' => 'Club Démo', 'taxId' => '32019ABC 0001', 'format' => 'a4']);

        // Vider le champ : la salle reprend la valeur commune.
        $save->handle($this->other->id, 'taxId', '', 'fr');
        expect($settings->for($this->other->id, 'fr')->taxId)->toBe('32019ABC 0001');

        // « Reprendre les réglages de toutes les salles » efface tout ce que la salle avait changé.
        $save->forget($this->other->id);
        expect($settings->own($this->other->id, 'fr'))->toMatchArray(['phone' => '', 'taxId' => '', 'format' => null, 'email' => null]);
    });

    it('garde un message du bas par langue', function (): void {
        $save = app(SaveReceiptSetting::class);
        $settings = app(ReceiptSettings::class);
        $save->handle(null, 'footer', 'Ouvert de 6 h à 22 h', 'fr');
        $save->handle(null, 'footer', 'Open 6 am to 10 pm', 'en');

        expect($settings->for($this->branch->id, 'fr')->footer)->toBe('Ouvert de 6 h à 22 h')
            ->and($settings->for($this->branch->id, 'en')->footer)->toBe('Open 6 am to 10 pm')
            // Pas de texte en allemand : celui de la langue principale plutôt qu'un reçu sans message.
            ->and($settings->for($this->branch->id, 'de')->footer)->toBe('Ouvert de 6 h à 22 h');

        $save->handle(null, 'footer', '', 'en');
        expect($settings->for($this->branch->id, 'en')->footer)->toBe('Ouvert de 6 h à 22 h');
    });

    it('refuse un IFU, un téléphone ou un texte qui ne tient pas sur le ticket', function (string $field, string $value, string $message): void {
        expect(fn () => app(SaveReceiptSetting::class)->handle(null, $field, $value, 'fr'))
            ->toThrow(SaleRefused::class, $message);
    })->with([
        'IFU' => ['taxId', 'IFU#123', 'Lettres, chiffres, espaces et . / - seulement.'],
        'téléphone' => ['phone', '01 97 AB', 'Chiffres, espaces et + ( ) . / - seulement.'],
        'nom trop long' => ['name', str_repeat('a', 61), 'Au plus 60 caractères.'],
        'papier inconnu' => ['format', '72', 'Choisissez un papier : ticket 80 mm, 58 mm ou page A4.'],
    ]);

    it('est réservé à la direction', function (): void {
        $this->actingAs($this->cashier)->get(route('settings.sales'))->assertForbidden();
        $this->actingAs($this->manager)->get(route('settings.sales'))->assertForbidden();
        $this->actingAs($this->director)->get(route('settings.sales'))->assertOk()
            ->assertSee('Réglages de la caisse')
            ->assertSee('Aperçu du reçu');
    });

    it('enregistre en quittant la case et montre l\'aperçu à jour', function (): void {
        Livewire::actingAs($this->director)->test(SalesSettings::class)
            ->assertSee('Toutes les salles')
            // Livewire 4 : sans « live », « blur » ne garde la valeur que dans le navigateur.
            ->assertSeeHtml('wire:model.live.blur="name"')
            ->assertSeeHtml('wire:model.live.blur="footer"')
            ->set('name', 'Club Démo Centre')
            ->assertSet('notice', 'Enregistré')
            ->assertSee('Club Démo Centre')
            ->set('taxId', 'IFU#1')
            ->assertSet('error', 'Lettres, chiffres, espaces et . / - seulement.')
            // Le message s'affiche sous la case refusée.
            ->assertSet('errorField', 'taxId')
            ->assertSeeHtml('aria-invalid="true"')
            ->call('pickFormat', '58')
            ->assertSet('errorField', '')
            ->assertSee('Ticket 58 mm')
            ->call('pick', $this->other->id)
            ->assertSet('name', '')
            ->assertSee('Club Démo Fidjrossè')
            ->set('phone', '+229 01 00 00 00 09')
            ->call('switchEmail')
            ->assertSee('Reprendre les réglages de toutes les salles')
            ->call('forget')
            ->assertSet('notice', 'La salle reprend les réglages de toutes les salles.')
            ->assertSet('phone', '');

        $settings = app(ReceiptSettings::class);
        expect($settings->for($this->branch->id, 'fr')->name)->toBe('Club Démo Centre')
            ->and($settings->for($this->other->id, 'fr')->format)->toBe(ReceiptFormat::Thermal58)
            ->and($settings->emailAuto($this->other->id))->toBeTrue()
            ->and($settings->own(null, 'fr')['taxId'])->toBe('');
    });
});
