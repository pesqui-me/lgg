<?php

declare(strict_types=1);

use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Clients\Events\ClientsMerged;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Inventory\Actions\ReceiveStock;
use App\Modules\Inventory\Actions\SaveProduct;
use App\Modules\Inventory\Contracts\Stock;
use App\Modules\Inventory\Data\ProductInput;
use App\Modules\Inventory\Data\ReceiptInput;
use App\Modules\Inventory\Enums\ProductCategory;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Sales\Actions\EmailQuote;
use App\Modules\Sales\Actions\IssueQuote;
use App\Modules\Sales\Actions\RecordSale;
use App\Modules\Sales\Actions\SaveQuoteRule;
use App\Modules\Sales\Data\InvoiceCustomer;
use App\Modules\Sales\Data\NewQuote;
use App\Modules\Sales\Data\NewSale;
use App\Modules\Sales\Data\PaymentInput;
use App\Modules\Sales\Data\SaleLineInput;
use App\Modules\Sales\Data\SaleProductInput;
use App\Modules\Sales\Enums\InvoiceKind;
use App\Modules\Sales\Enums\PaymentMethod;
use App\Modules\Sales\Exceptions\SaleRefused;
use App\Modules\Sales\Jobs\SendSaleQuote;
use App\Modules\Sales\Livewire\QuoteList;
use App\Modules\Sales\Livewire\SaleDesk;
use App\Modules\Sales\Livewire\SaleShow;
use App\Modules\Sales\Mail\SaleInvoiceMail;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Models\SalePayment;
use App\Modules\Sales\Models\SaleQuote;
use App\Modules\Sales\Queries\BranchClock;
use App\Modules\Sales\Queries\Quotes;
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
    $this->company = new InvoiceCustomer('Atlantique Services SARL', '0000000000000', 'Lot 000, Cotonou', 'compta@atlantique.example.test');
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

/**
 * Le ticket de la maquette, en pro-forma : Mensuel (à la suite), 2 eaux, 1 barre, remise de 15 %
 * accordée par le gérant. Total 16 235 F.
 */
function quoteCart(object $test, ?int $personId = -1, int $discount = 2865, ?int $approvedBy = -1): NewQuote
{
    $personId = $personId === -1 ? $test->person->id : $personId;

    return new NewQuote(new NewSale(
        $personId,
        $test->branch->id,
        $personId === null ? [] : [new SaleLineInput($test->monthly->public_id, CarbonImmutable::parse('2026-12-15'))],
        [],
        $discount,
        $discount > 0 ? 'Client fidèle' : null,
        products: [new SaleProductInput($test->water->public_id, 2), new SaleProductInput($test->bar->public_id)],
        discountApprovedBy: $approvedBy === -1 ? $test->manager->id : $approvedBy,
    ), $discount > 0 ? 15 : 0, $personId === null ? [] : [true]);
}

function quoteMoney(int $minor): string
{
    return Money::of($minor, 'XOF')->format('fr');
}

