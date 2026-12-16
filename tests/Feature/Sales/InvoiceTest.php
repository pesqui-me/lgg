<?php

declare(strict_types=1);

use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Clients\Actions\AssignConvention;
use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Actions\SaveConvention;
use App\Modules\Clients\Contracts\Clients;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Clients\Data\ConventionInput;
use App\Modules\Clients\Models\Person;
use App\Modules\Identity\Actions\InviteStaff;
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
use App\Modules\Sales\Actions\CancelInvoice;
use App\Modules\Sales\Actions\CancelSale;
use App\Modules\Sales\Actions\EmailInvoice;
use App\Modules\Sales\Actions\IssueInvoice;
use App\Modules\Sales\Actions\RecordSale;
use App\Modules\Sales\Actions\RefundSaleLines;
use App\Modules\Sales\Data\InvoiceCustomer;
use App\Modules\Sales\Data\NewSale;
use App\Modules\Sales\Data\PaymentInput;
use App\Modules\Sales\Data\RefundRequest;
use App\Modules\Sales\Data\SaleLineInput;
use App\Modules\Sales\Data\SaleProductInput;
use App\Modules\Sales\Enums\InvoiceKind;
use App\Modules\Sales\Enums\PaymentMethod;
use App\Modules\Sales\Enums\RefundReason;
use App\Modules\Sales\Exceptions\SaleRefused;
use App\Modules\Sales\Jobs\SendSaleInvoice;
use App\Modules\Sales\Livewire\SaleShow;
use App\Modules\Sales\Mail\SaleInvoiceMail;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Models\SaleInvoice;
use App\Modules\Sales\Models\SaleLine;
use App\Modules\Sales\Queries\Invoices;
use App\Modules\Sales\Queries\SaleHistory;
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
    // Mardi 15 décembre, 10 h 35 à Calavi.
    CarbonImmutable::setTestNow('2026-12-15 09:35:00');
    $this->branch = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'));
    $this->other = app(CreateBranch::class)->handle(new NewBranch('CTN', 'Club Démo Cotonou', 'Africa/Porto-Novo'));
    $this->monthly = offerOnSale('Mensuel musculation', OfferKind::Membership, [$this->branch->id => '17500', $this->other->id => '17500'], 1, DurationUnit::Month);
    $this->person = app(RegisterClient::class)->handle(new ClientInput('Koffi', 'Démo', '+229 01 97 00 02 31'));
    $this->water = app(SaveProduct::class)->handle(new ProductInput('Eau minérale 50 cl', ProductCategory::Drink, '300', 2));
    $this->bar = app(SaveProduct::class)->handle(new ProductInput('Barre protéinée', ProductCategory::Supplement, '1000', 2));
    app(ReceiveStock::class)->handle(new ReceiptInput($this->branch->id, $this->water->public_id, 10, '150'));
    app(ReceiveStock::class)->handle(new ReceiptInput($this->branch->id, $this->bar->public_id, 5, '500'));
    $this->manager = app(InviteStaff::class)->handle(new NewStaff('Rachid Démo', 'gerant@example.test', Role::Manager, $this->branch->id));
    $this->reception = app(InviteStaff::class)->handle(new NewStaff('Aïcha Démo', 'accueil@example.test', Role::Reception, $this->branch->id));
    openDrawer($this->manager->id, $this->branch->id);
    openDrawer($this->reception->id, $this->branch->id);
    app(BranchContext::class)->set($this->branch->id);
    $this->company = new InvoiceCustomer('  Atlantique   Services SARL ', '0000000000000', 'Lot 000, Cotonou', 'compta@atlantique.example.test');
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

/**
 * La vente de la maquette : Mensuel (à partir du ven. 18), 2 eaux, 1 barre, remise de 15 % accordée
 * par le gérant, 20 000 F en espèces, 3 765 F rendus. Total 16 235 F.
 *
 * @param  list<PaymentInput>|null  $payments
 */
function invoiceSale(object $test, ?array $payments = null, ?int $personId = -1): Sale
{
    return app(RecordSale::class)->handle(new NewSale(
        $personId === -1 ? $test->person->id : $personId,
        $test->branch->id,
        $personId === null ? [] : [new SaleLineInput($test->monthly->public_id, CarbonImmutable::parse('2026-12-18'))],
        $payments ?? [new PaymentInput(PaymentMethod::Cash, 20000)],
        $personId === null ? 0 : 2865,
        $personId === null ? null : 'Client fidèle',
        products: [new SaleProductInput($test->water->public_id, 2), new SaleProductInput($test->bar->public_id)],
        discountApprovedBy: $personId === null ? null : $test->manager->id,
    ), $test->reception->id);
}

