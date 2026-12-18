<?php

declare(strict_types=1);

use App\Modules\Access\Actions\PairKiosk;
use App\Modules\Access\Actions\SaveAccessPoint;
use App\Modules\Access\Actions\SwitchAccessPoint;
use App\Modules\Access\Enums\PointDirection;
use App\Modules\Access\Enums\PointKind;
use App\Modules\Access\Exceptions\AccessRefused;
use App\Modules\Access\Http\Controllers\KioskController;
use App\Modules\Access\Livewire\AccessSettings;
use App\Modules\Access\Livewire\RoomPage;
use App\Modules\Access\Models\AccessPoint;
use App\Modules\Access\Models\Passage;
use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Entitlements\Actions\GrantEntitlement;
use App\Modules\Entitlements\Data\GrantInput;
use App\Modules\Entitlements\Models\EntitlementEntry;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Support\Branches\BranchContext;
use App\Support\Clients\EntrySource;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    useLicence(['max_branches' => 3]);
    app()->setLocale('fr');
    // Vendredi 18 décembre 2026, 10 h 42 à Porto-Novo.
    CarbonImmutable::setTestNow('2026-12-18 09:42:00');
    $this->cal = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'))->id;
    $this->monthly = offerOnSale('Mensuel', OfferKind::Membership, [$this->cal => '15000'], 1, DurationUnit::Month);
    $this->director = app(InviteStaff::class)->handle(new NewStaff('Direction Démo', 'direction@example.test', Role::Director));
    $this->reception = app(InviteStaff::class)->handle(new NewStaff('Aïcha Démo', 'accueil@example.test', Role::Reception, $this->cal));
    app(BranchContext::class)->set($this->cal);
    $this->awa = app(RegisterClient::class)->handle(new ClientInput('Awa', 'Démo', '+229 01 97 00 09 21'));
    app(GrantEntitlement::class)->handle(new GrantInput($this->awa->id, $this->monthly->public_id, $this->cal, CarbonImmutable::parse('2026-12-10')));
    $this->yves = app(RegisterClient::class)->handle(new ClientInput('Yves', 'Démo', '+229 01 97 00 09 22'));
    app(GrantEntitlement::class)->handle(new GrantInput($this->yves->id, $this->monthly->public_id, $this->cal, CarbonImmutable::parse('2026-11-01')));
    app(BranchContext::class)->set(null);
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
    app(BranchContext::class)->set(null);
});

function kiosk(int $branchId, PointDirection $direction = PointDirection::Both): array
{
    $point = app(SaveAccessPoint::class)->handle($branchId, 'Borne de l\'entrée', PointKind::Kiosk, $direction);

    return app(PairKiosk::class)->handle((string) $point->pairing_code);
}

it('ajoute une borne dans Réglages › Accès, montre son code, la coupe et la rallume', function (): void {
    app(BranchContext::class)->set($this->cal);
    $page = Livewire::actingAs($this->director)->test(AccessSettings::class)
        ->assertSee('Points d\'accès')
        ->assertSee('Poste d\'accueil')
        ->set('pointName', 'Borne de l\'entrée')
        ->call('addPoint');
    $point = AccessPoint::query()->sole();
    expect($point->kind)->toBe(PointKind::Kiosk)
        ->and($point->direction)->toBe(PointDirection::Both)
        ->and(strlen((string) $point->pairing_code))->toBe(8);
    $page->assertSee((string) $point->pairing_code)->assertSee('Valable jusqu\'à 11:12');

    $page->set('pointName', 'T')->call('addPoint')->assertSee('Un nom de 2 à 60 caractères');
    $page->set('pointName', 'Tourniquet sortie')->set('pointKind', 'turnstile')->set('pointDirection', 'out')->call('addPoint')
        ->assertSee('Tourniquet · Sortie');

    $page->call('switchPoint', $point->public_id);
    expect($point->refresh()->isActive())->toBeFalse();
    $page->call('switchPoint', $point->public_id);
    expect($point->refresh()->isActive())->toBeTrue();
});

it('appaire une tablette avec le code, une seule fois et pendant 30 minutes', function (): void {
    $point = app(SaveAccessPoint::class)->handle($this->cal, 'Borne de l\'entrée', PointKind::Kiosk, PointDirection::Both);
    $code = (string) $point->pairing_code;

    $this->post(route('access.kiosk.pair.store'), ['code' => 'ZZZZ2222'])->assertRedirect(route('access.kiosk.pair'))->assertSessionHasErrors('code');
    $this->get(route('access.kiosk'))->assertRedirect(route('access.kiosk.pair'));
    $this->get(route('access.kiosk.pair'))->assertOk()->assertSee('Appairer la borne');

    $this->post(route('access.kiosk.pair.store'), ['code' => strtolower($code)])
        ->assertRedirect(route('access.kiosk'))
        ->assertCookie(KioskController::COOKIE);
    expect($point->refresh()->isPaired())->toBeTrue()->and($point->pairing_code)->toBeNull();
    expect(fn () => app(PairKiosk::class)->handle($code))->toThrow(AccessRefused::class);

    // Nouveau code : l'ancienne tablette est détachée ; un code de plus de 30 minutes ne marche plus.
    $this->actingAs($this->director);
    app(BranchContext::class)->set($this->cal);
    Livewire::actingAs($this->director)->test(AccessSettings::class)->call('renewPoint', $point->public_id);
    expect($point->refresh()->isPaired())->toBeFalse();
    CarbonImmutable::setTestNow('2026-12-18 10:13:00');
    expect(fn () => app(PairKiosk::class)->handle((string) $point->pairing_code))->toThrow(AccessRefused::class, 'Code inconnu ou expiré');
});

