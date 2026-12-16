<?php

declare(strict_types=1);

use App\Modules\Catalog\Actions\ArchiveOffer;
use App\Modules\Catalog\Actions\ClaimPromotion;
use App\Modules\Catalog\Actions\CreateOffer;
use App\Modules\Catalog\Actions\SaveOfferRate;
use App\Modules\Catalog\Actions\SavePromotion;
use App\Modules\Catalog\Actions\StopPromotion;
use App\Modules\Catalog\Contracts\Offers;
use App\Modules\Catalog\Data\DurationInput;
use App\Modules\Catalog\Data\OfferInput;
use App\Modules\Catalog\Data\PriceQuote;
use App\Modules\Catalog\Data\PromotionInput;
use App\Modules\Catalog\Data\RateInput;
use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferEventKind;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Catalog\Enums\PromotionAudience;
use App\Modules\Catalog\Enums\PromotionDiscount;
use App\Modules\Catalog\Enums\PromotionState;
use App\Modules\Catalog\Enums\RateAudience;
use App\Modules\Catalog\Exceptions\InvalidOffer;
use App\Modules\Catalog\Livewire\PromotionEditor;
use App\Modules\Catalog\Models\Offer;
use App\Modules\Catalog\Models\OfferEvent;
use App\Modules\Catalog\Models\OfferPromotion;
use App\Modules\Catalog\Models\OfferPromotionUse;
use App\Modules\Clients\Actions\AssignConvention;
use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Actions\SaveConvention;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Clients\Data\ConventionInput;
use App\Modules\Clients\Models\Person;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Actions\UpdateSetting;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Organization\Enums\SettingScope;
use App\Modules\Payments\Actions\ConfirmPayment;
use App\Modules\Payments\Actions\UpdatePaymentProviders;
use App\Modules\Payments\Data\GatewayStatus;
use App\Modules\Payments\Enums\Provider;
use App\Modules\Payments\Models\Payment;
use App\Modules\Sales\Actions\RecordSale;
use App\Modules\Sales\Actions\RefundSale;
use App\Modules\Sales\Data\NewSale;
use App\Modules\Sales\Data\PaymentInput;
use App\Modules\Sales\Data\SaleLineInput;
use App\Modules\Sales\Enums\PaymentMethod;
use App\Modules\Sales\Livewire\SaleDesk;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Models\SaleLine;
use App\Modules\Site\Livewire\Purchase;
use App\Modules\Site\Models\SiteOrder;
use App\Support\Branches\BranchContext;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    Mail::fake();
    Storage::fake('local');
    app()->setLocale('fr');
    useLicence(['max_branches' => 2, 'modules' => ['online_payments']]);
    // Jeudi 10 décembre 2026, 11 h à Porto-Novo.
    CarbonImmutable::setTestNow('2026-12-10 10:00:00');
    app(UpdateSetting::class)->handle('clients.phone_prefix', '+229', SettingScope::Organization);
    $this->branchA = app(CreateBranch::class)->handle(new NewBranch('A', 'Club Démo A', 'Africa/Porto-Novo'))->id;
    $this->branchB = app(CreateBranch::class)->handle(new NewBranch('B', 'Club Démo B', 'Africa/Porto-Novo'))->id;
    $this->owner = app(InviteStaff::class)->handle(new NewStaff('Propriétaire Démo', 'owner@example.test', Role::Owner));
    $this->manager = app(InviteStaff::class)->handle(new NewStaff('Gérant Démo', 'gerant@example.test', Role::Manager, $this->branchA));
    $this->reception = app(InviteStaff::class)->handle(new NewStaff('Accueil Démo', 'accueil@example.test', Role::Reception, $this->branchA));
    openDrawer($this->manager->id, $this->branchA);
    openDrawer($this->reception->id, $this->branchA);

    // « Illimité » : 1 mois à 15 000 F dans A, 17 000 F dans B ; 3 mois à 40 500 F dans A.
    $this->offer = app(CreateOffer::class)->handle(new OfferInput(['fr' => 'Illimité'], OfferKind::Membership, [
        new DurationInput(1, DurationUnit::Month, prices: [$this->branchA => '15000', $this->branchB => '17000']),
        new DurationInput(3, DurationUnit::Month, prices: [$this->branchA => '40500']),
    ], isPublic: true), $this->owner->id);
    // « Carnet » : 10 séances à 20 000 F dans A.
    $this->pack = app(CreateOffer::class)->handle(new OfferInput(['fr' => 'Carnet'], OfferKind::Pass, [
        new DurationInput(3, DurationUnit::Month, 10, [$this->branchA => '20000']),
    ], isPublic: true), $this->owner->id);
    $this->mj = app(SaveConvention::class)->handle(new ConventionInput('Ministère de la Justice', 'MJ', '#1D5FC4'));
    $this->awa = app(RegisterClient::class)->handle(new ClientInput('Awa', 'Dossou', '+229 01 97 00 00 01'));
    app(AssignConvention::class)->handle($this->awa, $this->mj);
    $this->gildas = app(RegisterClient::class)->handle(new ClientInput('Gildas', 'Zinsou', '+229 01 97 00 00 02'));
});

