<?php

declare(strict_types=1);

use App\Modules\Access\Actions\SetOpeningHours;
use App\Modules\Access\Enums\PassageKind;
use App\Modules\Access\Models\Passage;
use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Site\Actions\UpdateClubPage;
use App\Modules\Site\Enums\ImageSlot;
use App\Modules\Site\Exceptions\SiteRefused;
use App\Modules\Site\Livewire\ClubPagesStudio;
use App\Modules\Site\Models\SiteClub;
use App\Modules\Site\Support\Coordinates;
use App\Support\Access\PublicRooms;
use App\Support\Access\RoomCrowd;
use App\Support\Branches\BranchContext;
use App\Support\Clients\EntrySource;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    $this->withHeader('Accept-Language', 'fr');
    useLicence(['max_branches' => 2]);
    // Samedi 19 décembre 2026, 10 h à Porto-Novo.
    CarbonImmutable::setTestNow('2026-12-19 09:00:00');
    $this->travelTo(CarbonImmutable::parse('2026-12-19 09:00:00'));
    $this->club = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo', 'Calavi', 'Rue des Démos', '+229 01 00 00 00 01'));
    $this->owner = app(InviteStaff::class)->handle(new NewStaff('Propriétaire Démo', 'owner@example.test', Role::Owner));
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
    app(BranchContext::class)->set(null);
});

/**
 * @param  array<int, array{0: string, 1: string}|null>  $days  jour ISO => [de, à] ou null (fermé) ; sinon 6 h – 22 h
 */
function clubHours(int $branchId, array $days = []): void
{
    $week = [];
    foreach (range(1, 7) as $d) {
        $h = array_key_exists($d, $days) ? $days[$d] : ['06:00', '22:00'];
        $week[$d] = $h === null ? ['open' => false, 'from' => '06:00', 'to' => '22:00'] : ['open' => true, 'from' => $h[0], 'to' => $h[1]];
    }
    app(SetOpeningHours::class)->handle($branchId, $week);
}

function clubEntries(int $branchId, int $count, string $utc): void
{
    // Un compteur, pas de hasard : deux numéros proches passeraient pour un doublon.
    static $n = 100;
    app(BranchContext::class)->set($branchId);
    for ($i = 0; $i < $count; $i++) {
        $n++;
        $person = app(RegisterClient::class)->handle(new ClientInput('Venue'.$n, 'Démo', '+229 01 96 '.substr((string) $n, 0, 1).'5 '.substr((string) $n, 1, 2).' 77'));
        Passage::query()->withoutGlobalScope('branch')->create([
            'branch_id' => $branchId, 'person_id' => $person->id, 'kind' => PassageKind::In, 'source' => EntrySource::Scan, 'happened_at' => CarbonImmutable::parse($utc),
        ]);
    }
    app(BranchContext::class)->set(null);
}

it('lit une position collée depuis Google Maps', function (string $typed, ?array $expected): void {
    expect(Coordinates::parse($typed))->toBe($expected);
})->with([
    ['6.4174, 2.3424', ['6.4174', '2.3424']],
    ['6,4174; 2,3424', ['6.4174', '2.3424']],
    ['https://www.google.com/maps/place/Club/@6.41745678,2.34241234,17z', ['6.417456', '2.342412']],
    ['-12.5 -45.25', ['-12.5', '-45.25']],
    ['à côté du marché', null],
    ['95.1, 2.3', null],
]);

it('enregistre le repère, la position et l\'affluence d\'un club ; refuse une position illisible', function (): void {
    $update = app(UpdateClubPage::class);
    $update->handle($this->club->id, ['fr' => 'Face au campus', 'en' => 'Opposite the campus'], '6.4174, 2.3424', true);

    $row = SiteClub::query()->withoutGlobalScope('branch')->sole();
    expect($row->landmark->in('en'))->toBe('Opposite the campus')
        ->and($row->latitude)->toBe('6.4174')->and($row->show_crowd)->toBeTrue();

    expect(fn () => $update->handle($this->club->id, [], 'près du marché', false))->toThrow(SiteRefused::class, 'Position illisible')
        ->and(fn () => $update->handle(999, [], '', false))->toThrow(SiteRefused::class);

    // Tout vider : la page redevient simple.
    $update->handle($this->club->id, ['fr' => ' '], '', false);
    $row->refresh();
    expect($row->landmark->isEmpty())->toBeTrue()->and($row->latitude)->toBeNull()->and($row->show_crowd)->toBeFalse();
});

