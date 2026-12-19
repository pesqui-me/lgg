<?php

declare(strict_types=1);

use App\Modules\Catalog\Actions\SetOfferPrice;
use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Payments\Actions\ConfirmPayment;
use App\Modules\Payments\Actions\UpdatePaymentProviders;
use App\Modules\Payments\Data\GatewayStatus;
use App\Modules\Payments\Enums\Provider;
use App\Modules\Payments\Models\Payment;
use App\Modules\Site\Livewire\OrderList;
use App\Modules\Site\Livewire\Purchase;
use App\Modules\Site\Livewire\Studio;
use App\Modules\Site\Mail\OrderReceiptMail;
use App\Modules\Site\Models\SiteOrder;
use App\Support\Branches\BranchContext;
use App\Support\Money\Money;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    Mail::fake();
    useLicence(['max_branches' => 2, 'modules' => ['online_payments']]);
    config(['payments.fedapay' => ['sandbox' => true, 'secret_key' => 'sk_test_demo', 'webhook_secret' => 'wh']]);

    $this->branch = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo', 'Calavi', 'Rue des Démos'));
    $this->offer = offerOnSale('Mensuel', OfferKind::Membership, [$this->branch->id => '15000'], 1, DurationUnit::Month, names: ['en' => 'Monthly']);
    $this->owner = app(InviteStaff::class)->handle(new NewStaff('Propriétaire Démo', 'owner@example.test', Role::Owner));
});

it('présente les clubs et les offres sur l\'accueil, dans la langue choisie', function (): void {
    $this->get('/?lang=fr')->assertOk()
        ->assertSee('Club Démo Calavi')
        ->assertSee('Mensuel')
        ->assertSee('15')
        ->assertSee('data-theme="night"', false);

    $this->get('/?lang=en')->assertOk()->assertSee('Monthly')->assertSee('Our clubs');
    // La langue reste choisie pour la suite de la visite.
    $this->get('/clubs/cal')->assertOk()->assertSee('Monthly');
});

it('ne propose le paiement en ligne que si un fournisseur est actif, sinon la réservation', function (): void {
    // Chaque offre a sa page ; sans paiement en ligne, on réserve et on paie à l'accueil.
    $page = route('site.purchase', ['club' => 'cal', 'offer' => $this->offer->offer->public_id]);
    $this->get('/clubs/cal?lang=fr')->assertOk()->assertSee($page)->assertSee('réservez ici et payez à l\'accueil du club')->assertSee('Choisir');
    $this->get($page.'?lang=fr')->assertOk()->assertSee('payez à l\'accueil sous 48 h')->assertSee('wire:click="openSheet(true)"', false)->assertDontSee('wire:click="openSheet(false)"', false);

    app(UpdatePaymentProviders::class)->handle(['fedapay' => true]);
    $this->get('/clubs/cal')->assertOk()->assertSee($page)->assertSee('Choisir');
    $this->get($page)->assertOk()->assertSee('wire:click="openSheet(false)"', false);
    // L'ancienne adresse d'achat d'une durée mène à la page de l'offre, la durée choisie.
    $this->get('/clubs/cal/acheter/'.$this->offer->public_id)->assertRedirect('/clubs/cal/offres/'.$this->offer->public_id);
    $this->get(route('site.purchase', ['club' => 'cal', 'offer' => $this->offer->public_id]))->assertOk()->assertSee('Mensuel');
    $this->get('/clubs/inconnu')->assertNotFound();
});

it('enregistre la commande au prix du jour, encaisse et envoie le reçu', function (): void {
    app(UpdatePaymentProviders::class)->handle(['fedapay' => true]);

    Livewire::test(Purchase::class, ['club' => 'cal', 'offer' => $this->offer->public_id])
        ->set('name', 'Client Démo')
        ->set('email', 'Client@Example.test')
        ->set('phone', '+229 01 00 00 00')
        ->call('submit')
        ->assertHasNoErrors()
        ->assertRedirect();

    $order = SiteOrder::query()->firstOrFail();
    $payment = Payment::query()->firstOrFail();
    expect($order->amount_minor)->toBe(15000)
        ->and($order->customer_email)->toBe('client@example.test')
        ->and($order->code)->toMatch('/^[A-Z2-9]{6}$/')
        ->and($order->payment_public_id)->toBe($payment->public_id)
        ->and($payment->purpose)->toBe('site_order')
        ->and($payment->return_url)->toBe(route('site.order', $order));

    $this->get(route('site.order', $order))->assertOk()->assertSee(route('payments.checkout', $payment));

    // Le fournisseur confirme l'encaissement.
    app(ConfirmPayment::class)->handle($payment, Provider::FedaPay, '77', 'webhook',
        new GatewayStatus('77', true, false, 'approved', 15000, 'XOF', $payment->public_id));

    expect($order->refresh()->isPaid())->toBeTrue();
    Mail::assertSent(OrderReceiptMail::class, fn (OrderReceiptMail $m): bool => $m->hasTo('client@example.test'));
    $this->get(route('site.order', $order))->assertOk()->assertSee($order->code);
});

