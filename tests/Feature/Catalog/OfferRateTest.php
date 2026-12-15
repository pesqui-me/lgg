<?php

declare(strict_types=1);

use App\Modules\Catalog\Actions\CreateOffer;
use App\Modules\Catalog\Actions\NormalizeOffer;
use App\Modules\Catalog\Actions\RemoveOfferRate;
use App\Modules\Catalog\Actions\SaveOfferRate;
use App\Modules\Catalog\Contracts\Offers;
use App\Modules\Catalog\Data\DurationInput;
use App\Modules\Catalog\Data\OfferInput;
use App\Modules\Catalog\Data\PriceQuote;
use App\Modules\Catalog\Data\RateInput;
use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferEventKind;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Catalog\Enums\RateAudience;
use App\Modules\Catalog\Exceptions\InvalidOffer;
use App\Modules\Catalog\Models\Offer;
use App\Modules\Catalog\Models\OfferEvent;
use App\Modules\Catalog\Models\OfferRate;
use App\Modules\Catalog\Presenters\OfferTerms;
use App\Modules\Clients\Actions\AddClientDocument;
use App\Modules\Clients\Actions\ArchiveConvention;
use App\Modules\Clients\Actions\AssignConvention;
use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Actions\SaveConvention;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Clients\Data\ConventionInput;
use App\Modules\Clients\Enums\DocumentKind;
use App\Modules\Clients\Models\Convention;
use App\Modules\Clients\Models\Person;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Actions\UpdateSetting;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Organization\Enums\SettingScope;
use App\Modules\Sales\Actions\RecordSale;
use App\Modules\Sales\Data\NewSale;
use App\Modules\Sales\Data\PaymentInput;
use App\Modules\Sales\Data\SaleLineInput;
use App\Modules\Sales\Enums\PaymentMethod;
use App\Modules\Sales\Exceptions\SaleRefused;
use App\Modules\Sales\Livewire\SaleDesk;
use App\Modules\Sales\Models\SaleLine;
use App\Support\Branches\BranchContext;
use App\Support\Clients\ClientEligibility;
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
    useLicence(['max_branches' => 2]);
    // Jeudi 10 décembre 2026, 11 h à Porto-Novo.
    CarbonImmutable::setTestNow('2026-12-10 10:00:00');
    app(UpdateSetting::class)->handle('clients.phone_prefix', '+229', SettingScope::Organization);
    $this->branchA = app(CreateBranch::class)->handle(new NewBranch('A', 'Club Démo A', 'Africa/Porto-Novo'))->id;
    $this->branchB = app(CreateBranch::class)->handle(new NewBranch('B', 'Club Démo B', 'Africa/Porto-Novo'))->id;
    $this->owner = app(InviteStaff::class)->handle(new NewStaff('Propriétaire Démo', 'owner@example.test', Role::Owner));
    $this->manager = app(InviteStaff::class)->handle(new NewStaff('Gérant Démo', 'gerant@example.test', Role::Manager, $this->branchA));
    $this->reception = app(InviteStaff::class)->handle(new NewStaff('Accueil Démo', 'accueil@example.test', Role::Reception, $this->branchA));

    // « Illimité » : 1 mois à 15 000 F dans A, 17 000 F dans B ; 3 mois à 40 500 F dans A.
    $this->offer = app(CreateOffer::class)->handle(new OfferInput(['fr' => 'Illimité'], OfferKind::Membership, [
        new DurationInput(1, DurationUnit::Month, prices: [$this->branchA => '15000', $this->branchB => '17000']),
        new DurationInput(3, DurationUnit::Month, prices: [$this->branchA => '40500']),
    ]), $this->owner->id);
    $this->mj = app(SaveConvention::class)->handle(new ConventionInput('Ministère de la Justice', 'MJ', '#1D5FC4'));
    $this->awa = app(RegisterClient::class)->handle(new ClientInput('Awa', 'Dossou', '+229 01 97 00 00 01'));
    app(AssignConvention::class)->handle($this->awa, $this->mj);
    $this->gildas = app(RegisterClient::class)->handle(new ClientInput('Gildas', 'Zinsou', '+229 01 97 00 00 02'));
});

afterEach(fn () => CarbonImmutable::setTestNow());

