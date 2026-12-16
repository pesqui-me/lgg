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
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Sales\Actions\CancelInvoice;
use App\Modules\Sales\Actions\IssueInvoice;
use App\Modules\Sales\Actions\NormalizeInvoice;
use App\Modules\Sales\Actions\RecordSale;
use App\Modules\Sales\Actions\SaveEmecefAccount;
use App\Modules\Sales\Actions\SwitchEmecef;
use App\Modules\Sales\Data\InvoiceCustomer;
use App\Modules\Sales\Data\NewSale;
use App\Modules\Sales\Data\PaymentInput;
use App\Modules\Sales\Data\SaleLineInput;
use App\Modules\Sales\Data\SaleProductInput;
use App\Modules\Sales\Enums\EmecefMode;
use App\Modules\Sales\Enums\EmecefTaxGroup;
use App\Modules\Sales\Enums\NormalizationStatus;
use App\Modules\Sales\Enums\PaymentMethod;
use App\Modules\Sales\Exceptions\SaleRefused;
use App\Modules\Sales\Jobs\NormalizeSaleInvoice;
use App\Modules\Sales\Livewire\SalesSettings;
use App\Modules\Sales\Mail\SaleInvoiceMail;
use App\Modules\Sales\Models\EmecefAccount;
use App\Modules\Sales\Models\InvoiceNormalization;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Models\SaleInvoice;
use App\Modules\Sales\Queries\Emecef;
use App\Modules\Sales\Queries\Invoices;
use App\Support\Branches\BranchContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

const EMECEF_TEST = 'https://developper.impots.bj/sygmef-emcf/api/';
const EMECEF_IFU = '0202300000001';
const EMECEF_TOKEN = 'eyJhbGciOiJIUzI1NiJ9.essai-de-jeton-fictif.signature';