it('refuse les coordonnées incomplètes', function (): void {
    app(UpdatePaymentProviders::class)->handle(['fedapay' => true]);

    Livewire::test(Purchase::class, ['club' => 'cal', 'offer' => $this->offer->public_id])
        ->set('name', '')
        ->set('email', 'pas-un-email')
        ->set('phone', 'abc')
        ->call('submit')
        ->assertHasErrors(['name', 'email', 'phone']);

    expect(SiteOrder::query()->count())->toBe(0);
});

it('laisse la direction modifier les textes du site, langue par langue', function (): void {
    Livewire::actingAs($this->owner)->test(Studio::class)
        ->set('texts.hero_title.fr', 'Le club qui vous ressemble')
        ->set('texts.hero_title.en', '')
        ->call('save');
    app()->forgetScopedInstances();

    $this->get('/?lang=fr')->assertSee('Le club qui vous ressemble');
    // Pas de texte anglais : la langue principale est reprise.
    $this->get('/?lang=en')->assertSee('Le club qui vous ressemble');

    $manager = app(InviteStaff::class)->handle(new NewStaff('Gérant Démo', 'gerant@example.test', Role::Manager, $this->branch->id));
    $this->actingAs($manager)->get(route('site.studio'))->assertForbidden();
});

it('montre les ventes en ligne à l\'accueil de la succursale et confirme le client reçu', function (): void {
    app(UpdatePaymentProviders::class)->handle(['fedapay' => true]);
    $other = app(CreateBranch::class)->handle(new NewBranch('FDS', 'Club Démo Fidjrossè', 'Africa/Porto-Novo'));
    app(SetOfferPrice::class)->handle($this->offer, $other->id, '12000');

    $paid = SiteOrder::query()->create([
        'code' => 'ABC234', 'branch_id' => $this->branch->id, 'offer_public_id' => $this->offer->public_id, 'offer_code' => 'MENSUEL',
        'offer_name' => 'Mensuel', 'amount' => Money::of(15000, 'XOF'), 'customer_name' => 'Client Démo',
        'customer_email' => 'client@example.test', 'customer_phone' => '0100000000', 'locale' => 'fr', 'paid_at' => now(),
    ]);
    SiteOrder::query()->create([
        'code' => 'XYZ789', 'branch_id' => $other->id, 'offer_public_id' => $this->offer->public_id, 'offer_code' => 'MENSUEL',
        'offer_name' => 'Mensuel', 'amount' => Money::of(12000, 'XOF'), 'customer_name' => 'Autre Client',
        'customer_email' => 'autre@example.test', 'customer_phone' => '0200000000', 'locale' => 'fr', 'paid_at' => now(),
    ]);

    $reception = app(InviteStaff::class)->handle(new NewStaff('Accueil Démo', 'accueil@example.test', Role::Reception, $this->branch->id));
    $coach = app(InviteStaff::class)->handle(new NewStaff('Coach Démo', 'coach@example.test', Role::Coach, $this->branch->id));
    $this->actingAs($coach)->get(route('site.orders'))->assertForbidden();

    app(BranchContext::class)->set($this->branch->id);
    Livewire::actingAs($reception)->test(OrderList::class)
        ->assertSee('ABC234')
        ->assertDontSee('XYZ789')
        ->set('search', 'abc234')
        ->assertSee('Client Démo')
        ->call('markHandled', $paid->public_id)
        ->assertDontSee('ABC234')
        ->set('filter', 'handled')
        ->assertSee('ABC234');

    expect($paid->refresh()->handled_at)->not->toBeNull()->and($paid->handled_by)->toBe($reception->id);
});
