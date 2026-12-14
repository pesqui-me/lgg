<?php

declare(strict_types=1);

use App\Modules\Catalog\Actions\CreateOffer;
use App\Modules\Catalog\Actions\SetOfferPrice;
use App\Modules\Catalog\Data\OfferInput;
use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Clients\Models\Person;
use App\Modules\Entitlements\Actions\CancelEntitlement;
use App\Modules\Entitlements\Actions\GrantEntitlement;
use App\Modules\Entitlements\Actions\PauseEntitlement;
use App\Modules\Entitlements\Data\EndingRight;
use App\Modules\Entitlements\Data\GrantInput;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Queries\EndingRights;
use App\Modules\Entitlements\Queries\EntitlementFigures;
use App\Modules\Entitlements\Queries\EntitlementTodos;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;

beforeEach(function (): void {
    $this->withoutVite();
    Mail::fake();
    useLicence(['max_branches' => 2]);
    app()->setLocale('fr');
    // Jeudi 10 décembre 2026 à Porto-Novo.
    CarbonImmutable::setTestNow('2026-12-10 10:00:00');
    $this->branch = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'));
    $this->other = app(CreateBranch::class)->handle(new NewBranch('FID', 'Club Démo Fidjrossè', 'Africa/Porto-Novo'));
    $this->monthly = app(CreateOffer::class)->handle(new OfferInput('MENSUEL', ['fr' => 'Mensuel'], OfferKind::Membership, 1, DurationUnit::Month));
    $this->single = app(CreateOffer::class)->handle(new OfferInput('SEANCE', ['fr' => 'Séance'], OfferKind::Single, isPublic: false));
    app(SetOfferPrice::class)->handle($this->monthly, $this->branch->id, '15000');
    app(SetOfferPrice::class)->handle($this->single, $this->branch->id, '2000');
    $this->reception = app(InviteStaff::class)->handle(new NewStaff('Aïcha Démo', 'accueil@example.test', Role::Reception, $this->branch->id));

    // Un mois finit la veille du même jour du mois suivant : début le 14 novembre, fin le 13 décembre.
    [$this->bio, $this->bioRight] = renewalClient($this, 'Bio', '+229 01 97 00 00 11', '2026-11-14'); // finit dans 3 jours
    [$this->kofi] = renewalClient($this, 'Kofi', '97 00 00 12', '2026-11-12');                     // finit demain, déjà renouvelé
    renewalRight($this, $this->kofi, '2026-12-12');
    [$this->sika, $sikaRight] = renewalClient($this, 'Sika', '+229 01 97 00 00 13', '2026-11-13'); // finit le 12, en pause 7 jours
    app(PauseEntitlement::class)->handle($sikaRight, CarbonImmutable::parse('2026-12-11'), 7);
    [$this->yao] = renewalClient($this, 'Yao', '97 00 00 14', '2026-11-11');                       // finit aujourd'hui
    [$this->afi, $afiRight] = renewalClient($this, 'Afi', '+229 01 97 00 00 15', '2026-11-15');    // annulé
    app(CancelEntitlement::class)->handle($afiRight, 'Erreur de saisie');
    [$this->ema] = renewalClient($this, 'Ema', '+229 01 97 00 00 16', '2026-11-05');               // fini depuis 6 jours
    // Une séance à l'unité finit le jour même : ce n'est pas un abonnement à relancer.
    $this->noe = app(RegisterClient::class)->handle(new ClientInput('Noé', 'Démo', '+229 01 97 00 00 17', homeBranchId: $this->branch->id));
    app(GrantEntitlement::class)->handle(new GrantInput($this->noe->id, $this->single->public_id, $this->branch->id, CarbonImmutable::parse('2026-12-10')));
});

afterEach(fn () => CarbonImmutable::setTestNow());

/** @return array{0: Person, 1: Entitlement} */
function renewalClient(object $test, string $firstName, string $phone, string $start): array
{
    $person = app(RegisterClient::class)->handle(new ClientInput($firstName, 'Démo', $phone, homeBranchId: $test->branch->id));

    return [$person, renewalRight($test, $person, $start)];
}

function renewalRight(object $test, Person $person, string $start): Entitlement
{
    return app(GrantEntitlement::class)->handle(new GrantInput($person->id, $test->monthly->public_id, $test->branch->id, CarbonImmutable::parse($start)));
}

/**
 * @param  list<EndingRight>  $rights
 * @return list<array{0: int, 1: string, 2: int}>
 */
function renewalRows(array $rights): array
{
    return array_map(fn (EndingRight $r): array => [$r->personId, $r->endsOn->toDateString(), $r->daysLeft], $rights);
}

