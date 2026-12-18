<?php

declare(strict_types=1);

use App\Modules\Access\Actions\SyncOfflinePassages;
use App\Modules\Access\Enums\PassageKind;
use App\Modules\Access\Events\OfflineChecks;
use App\Modules\Access\Livewire\AccessSettings;
use App\Modules\Access\Livewire\RoomPage;
use App\Modules\Access\Models\Passage;
use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Clients\Models\Person;
use App\Modules\Entitlements\Actions\BlockAccess;
use App\Modules\Entitlements\Actions\GrantEntitlement;
use App\Modules\Entitlements\Data\GrantInput;
use App\Modules\Entitlements\Enums\BlockReason;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Shell\Livewire\Scan;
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
    // Vendredi 18 décembre 2026, 15 h 30 à Porto-Novo.
    CarbonImmutable::setTestNow('2026-12-18 14:30:00');
    $this->cal = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'))->id;
    $this->monthly = offerOnSale('Mensuel', OfferKind::Membership, [$this->cal => '15000'], 1, DurationUnit::Month);
    $this->director = app(InviteStaff::class)->handle(new NewStaff('Direction Démo', 'direction@example.test', Role::Director));
    $this->manager = app(InviteStaff::class)->handle(new NewStaff('Gérant Démo', 'gerant@example.test', Role::Manager, $this->cal));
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

/**
 * @param  list<array<string, mixed>>  $passages
 * @return array{results: array<string, array{state: string, line: string}>, sent: int, counted: int, check: int}
 */
function syncOffline(int $branchId, array $passages, ?int $by = null): array
{
    return app(SyncOfflinePassages::class)->handle($branchId, $passages, $by);
}

it('donne au poste la liste du jour : qui peut entrer, qui est refusé, qui est déjà en salle', function (): void {
    app(BranchContext::class)->set($this->cal);
    app(ClientEntries::class)->enter($this->awa->id, $this->cal, EntrySource::Scan);

    $list = $this->actingAs($this->reception)->getJson(route('access.desk.list'))->assertOk()->json();

    $rows = collect($list['rows'])->keyBy(fn (array $r): string => $r[0][0]);
    $awa = $rows[$this->awa->code];
    $token = (string) Person::query()->whereKey($this->awa->id)->value('card_token');
    expect($list['branch'])->toBe($this->cal)
        ->and($list['exit'])->toBeTrue()
        ->and($awa[1])->toBe($token === '' ? null : substr(hash('sha256', $token), 0, 16))
        ->and($awa[2])->toBe('Awa Démo')
        ->and($awa[4])->toBe('ok')
        ->and($awa[6])->toBe('Mensuel · 1 mois jusqu\'au 9 janvier')
        ->and($awa[7])->toBe(CarbonImmutable::now()->getTimestampMs())
        ->and($rows[$this->yves->code][4])->toBe('no')
        ->and($rows[$this->yves->code][6])->toStartWith('Abonnement fini le')
        ->and($rows[$this->yves->code][7])->toBeNull();
});

it('ne donne pas la liste quand la salle a coupé le poste hors ligne, ni à qui ne fait pas entrer', function (): void {
    app(BranchContext::class)->set($this->cal);
    Livewire::actingAs($this->director)->test(AccessSettings::class)
        ->assertSee('Le poste d\'accueil continue sans internet')
        ->call('flipOfflineDesk');

    $this->actingAs($this->reception)->getJson(route('access.desk.list'))->assertNotFound();
    Livewire::actingAs($this->reception)->test(Scan::class, ['inline' => true])->assertDontSee('ngDesk.start');
});

it('montre au poste d\'accueil de quoi continuer sans internet', function (): void {
    app(BranchContext::class)->set($this->cal);

    Livewire::actingAs($this->reception)->test(Scan::class, ['inline' => true])
        ->assertSee('ngDesk.start')
        ->assertSee('Hors ligne depuis :time');
    Livewire::actingAs($this->reception)->test(Scan::class)->assertDontSee('ngDesk.start');
});