describe('faire un pro-forma', function (): void {
    it('recopie le ticket aux prix du jour, valable 30 jours, sans rien encaisser', function (): void {
        Queue::fake();
        $stock = fn (): ?int => collect(app(Stock::class)->sellable($this->branch->id, 'fr'))->firstWhere('publicId', $this->water->public_id)?->stock;
        $before = $stock();

        $quote = app(IssueQuote::class)->handle(quoteCart($this), $this->company, $this->reception->id);

        expect(app(Quotes::class)->reference($quote))->toBe('CAL-P-2026-0001')
            ->and($quote->customer_name)->toBe('Atlantique Services SARL')
            ->and($quote->person_id)->toBe($this->person->id)
            ->and($quote->valid_until->toDateString())->toBe('2027-01-14')
            ->and(array_column($quote->lines, 'label'))->toBe(['Mensuel musculation · 1 mois', 'Eau minérale 50 cl', 'Barre protéinée', 'Remise 15 %'])
            ->and(array_column($quote->lines, 'amount_minor'))->toBe([17500, 600, 1000, -2865])
            ->and($quote->total_minor)->toBe(16235)
            ->and($quote->words)->toBe('Arrêté le présent pro-forma à la somme de seize mille deux cent trente-cinq francs CFA.')
            ->and($quote->cart['products'])->toBe([$this->water->public_id => 2, $this->bar->public_id => 1])
            ->and($quote->cart['discount_percent'])->toBe(15)
            ->and($quote->cart['discount_approved_by'])->toBe($this->manager->id);
        // Rien n'est encaissé : pas de vente, pas de paiement, le stock ne bouge pas.
        expect(Sale::query()->count())->toBe(0)
            ->and(SalePayment::query()->count())->toBe(0)
            ->and($stock())->toBe($before)
            ->and($before)->toBe(10);
        Queue::assertPushed(SendSaleQuote::class, fn (SendSaleQuote $job): bool => $job->quoteId === $quote->id);
    });

    it('numérote par salle et par année, et ne change plus une fois fait', function (): void {
        $first = app(IssueQuote::class)->handle(quoteCart($this), $this->company, $this->reception->id);
        $second = app(IssueQuote::class)->handle(quoteCart($this, discount: 0), new InvoiceCustomer('Koffi Démo'), $this->reception->id);
        app(BranchContext::class)->set($this->other->id);
        $elsewhere = app(IssueQuote::class)->handle(new NewQuote(new NewSale($this->person->id, $this->other->id, [new SaleLineInput($this->monthly->public_id, CarbonImmutable::parse('2026-12-15'))], [])), $this->company, $this->manager->id);
        CarbonImmutable::setTestNow('2027-01-02 09:00:00');
        app(BranchContext::class)->set($this->branch->id);
        $nextYear = app(IssueQuote::class)->handle(quoteCart($this, discount: 0), $this->company, $this->reception->id);

        expect(app(Quotes::class)->reference($second))->toBe('CAL-P-2026-0002')
            ->and(app(Quotes::class)->reference($elsewhere))->toBe('CTN-P-2026-0001')
            ->and(app(Quotes::class)->reference($nextYear))->toBe('CAL-P-2027-0001')
            ->and($second->total_minor)->toBe(19100)
            ->and(fn () => $first->update(['total_minor' => 1]))->toThrow(LogicException::class);
    });

    it('refuse ce qui ne peut pas attendre un paiement : offert, changement de formule, ardoise', function (NewSale $sale, string $error): void {
        expect(fn () => app(IssueQuote::class)->handle(new NewQuote($sale), $this->company, $this->reception->id))
            ->toThrow(SaleRefused::class, $error);
    })->with([
        'formule offerte' => fn () => [new NewSale($this->person->id, $this->branch->id, [new SaleLineInput($this->monthly->public_id, CarbonImmutable::parse('2026-12-15'))], [], discountReason: 'Geste', gift: true), 'Un pro-forma se paie plus tard'],
        'changement de formule' => fn () => [new NewSale($this->person->id, $this->branch->id, [new SaleLineInput($this->monthly->public_id, CarbonImmutable::parse('2026-12-15'), true)], []), 'Un changement de formule se fait à l\'encaissement'],
        'formule sans client' => fn () => [new NewSale(null, $this->branch->id, [new SaleLineInput($this->monthly->public_id, CarbonImmutable::parse('2026-12-15'))], []), ''],
        'ticket vide' => fn () => [new NewSale($this->person->id, $this->branch->id, [], []), ''],
    ]);

    it('demande le code du gérant au-delà de la remise de l\'accueil, et un nom', function (): void {
        expect(fn () => app(IssueQuote::class)->handle(quoteCart($this, approvedBy: null), $this->company, $this->reception->id))
            ->toThrow(SaleRefused::class)
            ->and(fn () => app(IssueQuote::class)->handle(quoteCart($this), new InvoiceCustomer(' A '), $this->reception->id))
            ->toThrow(SaleRefused::class);
        expect(SaleQuote::query()->count())->toBe(0);
    });

    it('se fait pour un client de passage, avec des produits seulement', function (): void {
        $quote = app(IssueQuote::class)->handle(quoteCart($this, personId: null, discount: 0), new InvoiceCustomer('Bar du Lac'), $this->reception->id);

        expect($quote->person_id)->toBeNull()
            ->and($quote->beneficiary)->toBeNull()
            ->and($quote->total_minor)->toBe(1600);
    });
});

