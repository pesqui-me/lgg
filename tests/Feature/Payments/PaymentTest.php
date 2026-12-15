<?php

declare(strict_types=1);

use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Payments\Actions\ChooseProvider;
use App\Modules\Payments\Actions\ConfirmPayment;
use App\Modules\Payments\Actions\StartPayment;
use App\Modules\Payments\Actions\UpdatePaymentProviders;
use App\Modules\Payments\Contracts\Payments;
use App\Modules\Payments\Data\NewPayment;
use App\Modules\Payments\Enums\PaymentStatus;
use App\Modules\Payments\Enums\Provider;
use App\Modules\Payments\Events\PaymentSucceeded;
use App\Modules\Payments\Exceptions\PaymentRefused;
use App\Modules\Payments\Livewire\Checkout;
use App\Modules\Payments\Livewire\ProviderSettings;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentEvent;
use App\Support\Money\Money;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    Mail::fake();
    Http::preventStrayRequests();
    useLicence(['max_branches' => 2, 'modules' => ['online_payments']]);
    config([
        'payments.fedapay' => ['sandbox' => true, 'secret_key' => 'sk_test_demo', 'webhook_secret' => 'wh_fedapay_demo'],
        'payments.kkiapay' => ['sandbox' => true, 'public_key' => 'pk_demo', 'private_key' => 'tpk_demo', 'secret' => 'tsk_demo', 'webhook_secret' => 'wh_kkiapay_demo'],
    ]);
    $this->branch = app(CreateBranch::class)->handle(new NewBranch('A', 'Club Démo A', 'Africa/Porto-Novo'))->id;
    $this->owner = app(InviteStaff::class)->handle(new NewStaff('Propriétaire Démo', 'owner@example.test', Role::Owner));
    $this->manager = app(InviteStaff::class)->handle(new NewStaff('Gérant Démo', 'gerant@example.test', Role::Manager, $this->branch));
});

function enable(bool $fedapay, bool $kkiapay): void
{
    app(UpdatePaymentProviders::class)->handle(['fedapay' => $fedapay, 'kkiapay' => $kkiapay]);
}

function demoPayment(int $branchId, string $amount = '15000'): Payment
{
    return app(StartPayment::class)->handle(new NewPayment(
        $branchId,
        Money::fromDecimal($amount, 'XOF'),
        'Abonnement mensuel',
        'offer',
        'offre-demo',
        'https://example.test/merci',
        ['name' => 'Client Démo', 'email' => 'client@example.test'],
    ));
}

function fakeFedaPay(string $status = 'approved', int $amount = 15000, ?string $payment = null): void
{
    Http::fake([
        'sandbox-api.fedapay.com/v1/transactions/77/token' => Http::response(['token' => 'tok', 'url' => 'https://sandbox-process.fedapay.com/tok']),
        'sandbox-api.fedapay.com/v1/transactions/77' => fn () => Http::response(['v1/transaction' => [
            'id' => 77, 'status' => $status, 'amount' => $amount, 'currency' => ['iso' => 'XOF'],
            'custom_metadata' => ['payment' => $payment ?? Payment::query()->value('public_id')],
        ]]),
        'sandbox-api.fedapay.com/v1/transactions' => Http::response(['v1/transaction' => ['id' => 77, 'status' => 'pending']], 201),
    ]);
}

it('refuse d\'ouvrir un paiement sans fournisseur actif, ou sans licence', function (): void {
    expect(app(Payments::class)->isAvailable('XOF'))->toBeFalse();
    expect(fn () => demoPayment($this->branch))->toThrow(PaymentRefused::class);

    enable(true, false);
    expect(app(Payments::class)->isAvailable('XOF'))->toBeTrue()
        ->and(app(Payments::class)->isAvailable('EUR'))->toBeFalse();

    useLicence(['modules' => []]);
    expect(app(Payments::class)->isAvailable('XOF'))->toBeFalse();
});

it('ne propose pas un fournisseur actif dont les clés manquent', function (): void {
    enable(true, true);
    config(['payments.kkiapay.private_key' => '']);

    fakeFedaPay();

    // Seul FedaPay reste : pas de choix, on part directement chez lui.
    Livewire::test(Checkout::class, ['payment' => demoPayment($this->branch)])
        ->assertRedirect('https://sandbox-process.fedapay.com/tok');
    expect(Payment::query()->first()?->provider)->toBe(Provider::FedaPay);
});

