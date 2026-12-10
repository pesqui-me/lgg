<?php

declare(strict_types=1);

use App\Modules\Catalog\Actions\CreateOffer;
use App\Modules\Catalog\Actions\SetOfferPrice;
use App\Modules\Catalog\Data\OfferInput;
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
use App\Modules\Site\Livewire\Purchase;
use App\Modules\Site\Livewire\Studio;
use App\Modules\Site\Mail\OrderReceiptMail;
use App\Modules\Site\Models\SiteOrder;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    Mail::fake();
    useLicence(['max_branches' => 2, 'modules' => ['online_payments']]);
    config(['payments.fedapay' => ['sandbox' => true, 'secret_key' => 'sk_test_demo', 'webhook_secret' => 'wh']]);

    $this->branch = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo', 'Calavi', 'Rue des Démos'));
    $this->offer = app(CreateOffer::class)->handle(new OfferInput('MENSUEL', ['fr' => 'Mensuel', 'en' => 'Monthly'], OfferKind::Membership, 1, DurationUnit::Month));
    app(SetOfferPrice::class)->handle($this->offer, $this->branch->id, '15000');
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

it('ne propose l\'achat en ligne que si un fournisseur est actif', function (): void {
    $this->get('/clubs/cal')->assertOk()->assertDontSee(route('site.purchase', ['club' => 'cal', 'offer' => $this->offer->public_id]));

    app(UpdatePaymentProviders::class)->handle(['fedapay' => true]);
    $this->get('/clubs/cal')->assertOk()->assertSee(route('site.purchase', ['club' => 'cal', 'offer' => $this->offer->public_id]));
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