describe('transformer un pro-forma en vente', function (): void {
    it('lie la vente au pro-forma, une seule fois', function (): void {
        $quote = app(IssueQuote::class)->handle(quoteCart($this), $this->company, $this->reception->id);
        $sale = fn (?int $personId = null): Sale => app(RecordSale::class)->handle(new NewSale(
            $personId ?? $this->person->id,
            $this->branch->id,
            [new SaleLineInput($this->monthly->public_id, CarbonImmutable::parse('2026-12-15'))],
            [new PaymentInput(PaymentMethod::Transfer, 16235, 'VIR-000')],
            2865,
            'Client fidèle',
            products: [new SaleProductInput($this->water->public_id, 2), new SaleProductInput($this->bar->public_id)],
            discountApprovedBy: $this->manager->id,
            quoteId: $quote->id,
        ), $this->reception->id);

        $someone = app(RegisterClient::class)->handle(new ClientInput('Afi', 'Démo', '+229 01 97 00 09 99'));
        expect(fn () => $sale($someone->id))->toThrow(SaleRefused::class, 'pas pour ce client');

        $sold = $sale();
        expect($sold->quote_id)->toBe($quote->id)
            ->and(app(Quotes::class)->sale($quote->fresh())?->id)->toBe($sold->id)
            ->and(fn () => $sale())->toThrow(SaleRefused::class, 'Ce pro-forma est déjà vendu : reçu CAL-');
        expect(app(Quotes::class)->paper($quote->fresh())->soldAs)->toBe('Vendu le 15/12/2026 · reçu '.$sold->reference('CAL').'.');
    });

    it('fait le pro-forma depuis la caisse, puis le transforme en vente', function (): void {
        Queue::fake();
        $desk = Livewire::actingAs($this->manager)->test(SaleDesk::class, ['clientRef' => $this->person->code])
            ->call('pickOffer', $this->monthly->offer->public_id)
            ->call('addProduct', $this->water->public_id)
            ->call('addProduct', $this->water->public_id)
            ->call('addProduct', $this->bar->public_id)
            ->call('pickDiscount', 15)
            ->call('pickReason', 'loyal')
            ->assertSee('Pro-forma')
            ->call('openQuote')
            ->assertSet('quoting', true)
            // Le client lui-même est proposé ; une entreprise se tape avec « Autre ».
            ->assertSet('quoteName', 'Koffi Démo')
            ->assertSee('CAL-P-2026-…')
            ->call('pickQuoteCompany', -1)
            ->set('quoteName', 'Atlantique Services SARL')
            ->set('quoteEmail', 'compta@atlantique.example.test')
            ->call('issueQuote')
            ->assertSet('quoting', false)
            ->assertSee('Pro-forma')
            ->assertSee('CAL-P-2026-0001')
            ->assertSee('prêt')
            ->assertSee('Pro-forma envoyé à compta@atlantique.example.test.')
            ->assertSee('jeudi 14 janvier');

        $quote = SaleQuote::query()->sole();
        expect($quote->total_minor)->toBe(16235);
        expect(Sale::query()->count())->toBe(0);

        $desk->call('convertQuote')
            ->assertSet('fromQuote', $quote->public_id)
            ->assertSee('Vente du pro-forma CAL-P-2026-0001 ('.quoteMoney(16235).').')
            ->assertSee('Encaisser '.quoteMoney(16235))
            ->set('payments.0.method', PaymentMethod::Transfer->value)
            ->call('save')
            ->assertSet('error', '');

        $sold = Sale::query()->sole();
        expect($sold->quote_id)->toBe($quote->id);
        Livewire::actingAs($this->manager)->test(SaleShow::class, ['sale' => $sold->public_id])
            ->assertSee('Pro-forma CAL-P-2026-0001')
            ->assertSee(route('sales.quote', $quote->public_id), false);
    });

    it('remet le panier d\'un pro-forma dans la caisse, aux prix du jour', function (): void {
        $quote = app(IssueQuote::class)->handle(quoteCart($this), $this->company, $this->reception->id);

        Livewire::actingAs($this->reception)->test(SaleDesk::class, ['quoteRef' => $quote->public_id])
            ->assertSet('personId', $this->person->id)
            ->assertSet('lines.0.offer', $this->monthly->public_id)
            ->assertSet('basket', [$this->water->public_id => 2, $this->bar->public_id => 1])
            ->assertSet('discountPercent', '15')
            ->assertSet('discountReasonKey', 'loyal')
            ->assertSet('discountApprovedBy', $this->manager->id)
            ->assertSet('fromQuote', $quote->public_id)
            ->assertSee('Encaisser '.quoteMoney(16235))
            ->assertSee('Prix du pro-forma garantis jusqu\'au jeudi 14 janvier.')
            ->assertDontSee('Le total a changé')
            // Un produit de plus : le ticket dit que le total a changé depuis le pro-forma.
            ->call('addProduct', $this->water->public_id)
            ->assertSee('Le total a changé depuis le pro-forma : '.quoteMoney(16235).' → '.quoteMoney(16490).' (prix du jour).')
            ->call('forgetQuote')
            ->assertSet('fromQuote', '');

        CarbonImmutable::setTestNow('2027-01-20 09:00:00');
        Livewire::actingAs($this->reception)->test(SaleDesk::class, ['quoteRef' => $quote->public_id])
            ->assertSee('Il a expiré le jeudi 14 janvier : ce sont les prix du jour.')
            ->assertDontSee('Prix du pro-forma garantis');
    });

    it('ne remet pas un pro-forma déjà vendu', function (): void {
        $quote = app(IssueQuote::class)->handle(quoteCart($this, personId: null, discount: 0), new InvoiceCustomer('Bar du Lac'), $this->reception->id);
        app(RecordSale::class)->handle(new NewSale(null, $this->branch->id, [], [new PaymentInput(PaymentMethod::Cash, 1600)], products: [new SaleProductInput($this->water->public_id, 2), new SaleProductInput($this->bar->public_id)], quoteId: $quote->id), $this->reception->id);

        Livewire::actingAs($this->reception)->test(SaleDesk::class, ['quoteRef' => $quote->public_id])
            ->assertSet('fromQuote', '')
            ->assertSet('basket', [])
            ->assertSee('Ce pro-forma est déjà vendu');
    });
});