/** Une carte dessinée (aucune vraie pièce), jointe à la fiche avec sa date de fin. */
function rateProof(Person $person, ?string $expires, DocumentKind $kind = DocumentKind::StudentCard): void
{
    $image = imagecreatetruecolor(400, 260);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 240, 236, 228));
    ob_start();
    imagejpeg($image, null, 80);
    app(AddClientDocument::class)->handle($person, $kind, (string) ob_get_clean(), null, $expires === null ? null : CarbonImmutable::parse($expires));
}

/**
 * @param  array<int, string>  $prices  mois => montant
 */
function rateSave(object $test, RateAudience $audience, array $prices, ?int $conventionId = null, ?string $proof = null, string $name = '', ?string $publicId = null): OfferRate
{
    $byDuration = [];
    foreach ($test->offer->durations()->get() as $duration) {
        $byDuration[$duration->public_id] = $prices[$duration->duration_value] ?? '';
    }

    return app(SaveOfferRate::class)->handle($test->offer, new RateInput($audience, $conventionId, $proof, $name !== '' ? ['fr' => $name] : [], $byDuration, $publicId), $test->owner->id);
}

function rateQuote(object $test, int $months, ?int $personId, ?int $branchId = null, ?Offer $offer = null): ?PriceQuote
{
    $duration = ($offer ?? $test->offer)->durations()->where('duration_value', $months)->firstOrFail();

    return app(Offers::class)->quote($duration->public_id, $branchId ?? $test->branchA, $personId, 'fr');
}

function rateMoney(int $amount): string
{
    return Money::of($amount, 'XOF')->format('fr');
}

describe('ce qui ouvre droit à un tarif', function (): void {
    it('lit la convention en cours et la plus récente des pièces de chaque genre', function (): void {
        $eligibility = app(ClientEligibility::class);
        expect($eligibility->of($this->awa->id)->conventionId)->toBe($this->mj->id)
            ->and($eligibility->of($this->gildas->id)->conventionId)->toBeNull()
            ->and($eligibility->conventions()[$this->mj->id])->toBe(['name' => 'Ministère de la Justice', 'badge' => 'MJ', 'members' => 1])
            ->and($eligibility->proofKinds())->toBe(['student_card' => 'Carte étudiant', 'work_card' => 'Carte professionnelle']);

        rateProof($this->gildas, '2026-09-30');
        $proof = $eligibility->of($this->gildas->id)->proofs['student_card'];
        expect($proof->valid)->toBeFalse()->and($proof->expiresOn)->toBe('2026-09-30');

        // La nouvelle carte remplace l'ancienne ; une carte sans date ne justifie rien.
        rateProof($this->gildas, '2027-09-30');
        rateProof($this->gildas, null, DocumentKind::WorkCard);
        $now = $eligibility->of($this->gildas->id);
        expect($now->hasValidProof('student_card'))->toBeTrue()
            ->and($now->hasValidProof('work_card'))->toBeFalse()
            ->and($now->proofs['work_card']->expiresOn)->toBeNull();

        // Une convention terminée n'ouvre plus droit à rien.
        app(ArchiveConvention::class)->handle($this->mj);
        expect($eligibility->of($this->awa->id)->conventionId)->toBeNull();
    });

    it('garde une pièce encore valable si la plus récente est expirée', function (): void {
        rateProof($this->gildas, '2027-06-30');
        CarbonImmutable::setTestNow('2026-12-10 11:00:00');
        rateProof($this->gildas, '2026-10-31');

        expect(app(ClientEligibility::class)->of($this->gildas->id)->hasValidProof('student_card'))->toBeTrue();
    });
});

