<?php

declare(strict_types=1);

use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Clients\Data\ListStatus;
use App\Modules\Clients\Events\ClientsMerged;
use App\Modules\Clients\Queries\ClientJournalFeed;
use App\Modules\Entitlements\Actions\GrantEntitlement;
use App\Modules\Entitlements\Actions\PauseEntitlement;
use App\Modules\Entitlements\Actions\RecordEntry;
use App\Modules\Entitlements\Actions\UndoEntry;
use App\Modules\Entitlements\Data\GrantInput;
use App\Modules\Entitlements\Enums\EntitlementStatus;
use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Entitlements\Journal\EntryJournal;
use App\Modules\Entitlements\Listeners\MoveEntitlementsOnMerge;
use App\Modules\Entitlements\Livewire\ClientEntitlements;
use App\Modules\Entitlements\Livewire\HomeEntries;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Models\EntitlementEntry;
use App\Modules\Entitlements\Queries\AccessChecks;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Models\Staff;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Shell\Livewire\Scan;
use App\Support\Branches\BranchContext;
use App\Support\Clients\AccessCheck;
use App\Support\Clients\AccessVerdict;
use App\Support\Clients\ClientEntries;
use App\Support\Clients\ClientEntry;
use App\Support\Clients\EntrySource;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    useLicence(['max_branches' => 2]);
    app()->setLocale('fr');
    // Mardi 15 décembre 2026, 11 h à Porto-Novo.
    CarbonImmutable::setTestNow('2026-12-15 10:00:00');
    $this->branch = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'));
    $this->other = app(CreateBranch::class)->handle(new NewBranch('FID', 'Club Démo Fidjrossè', 'Africa/Porto-Novo'));
    $this->monthly = offerOnSale('Mensuel', OfferKind::Membership, [$this->branch->id => '15000'], 1, DurationUnit::Month);
    $this->pass = offerOnSale('Carnet', OfferKind::Pass, [$this->branch->id => '20000', $this->other->id => '20000'], 3, DurationUnit::Month, 10);
    $this->duo = offerOnSale('Carnet duo', OfferKind::Pass, [$this->branch->id => '5000'], 1, DurationUnit::Month, 2);
    $this->single = offerOnSale('Séance', OfferKind::Single, [$this->branch->id => '2000'], public: false);
    $this->person = app(RegisterClient::class)->handle(new ClientInput('Sènan', 'Démo', '+229 01 97 00 00 05'));
    $this->reception = entryStaff(Role::Reception, 'accueil@example.test', 'Aïcha Démo', $this->branch->id);
    $this->manager = entryStaff(Role::Manager, 'gerant@example.test', 'Rachid Démo', $this->branch->id);
    $this->coach = entryStaff(Role::Coach, 'coach@example.test', 'Koffi Démo', $this->branch->id);
});

afterEach(fn () => CarbonImmutable::setTestNow());

function entryStaff(Role $role, string $email, string $name, int $branchId): Staff
{
    return app(InviteStaff::class)->handle(new NewStaff($name, $email, $role, $branchId));
}

function entryGrant(object $offer, string $start, ?int $branchId = null): Entitlement
{
    return app(GrantEntitlement::class)->handle(new GrantInput(test()->person->id, $offer->public_id, $branchId ?? test()->branch->id, CarbonImmutable::parse($start)));
}

function entryNow(?int $branchId = null, EntrySource $source = EntrySource::Scan, ?int $by = null): ClientEntry
{
    return app(ClientEntries::class)->enter(test()->person->id, $branchId ?? test()->branch->id, $source, $by);
}

function entryAt(string $time): void
{
    CarbonImmutable::setTestNow('2026-12-15 '.$time);
}

function entryCheck(?int $branchId = null): AccessCheck
{
    return app(AccessChecks::class)->for([test()->person->id], $branchId ?? test()->branch->id)[test()->person->id];
}

function entryRefusal(callable $action): string
{
    try {
        $action();
    } catch (EntitlementRefused $e) {
        return $e->getMessage();
    }

    return '';
}