afterEach(fn () => CarbonImmutable::setTestNow());

function promoDuration(object $test, int $months, ?Offer $offer = null): string
{
    return ($offer ?? $test->offer)->durations()->where('duration_value', $months)->firstOrFail()->public_id;
}

/**
 * Une promotion de Noël : −20 % sur « Illimité 1 mois », dans A et B, du 10 au 24 décembre.
 *
 * @param  array<string, mixed>  $with
 */
function promoSave(object $test, array $with = [], ?OfferPromotion $promotion = null): OfferPromotion
{
    $input = [
        'name' => ['fr' => 'Promo de Noël'],
        'durations' => [promoDuration($test, 1)],
        'discount' => PromotionDiscount::Percent,
        'value' => '20',
        'startsOn' => '2026-12-10',
        'endsOn' => '2026-12-24',
        'audience' => PromotionAudience::All,
        'branchIds' => [$test->branchA, $test->branchB],
        'atDesk' => true,
        'onSite' => true,
        'code' => null,
        'maxUses' => null,
        ...$with,
    ];

    return app(SavePromotion::class)->handle(new PromotionInput(...$input), $promotion, $test->owner->id);
}

function promoQuote(object $test, int $months, ?int $personId, ?int $branchId = null, ?string $code = null): ?PriceQuote
{
    return app(Offers::class)->quote(promoDuration($test, $months), $branchId ?? $test->branchA, $personId, 'fr', $code);
}

function promoMoney(int $amount): string
{
    return Money::of($amount, 'XOF')->format('fr');
}

function promoSell(object $test, Person $person, int $months, int $paid, ?string $code = null): Sale
{
    return app(RecordSale::class)->handle(new NewSale(
        $person->id, $test->branchA, [new SaleLineInput(promoDuration($test, $months), CarbonImmutable::parse('2026-12-10'))],
        [new PaymentInput(PaymentMethod::Cash, $paid)], promoCode: $code,
    ), $test->reception->id);
}

function promoRefused(callable $save): string
{
    try {
        $save();
    } catch (InvalidOffer $e) {
        return $e->getMessage();
    }

    return 'accepté';
}