describe('les pages du pro-forma', function (): void {
    it('montre le pro-forma en A4 à l\'équipe, avec « Transformer en vente », et en ligne à l\'entreprise', function (): void {
        $quote = app(IssueQuote::class)->handle(quoteCart($this), $this->company, $this->reception->id);

        $this->actingAs($this->reception)->get(route('sales.quote', $quote->public_id))->assertOk()
            ->assertSee('Pro-forma')
            ->assertSee('CAL-P-2026-0001')
            ->assertSee('Établi pour')
            ->assertSee('Valable jusqu\'au 14/01/2027, prix garantis jusqu\'à cette date. Rien n\'est encore payé.')
            ->assertSee('Transformer en vente')
            ->assertSee(route('sales.create', ['proforma' => $quote->public_id]), false);

        $this->get(app(Quotes::class)->link($quote))->assertOk()
            ->assertSee('NOGYM vous envoie ce pro-forma.', false)
            ->assertSee('Pro-forma en ligne')
            ->assertDontSee('Transformer en vente');
        $this->get(route('sales.quote.public', $quote->public_id))->assertForbidden();

        // Un pro-forma de Cotonou n'est pas trouvé depuis Calavi.
        app(BranchContext::class)->set($this->other->id);
        $theirs = app(IssueQuote::class)->handle(new NewQuote(new NewSale($this->person->id, $this->other->id, [new SaleLineInput($this->monthly->public_id, CarbonImmutable::parse('2026-12-15'))], [])), $this->company, $this->manager->id);
        app(BranchContext::class)->set($this->branch->id);
        $this->actingAs($this->reception)->get(route('sales.quote', $theirs->public_id))->assertNotFound();
    });

    it('le renvoie par e-mail à l\'entreprise', function (): void {
        $quote = app(IssueQuote::class)->handle(quoteCart($this), $this->company, $this->reception->id);
        Mail::assertSent(SaleInvoiceMail::class, fn (SaleInvoiceMail $mail): bool => $mail->paper->kind === InvoiceKind::Quote && $mail->hasTo('compta@atlantique.example.test'));
        Queue::fake();

        $this->actingAs($this->reception)->post(route('sales.quote.email', $quote->public_id))
            ->assertRedirect(route('sales.quote', $quote->public_id));
        Queue::assertPushed(SendSaleQuote::class);
        expect(app(EmailQuote::class)->handle(app(IssueQuote::class)->handle(quoteCart($this), new InvoiceCustomer('Sans E-mail SARL'), $this->reception->id)))->toBeNull();
    });

    it('liste les pro-formas en cours, vendus et expirés', function (): void {
        $open = app(IssueQuote::class)->handle(quoteCart($this), $this->company, $this->reception->id);
        CarbonImmutable::setTestNow('2026-11-01 09:00:00');
        app(IssueQuote::class)->handle(quoteCart($this, discount: 0), new InvoiceCustomer('Vieille Demande SARL'), $this->reception->id);
        CarbonImmutable::setTestNow('2026-12-15 09:35:00');

        Livewire::actingAs($this->reception)->test(QuoteList::class)
            ->assertSee('Atlantique Services SARL')
            ->assertSee('Jusqu\'au jeudi 14 janvier')
            ->assertDontSee('Vieille Demande SARL')
            ->call('pick', 'expired')
            ->assertSee('Vieille Demande SARL')
            ->assertSee('Expiré le')
            ->call('pick', 'sold')
            ->assertSee('Aucun pro-forma vendu.');
        expect(app(Quotes::class)->counts($this->branch->id))->toBe(['open' => 1, 'sold' => 0, 'expired' => 1])
            ->and($open->expiredOn('2027-01-14'))->toBeFalse()
            ->and($open->expiredOn('2027-01-15'))->toBeTrue();
    });

    it('suit la fiche gardée quand deux clients sont fusionnés', function (): void {
        $twin = app(RegisterClient::class)->handle(new ClientInput('Koffi', 'Démo Bis', '+229 01 97 00 07 77'));
        $quote = app(IssueQuote::class)->handle(quoteCart($this, personId: $twin->id, approvedBy: $this->manager->id), $this->company, $this->reception->id);

        event(new ClientsMerged($this->person->id, $twin->id));

        expect($quote->fresh()?->person_id)->toBe($this->person->id);
    });
});