function invoiceMoney(int $minor): string
{
    return Money::of($minor, 'XOF')->format('fr');
}

describe('la facture d\'une vente', function (): void {
    it('recopie la vente : lignes, remise, total en lettres, paiement, en-tête et client', function (): void {
        $sale = invoiceSale($this);

        $invoice = app(IssueInvoice::class)->handle($sale, $this->company, $this->reception->id);
        $code = app(Clients::class)->findById($this->person->id)?->code;

        expect(app(Invoices::class)->reference($invoice))->toBe('CAL-F-2026-0001')
            ->and($invoice->kind)->toBe(InvoiceKind::Invoice)
            ->and($invoice->customer_name)->toBe('Atlantique Services SARL')
            ->and($invoice->customer_tax_id)->toBe('0000000000000')
            ->and($invoice->beneficiary)->toBe('Koffi Démo ('.$code.')')
            ->and(array_column($invoice->lines, 'label'))->toBe(['Mensuel musculation · 1 mois', 'Eau minérale 50 cl', 'Barre protéinée', 'Remise 15 %'])
            ->and(array_column($invoice->lines, 'amount_minor'))->toBe([17500, 600, 1000, -2865])
            ->and($invoice->lines[1]['detail'])->toBe(['2 × '.invoiceMoney(300)])
            ->and($invoice->lines[0]['detail'])->toBe(['Début le 18/12/2026'])
            ->and($invoice->total_minor)->toBe(16235)
            ->and($invoice->words)->toBe('Arrêtée la présente facture à la somme de seize mille deux cent trente-cinq francs CFA.')
            ->and($invoice->payment_note)->toBe('Payée le 15/12/2026 en espèces · reçu CAL-000001.')
            ->and($invoice->issuer['name'])->not->toBe('')
            ->and($invoice->locale)->toBe('fr');

        // Partie à la comptabilité, avec le lien en ligne.
        Mail::assertSent(SaleInvoiceMail::class, fn (SaleInvoiceMail $mail): bool => $mail->hasTo('compta@atlantique.example.test')
            && $mail->paper->reference === 'CAL-F-2026-0001'
            && str_contains($mail->render(), 'Voir la facture en ligne'));
    });

    it('dit ce qui reste à payer quand la vente n\'est pas soldée', function (): void {
        app(UpdateSetting::class)->handle('sales.allow_credit', true, SettingScope::Branch, $this->branch->id);
        $sale = invoiceSale($this, [new PaymentInput(PaymentMethod::MobileMoney, 10000, 'MM-0001')]);

        $invoice = app(IssueInvoice::class)->handle($sale, new InvoiceCustomer('Atlantique Services SARL'), $this->reception->id);

        expect($invoice->payment_note)->toBe('Déjà payé : '.invoiceMoney(10000).' · reste à payer : '.invoiceMoney(6235).' · reçu CAL-000001.');
        // Pas d'e-mail : rien ne part.
        Mail::assertNotSent(SaleInvoiceMail::class);
    });

    it('numérote par salle, par sorte et par année', function (): void {
        $first = app(IssueInvoice::class)->handle(invoiceSale($this), $this->company, $this->reception->id);
        $second = app(IssueInvoice::class)->handle(invoiceSale($this), $this->company, $this->reception->id);
        $credit = app(CancelInvoice::class)->handle($first, 'Mauvaise entreprise', $this->manager->id);

        app(BranchContext::class)->set($this->other->id);
        openDrawer($this->reception->id, $this->other->id);
        $elsewhere = app(RecordSale::class)->handle(new NewSale($this->person->id, $this->other->id, [new SaleLineInput($this->monthly->public_id, CarbonImmutable::parse('2026-12-18'))], [new PaymentInput(PaymentMethod::Cash, 17500)]), $this->reception->id);
        $theirs = app(IssueInvoice::class)->handle($elsewhere, $this->company, $this->reception->id);
        app(BranchContext::class)->set($this->branch->id);

        CarbonImmutable::setTestNow('2027-01-02 09:00:00');
        $nextYear = app(IssueInvoice::class)->handle(invoiceSale($this), $this->company, $this->reception->id);

        $refs = array_map(fn (SaleInvoice $i): string => app(Invoices::class)->reference($i), [$first, $second, $credit, $theirs, $nextYear]);
        expect($refs)->toBe(['CAL-F-2026-0001', 'CAL-F-2026-0002', 'CAL-A-2026-0001', 'CTN-F-2026-0001', 'CAL-F-2027-0001']);
    });

    it('vérifie l\'entreprise : nom, IFU, adresse, e-mail', function (string $name, ?string $taxId, ?string $email, string $message): void {
        $sale = invoiceSale($this);

        expect(fn () => app(IssueInvoice::class)->handle($sale, new InvoiceCustomer($name, $taxId, null, $email), $this->reception->id))
            ->toThrow(SaleRefused::class, $message);
        expect(SaleInvoice::query()->count())->toBe(0);
    })->with([
        'nom trop court' => [' A ', null, null, 'Le nom de l\'entreprise doit faire entre 2 et 120 caractères.'],
        'IFU trop long' => ['Atlantique', str_repeat('1', 41), null, 'L\'IFU ne peut pas dépasser 40 caractères.'],
        'e-mail faux' => ['Atlantique', null, 'compta@', 'Cette adresse e-mail n\'est pas valide.'],
    ]);
});

