<?php

declare(strict_types=1);

use App\Modules\Access\Actions\LetIn;
use App\Modules\Access\Actions\UpdateAccessRules;
use App\Modules\Access\Events\ClientLetIn;
use App\Modules\Access\Exceptions\AccessRefused;
use App\Modules\Access\Livewire\AccessSettings;
use App\Modules\Access\Livewire\RoomPage;
use App\Modules\Access\Models\Passage;
use App\Modules\Access\Queries\AccessRules;
use App\Modules\Access\Queries\LetIns;
use App\Modules\Access\Queries\Room;
use App\Modules\Access\Support\AccessTodos;
use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Clients\Models\Person;
use App\Modules\Entitlements\Actions\GrantEntitlement;
use App\Modules\Entitlements\Data\GrantInput;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Actions\SetStationPin;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Models\Staff;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Shell\Livewire\Scan;
use App\Support\Access\LetInMotive;
use App\Support\Branches\BranchContext;
use App\Support\Clients\EntrySource;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    useLicence(['max_branches' => 2]);
    app()->setLocale('fr');
    // Vendredi 18 décembre 2026, 18 h 40 à Porto-Novo.
    CarbonImmutable::setTestNow('2026-12-18 17:40:00');
    $this->cal = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'))->id;
    $this->monthly = offerOnSale('Mensuel', OfferKind::Membership, [$this->cal => '15000'], 1, DurationUnit::Month);
    $this->yves = app(RegisterClient::class)->handle(new ClientInput('Yves', 'Démo', '+229 01 97 00 00 21'));
    // Abonnement fini le 14 novembre.
    letGrant($this->yves, '2026-10-15');
    $this->reception = letStaff(Role::Reception, 'accueil@example.test', 'Aïcha Démo');
    $this->manager = letStaff(Role::Manager, 'gerant@example.test', 'Rachid Démo');
    app(SetStationPin::class)->handle($this->manager, '2580');
    $this->director = app(InviteStaff::class)->handle(new NewStaff('Direction Démo', 'direction@example.test', Role::Director));
    app(BranchContext::class)->set($this->cal);
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
    app(BranchContext::class)->set(null);
});

function letStaff(Role $role, string $email, string $name): Staff
{
    return app(InviteStaff::class)->handle(new NewStaff($name, $email, $role, test()->cal));
}

function letGrant(Person $person, string $start): void
{
    app(GrantEntitlement::class)->handle(new GrantInput($person->id, test()->monthly->public_id, test()->cal, CarbonImmutable::parse($start)));
}

describe('au scan', function (): void {
    it('laisse entrer un client refusé avec un motif, prévient le gérant et le garde « à régulariser »', function (): void {
        Event::fake([ClientLetIn::class]);

        $scan = Livewire::actingAs($this->reception)->test(Scan::class)
            ->call('scan', $this->yves->code)
            ->assertReturned('refused')
            ->assertSee('Laisser entrer')
            ->call('openLetIn')
            ->assertSee('Laisser entrer Yves')
            ->assertSee('Pas encore laissé entrer en décembre.')
            ->assertSee('Sans code : 1 fois par client et par mois.')
            ->assertDontSee('Code du gérant')
            ->call('confirmLetIn')
            ->assertSee('Choisissez un motif.')
            ->call('pickMotive', 'renews')
            ->call('confirmLetIn')
            ->assertSee('Laissé entrer · Renouvelle demain')
            ->assertSee('Le gérant est prévenu.')
            ->assertSee('Annulable jusqu\'à 18:55.')
            ->assertDispatched('entry-changed');

        $let = Passage::query()->where('reason', Passage::LET_IN)->sole();
        expect($let->isLetIn())->toBeTrue()
            ->and($let->verdict)->toBe('expired')
            ->and($let->motive)->toBe(LetInMotive::Renews)
            ->and($let->approved_by)->toBeNull()
            ->and(array_map(fn (Passage $p): int => (int) $p->person_id, app(Room::class)->inside($this->cal)))->toBe([$this->yves->id])
            ->and(array_map(fn (Passage $p): int => (int) $p->person_id, app(LetIns::class)->pending($this->cal)))->toBe([$this->yves->id])
            ->and(app(AccessTodos::class)->todos($this->cal)[0]->count)->toBe(1);
        Event::assertDispatched(ClientLetIn::class, fn (ClientLetIn $e): bool => $e->client === 'Yves Démo' && $e->motive === 'Renouvelle demain' && $e->why === 'Abonnement terminé' && $e->by === 'Aïcha Démo');

        // Annulé dans les 15 minutes : plus en salle, plus à régulariser.
        $scan->call('undoLetIn')->assertSee('Laisser entrer annulé');
        expect(app(Room::class)->inside($this->cal))->toBe([])
            ->and(app(LetIns::class)->pending($this->cal))->toBe([]);
    });

    it('demande le code du gérant la 2e fois du mois', function (): void {
        app(LetIn::class)->handle($this->yves->id, $this->cal, 'expired', LetInMotive::PaysOnExit, null, EntrySource::Scan, $this->reception->id);
        CarbonImmutable::setTestNow('2026-12-20 17:40:00');

        Livewire::actingAs($this->reception)->test(Scan::class)
            ->call('scan', $this->yves->code)
            ->call('openLetIn')
            ->assertSee('Déjà 1 fois ce mois-ci : le gérant tape son code.')
            ->assertSee('Déjà laissé entrer une fois ce mois-ci (le 18/12).')
            ->assertSee('Rachid Démo')
            ->call('pickMotive', 'other')
            ->set('letNote', 'Vient payer au guichet')
            ->call('confirmLetIn')
            ->assertSee('Choisissez le gérant qui tape son code.')
            ->set('approverId', (string) $this->manager->id)
            ->set('approverPin', '0000')
            ->call('confirmLetIn')
            ->assertSet('approverPin', '')
            ->set('approverPin', '2580')
            ->call('confirmLetIn')
            ->assertSee('Laissé entrer · Vient payer au guichet');

        $last = Passage::query()->orderByDesc('id')->first();
        expect($last?->approved_by)->toBe($this->manager->id)
            ->and($last?->note)->toBe('Vient payer au guichet');
    });

    it('ne propose rien quand la salle a coupé « laisser entrer »', function (): void {
        app(UpdateAccessRules::class)->handle($this->cal, letIn: false);

        Livewire::actingAs($this->reception)->test(Scan::class)
            ->call('scan', $this->yves->code)
            ->assertReturned('refused')
            ->assertDontSee('Laisser entrer');
    });
});

