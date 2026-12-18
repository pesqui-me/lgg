<?php

declare(strict_types=1);

use App\Modules\Access\Actions\CancelExit;
use App\Modules\Access\Actions\RecordExit;
use App\Modules\Access\Actions\RecordRefusal;
use App\Modules\Access\Actions\UpdateAccessRules;
use App\Modules\Access\Enums\PassageKind;
use App\Modules\Access\Exceptions\AccessRefused;
use App\Modules\Access\Listeners\MovePassagesOnMerge;
use App\Modules\Access\Livewire\AccessSettings;
use App\Modules\Access\Livewire\HomeInside;
use App\Modules\Access\Livewire\RoomPage;
use App\Modules\Access\Models\Passage;
use App\Modules\Access\Queries\AccessRules;
use App\Modules\Access\Queries\Room;
use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Clients\Events\ClientsMerged;
use App\Modules\Clients\Models\Person;
use App\Modules\Entitlements\Actions\GrantEntitlement;
use App\Modules\Entitlements\Data\GrantInput;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Models\Staff;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Shell\Livewire\Scan;
use App\Support\Branches\BranchContext;
use App\Support\Clients\ClientEntries;
use App\Support\Clients\EntrySource;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    useLicence(['max_branches' => 2]);
    app()->setLocale('fr');
    // Vendredi 18 décembre 2026, 17 h 30 à Porto-Novo.
    CarbonImmutable::setTestNow('2026-12-18 16:30:00');
    $this->cal = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'))->id;
    $this->fid = app(CreateBranch::class)->handle(new NewBranch('FID', 'Club Démo Fidjrossè', 'Africa/Porto-Novo'))->id;
    $this->monthly = offerOnSale('Mensuel', OfferKind::Membership, [$this->cal => '15000', $this->fid => '15000'], 1, DurationUnit::Month);
    $this->awa = app(RegisterClient::class)->handle(new ClientInput('Awa', 'Démo', '+229 01 97 00 00 11'));
    $this->koffi = app(RegisterClient::class)->handle(new ClientInput('Koffi', 'Démo', '+229 01 97 00 00 12'));
    $this->reception = passStaff(Role::Reception, 'accueil@example.test', 'Aïcha Démo', $this->cal);
    $this->manager = passStaff(Role::Manager, 'gerant@example.test', 'Rachid Démo', $this->cal);
    $this->fidManager = passStaff(Role::Manager, 'gerant.fid@example.test', 'Nadège Démo', $this->fid);
    $this->director = passStaff(Role::Director, 'direction@example.test', 'Direction Démo', null);
});

afterEach(fn () => CarbonImmutable::setTestNow());

function passStaff(Role $role, string $email, string $name, ?int $branchId): Staff
{
    return app(InviteStaff::class)->handle(new NewStaff($name, $email, $role, $branchId));
}

function passRight(Person $person, ?int $branchId = null): void
{
    app(GrantEntitlement::class)->handle(new GrantInput($person->id, test()->monthly->public_id, $branchId ?? test()->cal, CarbonImmutable::parse('2026-12-01')));
}

function passAt(string $time): void
{
    CarbonImmutable::setTestNow('2026-12-18 '.$time);
}

/**
 * @return list<int>
 */
function passInside(int $branchId): array
{
    return array_map(fn (Passage $p): int => (int) $p->person_id, app(Room::class)->inside($branchId));
}