describe('l\'avoir', function (): void {
    it('une seule facture en cours ; l\'avoir l\'annule en négatif et en permet une nouvelle', function (): void {
        $sale = invoiceSale($this);
        $invoice = app(IssueInvoice::class)->handle($sale, $this->company, $this->reception->id);

        expect(fn () => app(IssueInvoice::class)->handle($sale, $this->company, $this->reception->id))
            ->toThrow(SaleRefused::class, 'Cette vente a déjà la facture CAL-F-2026-0001.');

        $director = app(InviteStaff::class)->handle(new NewStaff('Direction Démo', 'direction@example.test', Role::Director));
        $credit = app(CancelInvoice::class)->handle($invoice, '  Mauvaise   entreprise ', $this->manager->id);
        // La direction voit l'avoir.
        expect(StaffNotification::query()->where('rule_code', 'sales.credit_note_issued.direction')->sole())
            ->staff_id->toBe($director->id)
            ->data->toMatchArray(['reference' => 'CAL-A-2026-0001', 'invoice' => 'CAL-F-2026-0001', 'customer' => 'Atlantique Services SARL', 'amount_minor' => 16235, 'reason' => 'Mauvaise entreprise']);

        expect($credit->kind)->toBe(InvoiceKind::Credit)
            ->and($credit->cancels_id)->toBe($invoice->id)
            ->and($credit->reason)->toBe('Mauvaise entreprise')
            ->and(array_column($credit->lines, 'amount_minor'))->toBe([-17500, -600, -1000, 2865])
            ->and($credit->total_minor)->toBe(-16235)
            ->and($credit->words)->toBe('Arrêté le présent avoir à la somme de seize mille deux cent trente-cinq francs CFA.')
            ->and($credit->customer_email)->toBe('compta@atlantique.example.test')
            ->and(app(Invoices::class)->active($sale->fresh()))->toBeNull();
        Mail::assertSent(SaleInvoiceMail::class, fn (SaleInvoiceMail $mail): bool => $mail->paper->reference === 'CAL-A-2026-0001'
            && $mail->paper->cancels === 'Annule la facture CAL-F-2026-0001 du 15/12/2026.');

        expect(fn () => app(CancelInvoice::class)->handle($invoice, 'Encore', $this->manager->id))
            ->toThrow(SaleRefused::class, 'Cette facture est déjà annulée par l\'avoir CAL-A-2026-0001.')
            ->and(fn () => app(CancelInvoice::class)->handle($credit, 'Encore', $this->manager->id))
            ->toThrow(SaleRefused::class, 'Un avoir ne s\'annule pas.')
            ->and(fn () => app(CancelInvoice::class)->handle(app(IssueInvoice::class)->handle($sale, $this->company, $this->reception->id), 'x', $this->manager->id))
            ->toThrow(SaleRefused::class, 'Le motif doit faire entre 3 et 200 caractères.');

        expect(app(Invoices::class)->reference(app(Invoices::class)->active($sale->fresh()) ?? $invoice))->toBe('CAL-F-2026-0002');
        $paper = app(Invoices::class)->paper($invoice->fresh() ?? $invoice);
        expect($paper->cancelledBy)->toBe('Annulée par l\'avoir CAL-A-2026-0001 du 15/12/2026.');
    });

    it('ne se modifie ni ne se supprime : une facture émise est figée', function (): void {
        $invoice = app(IssueInvoice::class)->handle(invoiceSale($this), $this->company, $this->reception->id);

        expect(fn () => $invoice->update(['customer_name' => 'Autre']))->toThrow(LogicException::class)
            ->and(fn () => $invoice->delete())->toThrow(LogicException::class);
    });
});