describe('entrée en salle', function (): void {
    it('compte une séance du carnet à chaque entrée, et rien de plus si la carte repasse dans les 15 minutes', function (): void {
        $pass = entryGrant($this->pass, '2026-12-01');

        $first = entryNow();
        expect($first->counted)->toBeTrue()
            ->and($first->session)->toBe(1)
            ->and($first->sessionsTotal)->toBe(10)
            ->and($first->sessionsLeft)->toBe(9)
            ->and($first->repeat)->toBeFalse()
            ->and($first->validUntil?->toDateString())->toBe('2027-02-28');

        entryAt('10:05:00');
        $again = entryNow();
        expect($again->id)->toBe($first->id)
            ->and($again->repeat)->toBeTrue()
            ->and($pass->refresh()->sessionsLeft())->toBe(9);

        entryAt('10:16:00');
        $second = entryNow();
        expect($second->id)->not->toBe($first->id)
            ->and($second->session)->toBe(2)
            ->and($second->sessionsLeft)->toBe(8);

        $check = entryCheck();
        expect($check->verdict)->toBe(AccessVerdict::Allowed)
            ->and($check->sessionsLeft)->toBe(8)
            ->and($check->sessionsTotal)->toBe(10)
            ->and(ListStatus::of($check)->label)->toBe('8 séances')
            ->and(ListStatus::of($check)->tone)->toBe('success');
    });

    it('laisse entrer un abonné sans rien décompter, même s\'il a aussi un carnet', function (): void {
        entryGrant($this->monthly, '2026-12-01');
        $pass = entryGrant($this->pass, '2026-12-01');

        $entry = entryNow();

        expect($entry->counted)->toBeFalse()
            ->and($entry->offerName)->toBe('Mensuel · 1 mois')
            ->and($entry->session)->toBeNull()
            ->and($pass->refresh()->sessionsLeft())->toBe(10)
            ->and(entryCheck()->sessionsLeft)->toBeNull();
    });

    it('entame le carnet qui finit le plus tôt, puis le suivant quand il est vide', function (): void {
        $long = entryGrant($this->pass, '2026-11-20');
        $short = entryGrant($this->duo, '2026-12-01');

        $ids = [];
        foreach (['10:00:00', '10:20:00', '10:40:00'] as $time) {
            entryAt($time);
            $ids[] = EntitlementEntry::query()->where('public_id', entryNow()->id)->value('entitlement_id');
        }

        expect($ids)->toBe([$short->id, $short->id, $long->id])
            ->and($short->refresh()->sessionsLeft())->toBe(0)
            ->and($long->refresh()->sessionsLeft())->toBe(9);
    });

    it('refuse un carnet vide sans descendre sous zéro, et le dit dans la liste des clients', function (): void {
        entryGrant($this->duo, '2026-12-01');
        entryNow();
        entryAt('10:20:00');
        $last = entryNow();

        expect($last->sessionsLeft)->toBe(0)
            ->and(ListStatus::of(entryCheck())->label)->toBe('Carnet terminé');

        entryAt('10:40:00');
        expect(entryRefusal(fn () => entryNow()))->toBe('Carnet terminé : plus aucune séance. Vendez un nouveau carnet avant de faire entrer.')
            ->and(EntitlementEntry::query()->count())->toBe(2);

        $check = entryCheck();
        expect($check->verdict)->toBe(AccessVerdict::Exhausted)
            ->and($check->sessionsLeft)->toBe(0)
            ->and($check->sessionsTotal)->toBe(2)
            ->and(ListStatus::of($check)->tone)->toBe('danger')
            ->and(ListStatus::of($check)->renew)->toBeTrue();
    });

    it('refuse sans droit ici, et ne compte pas un carnet d\'une autre succursale', function (): void {
        expect(entryRefusal(fn () => entryNow()))->toBe('Aucun abonnement ni carnet valable aujourd\'hui dans cette succursale.');

        entryGrant($this->pass, '2026-12-01', $this->other->id);

        expect(entryRefusal(fn () => entryNow()))->toBe('Aucun abonnement ni carnet valable aujourd\'hui dans cette succursale.')
            ->and(entryNow($this->other->id)->counted)->toBeTrue();
    });

    it('laisse entrer une séance à l\'unité le jour même, une seule fois', function (): void {
        entryGrant($this->single, '2026-12-15');

        $check = entryCheck();
        expect($check->verdict)->toBe(AccessVerdict::Allowed)
            ->and($check->single)->toBeTrue()
            ->and(ListStatus::of($check)->label)->toBe('Séance du jour')
            ->and(ListStatus::of($check)->renew)->toBeFalse();

        expect(entryNow()->counted)->toBeTrue();

        entryAt('10:30:00');
        expect(entryRefusal(fn () => entryNow()))->toBe('La séance à l\'unité de ce jour a déjà servi.');
    });

    it('note la venue avec la succursale et qui l\'a faite', function (): void {
        entryGrant($this->pass, '2026-12-01');
        $entry = app(RecordEntry::class)->handle($this->person->id, $this->branch->id, EntrySource::Desk, $this->reception->id);

        expect($entry->branch_id)->toBe($this->branch->id)
            ->and($entry->source)->toBe(EntrySource::Desk)
            ->and($entry->created_by)->toBe($this->reception->id)
            ->and($entry->counted)->toBeTrue();
    });
});