describe('le meilleur prix', function (): void {
    it('fait payer le tarif de la convention à ses membres, le prix public aux autres', function (): void {
        $rate = rateSave($this, RateAudience::Convention, [1 => '12000', 3 => '33000'], $this->mj->id);

        $quote = rateQuote($this, 1, $this->awa->id);
        expect($quote->price->amountMinor)->toBe(12000)
            ->and($quote->rule)->toBe('rate:'.$rate->public_id)
            ->and($quote->label)->toBe('Tarif réservé · Ministère de la Justice')
            ->and($quote->saving()->amountMinor)->toBe(3000)
            ->and($quote->blocked)->toBe([]);

        $other = rateQuote($this, 1, $this->gildas->id);
        expect($other->price->amountMinor)->toBe(15000)
            ->and($other->isReduced())->toBeFalse()
            ->and($other->label)->toBe('');
        // Sans client, chacun voit le prix public.
        expect(rateQuote($this, 3, null)->price->amountMinor)->toBe(40500);
    });

    it('demande une pièce à jour et dit pourquoi le tarif n\'est pas appliqué', function (): void {
        rateSave($this, RateAudience::Proof, [1 => '12000'], proof: 'student_card', name: 'Étudiants');

        // Aucune pièce : rien à dire, il n'est sans doute pas étudiant.
        expect(rateQuote($this, 1, $this->gildas->id)->blocked)->toBe([]);

        rateProof($this->gildas, '2026-09-30');
        $expired = rateQuote($this, 1, $this->gildas->id);
        expect($expired->price->amountMinor)->toBe(15000)
            ->and($expired->blocked)->toBe(['Tarif réservé · Étudiants ('.rateMoney(12000).') non appliqué. Carte étudiant : fin de validité le '.rtrim(OfferTerms::day('2026-09-30', 'fr'), '.').'.']);

        rateProof($this->gildas, null);
        expect(rateQuote($this, 1, $this->gildas->id)->blocked)->toBe(['Tarif réservé · Étudiants ('.rateMoney(12000).') non appliqué. Carte étudiant : pas de date de fin sur la fiche.']);

        rateProof($this->gildas, '2027-09-30');
        $valid = rateQuote($this, 1, $this->gildas->id);
        expect($valid->price->amountMinor)->toBe(12000)->and($valid->label)->toBe('Tarif réservé · Étudiants')->and($valid->blocked)->toBe([]);
    });

    it('prend le plus bas sans jamais cumuler, et garde le prix public à égalité', function (): void {
        rateSave($this, RateAudience::Convention, [1 => '12000', 3 => '40500'], $this->mj->id);
        rateSave($this, RateAudience::Proof, [1 => '12500'], proof: 'student_card', name: 'Étudiants');
        rateProof($this->awa, '2027-09-30');

        $quote = rateQuote($this, 1, $this->awa->id);
        expect($quote->price->amountMinor)->toBe(12000)
            ->and($quote->label)->toBe('Tarif réservé · Ministère de la Justice')
            ->and($quote->declined)->toBe(['Tarif réservé · Étudiants : '.rateMoney(12500).', pas plus avantageux, non appliqué.']);

        $tie = rateQuote($this, 3, $this->awa->id);
        expect($tie->isReduced())->toBeFalse()->and($tie->price->amountMinor)->toBe(40500)
            ->and($tie->declined)->toBe(['Tarif réservé · Ministère de la Justice : '.rateMoney(40500).', pas plus avantageux, non appliqué.']);
    });

    it('compare au prix public de chaque succursale', function (): void {
        rateSave($this, RateAudience::Convention, [1 => '16000'], $this->mj->id);

        expect(rateQuote($this, 1, $this->awa->id, $this->branchA)->price->amountMinor)->toBe(15000)
            ->and(rateQuote($this, 1, $this->awa->id, $this->branchB)->price->amountMinor)->toBe(16000);

        Livewire::actingAs($this->owner)->test('catalog.offer-page', ['offer' => $this->offer->public_id])
            ->assertSee('Pas plus bas que le prix public pour 1 mois : le prix public s\'applique.');
    });
});