beforeEach(function (): void {
    $this->withoutVite();
    Mail::fake();
    useLicence(['max_branches' => 2]);
    CarbonImmutable::setTestNow('2026-12-16 09:35:00');
    $this->branch = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'));
    $this->other = app(CreateBranch::class)->handle(new NewBranch('CTN', 'Club Démo Cotonou', 'Africa/Porto-Novo'));
    $this->monthly = offerOnSale('Mensuel musculation', OfferKind::Membership, [$this->branch->id => '17500', $this->other->id => '17500'], 1, DurationUnit::Month);
    $this->person = app(RegisterClient::class)->handle(new ClientInput('Koffi', 'Démo', '+229 01 97 00 02 31'));
    $this->water = app(SaveProduct::class)->handle(new ProductInput('Eau minérale 50 cl', ProductCategory::Drink, '300', 2));
    app(ReceiveStock::class)->handle(new ReceiptInput($this->branch->id, $this->water->public_id, 10, '150'));
    $this->manager = app(InviteStaff::class)->handle(new NewStaff('Rachid Démo', 'gerant@example.test', Role::Manager, $this->branch->id));
    $this->reception = app(InviteStaff::class)->handle(new NewStaff('Aïcha Démo', 'accueil@example.test', Role::Reception, $this->branch->id));
    $this->director = app(InviteStaff::class)->handle(new NewStaff('Direction Démo', 'direction@example.test', Role::Director));
    openDrawer($this->manager->id, $this->branch->id);
    openDrawer($this->reception->id, $this->branch->id);
    app(BranchContext::class)->set($this->branch->id);
    $this->company = new InvoiceCustomer('Atlantique Services SARL', '0000000000000', 'Lot 000, Cotonou', 'compta@atlantique.example.test');
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

/**
 * Mensuel + 2 eaux (18 100 F), remise de 1 810 F par le gérant : 16 290 F, 10 000 F en espèces et
 * 6 290 F en Mobile Money.
 */
function emecefSale(object $test): Sale
{
    return app(RecordSale::class)->handle(new NewSale(
        $test->person->id,
        $test->branch->id,
        [new SaleLineInput($test->monthly->public_id, CarbonImmutable::parse('2026-12-18'))],
        [new PaymentInput(PaymentMethod::Cash, 10000), new PaymentInput(PaymentMethod::MobileMoney, 6290, 'MM-0001')],
        1810,
        'Client fidèle',
        products: [new SaleProductInput($test->water->public_id, 2)],
        discountApprovedBy: $test->manager->id,
    ), $test->reception->id);
}

/** Un compte e-MECeF d'essai allumé dans la salle, sans passer par la DGI. */
function emecefOn(object $test, EmecefTaxGroup $group = EmecefTaxGroup::E): EmecefAccount
{
    $account = app(SaveEmecefAccount::class)->handle($test->branch->id, EMECEF_IFU, EMECEF_TOKEN, EmecefMode::Test, $group);
    $account->fill(['enabled' => true, 'nim' => 'TS01000001'])->save();

    return $account;
}

/**
 * La DGI d'essai : une facture déposée puis confirmée (ou refusée).
 *
 * @param  array<string, mixed>|null  $refuse
 */
function fakeDgi(?array $refuse = null): void
{
    $n = 0;
    Http::swap(new Factory);
    Http::fake([
        EMECEF_TEST.'invoice' => function (Request $request) use ($refuse, &$n) {
            if ($request->method() === 'GET') {
                return Http::response(['status' => true, 'ifu' => EMECEF_IFU, 'nim' => 'TS01000001', 'tokenValid' => '2027-06-30T00:00:00']);
            }
            $n++;

            return Http::response($refuse ?? ['uid' => 'uid-000'.$n, 'total' => 16290, 'errorCode' => null]);
        },
        EMECEF_TEST.'invoice/*/confirm' => Http::response([
            'dateTime' => '16/12/2026 10:35:12',
            'qrCode' => 'F;TS01000001;TESTCODE0001;'.EMECEF_IFU.';20261216103512',
            'codeMECeFDGI' => 'TEST-CODE-0001-ABCD-EFGH',
            'counters' => '1/1 FV',
            'nim' => 'TS01000001',
        ]),
        EMECEF_TEST.'invoice/*/cancel' => Http::response(['dateTime' => '16/12/2026 10:35:13']),
    ]);
}

describe('normaliser une facture', function (): void {
    it('dépose la facture à la DGI avec la remise répartie, la confirme et imprime le code et le QR', function (): void {
        emecefOn($this);
        fakeDgi();

        $invoice = app(IssueInvoice::class)->handle(emecefSale($this), $this->company, $this->reception->id);

        $done = app(Emecef::class)->confirmed($invoice);
        expect($done)->not->toBeNull()
            ->and($done->code)->toBe('TEST-CODE-0001-ABCD-EFGH')
            ->and($done->counters)->toBe('1/1 FV')
            ->and($done->mode)->toBe(EmecefMode::Test)
            ->and($done->total_minor)->toBe(16290);

        Http::assertSent(function (Request $request): bool {
            if ($request->method() !== 'POST') {
                return false;
            }
            $items = $request['items'];

            return $request->hasHeader('Authorization', 'Bearer '.EMECEF_TOKEN)
                && $request['ifu'] === EMECEF_IFU
                && $request['type'] === 'FV'
                && array_column($items, 'price') === [15750, 540]
                && array_sum(array_column($items, 'price')) === 16290
                && array_column($items, 'originalPrice') === [17500, 600]
                && array_unique(array_column($items, 'taxGroup')) === ['E']
                && $request['client']['ifu'] === '0000000000000'
                && $request['client']['name'] === 'Atlantique Services SARL'
                && $request['operator']['name'] === 'Aïcha Démo'
                && $request['payment'] === [['name' => 'ESPECES', 'amount' => 10000], ['name' => 'MOBILEMONEY', 'amount' => 6290]];
        });
        Http::assertSent(fn (Request $r): bool => $r->method() === 'PUT' && str_ends_with($r->url(), 'invoice/uid-0001/confirm'));

        // La facture part à la comptabilité, avec les éléments de la DGI.
        $paper = app(Invoices::class)->paper($invoice->fresh() ?? $invoice);
        expect($paper->emecef)->toMatchArray(['code' => 'TEST-CODE-0001-ABCD-EFGH', 'nim' => 'TS01000001', 'counters' => '1/1 FV']);
        Mail::assertSent(SaleInvoiceMail::class, fn (SaleInvoiceMail $mail): bool => str_contains($mail->render(), 'TEST-CODE-0001-ABCD-EFGH'));
        $this->actingAs($this->reception)->get(route('sales.invoice', $invoice->public_id))->assertOk()
            ->assertSee('data-emecef', false)->assertSee('Facture normalisée')->assertSee('TEST-CODE-0001-ABCD-EFGH');

        // Une deuxième demande rend la même normalisation, sans repasser par la DGI.
        expect(app(NormalizeInvoice::class)->handle($invoice)->id)->toBe($done->id);
        Http::assertSentCount(2);
    });

    it('normalise l\'avoir en rappelant le code de la facture d\'origine', function (): void {
        emecefOn($this);
        fakeDgi();
        $invoice = app(IssueInvoice::class)->handle(emecefSale($this), $this->company, $this->reception->id);

        $credit = app(CancelInvoice::class)->handle($invoice, 'Mauvaise entreprise', $this->manager->id);

        expect(app(Emecef::class)->confirmed($credit))->not->toBeNull();
        Http::assertSent(fn (Request $r): bool => $r->method() === 'POST' && $r['type'] === 'FA'
            && $r['reference'] === 'TEST-CODE-0001-ABCD-EFGH'
            && array_sum(array_column($r['items'], 'price')) === 16290);
    });

    it('ne normalise pas l\'avoir d\'une facture partie sans code DGI', function (): void {
        $invoice = app(IssueInvoice::class)->handle(emecefSale($this), $this->company, $this->reception->id);
        emecefOn($this);
        fakeDgi();

        $credit = app(CancelInvoice::class)->handle($invoice, 'Mauvaise entreprise', $this->manager->id);

        expect(app(Emecef::class)->latest($credit)?->status)->toBe(NormalizationStatus::Skipped)
            ->and(app(Emecef::class)->latest($credit)?->error_text)->toBe('La facture d\'origine n\'a pas été normalisée, l\'avoir ne peut donc pas l\'être.');
        Http::assertNothingSent();
        Mail::assertSent(SaleInvoiceMail::class, 2);
    });

    it('note le refus de la DGI, garde la facture et ne l\'envoie pas ; « Réessayer » la reprend', function (): void {
        emecefOn($this);
        fakeDgi(['errorCode' => '3', 'errorDesc' => 'Le groupe de taxation est invalide.']);

        $invoice = app(IssueInvoice::class)->handle(emecefSale($this), $this->company, $this->reception->id);

        expect(app(Emecef::class)->latest($invoice)?->status)->toBe(NormalizationStatus::Failed)
            ->and(app(Emecef::class)->latest($invoice)?->error_text)->toBe('Le groupe de taxation est invalide.');
        Mail::assertNotSent(SaleInvoiceMail::class);
        $this->actingAs($this->reception)->get(route('sales.invoice', $invoice->public_id))->assertOk()
            ->assertSee('L\'e-MECeF n\'a pas normalisé cette facture.')->assertSee('Le groupe de taxation est invalide.')->assertSee('Réessayer');

        fakeDgi();
        $this->actingAs($this->reception)->post(route('sales.invoice.normalize', $invoice->public_id))
            ->assertRedirect(route('sales.invoice', $invoice->public_id));

        expect(app(Emecef::class)->confirmed($invoice))->not->toBeNull()
            ->and(InvoiceNormalization::query()->where('invoice_id', $invoice->id)->count())->toBe(2);
        Mail::assertSent(SaleInvoiceMail::class, 1);
    });

    it('annule à la DGI une facture déposée dont la confirmation échoue', function (): void {
        emecefOn($this);
        Http::fake([
            EMECEF_TEST.'invoice' => Http::response(['uid' => 'uid-0009', 'total' => 16290]),
            EMECEF_TEST.'invoice/*/confirm' => Http::response(['errorCode' => '20', 'errorDesc' => 'Facture inconnue.'], 400),
            EMECEF_TEST.'invoice/*/cancel' => Http::response([]),
        ]);

        $invoice = app(IssueInvoice::class)->handle(emecefSale($this), $this->company, $this->reception->id);

        expect(app(Emecef::class)->latest($invoice)?->uid)->toBe('uid-0009')
            ->and(app(Emecef::class)->latest($invoice)?->error_code)->toBe('20');
        Http::assertSent(fn (Request $r): bool => str_ends_with($r->url(), 'invoice/uid-0009/cancel'));
    });

    it('retente une coupure réseau plus tard, puis envoie la facture', function (): void {
        emecefOn($this);
        Http::fake(['*' => Http::failedConnection('Délai dépassé')]);
        Queue::fake();
        $invoice = app(IssueInvoice::class)->handle(emecefSale($this), $this->company, $this->reception->id);
        Queue::assertPushed(NormalizeSaleInvoice::class, fn (NormalizeSaleInvoice $job): bool => $job->invoiceId === $invoice->id && $job->attempt === 0);

        app()->call([new NormalizeSaleInvoice($invoice->id), 'handle']);

        expect(app(Emecef::class)->latest($invoice)?->error_code)->toBe('network');
        Queue::assertPushed(NormalizeSaleInvoice::class, fn (NormalizeSaleInvoice $job): bool => $job->attempt === 1);

        fakeDgi();
        app()->call([new NormalizeSaleInvoice($invoice->id, 1), 'handle']);

        expect(app(Emecef::class)->confirmed($invoice))->not->toBeNull();
    });

    it('laisse les factures telles quelles quand l\'e-MECeF est coupé (par défaut)', function (): void {
        Http::fake();

        $invoice = app(IssueInvoice::class)->handle(emecefSale($this), $this->company, $this->reception->id);

        Http::assertNothingSent();
        Mail::assertSent(SaleInvoiceMail::class);
        expect(app(Emecef::class)->latest($invoice))->toBeNull()
            ->and(fn () => app(NormalizeInvoice::class)->handle($invoice))->toThrow(SaleRefused::class, 'L\'e-MECeF est coupé dans cette salle.');
        $this->actingAs($this->reception)->get(route('sales.invoice', $invoice->public_id))->assertOk()
            ->assertDontSee('data-emecef', false)->assertDontSee('Réessayer');
    });

    it('n\'est réglé que dans sa salle : Cotonou ne passe pas par le compte de Calavi', function (): void {
        emecefOn($this);
        Http::fake();
        app(BranchContext::class)->set($this->other->id);
        openDrawer($this->reception->id, $this->other->id);
        $sale = app(RecordSale::class)->handle(new NewSale($this->person->id, $this->other->id, [new SaleLineInput($this->monthly->public_id, CarbonImmutable::parse('2026-12-18'))], [new PaymentInput(PaymentMethod::Cash, 17500)]), $this->reception->id);

        $invoice = app(IssueInvoice::class)->handle($sale, $this->company, $this->reception->id);

        Http::assertNothingSent();
        expect($invoice)->toBeInstanceOf(SaleInvoice::class);
    });
});

describe('le compte e-MECeF', function (): void {
    it('vérifie l\'IFU et le jeton ; enregistrer ne l\'allume pas, un jeton vide garde l\'ancien', function (): void {
        $save = app(SaveEmecefAccount::class);

        expect(fn () => $save->handle($this->branch->id, '12345', EMECEF_TOKEN, EmecefMode::Test, EmecefTaxGroup::E))->toThrow(SaleRefused::class, 'L\'IFU compte 13 chiffres.')
            ->and(fn () => $save->handle($this->branch->id, EMECEF_IFU, '', EmecefMode::Test, EmecefTaxGroup::E))->toThrow(SaleRefused::class, 'Collez le jeton donné par la DGI, sans espace.')
            ->and(fn () => $save->handle($this->branch->id, EMECEF_IFU, 'un jeton avec espaces dedans', EmecefMode::Test, EmecefTaxGroup::E))->toThrow(SaleRefused::class);

        $account = $save->handle($this->branch->id, '0202 3000 0000 1', EMECEF_TOKEN, EmecefMode::Test, EmecefTaxGroup::B, $this->director->id);
        expect($account->enabled)->toBeFalse()
            ->and($account->ifu)->toBe(EMECEF_IFU)
            ->and($account->tax_group)->toBe(EmecefTaxGroup::B)
            ->and($account->getRawOriginal('token'))->not->toContain('essai-de-jeton')
            ->and($account->toArray())->not->toHaveKey('token');

        $account->fill(['enabled' => true])->save();
        $save->handle($this->branch->id, EMECEF_IFU, '', EmecefMode::Test, EmecefTaxGroup::E);
        expect($account->fresh()?->token)->toBe(EMECEF_TOKEN)
            ->and($account->fresh()?->enabled)->toBeTrue();

        // Changer de serveur coupe l'e-MECeF jusqu'à la prochaine vérification.
        $save->handle($this->branch->id, EMECEF_IFU, '', EmecefMode::Production, EmecefTaxGroup::E);
        expect($account->fresh()?->enabled)->toBeFalse();
    });

    it('s\'allume après vérification auprès de la DGI, qui donne le NIM', function (): void {
        fakeDgi();
        app(SaveEmecefAccount::class)->handle($this->branch->id, EMECEF_IFU, EMECEF_TOKEN, EmecefMode::Test, EmecefTaxGroup::E);

        $account = app(SwitchEmecef::class)->handle($this->branch->id, true, $this->director->id);

        expect($account->enabled)->toBeTrue()
            ->and($account->nim)->toBe('TS01000001')
            ->and($account->checked_at?->toDateTimeString())->toBe('2026-12-16 09:35:00');
        expect(app(SwitchEmecef::class)->handle($this->branch->id, false)->enabled)->toBeFalse();
    });

    it('refuse de s\'allumer avec un jeton refusé ou l\'IFU d\'une autre entreprise', function (): void {
        app(SaveEmecefAccount::class)->handle($this->branch->id, EMECEF_IFU, EMECEF_TOKEN, EmecefMode::Test, EmecefTaxGroup::E);
        Http::fake([EMECEF_TEST.'invoice' => Http::response(['message' => 'Unauthorized'], 401)]);

        expect(fn () => app(SwitchEmecef::class)->handle($this->branch->id, true))
            ->toThrow(SaleRefused::class, 'La DGI n\'a pas accepté ce compte : Le jeton e-MECeF n\'est plus valable');

        Http::swap(new Factory);
        Http::fake([EMECEF_TEST.'invoice' => Http::response(['status' => true, 'ifu' => '0202399999999', 'nim' => 'TS01000002'])]);
        expect(fn () => app(SwitchEmecef::class)->handle($this->branch->id, true))
            ->toThrow(SaleRefused::class, 'Ce jeton appartient à un autre IFU (0202399999999).');
        expect(app(Emecef::class)->enabled($this->branch->id))->toBeFalse();
    });

    it('se règle dans Réglages › Caisse, salle par salle, par la direction', function (): void {
        fakeDgi();

        $page = Livewire::actingAs($this->director)->test(SalesSettings::class)
            ->assertSee('Factures normalisées (e-MECeF)')
            ->assertSee('Choisissez une salle en haut');

        $page->call('pick', $this->branch->id)
            ->assertSee('Enregistrez d\'abord l\'IFU et le jeton.')
            ->set('emecefIfu', '123')->set('emecefToken', EMECEF_TOKEN)->call('saveEmecef')
            ->assertSet('errorField', 'emecef')->assertSee('L\'IFU compte 13 chiffres.')
            ->set('emecefIfu', EMECEF_IFU)->set('emecefGroup', 'B')->call('saveEmecef')
            ->assertSet('emecefToken', '')
            ->assertSee('e-MECeF enregistré.')
            ->call('switchEmecef')
            ->assertSee('e-MECeF allumé : la DGI a répondu.')
            ->assertSee('Machine TS01000001');

        expect(app(Emecef::class)->account($this->branch->id)?->tax_group)->toBe(EmecefTaxGroup::B)
            ->and(app(Emecef::class)->enabled($this->branch->id))->toBeTrue()
            ->and(app(Emecef::class)->enabled($this->other->id))->toBeFalse();
        // Le jeton n'est jamais renvoyé à la page.
        expect($page->html())->not->toContain(EMECEF_TOKEN);

        Livewire::actingAs($this->manager)->test(SalesSettings::class)->assertForbidden();
    });
});