it('liste les abonnements qui finissent, du plus proche au plus lointain, sans ceux déjà renouvelés', function (): void {
    $ending = app(EndingRights::class);
    $day = fn (string $d): CarbonImmutable => CarbonImmutable::parse($d);

    expect($ending->today($this->branch->id)->toDateString())->toBe('2026-12-10')
        ->and(renewalRows($ending->between($this->branch->id, $day('2026-12-10'), $day('2026-12-17'))))->toBe([
            [$this->yao->id, '2026-12-10', 0],
            [$this->bio->id, '2026-12-13', 3],
        ])
        // La pause recule la fin : du 12 au 19 décembre.
        ->and(renewalRows($ending->between($this->branch->id, $day('2026-12-18'), $day('2026-12-20'))))->toBe([
            [$this->sika->id, '2026-12-19', 9],
        ])
        ->and(renewalRows($ending->between($this->branch->id, $day('2026-12-03'), $day('2026-12-09'))))->toBe([
            [$this->ema->id, '2026-12-04', -6],
        ])
        ->and($ending->between($this->other->id, $day('2026-12-01'), $day('2026-12-31')))->toBe([]);
});

it('compte les abonnés du jour, pauses comprises, sans les séances ni les droits annulés ou finis', function (): void {
    $figures = app(EntitlementFigures::class);
    $now = CarbonImmutable::now();

    // Bio, Kofi (une seule fois), Sika (sa pause commence demain) et Yao.
    expect($figures->figures($this->branch->id, $now->startOfDay(), $now)[0]->value)->toBe(4)
        ->and($figures->figures($this->branch->id, $now->startOfDay(), $now)[0]->comparable)->toBeFalse()
        ->and($figures->figures($this->branch->id, $now->startOfDay(), $now, flowsOnly: true))->toBe([])
        ->and($figures->figures($this->other->id, $now->startOfDay(), $now)[0]->value)->toBe(0);
});

it('met « finit aujourd\'hui » dans les choses à faire de l\'accueil', function (): void {
    $todos = app(EntitlementTodos::class)->todos($this->branch->id);

    expect($todos)->toHaveCount(1)
        ->and($todos[0]->count)->toBe(1)
        ->and($todos[0]->route)->toBe('entitlements.renewals')
        ->and($todos[0]->parameters)->toBe(['periode' => 'aujourdhui'])
        ->and(app(EntitlementTodos::class)->todos($this->other->id))->toBe([]);
});

it('propose WhatsApp pour un numéro international et un message à copier sinon', function (): void {
    $response = $this->actingAs($this->reception)->get(route('entitlements.renewals'))->assertOk()
        ->assertSee(__('entitlements::entitlements.renewals.title'))
        ->assertSee('Bio Démo')
        ->assertSee('Yao Démo')
        ->assertDontSee('Kofi Démo')
        ->assertDontSee('Afi Démo')
        ->assertDontSee('Ema Démo')
        ->assertDontSee('Noé Démo')
        ->assertSee('https://wa.me/2290197000011?text=', false)
        ->assertSee('tel:97000014', false)
        ->assertSee(__('entitlements::entitlements.renewals.copy'))
        ->assertSee(e(route('sales.create', ['client' => $this->bio->code, 'offre' => 'MENSUEL'])), false);

    // Le numéro local de Yao n'a pas de lien WhatsApp : on ne devine pas le pays.
    expect(substr_count((string) $response->getContent(), 'https://wa.me/'))->toBe(1);
});

it('montre aujourd\'hui seulement, ou les abonnements finis depuis 7 jours', function (): void {
    $this->actingAs($this->reception)->get(route('entitlements.renewals', ['periode' => 'aujourdhui']))->assertOk()
        ->assertSee('Yao Démo')
        ->assertDontSee('Bio Démo');

    $this->actingAs($this->reception)->get(route('entitlements.renewals', ['periode' => 'expires']))->assertOk()
        ->assertSee('Ema Démo')
        ->assertDontSee('Yao Démo');

    // Une période inconnue revient aux 7 prochains jours.
    $this->actingAs($this->reception)->get(route('entitlements.renewals', ['periode' => 'nimporte']))->assertOk()
        ->assertSee('Bio Démo');
});

it('résume les relances sur l\'accueil', function (): void {
    $this->actingAs($this->reception)->get('/admin')->assertOk()
        ->assertSee(__('entitlements::entitlements.home.renewals_title'))
        ->assertSee(trans_choice('entitlements::entitlements.home.renewals_count', 2, ['days' => 7]))
        ->assertSee(trans_choice('entitlements::entitlements.home.todo_ending_today', 1, ['count' => 1]));
});

it('renvoie vers la connexion sans session', function (): void {
    $this->get(route('entitlements.renewals'))->assertRedirect(route('login'));
});