describe('annulation d\'une entrée', function (): void {
    it('rend la séance dans les 15 minutes, puis seulement avec un motif', function (): void {
        $pass = entryGrant($this->pass, '2026-12-01');
        $entry = entryNow();

        entryAt('10:10:00');
        $undone = app(ClientEntries::class)->undo($entry->id, $this->reception->id);
        expect($undone->undoneAt?->toDateTimeString())->toBe('2026-12-15 10:10:00')
            ->and($pass->refresh()->sessionsLeft())->toBe(10)
            ->and(entryRefusal(fn () => app(ClientEntries::class)->undo($entry->id)))->toBe('Cette entrée est déjà annulée.');

        entryAt('10:20:00');
        $late = entryNow();
        entryAt('10:40:00');
        expect(entryRefusal(fn () => app(ClientEntries::class)->undo($late->id, $this->manager->id, ' ok ')))
            ->toBe('Après 15 minutes, indiquez pourquoi la séance est rendue (3 caractères au moins).');

        app(ClientEntries::class)->undo($late->id, $this->manager->id, 'Carte scannée pour sa sœur');
        $row = EntitlementEntry::query()->where('public_id', $late->id)->firstOrFail();

        expect($row->undone_by)->toBe($this->manager->id)
            ->and($row->undo_reason)->toBe('Carte scannée pour sa sœur')
            ->and($pass->refresh()->sessionsLeft())->toBe(10);
    });

    it('n\'annule pas d\'ici une entrée d\'une autre succursale', function (): void {
        entryGrant($this->pass, '2026-12-01', $this->other->id);
        $entry = entryNow($this->other->id);

        app(BranchContext::class)->set($this->branch->id);

        expect(entryRefusal(fn () => app(ClientEntries::class)->undo($entry->id)))->toBe('Cette entrée n\'existe pas.');
    });

    it('garde l\'heure de l\'annulation sans rien effacer', function (): void {
        entryGrant($this->pass, '2026-12-01');
        $entry = EntitlementEntry::query()->where('public_id', entryNow()->id)->firstOrFail();

        app(UndoEntry::class)->handle($entry, $this->reception->id);

        expect(EntitlementEntry::query()->count())->toBe(1)
            ->and($entry->refresh()->isUndone())->toBeTrue()
            ->and($entry->undone_by)->toBe($this->reception->id)
            ->and($entry->undo_reason)->toBeNull();
    });
});

describe('droits du personnel', function (): void {
    it('laisse l\'accueil faire entrer, réserve au gérant de rendre une séance après 15 minutes', function (): void {
        app(BranchContext::class)->set($this->branch->id);

        expect(Gate::forUser($this->reception)->allows('entitlements.enter'))->toBeTrue()
            ->and(Gate::forUser($this->reception)->allows('entitlements.undo_entry'))->toBeFalse()
            ->and(Gate::forUser($this->manager)->allows('entitlements.undo_entry'))->toBeTrue()
            ->and(Gate::forUser($this->coach)->allows('entitlements.enter'))->toBeFalse();
    });
});