it('note à leur heure les passages vérifiés hors ligne, jamais deux fois', function (): void {
    $at = CarbonImmutable::now()->subMinutes(20);
    $passages = [
        ['id' => 'p-awa', 'code' => $this->awa->code, 'at' => $at->getTimestampMs(), 'local' => 'in'],
        ['id' => 'p-yves', 'code' => $this->yves->code, 'at' => $at->addMinute()->getTimestampMs(), 'local' => 'refused', 'verdict' => 'expired'],
        ['id' => 'p-inconnue', 'code' => '9999999', 'at' => $at->addMinutes(2)->getTimestampMs(), 'local' => 'unknown'],
    ];

    $result = syncOffline($this->cal, $passages, $this->reception->id);

    expect($result['sent'])->toBe(3)
        ->and($result['check'])->toBe(0)
        ->and($result['results']['p-awa'])->toBe(['state' => 'ok', 'line' => '']);
    $in = Passage::query()->withoutGlobalScope('branch')->where('offline_id', 'p-awa')->sole();
    expect($in->kind)->toBe(PassageKind::In)
        ->and($in->entry_id)->not->toBeNull()
        ->and($in->happened_at->equalTo($at->startOfSecond()))->toBeTrue()
        ->and($in->synced_at?->equalTo(CarbonImmutable::now()))->toBeTrue();
    $refused = Passage::query()->withoutGlobalScope('branch')->where('offline_id', 'p-yves')->sole();
    expect($refused->kind)->toBe(PassageKind::Refused)->and($refused->reason)->toBe('expired');
    expect(Passage::query()->withoutGlobalScope('branch')->where('offline_id', 'p-inconnue')->sole()->kind)->toBe(PassageKind::Unknown);

    // Le poste renvoie la même chose (réponse perdue) : rien n'est noté deux fois.
    syncOffline($this->cal, $passages, $this->reception->id);
    expect(Passage::query()->withoutGlobalScope('branch')->count())->toBe(3);
});

it('note quand même une entrée que le serveur refuse au retour du réseau, à vérifier, et prévient le gérant', function (): void {
    Event::fake([OfflineChecks::class]);
    app(BlockAccess::class)->handle($this->awa->id, $this->cal, BlockReason::LentCard, $this->manager->id);

    $result = syncOffline($this->cal, [
        ['id' => 'p-awa', 'code' => $this->awa->code, 'at' => CarbonImmutable::now()->subMinutes(5)->getTimestampMs(), 'local' => 'in'],
    ], $this->reception->id);

    expect($result['check'])->toBe(1)
        ->and($result['results']['p-awa']['state'])->toBe('check');
    $passage = Passage::query()->withoutGlobalScope('branch')->sole();
    expect($passage->kind)->toBe(PassageKind::In)
        ->and($passage->reason)->toBe(Passage::OFFLINE_CHECK)
        ->and($passage->verdict)->toBe('blocked')
        ->and($passage->entry_id)->toBeNull();
    Event::assertDispatched(OfflineChecks::class, fn (OfflineChecks $e): bool => $e->count === 1 && $e->clients === 'Awa Démo' && $e->branchId === $this->cal);

    // Le journal du gérant le montre, filtre « Hors ligne ».
    app(BranchContext::class)->set($this->cal);
    Livewire::actingAs($this->manager)->test(RoomPage::class)
        ->set('tab', 'log')
        ->call('narrow', 'offline')
        ->assertSee('Awa Démo')
        ->assertSee('à vérifier');
});

it('note la sortie d\'un client déjà en salle qui repasse sa carte hors ligne', function (): void {
    app(BranchContext::class)->set($this->cal);
    app(ClientEntries::class)->enter($this->awa->id, $this->cal, EntrySource::Scan);
    CarbonImmutable::setTestNow(CarbonImmutable::now()->addMinutes(80));
    $at = CarbonImmutable::now()->subMinutes(10);

    syncOffline($this->cal, [['id' => 'p-out', 'code' => $this->awa->code, 'at' => $at->getTimestampMs(), 'local' => 'out']], $this->reception->id);

    $out = Passage::query()->withoutGlobalScope('branch')->where('offline_id', 'p-out')->sole();
    expect($out->kind)->toBe(PassageKind::Out)
        ->and($out->in_id)->not->toBeNull()
        ->and($out->happened_at->equalTo($at->startOfSecond()))->toBeTrue();
});

it('envoie les passages depuis le poste par la route, réservée à qui fait entrer', function (): void {
    $payload = ['passages' => [['id' => 'p-awa', 'code' => $this->awa->code, 'at' => CarbonImmutable::now()->subMinutes(3)->getTimestampMs(), 'local' => 'in']]];

    $this->actingAs($this->reception)->postJson(route('access.desk.sync'), $payload)
        ->assertOk()
        ->assertJsonPath('sent', 1)
        ->assertJsonPath('results.p-awa.state', 'ok');
    $this->actingAs($this->reception)->postJson(route('access.desk.sync'), ['passages' => [['id' => 'x y', 'code' => 'A', 'at' => 1, 'local' => 'in']]])
        ->assertUnprocessable();
});
