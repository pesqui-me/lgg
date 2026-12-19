<?php

declare(strict_types=1);

use App\Modules\Access\Enums\PassageKind;
use App\Modules\Access\Events\RoomAlmostFull;
use App\Modules\Access\Livewire\AccessSettings;
use App\Modules\Access\Livewire\RoomPage;
use App\Modules\Access\Models\Passage;
use App\Modules\Access\Queries\Affluence;
use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Entitlements\Actions\GrantEntitlement;
use App\Modules\Entitlements\Data\FollowUp;
use App\Modules\Entitlements\Data\GrantInput;
use App\Modules\Entitlements\Livewire\Renewals;
use App\Modules\Entitlements\Queries\FollowUps;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Support\Branches\BranchContext;
use App\Support\Clients\ClientEntries;
use App\Support\Clients\EntrySource;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    useLicence(['max_branches' => 3]);
    app()->setLocale('fr');
    // Samedi 19 décembre 2026, 18 h 30 à Porto-Novo.
    CarbonImmutable::setTestNow('2026-12-19 17:30:00');
    $this->cal = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'))->id;
    $this->monthly = offerOnSale('Mensuel', OfferKind::Membership, [$this->cal => '15000'], 1, DurationUnit::Month);
    $this->director = app(InviteStaff::class)->handle(new NewStaff('Direction Démo', 'direction@example.test', Role::Director));
    $this->manager = app(InviteStaff::class)->handle(new NewStaff('Gérant Démo', 'gerant@example.test', Role::Manager, $this->cal));
    app(BranchContext::class)->set($this->cal);
    $this->people = [];
    foreach (['Awa', 'Yves', 'Rose'] as $i => $first) {
        $person = app(RegisterClient::class)->handle(new ClientInput($first, 'Démo', '+229 01 97 00 09 3'.$i));
        app(GrantEntitlement::class)->handle(new GrantInput($person->id, $this->monthly->public_id, $this->cal, CarbonImmutable::parse('2026-12-01')));
        $this->people[$first] = $person;
    }
    app(BranchContext::class)->set(null);
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
    app(BranchContext::class)->set(null);
});

function passageAt(int $branchId, int $personId, string $utc): void
{
    Passage::query()->withoutGlobalScope('branch')->create([
        'branch_id' => $branchId, 'person_id' => $personId, 'kind' => PassageKind::In, 'source' => EntrySource::Scan, 'happened_at' => CarbonImmutable::parse($utc),
    ]);
}

it('compte les entrées heure par heure, à côté d\'un samedi habituel', function (): void {
    $awa = $this->people['Awa']->id;
    // Aujourd'hui : 2 entrées à 9 h, 1 à 18 h (heure de Porto-Novo).
    passageAt($this->cal, $awa, '2026-12-19 08:10:00');
    passageAt($this->cal, $awa, '2026-12-19 08:40:00');
    passageAt($this->cal, $awa, '2026-12-19 17:05:00');
    // Les 4 samedis d'avant : 4 entrées à 18 h en tout ; un vendredi ne compte pas.
    foreach (['2026-12-12', '2026-12-05', '2026-11-28', '2026-11-21'] as $day) {
        passageAt($this->cal, $awa, $day.' 17:15:00');
    }
    passageAt($this->cal, $awa, '2026-12-18 17:15:00');

    $day = app(Affluence::class)->day($this->cal);
    $hours = collect($day['hours'])->keyBy('h');

    expect($day['today'])->toBe(3)
        ->and($day['usual'])->toBe(1)
        ->and($day['busiest'])->toBe(18)
        ->and($hours[9]['today'])->toBe(2)
        ->and($hours[18])->toBe(['h' => 18, 'today' => 1, 'usual' => 1.0])
        ->and($hours[20]['today'])->toBeNull();
});

it('prévient le gérant une fois quand la salle approche de ses places', function (): void {
    Event::fake([RoomAlmostFull::class]);
    app(BranchContext::class)->set($this->cal);
    Livewire::actingAs($this->director)->test(AccessSettings::class)
        ->set('places', 'beaucoup')->call('saveCapacity')->assertSee('Un nombre de places de 0 à 5000')
        ->set('places', '2')->call('saveCapacity')->assertSee('Enregistré pour Club Démo Calavi.');

    app(ClientEntries::class)->enter($this->people['Awa']->id, $this->cal, EntrySource::Scan);
    Event::assertNotDispatched(RoomAlmostFull::class);
    app(ClientEntries::class)->enter($this->people['Yves']->id, $this->cal, EntrySource::Scan);
    app(ClientEntries::class)->enter($this->people['Rose']->id, $this->cal, EntrySource::Scan);

    Event::assertDispatchedTimes(RoomAlmostFull::class, 1);
    Event::assertDispatched(RoomAlmostFull::class, fn (RoomAlmostFull $e): bool => $e->inside === 2 && $e->capacity === 2);
    Livewire::actingAs($this->manager)->test(RoomPage::class)->assertSee('sur 2 places')->assertSee('Affluence');
});

it('trouve les abonnés qui ne viennent plus, et les montre dans Relances', function (): void {
    // Awa est venue il y a 3 jours ; Yves et Rose pas depuis le début (1er décembre).
    CarbonImmutable::setTestNow('2026-12-16 10:00:00');
    app(BranchContext::class)->set($this->cal);
    app(ClientEntries::class)->enter($this->people['Awa']->id, $this->cal, EntrySource::Scan);
    CarbonImmutable::setTestNow('2026-12-19 17:30:00');

    $absent = array_map(fn (FollowUp $f): int => $f->personId, app(FollowUps::class)->absent($this->cal));
    expect($absent)->toEqualCanonicalizing([$this->people['Yves']->id, $this->people['Rose']->id]);

    Livewire::actingAs($this->manager)->test(RoomPage::class)
        ->assertSee('Ne viennent plus')
        ->assertSee('Les appeler');
    Livewire::actingAs($this->manager)->test(Renewals::class)
        ->set('tab', 'absents')
        ->assertSee('Yves Démo')
        ->assertSee('Rose Démo')
        ->assertDontSee('Awa Démo');
});