describe('enregistrer une promotion', function (): void {
    it('refuse ce qui ne tient pas, avec une phrase claire', function (): void {
        $cases = [
            [['name' => ['fr' => '  ']], 'Donnez un nom à la promotion'],
            [['durations' => []], 'Choisissez au moins un prix.'],
            [['branchIds' => []], 'Choisissez au moins une succursale.'],
            [['atDesk' => false, 'onSite' => false], 'Choisissez au comptoir, sur le site, ou les deux.'],
            [['value' => '0'], 'de 1 à 99 %'],
            [['value' => '100'], 'rend l\'offre gratuite'],
            [['discount' => PromotionDiscount::Amount, 'value' => 'cinq'], 'Indiquez le montant de la remise.'],
            // Le prix le plus bas visé : 15 000 F (1 mois dans A).
            [['discount' => PromotionDiscount::Amount, 'value' => '15 000'], 'La remise dépasse le prix le plus bas choisi ('.promoMoney(15000).')'],
            [['startsOn' => '2026-02-30'], 'Indiquez le premier et le dernier jour.'],
            [['startsOn' => '2026-12-20', 'endsOn' => '2026-12-12'], 'Le dernier jour est avant le premier.'],
            [['startsOn' => '2026-12-01', 'endsOn' => '2026-12-09'], 'Le dernier jour est déjà passé.'],
            [['code' => 'NO EL'], 'Un code de 3 à 30 lettres'],
            [['maxUses' => 0], 'au moins 1'],
        ];
        foreach ($cases as [$with, $message]) {
            expect(promoRefused(fn () => promoSave($this, $with)))->toContain($message);
        }
        expect(OfferPromotion::query()->count())->toBe(0);

        // Ni offre archivée, ni découverte.
        $trial = app(CreateOffer::class)->handle(new OfferInput(['fr' => 'Semaine découverte'], OfferKind::Trial, [
            new DurationInput(1, DurationUnit::Week, prices: [$this->branchA => '0']),
        ]), $this->owner->id);
        expect(promoRefused(fn () => promoSave($this, ['durations' => [$trial->durations()->firstOrFail()->public_id]])))->toContain('Une découverte n\'a pas de promotion.');
        app(ArchiveOffer::class)->handle($this->pack, $this->owner->id);
        expect(promoRefused(fn () => promoSave($this, ['durations' => [promoDuration($this, 3, $this->pack)]])))->toContain('Carnet est archivée');
    });

    it('crée la promotion et l\'écrit dans l\'historique de chaque offre visée', function (): void {
        $promo = promoSave($this, ['durations' => [promoDuration($this, 1), promoDuration($this, 3, $this->pack)], 'value' => ' 20 % ']);

        expect($promo->percent)->toBe(20)
            ->and($promo->amount_minor)->toBeNull()
            ->and($promo->branchIds())->toBe([$this->branchA, $this->branchB])
            ->and($promo->stateOn('2026-12-10'))->toBe(PromotionState::Running)
            ->and($promo->stateOn('2026-12-09'))->toBe(PromotionState::Scheduled)
            ->and($promo->stateOn('2026-12-25'))->toBe(PromotionState::Finished);
        foreach ([$this->offer, $this->pack] as $offer) {
            expect(OfferEvent::query()->where('offer_id', $offer->id)->where('kind', OfferEventKind::PromotionAdded)->count())->toBe(1);
        }

        // Enregistrer sans rien changer n'écrit rien ; retirer le carnet le dit dans son historique.
        promoSave($this, ['durations' => [promoDuration($this, 1), promoDuration($this, 3, $this->pack)]], $promo);
        expect(OfferEvent::query()->where('kind', OfferEventKind::PromotionChanged)->count())->toBe(0);
        promoSave($this, [], $promo);
        expect(OfferEvent::query()->where('offer_id', $this->pack->id)->where('kind', OfferEventKind::PromotionChanged)->count())->toBe(1)
            ->and($promo->refresh()->durations()->count())->toBe(1);

        app(BranchContext::class)->set($this->branchA);
        $this->actingAs($this->owner)->get(route('catalog.offers.show', $this->offer->public_id).'?onglet=historique')->assertOk()
            ->assertSee('Promotion « Promo de Noël » créée');
    });

    it('ne donne un code qu\'à une promotion à la fois, et l\'écrit en majuscules', function (): void {
        $first = promoSave($this, ['code' => ' noel26 ']);
        expect($first->code)->toBe('NOEL26')
            ->and(promoRefused(fn () => promoSave($this, ['code' => 'NOEL26', 'startsOn' => '2026-12-20', 'endsOn' => '2026-12-31'])))->toBe('Le code NOEL26 sert déjà à une autre promotion sur ces dates.');

        // Sur d'autres jours, ou une fois la première arrêtée, le code se reprend.
        expect(promoSave($this, ['code' => 'NOEL26', 'startsOn' => '2026-12-25', 'endsOn' => '2026-12-31'])->code)->toBe('NOEL26');
        app(StopPromotion::class)->handle($first, $this->owner->id);
        expect(promoSave($this, ['code' => 'NOEL26', 'startsOn' => '2026-12-12', 'endsOn' => '2026-12-20'])->code)->toBe('NOEL26');
    });

    it('arrête une promotion, qui ne se modifie plus', function (): void {
        $promo = promoSave($this);
        app(StopPromotion::class)->handle($promo, $this->owner->id);

        expect($promo->refresh()->stateOn('2026-12-10'))->toBe(PromotionState::Stopped)
            ->and(promoQuote($this, 1, $this->gildas->id)?->price->amountMinor)->toBe(15000)
            ->and(promoRefused(fn () => promoSave($this, ['value' => '30'], $promo)))->toContain('finie ou arrêtée')
            ->and(OfferEvent::query()->where('offer_id', $this->offer->id)->where('kind', OfferEventKind::PromotionStopped)->count())->toBe(1);
    });

    it('accepte un montant sous le prix le plus bas, et le déduit tel quel', function (): void {
        promoSave($this, ['discount' => PromotionDiscount::Amount, 'value' => '2 500']);

        expect(promoQuote($this, 1, null)?->price->amountMinor)->toBe(12500)
            ->and(promoQuote($this, 1, null, $this->branchB)?->price->amountMinor)->toBe(14500)
            ->and(promoQuote($this, 1, null)?->label)->toBe('Promo de Noël −'.promoMoney(2500));
    });
});