it('garde l\'expiration du paiement quand le client choisit son fournisseur', function (): void {
    enable(true, false);
    fakeFedaPay();
    $payment = demoPayment($this->branch);
    $expires = $payment->expires_at->format('Y-m-d H:i:s');

    app(ChooseProvider::class)->handle($payment, Provider::FedaPay);

    expect($payment->refresh()->expires_at->format('Y-m-d H:i:s'))->toBe($expires)
        ->and($payment->isOpen())->toBeTrue();
});

it('envoie directement chez FedaPay quand il est le seul actif', function (): void {
    enable(true, false);
    fakeFedaPay();
    $payment = demoPayment($this->branch);

    Livewire::test(Checkout::class, ['payment' => $payment])
        ->assertRedirect('https://sandbox-process.fedapay.com/tok');

    $payment->refresh();
    expect($payment->provider)->toBe(Provider::FedaPay)->and($payment->provider_reference)->toBe('77');
    Http::assertSent(fn ($r) => $r->url() === 'https://sandbox-api.fedapay.com/v1/transactions'
        && $r['amount'] === 15000 && $r['currency'] === ['iso' => 'XOF']
        && $r['callback_url'] === route('payments.return', $payment)
        && $r->hasHeader('Authorization', 'Bearer sk_test_demo'));
});

it('propose le choix quand les deux fournisseurs sont actifs, puis ouvre KkiaPay', function (): void {
    enable(true, true);
    $payment = demoPayment($this->branch);

    Livewire::test(Checkout::class, ['payment' => $payment])
        ->assertSee('FedaPay')
        ->assertSee('KkiaPay')
        ->assertNoRedirect()
        ->call('choose', 'kkiapay')
        ->assertDispatched('payments-widget', fn (string $name, array $params): bool => $params['provider'] === 'kkiapay'
            && $params['params']['amount'] === 15000
            && $params['params']['key'] === 'pk_demo'
            && $params['params']['partnerId'] === $payment->public_id);

    expect($payment->refresh()->provider)->toBe(Provider::KkiaPay);
});

it('encaisse au retour de FedaPay après vérification, une seule fois', function (): void {
    Event::fake([PaymentSucceeded::class]);
    enable(true, false);
    fakeFedaPay();
    $payment = demoPayment($this->branch);
    app(ChooseProvider::class)->handle($payment, Provider::FedaPay);

    $this->get(route('payments.return', $payment).'?id=77&status=approved')
        ->assertRedirect(route('payments.checkout', ['payment' => $payment, 'retour' => 1]));
    $this->get(route('payments.return', $payment).'?id=77&status=approved');

    $payment->refresh();
    expect($payment->status)->toBe(PaymentStatus::Succeeded)->and($payment->completed_at)->not->toBeNull();
    Event::assertDispatchedTimes(PaymentSucceeded::class, 1);

    Livewire::withQueryParams(['retour' => 1])->test(Checkout::class, ['payment' => $payment])
        ->assertSee('Paiement reçu')
        ->assertSee('https://example.test/merci');
});

it('n\'encaisse pas si le montant ou le paiement visé ne concordent pas', function (string $status, int $amount, ?string $target): void {
    enable(true, false);
    $payment = demoPayment($this->branch);
    fakeFedaPay($status, $amount, $target);
    app(ChooseProvider::class)->handle($payment, Provider::FedaPay);

    $result = app(ConfirmPayment::class)->handle($payment, Provider::FedaPay, '77', 'return');

    expect($result)->toBe(PaymentStatus::Pending)
        ->and(PaymentEvent::query()->where('source', 'return')->count())->toBe(1);
})->with([
    'non payé' => ['declined', 15000, null],
    'montant différent' => ['approved', 100, null],
    'autre paiement' => ['approved', 15000, '01JDEMOAUTREPAIEMENT00000'],
]);

