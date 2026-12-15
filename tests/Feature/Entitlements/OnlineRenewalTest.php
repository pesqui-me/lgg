<?php

declare(strict_types=1);

use App\Modules\Catalog\Actions\ArchiveOffer;
use App\Modules\Catalog\Actions\CreateOffer;
use App\Modules\Catalog\Actions\SaveOfferRate;
use App\Modules\Catalog\Actions\SavePromotion;
use App\Modules\Catalog\Contracts\Offers;
use App\Modules\Catalog\Data\DurationInput;
use App\Modules\Catalog\Data\OfferInput;
use App\Modules\Catalog\Data\PromotionInput;
use App\Modules\Catalog\Data\RateInput;
use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Catalog\Enums\PromotionAudience;
use App\Modules\Catalog\Enums\PromotionDiscount;
use App\Modules\Catalog\Enums\RateAudience;
use App\Modules\Catalog\Models\Offer;
use App\Modules\Clients\Actions\AssignConvention;
use App\Modules\Clients\Actions\IssueCardToken;
use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Actions\SaveConvention;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Clients\Data\ConventionInput;
use App\Modules\Entitlements\Actions\GrantEntitlement;
use App\Modules\Entitlements\Actions\UpdateEntitlementRules;
use App\Modules\Entitlements\Data\GrantInput;
use App\Modules\Entitlements\Enums\EntitlementSource;
use App\Modules\Entitlements\Livewire\EntitlementRulesSettings;
use App\Modules\Entitlements\Livewire\MemberSubscription;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Queries\BranchRules;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Payments\Actions\UpdatePaymentProviders;
use App\Modules\Payments\Models\Payment;
use App\Modules\Site\Actions\MarkOrderPaid;
use App\Modules\Site\Livewire\OrderList;
use App\Modules\Site\Mail\OrderReceiptMail;
use App\Modules\Site\Models\SiteOrder;
use App\Support\Branches\BranchContext;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    Mail::fake();
    app()->setLocale('fr');
    useLicence(['max_branches' => 2, 'modules' => ['online_payments']]);
    config(['payments.fedapay' => ['sandbox' => true, 'secret_key' => 'sk_test_demo', 'webhook_secret' => 'wh']]);
    app(UpdatePaymentProviders::class)->handle(['fedapay' => true]);
    // Mardi 15 décembre 2026, 11 h à Porto-Novo.
    CarbonImmutable::setTestNow('2026-12-15 10:00:00');
    $this->branch = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'));
    $this->other = app(CreateBranch::class)->handle(new NewBranch('FID', 'Club Démo Fidjrossè', 'Africa/Porto-Novo'));
    $this->owner = app(InviteStaff::class)->handle(new NewStaff('Propriétaire Démo', 'owner@example.test', Role::Owner));
    // « Mensuel » : 1 mois à 15 000 F, 3 mois à 42 000 F ; une autre offre qui n'est pas la sienne.
    $this->offer = app(CreateOffer::class)->handle(new OfferInput(['fr' => 'Mensuel'], OfferKind::Membership, [
        new DurationInput(1, DurationUnit::Month, prices: [$this->branch->id => '15000']),
        new DurationInput(3, DurationUnit::Month, prices: [$this->branch->id => '42000']),
    ]), $this->owner->id);
    offerOnSale('Premium', OfferKind::Membership, [$this->branch->id => '30000'], 1, DurationUnit::Month);
    $this->month = renewDuration($this->offer, 1);
    $this->quarter = renewDuration($this->offer, 3);
    $this->person = app(RegisterClient::class)->handle(new ClientInput('Afi', 'Démo', '+229 01 97 00 00 05', 'afi@example.test'));
    // Mensuel du 1er au 31 décembre.
    $this->right = app(GrantEntitlement::class)->handle(new GrantInput($this->person->id, $this->month, $this->branch->id, CarbonImmutable::parse('2026-12-01')));
    $this->token = app(IssueCardToken::class)->handle($this->person);
});

afterEach(fn () => CarbonImmutable::setTestNow());

function renewDuration(Offer $offer, int $months): string
{
    return $offer->durations()->where('duration_value', $months)->firstOrFail()->public_id;
}

function renewMoney(int $amount): string
{
    return Money::of($amount, 'XOF')->format('fr');
}

/** Une date comme sur le téléphone : « ven. 1 janv. », sans coupure. */
function renewDay(string $date): string
{
    return str_replace(' ', "\u{00A0}", CarbonImmutable::parse($date)->locale('fr')->isoFormat('ddd D MMM'));
}