describe('scan', function (): void {
    beforeEach(fn () => app(BranchContext::class)->set($this->branch->id));

    it('compte la séance au scan, dit ce qui reste et permet de l\'annuler', function (): void {
        $pass = entryGrant($this->duo, '2026-12-01');

        $scan = Livewire::actingAs($this->reception)->test(Scan::class)
            ->call('scan', $this->person->code)
            ->assertReturned('allowed')
            ->assertSee('Entrée · 1 séance comptée')
            ->assertSee('Il reste 1 séance')
            ->assertSee('Plus qu\'une séance : c\'est le bon moment pour proposer un nouveau carnet.')
            ->assertSee('Annuler cette séance')
            ->assertSee('jusqu\'à 11:15')
            ->assertDispatched('entry-changed');

        expect($pass->refresh()->sessionsLeft())->toBe(1);

        $scan->call('undoEntry')
            ->assertSee('Séance rendue')
            ->assertSee('La séance est rendue : il reste 2 séances.')
            ->assertDontSee('Annuler cette séance');

        expect($pass->refresh()->sessionsLeft())->toBe(2)
            ->and(session('shell.scans'))->toHaveCount(1)
            ->and(session('shell.scans')[0]['headline'])->toBe('Séance rendue')
            ->and(session('shell.scans')[0]['result'])->toBe('undone');
    });

    it('ne recompte rien quand la carte repasse, et le dit', function (): void {
        entryGrant($this->pass, '2026-12-01');
        Livewire::actingAs($this->reception)->test(Scan::class)->call('scan', $this->person->code);

        entryAt('10:03:00');
        Livewire::actingAs($this->reception)->test(Scan::class)
            ->call('scan', $this->person->code)
            ->assertReturned('allowed')
            ->assertSee('Déjà entré à 11:00 · rien de plus n\'est compté');

        expect(EntitlementEntry::query()->count())->toBe(1);
    });

    it('refuse un carnet vide et propose d\'en vendre un', function (): void {
        entryGrant($this->duo, '2026-12-01');
        entryNow();
        entryAt('10:20:00');
        entryNow();
        // Plus de 2 h après : le client n'est plus « en salle », sa carte n'est pas une sortie.
        entryAt('12:40:00');

        Livewire::actingAs($this->reception)->test(Scan::class)
            ->call('scan', $this->person->code)
            ->assertReturned('refused')
            ->assertSee('Accès refusé · carnet terminé')
            ->assertSee('0 sur 2')
            ->assertSee('Le carnet n\'est jamais décompté sous zéro.')
            ->assertSee('Renouveler');
    });

    it('note l\'entrée d\'un abonné et prévient quand rien n\'est payé pour la suite', function (): void {
        entryGrant($this->monthly, '2026-11-18'); // finit le 17 décembre

        Livewire::actingAs($this->reception)->test(Scan::class)
            ->call('scan', $this->person->code)
            ->assertReturned('allowed')
            ->assertSee('Accès autorisé · entrée notée')
            ->assertSee('Finit dans 2 jours et rien n\'est payé pour la suite.')
            ->assertSee('Renouvelé maintenant, la suite commence le 18 déc. 2026 : aucun jour perdu.')
            ->assertSee('Annuler cette entrée');
    });

    it('arrête la pause d\'un client qui revient plus tôt, et le fait entrer', function (): void {
        $month = entryGrant($this->monthly, '2026-12-01');
        CarbonImmutable::setTestNow('2026-12-10 08:00:00');
        app(PauseEntitlement::class)->handle($month, CarbonImmutable::parse('2026-12-10'), 14, 'Voyage');
        CarbonImmutable::setTestNow('2026-12-15 10:00:00');

        $scan = Livewire::actingAs($this->reception)->test(Scan::class)
            ->call('scan', $this->person->code)
            ->assertReturned('refused')
            ->assertSee('Reprendre aujourd\'hui et entrer')
            ->assertSee('Il revient plus tôt ? Arrêtez la pause');

        expect(EntitlementEntry::query()->count())->toBe(0);

        $scan->call('resumeAndEnter')->assertSee('Accès autorisé · entrée notée');

        expect($month->refresh()->load('pauses')->statusOn(CarbonImmutable::parse('2026-12-15')))->toBe(EntitlementStatus::Active)
            ->and(EntitlementEntry::query()->count())->toBe(1)
            ->and(session('shell.scans'))->toHaveCount(1);
    });

    it('ne fait pas entrer depuis le scan du coach', function (): void {
        entryGrant($this->pass, '2026-12-01');

        Livewire::actingAs($this->coach)->test(Scan::class)
            ->call('scan', $this->person->code)
            ->assertReturned('allowed')
            ->assertSee('Accès autorisé');

        expect(EntitlementEntry::query()->count())->toBe(0);
    });
});