it('accepte une notification FedaPay signée et refuse les autres', function (): void {
    Event::fake([PaymentSucceeded::class]);
    enable(true, false);
    fakeFedaPay();
    $payment = demoPayment($this->branch);
    app(ChooseProvider::class)->handle($payment, Provider::FedaPay);

    $body = json_encode(['name' => 'transaction.approved', 'entity' => ['id' => 77, 'status' => 'approved']], JSON_THROW_ON_ERROR);
    $t = time();
    $sign = fn (string $secret): string => 't='.$t.',s='.hash_hmac('sha256', $t.'.'.$body, $secret);

    $this->call('POST', route('payments.webhook', 'fedapay'), [], [], [], ['HTTP_X_FEDAPAY_SIGNATURE' => $sign('mauvais'), 'CONTENT_TYPE' => 'application/json'], $body)
        ->assertForbidden();
    expect($payment->refresh()->status)->toBe(PaymentStatus::Pending);

    $this->call('POST', route('payments.webhook', 'fedapay'), [], [], [], ['HTTP_X_FEDAPAY_SIGNATURE' => $sign('wh_fedapay_demo'), 'CONTENT_TYPE' => 'application/json'], $body)
        ->assertOk();
    expect($payment->refresh()->status)->toBe(PaymentStatus::Succeeded);
    Event::assertDispatched(PaymentSucceeded::class, fn (PaymentSucceeded $e): bool => $e->purpose === 'offer' && $e->purposeReference === 'offre-demo');
});

it('encaisse un paiement KkiaPay par sa notification, en relisant la transaction', function (): void {
    enable(false, true);
    $payment = demoPayment($this->branch);
    app(ChooseProvider::class)->handle($payment, Provider::KkiaPay);

    Http::fake(['api-sandbox.kkiapay.me/api/v1/transactions/status' => Http::response([
        'status' => 'SUCCESS', 'amount' => 15000, 'transactionId' => 'kk-1', 'partnerId' => $payment->public_id,
    ])]);

    $this->postJson(route('payments.webhook', 'kkiapay'), ['transactionId' => 'kk-1', 'isPaymentSucces' => true], ['x-kkiapay-secret' => 'faux'])
        ->assertForbidden();
    $this->postJson(route('payments.webhook', 'kkiapay'), ['transactionId' => 'kk-1', 'isPaymentSucces' => true], ['x-kkiapay-secret' => 'wh_kkiapay_demo'])
        ->assertOk();

    $payment->refresh();
    expect($payment->status)->toBe(PaymentStatus::Succeeded)->and($payment->provider_reference)->toBe('kk-1');
    Http::assertSent(fn ($r) => $r['transactionId'] === 'kk-1' && $r->hasHeader('X-PRIVATE-KEY', 'tpk_demo'));

    // La même transaction ne peut pas payer une seconde demande.
    $other = demoPayment($this->branch);
    app(ChooseProvider::class)->handle($other, Provider::KkiaPay);
    expect(app(ConfirmPayment::class)->handle($other, Provider::KkiaPay, 'kk-1', 'return'))->toBe(PaymentStatus::Pending);
});

it('ne laisse plus payer une demande expirée', function (): void {
    enable(true, false);
    $payment = demoPayment($this->branch);
    $this->travel(61)->minutes();

    expect(fn () => app(ChooseProvider::class)->handle($payment->refresh(), Provider::FedaPay))->toThrow(PaymentRefused::class);
    Livewire::test(Checkout::class, ['payment' => $payment])->assertSee('expiré');
});

it('réserve les réglages à la direction et active les fournisseurs', function (): void {
    $this->actingAs($this->manager)->get(route('payments.settings'))->assertForbidden();
    $this->actingAs($this->owner)->get(route('payments.settings'))->assertOk()->assertSee(route('payments.webhook', 'fedapay'));

    Livewire::actingAs($this->owner)->test(ProviderSettings::class)
        ->set('enabled.fedapay', true)
        ->set('enabled.kkiapay', true)
        ->call('save')
        ->assertSee('Clés en place');

    expect(app(Payments::class)->isAvailable('XOF'))->toBeTrue();

    Livewire::actingAs($this->owner)->test(ProviderSettings::class)
        ->call('test')
        ->assertRedirect();
    expect(Payment::query()->value('purpose'))->toBe('test');
});