/** Une phrase finie par une date abrégée garde un seul point (« 1 janv. »). */
function renewSentence(string $text): string
{
    return (string) preg_replace('/(?<=\p{L})\.\./u', '.', $text);
}

/** Le client choisit une durée et part payer : la commande et sa demande de paiement. */
function renewPay(object $test, string $duration): array
{
    Livewire::test(MemberSubscription::class, ['token' => $test->token])
        ->call('openRenewal')
        ->set('pick', $duration)
        ->call('renew')
        ->assertRedirect();
    $order = SiteOrder::query()->latest('id')->firstOrFail();

    return [$order, Payment::query()->where('public_id', $order->payment_public_id)->sole()];
}

it('propose de renouveler à la suite, avec les durées de son offre et son prix au mois', function (): void {
    Livewire::test(MemberSubscription::class, ['token' => $this->token])
        ->assertSee('Renouveler à la suite')
        ->call('openRenewal')
        ->assertSet('renewing', true)
        ->assertSet('pick', $this->month)
        ->assertSee('1 mois')
        ->assertSee('3 mois')
        ->assertSee(renewMoney(42000))
        ->assertSee(renewMoney(14000).' par mois')
        ->assertDontSee('Premium')
        ->assertSee('Commence le '.renewDay('2027-01-01').', à la suite : vous ne perdez aucun jour.')
        ->assertSee(renewSentence('Jusqu\'au '.renewDay('2027-01-31').'.'))
        ->assertSee('Payer '.renewMoney(15000))
        ->assertSee('Le reçu arrive par e-mail.')
        ->set('pick', $this->quarter)
        ->assertSee('Jusqu\'au '.renewDay('2027-03-31').'.')
        ->assertSee('Payer '.renewMoney(42000));
});

it('ouvre une commande de renouvellement sur sa fiche et l\'envoie payer en ligne', function (): void {
    [$order, $payment] = renewPay($this, $this->quarter);

    expect($order->renewal)->toBeTrue()
        ->and($order->person_id)->toBe($this->person->id)
        ->and($order->branch_id)->toBe($this->branch->id)
        ->and($order->amount_minor)->toBe(42000)
        ->and($order->registration_fee_minor)->toBeNull()
        ->and($order->customer_email)->toBe('afi@example.test')
        ->and($order->isPaid())->toBeFalse()
        ->and($payment->amount_minor)->toBe(42000)
        ->and($payment->return_url)->toBe(route('clients.card.phone', ['token' => $this->token]).'?renouvellement='.$order->public_id);
});

it('une fois payé, ouvre le nouvel abonnement à la suite, sans l\'accueil, et envoie le reçu', function (): void {
    [$order, $payment] = renewPay($this, $this->quarter);
    app(MarkOrderPaid::class)->handle($order->public_id, $payment->public_id);

    $order->refresh();
    $next = Entitlement::query()->whereKey($order->entitlement_id)->sole();
    expect($next->person_id)->toBe($this->person->id)
        ->and($next->starts_on->toDateString())->toBe('2027-01-01')
        ->and($next->endsOn()?->toDateString())->toBe('2027-03-31')
        ->and($next->source)->toBe(EntitlementSource::Online)
        ->and($next->source_ref)->toBe($order->code)
        ->and($order->starts_on?->toDateString())->toBe('2027-01-01')
        ->and($order->handled_at)->not->toBeNull();
    Mail::assertSent(OrderReceiptMail::class, fn (OrderReceiptMail $mail): bool => str_contains($mail->render(), 'commence le 1 janvier 2027, à la suite de ce qui est déjà payé'));

    Livewire::withQueryParams(['renouvellement' => $order->public_id])
        ->test(MemberSubscription::class, ['token' => $this->token])
        ->assertSee('Payé, merci !')
        ->assertSee(renewSentence('Votre Mensuel · 3 mois commence le '.renewDay('2027-01-01').'.'))
        ->assertSee('Reçu envoyé à afi@example.test.')
        ->assertSee('Ensuite : Mensuel · 3 mois,')
        ->assertDontSee('Renouveler à la suite')
        ->call('dismissRenewal')
        ->assertDontSee('Payé, merci !');

    $this->get(route('site.order', $order).'?lang=fr')->assertOk()
        ->assertSee('commence le 1 janvier 2027, à la suite de ce qui est déjà payé', false)
        ->assertDontSee('Présentez ce code');
});