describe('le meilleur prix', function (): void {
    it('applique la promotion en cours dans ses succursales, sur ses durées, pendant ses jours', function (): void {
        $promo = promoSave($this);

        $quote = promoQuote($this, 1, $this->gildas->id);
        expect($quote?->price->amountMinor)->toBe(12000)
            ->and($quote?->rule)->toBe('promo:'.$promo->public_id)
            ->and($quote?->label)->toBe("Promo de Noël −20\u{202F}%")
            ->and($quote?->isPromotion())->toBeTrue()
            ->and($quote?->until)->toBe('2026-12-24')
            ->and(promoQuote($this, 1, null, $this->branchB)?->price->amountMinor)->toBe(13600)
            // 3 mois n'est pas dans la promotion.
            ->and(promoQuote($this, 3, $this->gildas->id)?->price->amountMinor)->toBe(40500)
            // Le site voit le même prix.
            ->and(app(Offers::class)->publicQuote(promoDuration($this, 1), $this->branchA, 'fr')?->price->amountMinor)->toBe(12000);

        // Après le 24 décembre (heure de la succursale), le prix public revient tout seul.
        CarbonImmutable::setTestNow('2026-12-24 22:59:00');
        expect(promoQuote($this, 1, null)?->price->amountMinor)->toBe(12000);
        CarbonImmutable::setTestNow('2026-12-24 23:00:00');
        expect(promoQuote($this, 1, null)?->price->amountMinor)->toBe(15000);
    });

    it('ne cumule jamais : le plus bas prix final gagne, à égalité le tarif réservé reste', function (): void {
        // Tarif Justice : 12 000 F le mois.
        app(SaveOfferRate::class)->handle($this->offer, new RateInput(RateAudience::Convention, $this->mj->id, null, [], [promoDuration($this, 1) => '12000', promoDuration($this, 3) => '']), $this->owner->id);

        $promo = promoSave($this);
        $tie = promoQuote($this, 1, $this->awa->id);
        expect($tie?->price->amountMinor)->toBe(12000)
            ->and($tie?->isPromotion())->toBeFalse()
            ->and($tie?->declined)->toBe(["Promo de Noël −20\u{202F}% : ".promoMoney(12000).', pas plus avantageux, non appliqué.']);

        promoSave($this, ['value' => '25'], $promo);
        $promoWins = promoQuote($this, 1, $this->awa->id);
        expect($promoWins?->price->amountMinor)->toBe(11250)
            ->and($promoWins?->isPromotion())->toBeTrue()
            ->and($promoWins?->declined)->toBe(['Tarif réservé · Ministère de la Justice : '.promoMoney(12000).', pas plus avantageux, non appliqué.']);
    });

    it('n\'ouvre une promotion à code qu\'à qui donne le code', function (): void {
        promoSave($this, ['code' => 'NOEL26', 'branchIds' => [$this->branchA]]);
        $offers = app(Offers::class);

        expect(promoQuote($this, 1, $this->gildas->id)?->price->amountMinor)->toBe(15000)
            ->and(promoQuote($this, 1, $this->gildas->id, code: 'noel26')?->price->amountMinor)->toBe(12000)
            ->and(promoQuote($this, 1, $this->gildas->id, code: 'NOEL25')?->price->amountMinor)->toBe(15000)
            ->and($offers->promoCode(' noel26', $this->branchA, false, 'fr'))->toBe("Promo de Noël −20\u{202F}%")
            ->and($offers->promoCode('NOEL26', $this->branchA, true, 'fr'))->toBe("Promo de Noël −20\u{202F}%")
            // Pas dans cette succursale, ou code inconnu.
            ->and($offers->promoCode('NOEL26', $this->branchB, false, 'fr'))->toBeNull()
            ->and($offers->promoCode('INCONNU', $this->branchA, false, 'fr'))->toBeNull();
    });

    it('ne donne une promotion qu\'au canal choisi', function (): void {
        promoSave($this, ['atDesk' => false]);
        $offers = app(Offers::class);

        expect(promoQuote($this, 1, $this->gildas->id)?->price->amountMinor)->toBe(15000)
            ->and($offers->publicQuote(promoDuration($this, 1), $this->branchA, 'fr')?->price->amountMinor)->toBe(12000)
            ->and($offers->publicQuotes($this->branchA, 'fr')[0]->price->amountMinor)->toBe(12000);
    });

    it('réserve une promotion « nouveaux clients » à qui n\'a encore rien acheté, au comptoir et en ligne', function (): void {
        $promo = promoSave($this, ['audience' => PromotionAudience::NewClients]);

        expect($promo->on_site)->toBeTrue()
            ->and(promoQuote($this, 1, $this->gildas->id)?->price->amountMinor)->toBe(12000)
            // En ligne, la personne est inconnue tant qu'elle n'a pas commandé : la promotion s'affiche,
            // la commande vérifie ensuite son téléphone et son e-mail.
            ->and(app(Offers::class)->publicQuote(promoDuration($this, 1), $this->branchA, 'fr')?->newClientsOnly)->toBeTrue()
            ->and(app(Offers::class)->publicQuote(promoDuration($this, 1), $this->branchA, 'fr')?->price->amountMinor)->toBe(12000)
            ->and(app(Offers::class)->publicQuote(promoDuration($this, 1), $this->branchA, 'fr', returning: true)?->price->amountMinor)->toBe(15000);

        // Gildas achète son 3 mois : il n'est plus un nouveau client, et l'accueil sait pourquoi.
        promoSell($this, $this->gildas, 3, 40500);
        $after = promoQuote($this, 1, $this->gildas->id);
        expect($after?->price->amountMinor)->toBe(15000)
            ->and($after?->declined)->toBe(["Promo de Noël −20\u{202F}% (".promoMoney(12000).') non appliquée : réservée aux nouveaux clients.']);
    });
});