describe('une offre réservée à une convention', function (): void {
    beforeEach(function (): void {
        $this->forfait = app(CreateOffer::class)->handle(new OfferInput(['fr' => 'Forfait Justice'], OfferKind::Membership, [
            new DurationInput(3, DurationUnit::Month, prices: [$this->branchA => '30000']),
        ], conventionId: $this->mj->id), $this->owner->id);
    });

    it('n\'est jamais sur le site et ne se propose qu\'aux membres', function (): void {
        $offers = app(Offers::class);
        $duration = $this->forfait->durations()->firstOrFail();
        $codes = fn (array $quotes): array => array_map(fn (PriceQuote $q): string => $q->offer->code, $quotes);

        expect($this->forfait->is_public)->toBeFalse()
            ->and(array_map(fn ($o): string => $o->code, $offers->publicForBranch($this->branchA)))->not->toContain('FORFAIT-JUSTICE-3M')
            ->and($offers->findPublic($duration->public_id, $this->branchA))->toBeNull()
            ->and($codes($offers->quotesFor($this->branchA, $this->gildas->id)))->not->toContain('FORFAIT-JUSTICE-3M')
            ->and($codes($offers->quotesFor($this->branchA, null)))->not->toContain('FORFAIT-JUSTICE-3M')
            ->and($codes($offers->quotesFor($this->branchA, $this->awa->id)))->toContain('FORFAIT-JUSTICE-3M')
            ->and(rateQuote($this, 3, $this->gildas->id, offer: $this->forfait))->toBeNull()
            ->and(rateQuote($this, 3, $this->awa->id, offer: $this->forfait)->price->amountMinor)->toBe(30000);

        $this->get(route('site.purchase', ['club' => 'a', 'offer' => $duration->public_id]))->assertNotFound();
    });

    it('refuse la vente à un client qui n\'est pas membre', function (): void {
        $duration = $this->forfait->durations()->firstOrFail();
        $sell = fn (Person $person) => app(RecordSale::class)->handle(new NewSale(
            $person->id, $this->branchA, [new SaleLineInput($duration->public_id, CarbonImmutable::parse('2026-12-10'))],
            [new PaymentInput(PaymentMethod::Cash, 30000)],
        ), $this->reception->id);

        expect(fn () => $sell($this->gildas))->toThrow(SaleRefused::class, 'Cette offre est réservée aux membres d\'une convention : ce client n\'en fait pas partie.');
        expect($sell($this->awa)->total_minor)->toBe(30000);
    });

    it('refuse une convention inconnue et l\'ignore pour une découverte', function (): void {
        expect(fn () => app(NormalizeOffer::class)->handle(new OfferInput(['fr' => 'Forfait'], OfferKind::Membership, [
            new DurationInput(1, DurationUnit::Month, prices: [$this->branchA => '10000']),
        ], conventionId: 999_999)))->toThrow(InvalidOffer::class, 'Cette convention n\'existe pas ou est terminée.');

        $trial = app(NormalizeOffer::class)->handle(new OfferInput(['fr' => 'Découverte'], OfferKind::Trial, [
            new DurationInput(1, DurationUnit::Week, prices: [$this->branchA => '0']),
        ], conventionId: $this->mj->id));
        expect($trial['attributes']['convention_id'])->toBeNull();
    });

    it('se crée depuis l\'assistant : « Une convention seulement »', function (): void {
        Livewire::actingAs($this->owner)->test('catalog.offer-wizard')
            ->call('chooseKind', 'membership')
            ->set('name', 'Forfait Justice Plus')
            ->set('rows.0.prices.all', '11000')
            ->call('next')
            ->assertSee('Qui peut l\'acheter ?')
            ->call('reserve')
            ->assertSet('conventionId', (string) $this->mj->id)
            ->assertSee('Ministère de la Justice (1 client)')
            ->assertSee('Pas sur le site')
            ->call('save', 'sale')
            ->assertSee('seulement pour les clients de la convention Ministère de la Justice');

        $offer = Offer::query()->where('code', 'FORFAIT-JUSTICE-PLUS')->sole();
        expect($offer->convention_id)->toBe($this->mj->id)->and($offer->is_public)->toBeFalse();

        Livewire::actingAs($this->owner)->test('catalog.offer-list')->assertSee('Réservée · Ministère de la Justice');
        Livewire::actingAs($this->owner)->test('catalog.offer-page', ['offer' => $offer->public_id])
            ->assertSee('Réservée · Ministère de la Justice')
            ->call('showTab', 'regles')
            ->assertSee('Membres de la convention Ministère de la Justice');
    });
});