describe('fiche client', function (): void {
    beforeEach(fn () => app(BranchContext::class)->set($this->branch->id));

    it('note une entrée sans carte, montre la séance comptée et l\'annule dans les 15 minutes', function (): void {
        $pass = entryGrant($this->pass, '2026-12-01');

        $panel = Livewire::actingAs($this->reception)->test(ClientEntitlements::class, ['personId' => $this->person->id])
            ->assertSee('Il reste 10 séances sur 10')
            ->assertSee('Aucune séance utilisée pour l\'instant.')
            ->call('enter')
            ->assertSee('Entrée notée · séance 1 sur 10 comptée')
            ->assertSee('il reste 9 séances')
            ->assertSee('Annuler (jusqu\'à 11:15)')
            ->assertSee('Séance 1')
            ->assertSee('bouton Entrée')
            ->assertDispatched('entry-changed')
            ->assertDispatched('client-entitlements-changed');

        expect(EntitlementEntry::query()->firstOrFail()->source)->toBe(EntrySource::Desk);

        $panel->call('undoEntry', (string) $panel->get('lastEntry'))
            ->assertSee('Séance rendue')
            ->assertSee('Il reste 10 séances sur 10');

        expect($pass->refresh()->sessionsLeft())->toBe(10);
    });

    it('laisse le gérant rendre une séance après 15 minutes, avec un motif', function (): void {
        $pass = entryGrant($this->pass, '2026-12-01');
        $entry = entryNow(by: $this->reception->id);
        entryAt('11:00:00');

        Livewire::actingAs($this->reception)->test(ClientEntitlements::class, ['personId' => $this->person->id])
            ->assertDontSee('Rendre la séance')
            ->call('undoEntry', $entry->id)
            ->assertForbidden();

        Livewire::actingAs($this->manager)->test(ClientEntitlements::class, ['personId' => $this->person->id])
            ->assertSee('Rendre la séance')
            ->call('undoEntry', $entry->id)
            ->assertSet('openAction', 'undo')
            ->assertSee('Pourquoi rendre cette séance ?')
            ->call('undoEntry', $entry->id)
            ->assertHasErrors('reason')
            ->set('reason', 'Carte scannée deux fois')
            ->call('undoEntry', $entry->id)
            ->assertHasNoErrors()
            ->assertSee('Carte scannée deux fois')
            ->assertSee('Il reste 10 séances sur 10');

        expect($pass->refresh()->sessionsLeft())->toBe(10);
    });

    it('cache « Entrée » sans droit valable ici, et range un carnet vide dans l\'historique', function (): void {
        Livewire::actingAs($this->reception)->test(ClientEntitlements::class, ['personId' => $this->person->id])
            ->assertDontSeeHtml('wire:click="enter"');

        entryGrant($this->duo, '2026-12-01');
        entryNow();
        entryAt('10:20:00');
        entryNow();

        Livewire::actingAs($this->reception)->test(ClientEntitlements::class, ['personId' => $this->person->id])
            ->assertDontSeeHtml('wire:click="enter"')
            ->assertSee('Formule passée (1)');
    });

    it('compte les venues d\'un abonné et les pose sur la frise', function (): void {
        entryGrant($this->monthly, '2026-12-01');
        CarbonImmutable::setTestNow('2026-12-12 17:00:00');
        entryNow();
        CarbonImmutable::setTestNow('2026-12-15 10:00:00');
        entryNow();

        Livewire::actingAs($this->reception)->test(ClientEntitlements::class, ['personId' => $this->person->id])
            ->assertSee('2 venues')
            ->assertSee('dernière le mar. 15 déc.')
            ->assertSee('2 jours de venue sur la frise')
            ->assertSee('Venue');
    });
});