describe('les places d\'une promotion limitée', function (): void {
    it('compte une place par vente, refuse au-delà, et rend la place au remboursement', function (): void {
        $promo = promoSave($this, ['maxUses' => 1]);

        $sale = promoSell($this, $this->gildas, 1, 12000);
        $line = SaleLine::query()->sole();
        expect($sale->total_minor)->toBe(12000)
            ->and($line->list_price_minor)->toBe(15000)
            ->and($line->price_rule)->toBe('promo:'.$promo->public_id)
            ->and($line->price_label)->toBe("Promo de Noël −20\u{202F}%")
            ->and(OfferPromotionUse::query()->where('reference', $sale->public_id)->where('source', 'sale')->count())->toBe(1)
            ->and($promo->refresh()->stateOn('2026-12-10'))->toBe(PromotionState::Exhausted);

        // Complète : le client suivant paie le prix public, et l'accueil voit pourquoi.
        $next = promoQuote($this, 1, $this->awa->id);
        expect($next?->price->amountMinor)->toBe(15000)
            ->and($next?->declined)->toBe(["Promo de Noël −20\u{202F}% (".promoMoney(12000).') non appliquée : les 1 places sont prises.']);
        expect(fn () => app(ClaimPromotion::class)->handle($promo->public_id, $this->branchA, $this->awa->id, 'sale', 'X'))
            ->toThrow(InvalidOffer::class, 'vient d\'atteindre sa limite de ventes');

        app(RefundSale::class)->handle($sale, PaymentMethod::Cash, 'Erreur de caisse', $this->owner->id);
        expect(OfferPromotionUse::query()->whereNull('released_at')->count())->toBe(0)
            ->and(promoQuote($this, 1, $this->awa->id)?->price->amountMinor)->toBe(12000);
    });

    it('compte une place par vente, même pour deux lignes de la même promotion', function (): void {
        $promo = promoSave($this, ['maxUses' => 1]);
        // Le mois en cours et le suivant en prévente, dans la même vente.
        $sale = app(RecordSale::class)->handle(new NewSale($this->gildas->id, $this->branchA, [
            new SaleLineInput(promoDuration($this, 1), CarbonImmutable::parse('2026-12-10')),
            new SaleLineInput(promoDuration($this, 1), CarbonImmutable::parse('2027-01-10')),
        ], [new PaymentInput(PaymentMethod::Cash, 24000)]), $this->reception->id);

        expect($sale->total_minor)->toBe(24000)
            ->and(SaleLine::query()->where('price_rule', 'promo:'.$promo->public_id)->count())->toBe(2)
            ->and(OfferPromotionUse::query()->count())->toBe(1);
    });

    it('garde sa place à une commande en ligne payée, même si la limite est atteinte entre-temps', function (): void {
        app(UpdatePaymentProviders::class)->handle(['fedapay' => true]);
        config(['payments.fedapay' => ['sandbox' => true, 'secret_key' => 'sk_test_demo', 'webhook_secret' => 'wh']]);
        $promo = promoSave($this, ['code' => 'NOEL26', 'maxUses' => 1]);

        Livewire::test(Purchase::class, ['club' => 'a', 'offer' => promoDuration($this, 1)])
            ->assertSee(promoMoney(15000))
            ->set('codeInput', 'noel26')
            ->call('applyCode')
            ->assertSet('codeOk', true)
            ->assertSee(promoMoney(12000))
            ->set('name', 'Client Démo')
            ->set('email', 'client@example.test')
            ->set('phone', '+229 01 00 00 00')
            ->call('submit')
            ->assertHasNoErrors();

        $order = SiteOrder::query()->sole();
        expect($order->amount_minor)->toBe(12000)
            ->and($order->list_price_minor)->toBe(15000)
            ->and($order->price_rule)->toBe('promo:'.$promo->public_id);

        // L'accueil vend la dernière place avant que le paiement en ligne n'arrive.
        promoSell($this, $this->gildas, 1, 12000, 'NOEL26');
        $payment = Payment::query()->sole();
        app(ConfirmPayment::class)->handle($payment, Provider::FedaPay, '77', 'webhook',
            new GatewayStatus('77', true, false, 'approved', 12000, 'XOF', $payment->public_id));

        expect($order->refresh()->isPaid())->toBeTrue()
            ->and(OfferPromotionUse::query()->where('source', 'order')->where('reference', $order->public_id)->count())->toBe(1);
    });
});