describe('les retours', function (): void {
    it('facture net de ce qui a été rendu, et signale une facture dépassée par un retour', function (): void {
        $sale = invoiceSale($this);
        $water = $sale->lines->firstOrFail(fn (SaleLine $l): bool => $l->label === 'Eau minérale 50 cl');
        app(RefundSaleLines::class)->handle($sale, new RefundRequest([$water->id => 2], RefundReason::Defective, method: PaymentMethod::Cash, approvedBy: $this->manager->id), $this->reception->id);

        $invoice = app(IssueInvoice::class)->handle($sale->fresh() ?? $sale, $this->company, $this->reception->id);
        $lines = $invoice->lines;
        $returned = end($lines);

        expect($returned['label'])->toBe('Articles rendus')
            ->and($returned['detail'])->toBe(['2 × Eau minérale 50 cl'])
            ->and($invoice->total_minor)->toBe(16235 + $returned['amount_minor'])
            ->and(app(Invoices::class)->outdated($sale->fresh() ?? $sale, $invoice))->toBeFalse();

        // Un retour après la facture : elle ne correspond plus à la vente.
        $bar = $sale->lines->firstOrFail(fn (SaleLine $l): bool => $l->label === 'Barre protéinée');
        app(RefundSaleLines::class)->handle($sale->fresh() ?? $sale, new RefundRequest([$bar->id => 1], RefundReason::Defective, method: PaymentMethod::Cash, approvedBy: $this->manager->id), $this->reception->id);
        expect(app(Invoices::class)->outdated($sale->fresh() ?? $sale, $invoice))->toBeTrue();
    });

    it('refuse une vente annulée : rien à facturer', function (): void {
        $sale = invoiceSale($this);
        app(CancelSale::class)->handle($sale, RefundReason::Mistake, '', $this->reception->id);

        expect(fn () => app(IssueInvoice::class)->handle($sale->fresh() ?? $sale, $this->company, $this->reception->id))
            ->toThrow(SaleRefused::class, 'Rien à facturer');
    });
});

describe('les entreprises proposées', function (): void {
    it('reprend l\'entreprise déjà facturée pour ce client, puis sa convention', function (): void {
        $atlantic = app(SaveConvention::class)->handle(new ConventionInput('Banque Démo', 'BD', '#1D5FC4'));
        app(AssignConvention::class)->handle(Person::query()->findOrFail($this->person->id), $atlantic);
        // Un autre membre de la convention a déjà eu sa facture : ses champs sont repris.
        $colleague = app(RegisterClient::class)->handle(new ClientInput('Awa', 'Démo', '+229 01 97 00 02 32'));
        app(IssueInvoice::class)->handle(invoiceSale($this, null, $colleague->id), new InvoiceCustomer('Banque Démo', '1111111111111', 'Rue 1, Cotonou', 'compta@banque.example.test'), $this->reception->id);
        app(IssueInvoice::class)->handle(invoiceSale($this), $this->company, $this->reception->id);

        $list = app(Invoices::class)->suggestions(invoiceSale($this));

        expect(array_map(fn (array $s): string => $s['customer']->name, $list))->toBe(['Atlantique Services SARL', 'Banque Démo'])
            ->and(array_column($list, 'from'))->toBe(['past', 'convention'])
            ->and($list[1]['customer']->taxId)->toBe('1111111111111')
            ->and(app(Invoices::class)->suggestions(invoiceSale($this, null, null)))->toBe([]);
    });
});