it('fait entrer à la borne, note la sortie au 2e passage, refuse avec le motif', function (): void {
    [$point, $token] = kiosk($this->cal);
    $this->withCookie(KioskController::COOKIE, $token)->get(route('access.kiosk'))->assertOk()->assertSee('Présentez votre carte');

    $this->withCredentials()->withCookie(KioskController::COOKIE, $token)->postJson(route('access.kiosk.pass'), ['code' => $this->awa->code])
        ->assertOk()
        ->assertJson(['tone' => 'ok', 'kicker' => 'Bonne séance', 'title' => 'Awa !'])
        ->assertJsonPath('line', 'Mensuel · 1 mois jusqu\'au 9 janvier.');
    $entry = EntitlementEntry::query()->sole();
    expect($entry->source)->toBe(EntrySource::Kiosk);
    $in = Passage::query()->withoutGlobalScope('branch')->sole();
    expect($in->point_id)->toBe($point->id)->and($in->source)->toBe(EntrySource::Kiosk);

    // Deux secondes après : même entrée, rien de compté.
    $this->withCredentials()->withCookie(KioskController::COOKIE, $token)->postJson(route('access.kiosk.pass'), ['code' => $this->awa->code])
        ->assertJsonPath('line', 'Déjà entré à 10:42 : rien de plus n\'est compté.');

    CarbonImmutable::setTestNow('2026-12-18 10:52:00');
    $this->withCredentials()->withCookie(KioskController::COOKIE, $token)->postJson(route('access.kiosk.pass'), ['code' => $this->awa->code])
        ->assertJson(['tone' => 'ok', 'kicker' => 'À bientôt', 'title' => 'Awa'])
        ->assertJsonPath('line', '1 h 10 en salle. Bonne journée !');

    $this->withCredentials()->withCookie(KioskController::COOKIE, $token)->postJson(route('access.kiosk.pass'), ['code' => $this->yves->code])
        ->assertJson(['tone' => 'no', 'kicker' => 'Entrée refusée', 'title' => 'Yves,', 'extra' => 'Passez à l\'accueil, on s\'en occupe.'])
        ->assertJsonPath('line', 'votre abonnement a pris fin le 30 novembre.');
    $this->withCredentials()->withCookie(KioskController::COOKIE, $token)->postJson(route('access.kiosk.pass'), ['code' => '999999'])
        ->assertJson(['tone' => 'no', 'kicker' => 'Carte inconnue']);

    $refused = Passage::query()->withoutGlobalScope('branch')->where('reason', 'expired')->sole();
    expect($refused->point_id)->toBe($point->id);

    app(BranchContext::class)->set($this->cal);
    Livewire::actingAs($this->reception)->test(RoomPage::class)->call('show', 'log')->assertSee('Borne de l\'entrée');
});

it('une borne d\'entrée ne note pas de sortie ; une borne coupée ou détachée ne fait entrer personne', function (): void {
    [$point, $token] = kiosk($this->cal, PointDirection::In);
    $this->withCredentials()->withCookie(KioskController::COOKIE, $token)->postJson(route('access.kiosk.pass'), ['code' => $this->awa->code])->assertJson(['tone' => 'ok']);
    CarbonImmutable::setTestNow('2026-12-18 10:52:00');
    $this->withCredentials()->withCookie(KioskController::COOKIE, $token)->postJson(route('access.kiosk.pass'), ['code' => $this->awa->code])->assertJson(['kicker' => 'Bonne séance']);
    expect(Passage::query()->withoutGlobalScope('branch')->where('kind', 'out')->count())->toBe(0);

    app(SwitchAccessPoint::class)->handle($point, false);
    $this->withCredentials()->withCookie(KioskController::COOKIE, $token)->postJson(route('access.kiosk.pass'), ['code' => $this->awa->code])->assertJson(['kicker' => 'Borne coupée']);
    $this->withCredentials()->withCookie(KioskController::COOKIE, str_repeat('x', 48))->postJson(route('access.kiosk.pass'), ['code' => $this->awa->code])->assertStatus(401);
});