it('dit si le club est ouvert, jusqu\'à quand, et quand il rouvre', function (): void {
    $rooms = app(PublicRooms::class);
    clubHours($this->club->id, [6 => ['07:00', '22:00'], 7 => null, 1 => ['06:30', '22:00']]);

    // Samedi 10 h : ouvert jusqu'à 22 h.
    expect($rooms->status($this->club->id))->open->toBeTrue()->closesAt->toBe('22:00');
    // Samedi 6 h : pas encore ouvert, ouvre à 7 h.
    $early = $rooms->status($this->club->id, CarbonImmutable::parse('2026-12-19 05:00:00'));
    expect($early->open)->toBeFalse()->and($early->opensAt)->toBe('07:00')->and($early->opensIn)->toBe(0);
    // Samedi 23 h : fermé dimanche, rouvre lundi à 6 h 30.
    $late = $rooms->status($this->club->id, CarbonImmutable::parse('2026-12-19 22:00:00'));
    expect($late->opensAt)->toBe('06:30')->and($late->opensIn)->toBe(2)->and($late->opensDay)->toBe(1);

    $this->get('/clubs/cal')->assertOk()->assertSee('Ouvert')->assertSee('ferme à 22 h')
        ->assertSeeInOrder(['Samedi', 'aujourd\'hui', '7 h – 22 h', 'Dimanche', 'Fermé']);

    $this->travelTo(CarbonImmutable::parse('2026-12-19 22:00:00'));
    CarbonImmutable::setTestNow('2026-12-19 22:00:00');
    $this->get('/clubs/cal')->assertSee('ouvre lundi à 6 h 30');
    // L'accueil le dit aussi sur la carte du club.
    $this->get('/')->assertSee('ouvre lundi à 6 h 30');
});

it('donne l\'itinéraire, l\'appel et le repère ; sans position, l\'itinéraire cherche l\'adresse', function (): void {
    $this->get('/clubs/cal')->assertOk()
        ->assertSee('https://www.google.com/maps/dir/?api=1&amp;destination='.rawurlencode('Club Démo Calavi, Rue des Démos, Calavi'), false)
        ->assertSee('tel:+2290100000001', false)
        ->assertDontSee('Voir sur la carte');

    app(UpdateClubPage::class)->handle($this->club->id, ['fr' => 'Face au campus de l\'UAC'], '6.4174, 2.3424', false);
    app()->forgetScopedInstances();
    $this->get('/clubs/cal')->assertSee('destination=6.4174,2.3424', false)
        ->assertSee('Face au campus de l&#039;UAC', false)->assertSee('Voir sur la carte');
    $this->get('/')->assertSee('Face au campus de l&#039;UAC', false);
});

it('ne montre l\'affluence que si la direction l\'ouvre, et jamais de nombre de personnes', function (): void {
    // Les 4 samedis d'avant, du monde à 10 h ; aujourd'hui, une seule entrée depuis 9 h.
    foreach ([1, 2, 3, 4] as $w) {
        clubEntries($this->club->id, 4, CarbonImmutable::parse('2026-12-19 09:10:00')->subWeeks($w)->toDateTimeString());
    }
    clubEntries($this->club->id, 1, '2026-12-19 08:40:00');

    $this->get('/clubs/cal')->assertOk()->assertDontSee('Calme en ce moment');

    app(UpdateClubPage::class)->handle($this->club->id, [], '', true);
    app()->forgetScopedInstances();
    $crowd = app(PublicRooms::class)->crowd($this->club->id);
    expect($crowd->now)->toBe(RoomCrowd::CALM)->and($crowd->busiest)->toBe(10);
    $this->get('/clubs/cal')->assertSee('Calme en ce moment')->assertSee('Bon moment pour venir')
        ->assertSee('D\'habitude le samedi, le plus de monde vers 10 h.');

    // Beaucoup d'entrées dans la dernière heure : du monde.
    clubEntries($this->club->id, 8, '2026-12-19 08:50:00');
    expect(app(PublicRooms::class)->crowd($this->club->id)->now)->toBe(RoomCrowd::BUSY);
});

it('range la galerie d\'un club avec sa photo principale', function (): void {
    expect(ImageSlot::gallery())->toHaveCount(4)
        ->and(ImageSlot::ClubPhoto3->perBranch())->toBeTrue()
        ->and(ImageSlot::ClubPhoto3->key(4))->toBe('club_3:4');
});

it('laisse la direction régler la page de chaque club dans le Studio', function (): void {
    Livewire::actingAs($this->owner)->test(ClubPagesStudio::class)
        ->set('clubs.'.$this->club->id.'.landmark.fr', 'Face au campus')
        ->set('clubs.'.$this->club->id.'.position', 'près du marché')
        ->call('save', $this->club->id)
        ->assertHasErrors('clubs.'.$this->club->id.'.position')
        ->set('clubs.'.$this->club->id.'.position', 'https://maps.google.com/@6.4174,2.3424,17z')
        ->set('clubs.'.$this->club->id.'.crowd', true)
        ->call('save', $this->club->id)
        ->assertHasNoErrors()
        ->assertSet('clubs.'.$this->club->id.'.position', '6.4174, 2.3424')
        ->assertSee('Enregistré.');

    expect(SiteClub::query()->withoutGlobalScope('branch')->sole()->show_crowd)->toBeTrue();
});