describe('journal des passages', function (): void {
    it('note chaque entrée, et l\'efface de « En salle » quand elle est annulée', function (): void {
        passRight($this->awa);
        $entry = app(ClientEntries::class)->enter($this->awa->id, $this->cal, EntrySource::Desk, $this->reception->id);

        $in = Passage::query()->sole();
        expect($in->kind)->toBe(PassageKind::In)
            ->and($in->entry_id)->toBe($entry->id)
            ->and($in->source)->toBe(EntrySource::Desk)
            ->and(passInside($this->cal))->toBe([$this->awa->id])
            ->and(passInside($this->fid))->toBe([]);

        // Relue dans les 15 minutes : même entrée, rien de plus au journal.
        app(ClientEntries::class)->enter($this->awa->id, $this->cal, EntrySource::Scan);
        expect(Passage::query()->count())->toBe(1);

        app(ClientEntries::class)->undo($entry->id, $this->reception->id);
        expect($in->refresh()->cancelled_at)->not->toBeNull()
            ->and(passInside($this->cal))->toBe([])
            ->and(app(Room::class)->counts($this->cal))->toBe(['in' => 0, 'out' => 0, 'refused' => 0, 'unknown' => 0]);
    });

    it('fait quitter « En salle » après la durée réglée, sans tâche planifiée', function (): void {
        passRight($this->awa);
        app(ClientEntries::class)->enter($this->awa->id, $this->cal, EntrySource::Scan);

        passAt('18:29:00');
        expect(passInside($this->cal))->toBe([$this->awa->id]);
        passAt('18:31:00');
        expect(passInside($this->cal))->toBe([]);

        app(UpdateAccessRules::class)->handle($this->cal, stayMinutes: 180, by: $this->director->id);
        expect(passInside($this->cal))->toBe([$this->awa->id]);
    });

    it('note une sortie, la refuse pour qui n\'est pas en salle, et l\'annule', function (): void {
        passRight($this->awa);
        app(ClientEntries::class)->enter($this->awa->id, $this->cal, EntrySource::Scan);
        passAt('17:42:00');

        $exit = app(RecordExit::class)->handle($this->awa->id, $this->cal, EntrySource::Desk, $this->reception->id);
        expect($exit->kind)->toBe(PassageKind::Out)
            ->and($exit->entrance?->kind)->toBe(PassageKind::In)
            ->and(passInside($this->cal))->toBe([]);

        expect(fn () => app(RecordExit::class)->handle($this->awa->id, $this->cal, EntrySource::Desk))
            ->toThrow(AccessRefused::class, 'Ce client n\'est pas en salle.');

        app(CancelExit::class)->handle($exit, $this->reception->id);
        expect(passInside($this->cal))->toBe([$this->awa->id])
            ->and(fn () => app(CancelExit::class)->handle($exit->refresh()))->toThrow(AccessRefused::class, 'Cette sortie est déjà annulée.');
    });

    it('ne note qu\'une fois la même carte refusée dans la minute', function (): void {
        $refusal = app(RecordRefusal::class);
        expect($refusal->handle($this->awa->id, $this->awa->code, $this->cal, 'expired', EntrySource::Scan))->not->toBeNull()
            ->and($refusal->handle($this->awa->id, $this->awa->code, $this->cal, 'expired', EntrySource::Scan))->toBeNull()
            ->and($refusal->handle(null, 'ZZ123456', $this->cal, 'unknown', EntrySource::Scan)?->kind)->toBe(PassageKind::Unknown);

        passAt('16:31:30');
        expect($refusal->handle($this->awa->id, $this->awa->code, $this->cal, 'expired', EntrySource::Scan))->not->toBeNull()
            ->and(app(Room::class)->counts($this->cal))->toBe(['in' => 0, 'out' => 0, 'refused' => 2, 'unknown' => 1]);
    });

    it('rattache les passages d\'un doublon fusionné à la fiche gardée', function (): void {
        passRight($this->awa);
        app(ClientEntries::class)->enter($this->awa->id, $this->cal, EntrySource::Scan);

        (new MovePassagesOnMerge)->handle(new ClientsMerged($this->koffi->id, $this->awa->id));
        expect(Passage::query()->sole()->person_id)->toBe($this->koffi->id);
    });

    it('refuse une durée hors bornes', function (): void {
        expect(fn () => app(UpdateAccessRules::class)->handle($this->cal, stayMinutes: 10))
            ->toThrow(AccessRefused::class, 'La durée doit être entre 30 et 720 minutes.');
    });
});