describe('les écrans', function (): void {
    it('réserve les promotions à la direction : le gérant les voit sans les créer', function (): void {
        $promo = promoSave($this);
        app(BranchContext::class)->set($this->branchA);

        $this->actingAs($this->manager)->get(route('catalog.promotions'))->assertOk()->assertSee('Promo de Noël');
        $this->actingAs($this->manager)->get(route('catalog.promotions.create'))->assertForbidden();
        $this->actingAs($this->manager)->get(route('catalog.promotions.edit', $promo))->assertForbidden();
        $this->actingAs($this->reception)->get(route('catalog.promotions'))->assertForbidden();
    });

    it('crée une promotion depuis l\'éditeur, avec l\'aperçu du prix', function (): void {
        Livewire::actingAs($this->owner)->withQueryParams(['offre' => $this->offer->public_id])->test(PromotionEditor::class)
            ->assertSet('durations', [promoDuration($this, 1), promoDuration($this, 3)])
            ->call('toggle', promoDuration($this, 3))
            ->set('name', 'Promo de Noël')
            ->set('value', '20')
            ->assertSee(promoMoney(12000))
            ->assertSee('Jamais de cumul')
            ->call('save')
            ->assertSet('error', '')
            ->assertSet('done', true);

        $promo = OfferPromotion::query()->sole();
        expect($promo->name->in('fr'))->toBe('Promo de Noël')
            ->and($promo->durations()->pluck('public_id')->all())->toBe([promoDuration($this, 1)])
            ->and($promo->starts_on->toDateString())->toBe('2026-12-10');

        // Une erreur reste sur le champ, sans rien enregistrer.
        Livewire::actingAs($this->owner)->test(PromotionEditor::class)
            ->set('name', 'Sans prix')
            ->set('durations', [])
            ->set('value', '10')
            ->call('save')
            ->assertSet('errorField', 'durations')
            ->assertSet('done', false);
        expect(OfferPromotion::query()->count())->toBe(1);
    });

    it('montre la promotion dans la liste et sur la fiche de l\'offre', function (): void {
        promoSave($this, ['code' => 'NOEL26', 'branchIds' => [$this->branchA]]);
        promoSave($this, ['name' => ['fr' => 'Rentrée'], 'value' => '10', 'durations' => [promoDuration($this, 3)]]);
        app(BranchContext::class)->set($this->branchA);

        $this->actingAs($this->owner)->get(route('catalog.offers'))->assertOk()
            ->assertSee('Rentrée')
            ->assertSee('NOEL26');
        $this->actingAs($this->owner)->get(route('catalog.offers.show', $this->offer->public_id))->assertOk()
            ->assertSee('Rentrée')
            ->assertSee(promoMoney(36450));
    });

    it('applique un code promo à la caisse, et dit quand il ne vaut pas', function (): void {
        promoSave($this, ['code' => 'NOEL26', 'branchIds' => [$this->branchA]]);
        app(BranchContext::class)->set($this->branchA);

        $desk = Livewire::actingAs($this->reception)->test(SaleDesk::class, ['clientRef' => $this->gildas->code]);
        // Le code s'applique sans enregistrer la vente : pas de formulaire dans le formulaire.
        expect(substr_count($desk->html(), '<form'))->toBe(1);
        $desk->set('lines.0.offer', promoDuration($this, 1))
            ->assertSee(promoMoney(15000))
            ->set('codeInput', 'noel26')
            ->call('applyCode')
            ->assertSet('codeOk', true)
            ->assertSet('promoCode', 'NOEL26')
            ->assertSee("Promo de Noël −20\u{202F}%")
            ->set('payments.0.amount', '12000')
            ->call('save')
            ->assertSet('error', '');

        expect(SaleLine::query()->sole()->unit_price_minor)->toBe(12000);

        Livewire::actingAs($this->reception)->test(SaleDesk::class, ['clientRef' => $this->awa->code])
            ->set('codeInput', 'FAUX1')
            ->call('applyCode')
            ->assertSet('codeOk', false)
            ->assertSee('Le code FAUX1 n\'existe pas');
    });
});