describe('accueil et journal', function (): void {
    it('montre les entrées du jour à l\'accueil, une annulée barrée', function (): void {
        app(BranchContext::class)->set($this->branch->id);
        entryGrant($this->duo, '2026-12-01');
        $first = entryNow();
        app(ClientEntries::class)->undo($first->id);
        entryAt('10:20:00');
        entryNow();
        $awa = app(RegisterClient::class)->handle(new ClientInput('Awa', 'Démo', '+229 01 97 00 00 09'));
        app(GrantEntitlement::class)->handle(new GrantInput($awa->id, $this->monthly->public_id, $this->branch->id, CarbonImmutable::parse('2026-12-01')));
        entryAt('10:25:00');
        app(ClientEntries::class)->enter($awa->id, $this->branch->id, EntrySource::Scan);

        Livewire::actingAs($this->reception)->test(HomeEntries::class)
            ->assertSee('Entrées du jour')
            ->assertSeeHtml('aria-label="2 entrées aujourd&#039;hui"')
            ->assertSee('Awa Démo')
            ->assertSee('Mensuel · 1 mois')
            ->assertSee('Sènan Démo')
            ->assertSee('11:20')
            ->assertSee('Carnet duo · 2 séances · reste 1 séance')
            ->assertSee('annulée');

        // Hier ne compte pas.
        CarbonImmutable::setTestNow('2026-12-16 10:00:00');
        Livewire::actingAs($this->reception)->test(HomeEntries::class)->assertSee('Personne n\'est encore entré aujourd\'hui.');
    });

    it('écrit les venues et les séances rendues au journal du client', function (): void {
        entryGrant($this->pass, '2026-12-01');
        $entry = entryNow(by: $this->reception->id);
        entryAt('11:00:00');
        app(ClientEntries::class)->undo($entry->id, $this->manager->id, 'Scannée pour sa sœur');

        $rows = app(EntryJournal::class)->entries($this->person->id, 10);

        expect(array_map(fn ($r): string => $r->text, $rows))->toBe([
            'Entrée à Club Démo Calavi · 1 séance comptée (Carnet · 10 séances)',
            'Séance de 11:00 rendue',
        ])->and($rows[0]->detail)->toBe('Carte scannée')
            ->and($rows[1]->detail)->toBe('Scannée pour sa sœur')
            ->and($rows[1]->by)->toBe($this->manager->id)
            ->and($rows[1]->kind)->toBe('visits');
    });

    it('range les venues sous leur filtre, sans noyer « Tout »', function (): void {
        app(BranchContext::class)->set($this->branch->id);
        $this->actingAs($this->reception);
        entryGrant($this->pass, '2026-12-01');
        entryNow(by: $this->reception->id);

        $feed = app(ClientJournalFeed::class);

        expect(array_column($feed->rows($this->person, ClientJournalFeed::ALL, 20), 'kind'))->not->toContain('visits')
            ->and(array_column($feed->rows($this->person, 'visits', 20), 'kind'))->toBe(['visits'])
            ->and($feed->filters())->toContain('visits');
    });

    it('replie les séances les plus anciennes d\'un carnet', function (): void {
        app(BranchContext::class)->set($this->branch->id);
        entryGrant($this->pass, '2026-12-01');
        foreach (range(0, 6) as $i) {
            entryAt(sprintf('%02d:00:00', 3 + $i));
            entryNow();
        }

        Livewire::actingAs($this->reception)->test(ClientEntitlements::class, ['personId' => $this->person->id])
            ->assertSee('Il reste 3 séances sur 10')
            ->assertSee('Voir les 2 séances d\'avant')
            ->assertSeeInOrder(['Séance 7', 'Séance 3', 'Voir les 2 séances', 'Séance 2', 'Séance 1']);
    });

    it('passe les venues d\'un doublon sur la fiche gardée', function (): void {
        entryGrant($this->pass, '2026-12-01');
        entryNow();
        $kept = app(RegisterClient::class)->handle(new ClientInput('Sènan', 'Démo', '+229 01 97 00 00 06'));

        app(MoveEntitlementsOnMerge::class)->handle(new ClientsMerged($kept->id, $this->person->id));

        expect(EntitlementEntry::query()->value('person_id'))->toBe($kept->id);
    });
});