describe('au scan', function (): void {
    beforeEach(fn () => app(BranchContext::class)->set($this->cal));
    afterEach(fn () => app(BranchContext::class)->set(null));

    it('note la sortie au 2e passage, après 15 minutes, et permet de l\'annuler', function (): void {
        passRight($this->awa);
        Livewire::actingAs($this->reception)->test(Scan::class)
            ->call('scan', $this->awa->code)
            ->assertReturned('allowed');

        // Relue tout de suite : la même entrée, pas une sortie.
        passAt('16:40:00');
        Livewire::actingAs($this->reception)->test(Scan::class)
            ->call('scan', $this->awa->code)
            ->assertReturned('allowed');
        expect(passInside($this->cal))->toBe([$this->awa->id]);

        passAt('17:42:00');
        Livewire::actingAs($this->reception)->test(Scan::class)
            ->call('scan', $this->awa->code)
            ->assertReturned('exited')
            ->assertSee('Sortie notée · 1 h 12 en salle')
            ->assertSee('Entré à')
            ->assertSee('17:30')
            ->assertSee('18:42')
            ->assertSee('Annuler la sortie')
            ->assertDispatched('entry-changed')
            ->call('undoExit')
            ->assertSee('Sortie annulée · toujours en salle')
            ->assertDontSee('Annuler la sortie');

        expect(passInside($this->cal))->toBe([$this->awa->id])
            ->and(session('shell.scans')[0]['exit'])->toBeString();
    });

    it('fait entrer de nouveau quand la salle a coupé la sortie au 2e passage', function (): void {
        app(UpdateAccessRules::class)->handle($this->cal, exitOnRescan: false);
        passRight($this->awa);
        Livewire::actingAs($this->reception)->test(Scan::class)->call('scan', $this->awa->code);

        passAt('17:42:00');
        Livewire::actingAs($this->reception)->test(Scan::class)
            ->call('scan', $this->awa->code)
            ->assertReturned('allowed');

        expect(Passage::query()->where('kind', 'in')->count())->toBe(2)
            ->and(passInside($this->cal))->toBe([$this->awa->id]);
    });

    it('note les refus et les cartes inconnues, avec le motif', function (): void {
        Livewire::actingAs($this->reception)->test(Scan::class)
            ->call('scan', $this->koffi->code)
            ->assertReturned('refused')
            ->call('scan', 'ZZ123456')
            ->assertReturned('unknown');

        $rows = Passage::query()->orderBy('id')->get();
        expect($rows->map(fn (Passage $p): array => [$p->kind->value, $p->person_id, $p->reason, $p->code])->all())->toBe([
            ['refused', $this->koffi->id, 'none', $this->koffi->code],
            ['unknown', null, 'unknown', 'ZZ123456'],
        ]);
    });
});