it('attend la confirmation du paiement et propose de le reprendre', function (): void {
    [$order, $payment] = renewPay($this, $this->month);

    $phone = Livewire::withQueryParams(['renouvellement' => $order->public_id])
        ->test(MemberSubscription::class, ['token' => $this->token])
        ->assertSee('Paiement pas encore confirmé')
        ->assertSee('Reprendre le paiement ('.renewMoney(15000).')')
        ->assertSee(route('payments.checkout', ['payment' => $payment->public_id]));

    app(MarkOrderPaid::class)->handle($order->public_id, $payment->public_id);
    $phone->call('$refresh')
        ->assertSee('Payé, merci !')
        ->assertDontSee('Paiement pas encore confirmé');
});

it('ne montre pas le renouvellement d\'un autre client', function (): void {
    [$order] = renewPay($this, $this->month);
    $other = app(RegisterClient::class)->handle(new ClientInput('Kossi', 'Démo', '+229 01 97 00 00 06'));
    app(GrantEntitlement::class)->handle(new GrantInput($other->id, $this->month, $this->branch->id, CarbonImmutable::parse('2026-12-01')));

    Livewire::withQueryParams(['renouvellement' => $order->public_id])
        ->test(MemberSubscription::class, ['token' => app(IssueCardToken::class)->handle($other)])
        ->assertDontSee('Paiement pas encore confirmé')
        ->assertDontSee('Payé, merci !');
});

it('fait repartir aujourd\'hui un abonnement fini, et sans e-mail le reçu reste sur la page', function (): void {
    $gone = app(RegisterClient::class)->handle(new ClientInput('Kossi', 'Démo', '+229 01 97 00 00 06'));
    app(GrantEntitlement::class)->handle(new GrantInput($gone->id, $this->month, $this->branch->id, CarbonImmutable::parse('2026-10-01')));
    $this->token = app(IssueCardToken::class)->handle($gone);

    Livewire::test(MemberSubscription::class, ['token' => $this->token])
        ->assertSee('Renouvelez ici : il repart dès le paiement.')
        ->assertDontSee('Renouveler à la suite')
        ->call('openRenewal')
        ->assertSee('Commence aujourd\'hui, dès le paiement.')
        ->assertSee('La confirmation s\'affiche ici.');

    [$order, $payment] = renewPay($this, $this->month);
    expect($order->customer_email)->toBe('');
    app(MarkOrderPaid::class)->handle($order->public_id, $payment->public_id);

    expect($order->refresh()->starts_on?->toDateString())->toBe('2026-12-15');
    Mail::assertNotSent(OrderReceiptMail::class);
    Livewire::withQueryParams(['renouvellement' => $order->public_id])
        ->test(MemberSubscription::class, ['token' => $this->token])
        ->assertSee('Votre Mensuel · 1 mois commence aujourd\'hui.')
        ->assertDontSee('Reçu envoyé');
    $this->get(route('site.order', $order).'?lang=fr')->assertOk()
        ->assertSee('Votre Mensuel · 1 mois commence aujourd\'hui. Rien à faire à l\'accueil.')
        ->assertDontSee('Un reçu a été envoyé');
});

it('prend le prix de ce client : son tarif réservé, jamais une promotion « nouveaux clients »', function (): void {
    $mj = app(SaveConvention::class)->handle(new ConventionInput('Ministère de la Justice', 'MJ', '#1D5FC4'));
    app(AssignConvention::class)->handle($this->person, $mj);
    app(SaveOfferRate::class)->handle($this->offer, new RateInput(RateAudience::Convention, $mj->id, prices: [$this->month => '12000', $this->quarter => '']), $this->owner->id);
    app(SavePromotion::class)->handle(new PromotionInput(['fr' => 'Bienvenue'], [$this->month], PromotionDiscount::Percent, '50', '2026-12-01', '2026-12-31', PromotionAudience::NewClients, [$this->branch->id]), null, $this->owner->id);

    $quotes = app(Offers::class)->renewals($this->right->offer_code, $this->branch->id, $this->person->id, 'fr');
    $premium = Offer::query()->where('code', '!=', $this->offer->code)->where('kind', OfferKind::Membership->value)->firstOrFail()->durations()->firstOrFail();
    expect(array_map(fn ($q): string => $q->offer->publicId, $quotes))->toBe([$this->month, $this->quarter])
        ->and($quotes[0]->price->amountMinor)->toBe(12000)
        ->and($quotes[0]->label)->toContain('Ministère de la Justice')
        ->and($quotes[1]->price->amountMinor)->toBe(42000)
        ->and(app(Offers::class)->renewals($premium->code, $this->branch->id, $this->person->id, 'fr'))->toHaveCount(1);

    [$order] = renewPay($this, $this->month);
    expect($order->amount_minor)->toBe(12000)
        ->and($order->price_rule)->toStartWith('rate:');
});