describe('saisir un tarif réservé', function (): void {
    it('refuse ce qui ne tient pas', function (Closure $save, string $message): void {
        expect(fn () => $save($this))->toThrow(InvalidOffer::class, $message);
    })->with([
        'sans convention' => [fn (object $t) => rateSave($t, RateAudience::Convention, [1 => '12000']), 'Choisissez une convention en cours.'],
        'convention terminée' => [function (object $t) {
            app(ArchiveConvention::class)->handle($t->mj);

            return rateSave($t, RateAudience::Convention, [1 => '12000'], $t->mj->id);
        }, 'Choisissez une convention en cours.'],
        'pièce inconnue' => [fn (object $t) => rateSave($t, RateAudience::Proof, [1 => '12000'], proof: 'contract', name: 'Contrat'), 'Choisissez la pièce qui justifie ce tarif.'],
        'sans nom' => [fn (object $t) => rateSave($t, RateAudience::Proof, [1 => '12000'], proof: 'student_card'), 'Donnez un nom au tarif, par exemple « Étudiants ».'],
        'sans prix' => [fn (object $t) => rateSave($t, RateAudience::Convention, [], $t->mj->id), 'Indiquez au moins un prix réservé.'],
        'prix illisible' => [fn (object $t) => rateSave($t, RateAudience::Convention, [1 => 'douze'], $t->mj->id), 'Ce montant n\'est pas un prix valable.'],
        'deux fois' => [function (object $t) {
            rateSave($t, RateAudience::Convention, [1 => '12000'], $t->mj->id);

            return rateSave($t, RateAudience::Convention, [3 => '33000'], $t->mj->id);
        }, 'Cette offre a déjà un tarif pour eux : modifiez-le plutôt.'],
    ]);

    it('refuse un tarif sur une découverte ou une offre archivée', function (): void {
        $trial = app(CreateOffer::class)->handle(new OfferInput(['fr' => 'Découverte'], OfferKind::Trial, [
            new DurationInput(1, DurationUnit::Week, prices: [$this->branchA => '0']),
        ]));
        expect(fn () => app(SaveOfferRate::class)->handle($trial, new RateInput(RateAudience::Convention, $this->mj->id, prices: [$trial->durations()->firstOrFail()->public_id => '0'])))
            ->toThrow(InvalidOffer::class, 'Une découverte n\'a pas de tarif réservé.');

        $this->offer->delete();
        expect(fn () => rateSave($this, RateAudience::Convention, [1 => '12000'], $this->mj->id))
            ->toThrow(InvalidOffer::class, 'Cette offre est archivée : remettez-la en vente pour changer ses tarifs.');
    });

    it('modifie, retire et garde tout dans l\'historique', function (): void {
        $rate = rateSave($this, RateAudience::Convention, [1 => '12000', 3 => '33000'], $this->mj->id);
        rateSave($this, RateAudience::Convention, [1 => '12500'], $this->mj->id, publicId: $rate->public_id);
        expect($rate->refresh()->prices()->count())->toBe(1);
        app(RemoveOfferRate::class)->handle($rate, $this->owner->id);

        expect(OfferRate::withTrashed()->find($rate->id)?->trashed())->toBeTrue()
            ->and(rateQuote($this, 1, $this->awa->id)->price->amountMinor)->toBe(15000)
            ->and(OfferEvent::query()->where('offer_id', $this->offer->id)->whereIn('kind', [OfferEventKind::RateAdded, OfferEventKind::RateChanged, OfferEventKind::RateRemoved])->count())->toBe(3);

        Livewire::actingAs($this->owner)->test('catalog.offer-page', ['offer' => $this->offer->public_id])
            ->call('showTab', 'historique')
            ->assertSee('Tarif réservé ajouté, Ministère de la Justice : 1 mois à '.rateMoney(12000).' ; 3 mois à '.rateMoney(33000))
            ->assertSee('Tarif réservé modifié, Ministère de la Justice : 1 mois '.rateMoney(12000).' → '.rateMoney(12500))
            ->assertSee('Tarif réservé retiré : Ministère de la Justice');
    });

    it('se saisit depuis la fiche de l\'offre, réservé à la direction', function (): void {
        $page = Livewire::actingAs($this->owner)->test('catalog.offer-page', ['offer' => $this->offer->public_id])
            ->assertSee('Aucun tarif réservé.')
            ->call('openRate')
            ->assertSet('rateDrawer', true)
            ->assertSet('rateAudience', 'convention')
            ->assertSet('rateConvention', (string) $this->mj->id)
            ->assertSee('Prix public : '.rateMoney(15000).' à '.rateMoney(17000));
        $first = $this->offer->durations()->where('duration_value', 1)->value('public_id');
        $page->set('ratePrices.'.$first, '12000')
            ->call('saveRate')
            ->assertSet('rateDrawer', false)
            ->assertSee('Tarif réservé · Ministère de la Justice ajouté.')
            ->assertSee('Convention · reconnue sur la fiche client · 1 client');

        $rate = OfferRate::query()->sole();
        $page->call('openRate', $rate->public_id)
            ->assertSet('ratePrices.'.$first, '12000')
            ->call('closeRate')
            ->call('removeRate', $rate->public_id)
            ->assertSee('Tarif réservé · Ministère de la Justice retiré.');

        // Le tarif étudiant, avec son nom.
        $page->call('openRate')
            ->set('rateAudience', 'proof')
            ->assertSee('Pièce demandée')
            ->set('rateName', 'Étudiants')
            ->set('ratePrices.'.$first, '16000')
            ->assertSee('Pas plus bas que le prix public : il ne s\'appliquera pas')
            ->set('ratePrices.'.$first, '12500')
            ->call('saveRate')
            ->assertSee('Tarif réservé · Étudiants ajouté.');

        app(BranchContext::class)->set($this->branchA);
        Livewire::actingAs($this->manager)->test('catalog.offer-page', ['offer' => $this->offer->public_id])
            ->assertSee('Étudiants')
            ->assertDontSee('Retirer')
            ->call('openRate')
            ->assertForbidden();
    });
});