describe('écran En salle', function (): void {
    it('montre qui est en salle, note une sortie et tient le journal du jour', function (): void {
        app(BranchContext::class)->set($this->cal);
        passRight($this->awa);
        passRight($this->koffi);
        app(ClientEntries::class)->enter($this->awa->id, $this->cal, EntrySource::Scan);
        passAt('16:52:00');
        app(ClientEntries::class)->enter($this->koffi->id, $this->cal, EntrySource::Desk);
        app(RecordRefusal::class)->handle(null, 'ZZ123456', $this->cal, 'unknown', EntrySource::Scan);
        passAt('17:20:00');

        $page = Livewire::actingAs($this->reception)->test(RoomPage::class)
            ->assertSee('En salle maintenant')
            ->assertSee('Awa Démo')
            ->assertSee('depuis 17:30 · 50 min')
            ->assertSee('Koffi Démo')
            ->assertSee('dont 1 carte inconnue')
            ->assertSee('Aucune sortie notée')
            ->call('leave', Passage::query()->where('person_id', $this->awa->id)->value('public_id'))
            ->assertSee('Sortie notée pour Awa Démo.');
        expect(passInside($this->cal))->toBe([$this->koffi->id]);

        $page->call('show', 'log')
            ->assertSee('50 min en salle')
            ->assertSee('Code ZZ123456 · aucune fiche')
            ->call('narrow', 'refused')
            ->assertSee('Carte inconnue')
            ->assertDontSee('Koffi Démo')
            ->set('search', 'koffi')
            ->call('narrow', 'all')
            ->assertSee('Koffi Démo')
            ->assertDontSee('50 min en salle');

        $exit = Passage::query()->where('kind', 'out')->value('public_id');
        $page->call('undoExit', $exit)->assertSee('Sortie annulée : Awa Démo est de nouveau en salle.');
        expect(passInside($this->cal))->toBe([$this->koffi->id, $this->awa->id]);
        app(BranchContext::class)->set(null);
    });

    it('résume « En salle maintenant » sur l\'accueil, et le menu du gérant reste à 7 entrées', function (): void {
        passRight($this->awa);
        app(ClientEntries::class)->enter($this->awa->id, $this->cal, EntrySource::Scan);
        app(BranchContext::class)->set($this->cal);

        Livewire::actingAs($this->manager)->test(HomeInside::class)
            ->assertSee('En salle maintenant')
            ->assertSee('Awa Démo')
            ->assertSee('17:30')
            ->assertSee('Voir qui est en salle');
        $this->actingAs($this->manager)->get('/admin')->assertOk()->assertSee('Voir qui est en salle');
        app(BranchContext::class)->set(null);
    });

    it('ne montre à un gérant que sa salle', function (): void {
        passRight($this->awa);
        app(ClientEntries::class)->enter($this->awa->id, $this->cal, EntrySource::Scan);
        $id = Passage::query()->value('public_id');

        app(BranchContext::class)->set($this->fid);
        expect(Passage::query()->count())->toBe(0);
        Livewire::actingAs($this->fidManager)->test(RoomPage::class)
            ->assertDontSee('Awa Démo')
            ->assertSee('Personne en salle pour l\'instant.')
            ->call('leave', $id)
            ->assertNotFound();
        app(BranchContext::class)->set(null);
    });

    it('est ouvert à l\'accueil et au gérant, pas au coach', function (): void {
        $coach = passStaff(Role::Coach, 'coach@example.test', 'Coach Démo', $this->cal);
        app(BranchContext::class)->set($this->cal);
        expect(Gate::forUser($this->reception)->allows('access.view'))->toBeTrue()
            ->and(Gate::forUser($this->manager)->allows('access.view'))->toBeTrue()
            ->and(Gate::forUser($coach)->allows('access.view'))->toBeFalse()
            ->and(Gate::forUser($this->manager)->allows('access.configure'))->toBeFalse()
            ->and(Gate::forUser($this->director)->allows('access.configure'))->toBeTrue();

        $this->actingAs($this->reception)->get(route('access.index'))->assertOk()->assertSee('En salle');
        $this->actingAs($coach)->get(route('access.index'))->assertForbidden();
        app(BranchContext::class)->set(null);
    });
});

describe('Réglages › Accès', function (): void {
    it('allume la sortie au 2e passage par défaut et règle chaque salle à part', function (): void {
        $rules = app(AccessRules::class);
        expect($rules->exitOnRescan($this->cal))->toBeTrue()
            ->and($rules->stayMinutes($this->cal))->toBe(120);

        Livewire::actingAs($this->director)->test(AccessSettings::class)
            ->call('pick', $this->fid)
            ->call('flipExit')
            ->assertSee('Enregistré pour Club Démo Fidjrossè.')
            ->call('stay', 90)
            ->call('stay', 5)
            ->assertSee('La durée doit être entre 30 et 720 minutes.');

        expect($rules->exitOnRescan($this->fid))->toBeFalse()
            ->and($rules->stayMinutes($this->fid))->toBe(90)
            ->and($rules->exitOnRescan($this->cal))->toBeTrue()
            ->and($rules->stayMinutes($this->cal))->toBe(120);

        $this->actingAs($this->manager)->get(route('settings.access'))->assertForbidden();
        $this->actingAs($this->director)->get(route('settings.access'))->assertOk()->assertSee('Le 2e passage de la carte note la sortie');
    });
});