describe('l\'écran de la vente', function (): void {
    it('l\'accueil fait la facture depuis la vente ; le gérant seul fait l\'avoir', function (): void {
        $sale = invoiceSale($this);
        app(IssueInvoice::class)->handle(invoiceSale($this), $this->company, $this->reception->id);

        $page = Livewire::actingAs($this->reception)->test(SaleShow::class, ['sale' => $sale->public_id])
            ->assertSee('Faire une facture')
            ->call('openInvoice')
            // L'entreprise déjà facturée pour Koffi est choisie d'office, ses champs repris.
            ->assertSet('company', 0)
            ->assertSet('invoiceEmail', 'compta@atlantique.example.test')
            ->assertSee('Déjà facturée pour Koffi.')
            ->assertSee('CAL-F-2026-…')
            ->set('invoiceAddress', 'Lot 12, Cotonou')
            ->assertSee('Lot 12, Cotonou')
            ->call('issueInvoice')
            ->assertSet('invoicing', false)
            ->assertSee('Facture CAL-F-2026-0002 émise')
            ->assertSee('Envoyée à compta@atlantique.example.test.')
            ->assertSeeText('Facture CAL-F-2026-0002 émise pour Atlantique Services SARL par Aïcha Démo, envoyée à compta@atlantique.example.test.')
            ->assertDontSee('Faire une facture')
            ->assertDontSee('Faire un avoir');
        $page->call('openCredit')->assertForbidden();

        Livewire::actingAs($this->manager)->test(SaleShow::class, ['sale' => $sale->public_id])
            ->call('openCredit')
            ->set('creditWhy', 'Adresse fausse')
            ->call('creditInvoice')
            ->assertSee('Avoir CAL-A-2026-0001 émis')
            ->assertSee('La facture CAL-F-2026-0002 est annulée.')
            ->assertSeeText('Avoir CAL-A-2026-0001 : facture CAL-F-2026-0002 annulée par Rachid Démo. Motif : Adresse fausse')
            ->assertSee('Faire une facture');
    });

    it('« Autre » : on tape l\'entreprise ; le client de passage n\'a rien de proposé', function (): void {
        $sale = invoiceSale($this, null, null);

        Livewire::actingAs($this->reception)->test(SaleShow::class, ['sale' => $sale->public_id])
            ->call('openInvoice')
            ->assertSet('company', -1)
            ->assertSee('Nom de l\'entreprise')
            ->set('invoiceName', 'Cabinet Démo')
            ->call('issueInvoice')
            ->assertSee('Pas d\'e-mail : imprimez-la ou envoyez le lien.');

        $invoice = SaleInvoice::query()->sole();
        expect($invoice->customer_name)->toBe('Cabinet Démo')
            ->and($invoice->beneficiary)->toBeNull();
    });

    it('renvoie la facture à la comptabilité', function (): void {
        $sale = invoiceSale($this);
        $invoice = app(IssueInvoice::class)->handle($sale, $this->company, $this->reception->id);
        Queue::fake();

        Livewire::actingAs($this->reception)->test(SaleShow::class, ['sale' => $sale->public_id])
            ->call('emailInvoice')
            ->assertSee('renvoyée à compta@atlantique.example.test');

        Queue::assertPushed(SendSaleInvoice::class, fn (SendSaleInvoice $job): bool => $job->invoiceId === $invoice->id);
        expect(app(EmailInvoice::class)->handle(app(IssueInvoice::class)->handle(invoiceSale($this, null, null), new InvoiceCustomer('Sans e-mail'), null)))->toBeNull();
    });
});

describe('la facture en page A4 et en ligne', function (): void {
    it('s\'imprime à l\'accueil, s\'ouvre en ligne avec le lien signé, pas d\'une autre salle', function (): void {
        $sale = invoiceSale($this);
        $invoice = app(IssueInvoice::class)->handle($sale, $this->company, $this->reception->id);

        $this->actingAs($this->reception)->get(route('sales.invoice', $invoice->public_id))->assertOk()
            ->assertSee('CAL-F-2026-0001')
            ->assertSee('Atlantique Services SARL')
            ->assertSee('Arrêtée la présente facture à la somme de seize mille deux cent trente-cinq francs CFA.')
            ->assertSeeText('Payée le 15/12/2026 en espèces · reçu CAL-000001.');

        $link = app(Invoices::class)->link($invoice);
        auth()->logout();
        $this->get($link)->assertOk()->assertSee('CAL-F-2026-0001')->assertSee('noindex', false);
        $this->get(route('sales.invoice.public', $invoice->public_id))->assertForbidden();

        // Une facture de Cotonou n'est pas trouvée depuis Calavi.
        app(BranchContext::class)->set($this->other->id);
        openDrawer($this->reception->id, $this->other->id);
        $elsewhere = app(RecordSale::class)->handle(new NewSale($this->person->id, $this->other->id, [new SaleLineInput($this->monthly->public_id, CarbonImmutable::parse('2026-12-18'))], [new PaymentInput(PaymentMethod::Cash, 17500)]), $this->reception->id);
        $theirs = app(IssueInvoice::class)->handle($elsewhere, $this->company, $this->reception->id);
        app(BranchContext::class)->set($this->branch->id);
        $this->actingAs($this->reception)->get(route('sales.invoice', $theirs->public_id))->assertNotFound();
    });

    it('apparaît dans l\'historique de la vente', function (): void {
        $sale = invoiceSale($this);
        app(IssueInvoice::class)->handle($sale, new InvoiceCustomer('Atlantique Services SARL'), $this->reception->id);

        $texts = array_column(app(SaleHistory::class)->for($sale->fresh() ?? $sale, 'Africa/Porto-Novo', 'fr'), 'text');

        expect($texts)->toContain('Facture CAL-F-2026-0001 émise pour Atlantique Services SARL par Aïcha Démo.');
    });
});
