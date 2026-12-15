<?php

declare(strict_types=1);

use App\Modules\Catalog\Actions\SavePromotion;
use App\Modules\Catalog\Actions\SetRegistrationFee;
use App\Modules\Catalog\Data\PromotionInput;
use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Catalog\Enums\PromotionAudience;
use App\Modules\Catalog\Enums\PromotionDiscount;
use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Payments\Actions\UpdatePaymentProviders;
use App\Modules\Payments\Models\Payment;
use App\Modules\Sales\Actions\RecordSale;
use App\Modules\Sales\Data\NewSale;
use App\Modules\Sales\Data\PaymentInput;
use App\Modules\Sales\Data\SaleLineInput;
use App\Modules\Sales\Enums\PaymentMethod;
use App\Modules\Site\Actions\MarkOrderPaid;
use App\Modules\Site\Livewire\OrderList;
use App\Modules\Site\Livewire\Purchase;
use App\Modules\Site\Mail\OrderReceiptMail;
use App\Modules\Site\Models\SiteOrder;
use App\Support\Branches\BranchContext;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    Mail::fake();
    useLicence(['max_branches' => 2, 'modules' => ['online_payments']]);
    config(['payments.fedapay' => ['sandbox' => true, 'secret_key' => 'sk_test_demo', 'webhook_secret' => 'wh']]);
    app(UpdatePaymentProviders::class)->handle(['fedapay' => true]);
    CarbonImmutable::setTestNow('2026-12-10 10:00:00');
    $this->branch = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'));
    $this->month = offerOnSale('Illimité', OfferKind::Membership, [$this->branch->id => '15000'], 1, DurationUnit::Month);
    $this->trial = offerOnSale('Découverte', OfferKind::Trial, [$this->branch->id => '2000'], 7, DurationUnit::Day);
    app(SetRegistrationFee::class)->handle($this->branch->id, true, '5000');
});

afterEach(fn () => CarbonImmutable::setTestNow());

function orderMoney(int $amount): string
{
    return Money::of($amount, 'XOF')->format('fr');
}

function orderBuy(string $offer, string $phone): Testable
{
    return Livewire::test(Purchase::class, ['club' => 'cal', 'offer' => $offer])
        ->call('openSheet')
        ->set('name', 'Client Démo')
        ->set('email', 'client@example.test')
        ->set('phone', $phone)
        ->call('submit');
}

it('annonce les frais d\'inscription en ligne et les fait payer avec l\'abonnement d\'un nouveau client', function (): void {
    Livewire::test(Purchase::class, ['club' => 'cal', 'offer' => $this->month->public_id])
        ->assertSee('Nouveau au club ? '.orderMoney(5000).' de frais d\'inscription s\'ajoutent, une seule fois.')
        ->call('openSheet')
        ->assertSee('Payer '.orderMoney(20000))
        ->assertSee('Frais d\'inscription')
        ->assertSee('Déjà abonné au club ? Donnez le téléphone ou l\'e-mail de votre fiche : les frais ne seront pas comptés.');

    orderBuy($this->month->public_id, '+229 01 00 00 04')->assertRedirect();
    $order = SiteOrder::query()->sole();
    $payment = Payment::query()->where('public_id', $order->payment_public_id)->sole();
    expect($order->amount_minor)->toBe(15000)
        ->and($order->registration_fee_minor)->toBe(5000)
        ->and($order->total()->amountMinor)->toBe(20000)
        ->and($payment->amount_minor)->toBe(20000);

    app(MarkOrderPaid::class)->handle($order->public_id, $payment->public_id);
    $this->get(route('site.order', $order).'?lang=fr')->assertOk()
        ->assertSee('Frais d\'inscription')
        ->assertSee('Total payé')
        ->assertSee(orderMoney(20000));
    Mail::assertSent(OrderReceiptMail::class, function (OrderReceiptMail $mail): bool {
        $html = $mail->render();

        return str_contains($html, 'Frais d\'inscription') && str_contains($html, 'Total payé');
    });

    $desk = app(InviteStaff::class)->handle(new NewStaff('Accueil Démo', 'accueil@example.test', Role::Manager, $this->branch->id));
    app(BranchContext::class)->set($this->branch->id);
    Livewire::actingAs($desk)->test(OrderList::class)
        ->assertSee(orderMoney(20000))
        ->assertSee('dont '.orderMoney(5000).' d\'inscription');
});

it('ne fait pas payer les frais à un ancien client, ni pour une découverte', function (): void {
    $person = app(RegisterClient::class)->handle(new ClientInput('Awa', 'Démo', '+229 01 00 00 03'));
    app(RecordSale::class)->handle(new NewSale($person->id, $this->branch->id, [new SaleLineInput($this->month->public_id, CarbonImmutable::parse('2026-11-01'))], [new PaymentInput(PaymentMethod::Cash, 20000)]));

    orderBuy($this->month->public_id, '+229 01 00 00 03')->assertRedirect();
    $order = SiteOrder::query()->sole();
    expect($order->registration_fee_minor)->toBeNull()
        ->and(Payment::query()->where('public_id', $order->payment_public_id)->value('amount_minor'))->toBe(15000);

    Livewire::test(Purchase::class, ['club' => 'cal', 'offer' => $this->trial->public_id])->assertDontSee('frais d\'inscription');
    orderBuy($this->trial->public_id, '+229 01 00 00 09')->assertRedirect();
    expect(SiteOrder::query()->latest('id')->firstOrFail()->registration_fee_minor)->toBeNull();
});

it('offre les frais en ligne avec une promotion qui les offre', function (): void {
    app(SavePromotion::class)->handle(new PromotionInput(['fr' => 'Bienvenue'], [$this->month->public_id], PromotionDiscount::Percent, '10', '2026-12-01', '2026-12-31', PromotionAudience::NewClients, [$this->branch->id], waivesFee: true));

    Livewire::test(Purchase::class, ['club' => 'cal', 'offer' => $this->month->public_id])
        ->assertSee('Nouveau au club ? Vos frais d\'inscription ('.orderMoney(5000).') sont offerts avec « Bienvenue ».')
        ->call('openSheet')
        ->assertSee('Payer '.orderMoney(13500))
        ->assertSee('Offerts · Bienvenue');

    orderBuy($this->month->public_id, '+229 01 00 00 04')->assertRedirect();
    $order = SiteOrder::query()->sole();
    expect($order->registration_fee_minor)->toBe(0)
        ->and($order->registration_fee_list_minor)->toBe(5000)
        ->and($order->registration_fee_label)->toBe('Offerts · Bienvenue')
        ->and(Payment::query()->where('public_id', $order->payment_public_id)->value('amount_minor'))->toBe(13500);

    app(MarkOrderPaid::class)->handle($order->public_id, $order->payment_public_id);
    $this->get(route('site.order', $order).'?lang=fr')->assertOk()
        ->assertSee('Offerts · Bienvenue (au lieu de '.orderMoney(5000).')');
});