describe('les règles', function (): void {
    it('exige le motif écrit pour « Autre », et le code pour un accès bloqué ou au-delà du quota', function (): void {
        $letIn = app(LetIn::class);
        expect(fn () => $letIn->handle($this->yves->id, $this->cal, 'expired', LetInMotive::Other, ' ', EntrySource::Scan, $this->reception->id))
            ->toThrow(AccessRefused::class, 'Écrivez le motif en quelques mots.')
            ->and(fn () => $letIn->handle($this->yves->id, $this->cal, 'blocked', LetInMotive::Guest, null, EntrySource::Scan, $this->reception->id))
            ->toThrow(AccessRefused::class, 'Le code du gérant est demandé pour le laisser entrer.')
            ->and(fn () => $letIn->handle($this->yves->id, $this->cal, 'allowed', LetInMotive::Guest, null, EntrySource::Scan, $this->reception->id))
            ->toThrow(AccessRefused::class, 'Ce client ne peut pas être laissé entrer ici.');

        $rules = app(LetIns::class);
        expect($rules->rule($this->yves->id, $this->cal, 'blocked', $this->reception->id)?->needsCode)->toBeTrue()
            ->and($rules->rule($this->yves->id, $this->cal, 'blocked', $this->manager->id)?->needsCode)->toBeFalse()
            ->and($rules->rule($this->yves->id, $this->cal, 'expired', $this->reception->id)?->needsCode)->toBeFalse();

        // Le gérant laisse entrer sans code, aussi souvent qu'il le faut.
        $letIn->handle($this->yves->id, $this->cal, 'blocked', LetInMotive::Guest, null, EntrySource::Desk, $this->manager->id);
        app(UpdateAccessRules::class)->handle($this->cal, letInFree: 0);
        expect($rules->rule($this->yves->id, $this->cal, 'expired', $this->reception->id)?->needsCode)->toBeTrue()
            ->and($rules->rule($this->yves->id, $this->cal, 'expired', $this->manager->id)?->needsCode)->toBeFalse();
    });

    it('sort de « à régulariser » dès que le client a un droit valable', function (): void {
        app(LetIn::class)->handle($this->yves->id, $this->cal, 'expired', LetInMotive::Renews, null, EntrySource::Scan, $this->reception->id);
        expect(app(LetIns::class)->pending($this->cal))->toHaveCount(1);

        Livewire::actingAs($this->manager)->test(RoomPage::class)
            ->call('narrow', 'let_in')
            ->assertSee('Yves Démo')
            ->assertSee('Abonnement terminé · Renouvelle demain')
            ->assertSee('18 décembre 18:40');

        letGrant($this->yves, '2026-12-18');
        expect(app(LetIns::class)->pending($this->cal))->toBe([])
            ->and(app(AccessTodos::class)->todos($this->cal))->toBe([]);
    });
});

describe('Réglages › Accès', function (): void {
    it('règle « laisser entrer » et le nombre de fois sans code, salle par salle', function (): void {
        Livewire::actingAs($this->director)->test(AccessSettings::class)
            ->assertSee('Laisser entrer quand même')
            ->assertSee('1 fois par mois')
            ->call('letInFree', 2)
            ->assertSee('Enregistré pour Club Démo Calavi.')
            ->call('letInFree', 99)
            ->assertSee('Choisissez entre 0 et 10 fois par mois.')
            ->call('flipLetIn')
            ->assertDontSee('Sans le code du gérant');

        $rules = app(AccessRules::class);
        expect($rules->letInFree($this->cal))->toBe(2)
            ->and($rules->letIn($this->cal))->toBeFalse();
    });
});