it('ne renouvelle que les abonnements, et seulement avec une durée de la même offre', function (): void {
    $pass = offerOnSale('Carnet', OfferKind::Pass, [$this->branch->id => '20000'], 3, DurationUnit::Month, 10);
    expect(app(Offers::class)->renewals($pass->code, $this->branch->id, $this->person->id))->toBe([]);

    $premium = Offer::query()->where('code', '!=', $this->offer->code)->where('kind', OfferKind::Membership->value)->firstOrFail()->durations()->firstOrFail()->public_id;
    Livewire::test(MemberSubscription::class, ['token' => $this->token])
        ->call('openRenewal')
        ->set('pick', $premium)
        ->call('renew')
        ->assertNoRedirect()
        ->assertSee('Choisissez une durée.');
    expect(SiteOrder::query()->count())->toBe(0);
});

it('cache le bouton sans paiement en ligne, ou quand la direction l\'a coupé', function (): void {
    app(UpdatePaymentProviders::class)->handle(['fedapay' => false]);
    Livewire::test(MemberSubscription::class, ['token' => $this->token])->assertDontSee('Renouveler');

    $director = app(InviteStaff::class)->handle(new NewStaff('Direction Démo', 'direction@example.test', Role::Director));
    Livewire::actingAs($director)->test(EntitlementRulesSettings::class)
        ->assertSee('Le client renouvelle depuis son téléphone')
        ->assertSee('Le paiement en ligne n\'est pas actif ici');

    app(UpdatePaymentProviders::class)->handle(['fedapay' => true]);
    Livewire::test(MemberSubscription::class, ['token' => $this->token])->assertSee('Renouveler à la suite');

    Livewire::actingAs($director)->test(EntitlementRulesSettings::class)
        ->assertDontSee('Le paiement en ligne n\'est pas actif ici')
        ->call('pick', $this->branch->id)
        ->call('flip', 'renewOnline')
        ->assertSee('Enregistré pour Club Démo Calavi.');
    expect(app(BranchRules::class)->renewOnline($this->branch->id))->toBeFalse()
        ->and(app(BranchRules::class)->renewOnline($this->other->id))->toBeTrue();
    Livewire::test(MemberSubscription::class, ['token' => $this->token])
        ->assertDontSee('Renouveler')
        ->call('openRenewal')
        ->assertSet('renewing', false);

    // La copie vers l'autre succursale l'emporte aussi.
    Livewire::actingAs($director)->test(EntitlementRulesSettings::class)->call('pick', $this->branch->id)->call('copy');
    expect(app(BranchRules::class)->renewOnline($this->other->id))->toBeFalse();
    app(UpdateEntitlementRules::class)->handle($this->branch->id, app(BranchRules::class)->pause($this->branch->id), 30, null, true);
    expect(app(BranchRules::class)->renewOnline($this->branch->id))->toBeTrue();
});

it('laisse la commande à activer à l\'accueil, sur la bonne fiche, si l\'abonnement ne peut plus s\'ouvrir', function (): void {
    [$order, $payment] = renewPay($this, $this->month);
    app(ArchiveOffer::class)->handle($this->offer, $this->owner->id);
    app(MarkOrderPaid::class)->handle($order->public_id, $payment->public_id);

    $order->refresh();
    expect($order->isPaid())->toBeTrue()
        ->and($order->entitlement_id)->toBeNull()
        ->and($order->handled_at)->toBeNull();

    $manager = app(InviteStaff::class)->handle(new NewStaff('Gérant Démo', 'gerant@example.test', Role::Manager, $this->branch->id));
    app(BranchContext::class)->set($this->branch->id);
    Livewire::actingAs($manager)->test(OrderList::class)
        ->assertSee('Renouvelé depuis son téléphone')
        ->call('openActivation', $order->public_id)
        ->assertSet('clientChoice', $this->person->public_id);
});

it('limite les tentatives de paiement depuis le téléphone', function (): void {
    $phone = Livewire::test(MemberSubscription::class, ['token' => $this->token])->call('openRenewal');
    for ($i = 0; $i < 5; $i++) {
        $phone->call('renew')->assertRedirect();
    }
    Livewire::test(MemberSubscription::class, ['token' => $this->token])
        ->call('openRenewal')
        ->call('renew')
        ->assertNoRedirect()
        ->assertSee('Trop de demandes en peu de temps.');
    expect(SiteOrder::query()->count())->toBe(5);
});