/** La vente tirée du pro-forma, payée en espèces (la monnaie est rendue). */
function quoteSale(object $test, SaleQuote $quote): Sale
{
    $cart = quoteCart($test)->sale;

    return app(RecordSale::class)->handle(new NewSale(
        $cart->personId,
        $cart->branchId,
        [new SaleLineInput($test->monthly->public_id, CarbonImmutable::parse(app(BranchClock::class)->today($test->branch->id)))],
        [new PaymentInput(PaymentMethod::Cash, 20000)],
        $cart->discountMinor,
        $cart->discountReason,
        products: $cart->products,
        discountApprovedBy: $cart->discountApprovedBy,
        quoteId: $quote->id,
    ), $test->reception->id);
}

describe('les prix garantis du pro-forma', function (): void {
    it('vend aux prix du pro-forma tant qu\'il vaut, même si un prix a changé', function (): void {
        $quote = app(IssueQuote::class)->handle(quoteCart($this), $this->company, $this->reception->id);
        expect($quote->prices_held)->toBeTrue();
        // L'eau passe de 300 à 400 F après le pro-forma.
        app(SaveProduct::class)->handle(new ProductInput('Eau minérale 50 cl', ProductCategory::Drink, '400', 2), $this->water);

        Livewire::actingAs($this->reception)->test(SaleDesk::class, ['quoteRef' => $quote->public_id])
            ->assertSee('Encaisser '.quoteMoney(16235))
            ->assertSee('Prix du pro-forma garantis jusqu\'au jeudi 14 janvier.')
            ->assertDontSee('Le total a changé');

        $sale = quoteSale($this, $quote);
        $water = $sale->lines->firstWhere('product_ref', $this->water->public_id);
        expect($sale->total_minor)->toBe(16235)
            ->and($water?->unit_price_minor)->toBe(300)
            ->and($water?->list_price_minor)->toBe(400);
    });

    it('revient aux prix du jour une fois le pro-forma expiré', function (): void {
        $quote = app(IssueQuote::class)->handle(quoteCart($this), $this->company, $this->reception->id);
        app(SaveProduct::class)->handle(new ProductInput('Eau minérale 50 cl', ProductCategory::Drink, '400', 2), $this->water);
        CarbonImmutable::setTestNow('2027-01-15 09:00:00');
        openDrawer($this->reception->id, $this->branch->id);

        // 17 500 + 2 × 400 + 1 000 − 2 865.
        expect(quoteSale($this, $quote)->total_minor)->toBe(16435);
    });

    it('suit les réglages de la salle : durée de validité, et sans garantie, toujours les prix du jour', function (): void {
        app(SaveQuoteRule::class)->handle($this->branch->id, 'days', 15, $this->manager->id);
        app(SaveQuoteRule::class)->handle($this->branch->id, 'hold', false, $this->manager->id);
        $quote = app(IssueQuote::class)->handle(quoteCart($this), $this->company, $this->reception->id);
        expect($quote->prices_held)->toBeFalse()
            ->and($quote->valid_until->toDateString())->toBe('2026-12-30');
        $this->actingAs($this->reception)->get(route('sales.quote', $quote->public_id))
            ->assertSee('Valable jusqu\'au 30/12/2026. Rien n\'est encore payé.');

        app(SaveProduct::class)->handle(new ProductInput('Eau minérale 50 cl', ProductCategory::Drink, '400', 2), $this->water);
        Livewire::actingAs($this->reception)->test(SaleDesk::class, ['quoteRef' => $quote->public_id])
            ->assertDontSee('Prix du pro-forma garantis')
            // À la caisse, la remise reste de 15 % : sur 19 300 F, 2 895 F.
            ->assertSee('Le total a changé depuis le pro-forma : '.quoteMoney(16235).' → '.quoteMoney(16405).' (prix du jour).');
        expect(quoteSale($this, $quote)->total_minor)->toBe(16435);
    });
});