describe('à la caisse', function (): void {
    it('garde sur la vente le prix public et le tarif appliqué', function (): void {
        $rate = rateSave($this, RateAudience::Convention, [1 => '12000'], $this->mj->id);
        $duration = $this->offer->durations()->where('duration_value', 1)->firstOrFail();

        $sale = app(RecordSale::class)->handle(new NewSale(
            $this->awa->id, $this->branchA, [new SaleLineInput($duration->public_id, CarbonImmutable::parse('2026-12-10'))],
            [new PaymentInput(PaymentMethod::Cash, 12000)],
        ), $this->reception->id);

        $line = SaleLine::query()->sole();
        expect($sale->total_minor)->toBe(12000)
            ->and($line->unit_price_minor)->toBe(12000)
            ->and($line->list_price_minor)->toBe(15000)
            ->and($line->price_rule)->toBe('rate:'.$rate->public_id)
            ->and($line->price_label)->toBe('Tarif réservé · Ministère de la Justice');

        app(BranchContext::class)->set($this->branchA);
        $this->actingAs($this->reception)->get(route('sales.show', $sale->public_id))->assertOk()
            ->assertSee('Tarif réservé · Ministère de la Justice (prix public '.rateMoney(15000).')');
    });

    it('montre le prix appliqué, la raison et la pièce à mettre à jour', function (): void {
        rateSave($this, RateAudience::Convention, [1 => '12000'], $this->mj->id);
        rateSave($this, RateAudience::Proof, [1 => '12500'], proof: 'student_card', name: 'Étudiants');
        rateProof($this->gildas, '2026-09-30');
        $forfait = app(CreateOffer::class)->handle(new OfferInput(['fr' => 'Forfait Justice'], OfferKind::Membership, [
            new DurationInput(3, DurationUnit::Month, prices: [$this->branchA => '30000']),
        ], conventionId: $this->mj->id));
        $monthly = $this->offer->durations()->where('duration_value', 1)->value('public_id');
        app(BranchContext::class)->set($this->branchA);

        Livewire::actingAs($this->reception)->test(SaleDesk::class, ['clientRef' => $this->awa->code])
            ->assertSee('Forfait Justice')
            ->set('lines.0.offer', $monthly)
            // Le ticket montre le prix public, puis le tarif appliqué et ce qu'il fait gagner.
            ->assertSee('Prix public')
            ->assertSee(rateMoney(15000))
            ->assertSee('Tarif réservé · Ministère de la Justice')
            ->assertSee('−'.rateMoney(3000))
            ->assertSee('Encaisser '.rateMoney(12000))
            ->set('lines.0.offer', $forfait->durations()->value('public_id'))
            // Un autre client : l'offre réservée quitte la ligne.
            ->call('clearClient')
            ->assertSet('lines.0.offer', '')
            ->assertDontSee('Forfait Justice');

        Livewire::actingAs($this->reception)->test(SaleDesk::class, ['clientRef' => $this->gildas->code])
            ->set('lines.0.offer', $monthly)
            ->assertSee('Tarif réservé · Étudiants ('.rateMoney(12500).') non appliqué. Carte étudiant : fin de validité le '.rtrim(OfferTerms::day('2026-09-30', 'fr'), '.').'.')
            ->assertSee('Mettre la fiche à jour');
    });
});

it('ne vend sur le site que les offres prévues pour le site', function (): void {
    $counter = offerOnSale('Séance', OfferKind::Single, [$this->branchA => '2000'], public: false);

    $this->get(route('site.purchase', ['club' => 'a', 'offer' => $counter->public_id]))->assertNotFound();
    expect(app(Offers::class)->find($counter->public_id, $this->branchA))->not->toBeNull()
        ->and(app(Offers::class)->findPublic($counter->public_id, $this->branchA))->toBeNull();
});
