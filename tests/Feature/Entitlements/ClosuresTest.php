<?php

declare(strict_types=1);

use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Clients\Actions\IssueCardToken;
use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Entitlements\Actions\CancelBranchClosure;
use App\Modules\Entitlements\Actions\CloseBranch;
use App\Modules\Entitlements\Actions\GrantEntitlement;
use App\Modules\Entitlements\Actions\PauseEntitlement;
use App\Modules\Entitlements\Data\GrantInput;
use App\Modules\Entitlements\Enums\ClosureReason;
use App\Modules\Entitlements\Enums\EntitlementSource;
use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Entitlements\Journal\EntitlementJournal;
use App\Modules\Entitlements\Livewire\BranchClosures;
use App\Modules\Entitlements\Livewire\ClientEntitlements;
use App\Modules\Entitlements\Livewire\EntitlementRulesSettings;
use App\Modules\Entitlements\Livewire\MemberSubscription;
use App\Modules\Entitlements\Models\BranchClosure;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Models\EntitlementEvent;
use App\Modules\Entitlements\Queries\ClosurePlan;
use App\Modules\Entitlements\Queries\ReminderGrid;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Notifications\Models\StaffNotification;
use App\Modules\Notifications\Queries\StaffInbox;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Support\Branches\BranchContext;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    useLicence(['max_branches' => 2]);
    app()->setLocale('fr');
    // Mardi 15 décembre 2026, 11 h à Porto-Novo.
    CarbonImmutable::setTestNow('2026-12-15 10:00:00');
    $this->branch = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'));
    $this->other = app(CreateBranch::class)->handle(new NewBranch('FID', 'Club Démo Fidjrossè', 'Africa/Porto-Novo'));
    $this->monthly = offerOnSale('Mensuel', OfferKind::Membership, [$this->branch->id => '15000', $this->other->id => '15000'], 1, DurationUnit::Month);
    $this->pass = offerOnSale('Carnet', OfferKind::Pass, [$this->branch->id => '20000'], 3, DurationUnit::Month, 10);
    $this->person = app(RegisterClient::class)->handle(new ClientInput('Josué', 'Démo', '+229 01 97 00 00 05'));
    $this->reception = app(InviteStaff::class)->handle(new NewStaff('Aïcha Démo', 'accueil@example.test', Role::Reception, $this->branch->id));
    $this->manager = app(InviteStaff::class)->handle(new NewStaff('Rachid Démo', 'gerant@example.test', Role::Manager, $this->branch->id));
    $this->director = app(InviteStaff::class)->handle(new NewStaff('Direction Démo', 'direction@example.test', Role::Director));
    // Mensuel du 1er au 31 décembre.
    $this->right = closureGrant($this, $this->person->id, $this->monthly->public_id, '2026-12-01');
});

afterEach(fn () => CarbonImmutable::setTestNow());

function closureGrant(object $test, int $personId, string $offer, string $from, ?int $branchId = null, EntitlementSource $source = EntitlementSource::Desk): Entitlement
{
    return app(GrantEntitlement::class)->handle(new GrantInput($personId, $offer, $branchId ?? $test->branch->id, CarbonImmutable::parse($from), $source));
}

function closeOn(object $test, string $from, ?string $to = null, ClosureReason $reason = ClosureReason::Holiday, ?string $detail = null): BranchClosure
{
    return app(CloseBranch::class)->handle($test->branch->id, CarbonImmutable::parse($from), CarbonImmutable::parse($to ?? $from), $reason, $detail, $test->director->id);
}

function closureRefusal(callable $action): string
{
    try {
        $action();
    } catch (EntitlementRefused $e) {
        return $e->getMessage();
    }

    return '';
}

function endOf(Entitlement $right): string
{
    return (string) Entitlement::query()->withoutGlobalScope('branch')->with('pauses')->findOrFail($right->id)->endsOn()?->toDateString();
}

describe('jours à rendre', function (): void {
    it('compte les jours fermés couverts, et recule après la fermeture si l\'abonnement finissait pendant', function (): void {
        $d = fn (string $day): CarbonImmutable => CarbonImmutable::parse($day);

        // Noël, au milieu d'un mensuel.
        expect(ClosurePlan::closedDays($d('2026-12-01'), $d('2026-12-31'), [], $d('2026-12-25'), $d('2026-12-25')))->toBe(1)
            // Finit le 4 janvier, fermé du 4 au 6 : il doit retrouver un jour ouvert, le 7.
            ->and(ClosurePlan::closedDays($d('2026-12-05'), $d('2027-01-04'), [], $d('2027-01-04'), $d('2027-01-06')))->toBe(3)
            // Commence le 5, pendant la fermeture : deux jours perdus.
            ->and(ClosurePlan::closedDays($d('2027-01-05'), $d('2027-02-04'), [], $d('2027-01-04'), $d('2027-01-06')))->toBe(2)
            // En pause ce jour-là : rien de perdu.
            ->and(ClosurePlan::closedDays($d('2026-12-01'), $d('2027-01-09'), [[$d('2026-12-20'), $d('2026-12-29')]], $d('2026-12-25'), $d('2026-12-25')))->toBe(0)
            // Déjà fini avant.
            ->and(ClosurePlan::closedDays($d('2026-11-21'), $d('2026-12-20'), [], $d('2026-12-25'), $d('2026-12-25')))->toBe(0);
    });
});

describe('noter une fermeture', function (): void {
    it('rend les jours aux abonnements qui la couvrent, pas aux carnets, aux autres succursales ni aux abonnements finis', function (): void {
        $pass = closureGrant($this, $this->person->id, $this->pass->public_id, '2026-12-10');
        $elsewhere = app(RegisterClient::class)->handle(new ClientInput('Afi', 'Ailleurs', '+229 01 97 00 00 06'));
        $there = closureGrant($this, $elsewhere->id, $this->monthly->public_id, '2026-12-01', $this->other->id);
        $gone = app(RegisterClient::class)->handle(new ClientInput('Koffi', 'Parti', '+229 01 97 00 00 07'));
        $ended = closureGrant($this, $gone->id, $this->monthly->public_id, '2026-12-15');
        $ended->forceFill(['starts_on' => '2026-11-01', 'base_ends_on' => '2026-11-30'])->save();
        $passEnd = $pass->fresh()?->base_ends_on?->toDateString();

        expect(app(ClosurePlan::class)->preview($this->branch->id, CarbonImmutable::parse('2026-12-25'), CarbonImmutable::parse('2026-12-25')))
            ->toBe(['rights' => 1, 'min' => 1, 'max' => 1]);

        $closure = closeOn($this, '2026-12-25', detail: 'Noël');

        expect(endOf($this->right))->toBe('2027-01-01')
            ->and($pass->fresh()?->base_ends_on?->toDateString())->toBe($passEnd)
            ->and(endOf($there))->toBe('2026-12-31')
            ->and(endOf($ended))->toBe('2026-11-30')
            ->and($closure->rights()->count())->toBe(1)
            ->and($closure->detail)->toBe('Noël')
            ->and($this->right->fresh(['closureRights'])?->closureDays())->toBe(1);

        $event = EntitlementEvent::query()->where('entitlement_id', $this->right->id)->where('type', 'closure')->sole();
        expect($event->data)->toMatchArray(['days' => 1, 'from' => '2026-12-31', 'to' => '2027-01-01', 'first' => '2026-12-25', 'last' => '2026-12-25', 'reason' => 'holiday']);

        $line = collect(app(EntitlementJournal::class)->entries($this->person->id, 20))->firstWhere('icon', 'calendar-x');
        expect($line?->text)->toBe('Salle fermée le ven. 25 déc. (Jour férié) : '.$this->right->offer_name.' recule de 1 jour');
    });

    it('prévient l\'accueil et le gérant de la succursale', function (): void {
        closeOn($this, '2026-12-25');

        $notified = StaffNotification::query()->where('event_key', 'entitlements.branch_closed')->pluck('staff_id')->all();
        expect($notified)->toEqualCanonicalizing([$this->reception->id, $this->manager->id]);
        $item = app(StaffInbox::class)->latest($this->manager->id)[0];
        expect($item->title)->toBe('Salle fermée le ven. 25 déc.')
            ->and($item->body)->toBe('Jour férié · noté par Direction Démo. 1 abonnement recule de 1 jour.');
    });

    it('recule jusqu\'après la fermeture, et ceux « à la suite » reculent sans gagner deux fois', function (): void {
        // Janvier déjà payé à la suite : du 1er au 31 janvier.
        $next = closureGrant($this, $this->person->id, $this->monthly->public_id, '2027-01-01');

        expect(app(ClosurePlan::class)->preview($this->branch->id, CarbonImmutable::parse('2026-12-31'), CarbonImmutable::parse('2027-01-02')))
            ->toBe(['rights' => 1, 'min' => 3, 'max' => 3]);

        $closure = closeOn($this, '2026-12-31', '2027-01-02', ClosureReason::Works);

        $next = Entitlement::query()->withoutGlobalScope('branch')->with('pauses')->findOrFail($next->id);
        expect(endOf($this->right))->toBe('2027-01-03')
            ->and($next->starts_on->toDateString())->toBe('2027-01-04')
            ->and($next->endsOn()?->toDateString())->toBe('2027-02-03')
            ->and($closure->rights()->pluck('days', 'entitlement_id')->all())->toBe([$this->right->id => 3]);
    });

    it('ne rend rien aux jours déjà en pause', function (): void {
        app(PauseEntitlement::class)->handle($this->right->fresh(['pauses']), CarbonImmutable::parse('2026-12-20'), 10);

        $closure = closeOn($this, '2026-12-25');

        expect($closure->rights()->count())->toBe(0)
            ->and(endOf($this->right))->toBe('2027-01-10');
    });

    it('donne les mêmes jours aux abonnements vendus après, s\'ils couvrent la fermeture', function (): void {
        closeOn($this, '2026-12-25');
        $late = app(RegisterClient::class)->handle(new ClientInput('Edwige', 'Tard', '+229 01 97 00 00 08'));

        $sold = closureGrant($this, $late->id, $this->monthly->public_id, '2026-12-15');
        $after = closureGrant($this, $late->id, $this->monthly->public_id, '2027-01-16');
        $pass = closureGrant($this, $late->id, $this->pass->public_id, '2026-12-15');
        $imported = closureGrant($this, $late->id, $this->monthly->public_id, '2026-12-10', source: EntitlementSource::Import);

        expect(endOf($sold))->toBe('2027-01-15')
            ->and(endOf($after))->toBe('2027-02-15')
            ->and($pass->fresh(['closureRights'])?->closureDays())->toBe(0)
            ->and(endOf($imported))->toBe('2027-01-09');
    });

    it('refuse des dates impossibles, trop longues, trop anciennes, un motif « Autre » sans précision et deux fermetures sur le même jour', function (): void {
        $close = app(CloseBranch::class);
        $d = fn (string $day): CarbonImmutable => CarbonImmutable::parse($day);

        expect(closureRefusal(fn () => $close->handle($this->branch->id, $d('2026-12-26'), $d('2026-12-25'), ClosureReason::Holiday)))->toBe('La fin de la fermeture est avant son début.')
            ->and(closureRefusal(fn () => $close->handle($this->branch->id, $d('2027-01-01'), $d('2027-02-01'), ClosureReason::Works)))->toBe('Une fermeture dure au plus 31 jours ; notez la suite à part.')
            ->and(closureRefusal(fn () => $close->handle($this->branch->id, $d('2026-11-10'), $d('2026-11-10'), ClosureReason::Breakdown)))->toBe('Une fermeture se note au plus 30 jours après coup.')
            ->and(closureRefusal(fn () => $close->handle($this->branch->id, $d('2028-01-10'), $d('2028-01-10'), ClosureReason::Holiday)))->toBe('Une fermeture se note au plus un an à l\'avance.')
            ->and(closureRefusal(fn () => $close->handle($this->branch->id, $d('2026-12-25'), $d('2026-12-25'), ClosureReason::Other, ' a ')))->toBe('Précisez le motif (3 caractères au moins).');

        closeOn($this, '2026-12-24', '2026-12-26');
        expect(closureRefusal(fn () => closeOn($this, '2026-12-25')))->toBe('Une fermeture est déjà notée du 24 au 26 déc.')
            ->and(endOf($this->right))->toBe('2027-01-03');
    });
});

describe('annuler une fermeture', function (): void {
    it('reprend les jours tant qu\'elle n\'a pas commencé, puis plus rien ne la rend', function (): void {
        $next = closureGrant($this, $this->person->id, $this->monthly->public_id, '2027-01-01');
        $closure = closeOn($this, '2026-12-31', '2027-01-02', ClosureReason::Works);

        app(CancelBranchClosure::class)->handle($closure, $this->director->id);

        $next = Entitlement::query()->withoutGlobalScope('branch')->with('pauses')->findOrFail($next->id);
        expect($closure->cancelled_at)->not->toBeNull()
            ->and($closure->cancelled_by)->toBe($this->director->id)
            ->and(endOf($this->right))->toBe('2026-12-31')
            ->and($next->starts_on->toDateString())->toBe('2027-01-01')
            ->and($this->right->fresh(['closureRights'])?->closureDays())->toBe(0);
        $line = collect(app(EntitlementJournal::class)->entries($this->person->id, 20))->firstWhere('icon', 'undo-2');
        expect($line?->text)->toBe('Fermeture du 31 déc. au 2 janv. annulée : 3 jours repris sur '.$this->right->offer_name);

        // Annulée : un abonnement vendu ensuite ne la reçoit pas, et on peut la noter à nouveau.
        $late = app(RegisterClient::class)->handle(new ClientInput('Edwige', 'Tard', '+229 01 97 00 00 08'));
        expect(endOf(closureGrant($this, $late->id, $this->monthly->public_id, '2026-12-20')))->toBe('2027-01-19')
            ->and(closureRefusal(fn () => app(CancelBranchClosure::class)->handle($closure->fresh() ?? $closure)))->toBe('Cette fermeture est déjà annulée.')
            // Le 1er janvier : janvier « à la suite » et le mensuel vendu le 20 déc. le couvrent.
            ->and(closeOn($this, '2027-01-01')->rights()->count())->toBe(2);
    });

    it('ne s\'annule plus une fois commencée', function (): void {
        $closure = closeOn($this, '2026-12-14', '2026-12-16', ClosureReason::Breakdown);

        expect(closureRefusal(fn () => app(CancelBranchClosure::class)->handle($closure)))->toBe('La fermeture a commencé : elle ne s\'annule plus.')
            ->and(endOf($this->right))->toBe('2027-01-03');
    });
});

describe('écran de la direction', function (): void {
    it('montre ce que chaque abonnement gagne, note la fermeture et l\'annule sur la ligne', function (): void {
        $screen = Livewire::actingAs($this->director)->test(BranchClosures::class, ['branchId' => $this->branch->id])
            ->assertSee('Fermeture exceptionnelle')
            ->assertSee('Ajouter des jours à tout le monde')
            ->call('toggle')
            ->assertSet('from', '2026-12-16')
            ->assertSet('to', '2026-12-16')
            ->set('from', '2026-12-25')
            ->assertSet('to', '2026-12-25')
            ->assertSee('1 abonnement')
            ->assertSee('de Club Démo Calavi gagne 1 jour.')
            ->assertSee('Les carnets ne changent pas. Chaque client voit sa nouvelle date de fin sur « Mon abonnement ».')
            ->assertSee('Ajouter 1 jour à 1 abonnement')
            ->set('reason', 'other')
            ->assertSee('Précision (obligatoire)')
            ->call('close')
            ->assertSee('Précisez le motif (3 caractères au moins).')
            ->set('reason', 'holiday')
            ->set('detail', 'Noël')
            ->call('close')
            ->assertSet('open', false)
            ->assertSee('1 jour ajouté à 1 abonnement de Club Démo Calavi · Jour férié. Visible dans l\'historique du client.');
        seesInOrder($screen->html(), ['Fermetures notées', 'le ven. 25 déc.', 'À venir', 'Jour férié (Noël)', '1 abonnement · +1 jour', 'noté par Direction Démo le 15 déc.', 'Annuler la fermeture']);
        expect(endOf($this->right))->toBe('2027-01-01');

        $id = BranchClosure::query()->withoutGlobalScope('branch')->sole()->public_id;
        $screen->call('ask', $id)
            ->assertSee('Annuler cette fermeture ? L\'abonnement reprend son ancienne date de fin.')
            ->call('keep')
            ->assertDontSee('Oui, annuler')
            ->call('ask', $id)
            ->call('cancel', $id)
            ->assertSee('Fermeture le ven. 25 déc. annulée : les abonnements ont repris leur date de fin.')
            ->assertSee('Annulée')
            ->assertDontSee('Annuler la fermeture');
        expect(endOf($this->right))->toBe('2026-12-31');
    });

    it('dit quand les dates se chevauchent avant de confirmer', function (): void {
        closeOn($this, '2026-12-25');

        Livewire::actingAs($this->director)->test(BranchClosures::class, ['branchId' => $this->branch->id])
            ->call('toggle')
            ->set('from', '2026-12-24')
            ->set('to', '2026-12-26')
            ->assertSee('Une fermeture est déjà notée le ven. 25 déc.')
            ->assertSee('Noter la fermeture');
    });

    it('est réservé à la direction, dans Réglages › Abonnements', function (): void {
        foreach ([$this->manager, $this->reception] as $staff) {
            app(BranchContext::class)->set($this->branch->id);
            Livewire::actingAs($staff)->test(BranchClosures::class, ['branchId' => $this->branch->id])->assertForbidden();
        }
        app(BranchContext::class)->set(null);

        Livewire::actingAs($this->director)->test(EntitlementRulesSettings::class)
            ->assertSeeLivewire(BranchClosures::class);
        $this->actingAs($this->director)->get(route('settings.entitlements'))->assertOk()->assertSee('Fermeture exceptionnelle');
    });

    it('ajoute la ligne « Fermeture exceptionnelle notée » à la grille, accueil et gérant prévenus', function (): void {
        expect(ReminderGrid::rows())->toContain('branch_closed')
            ->and(app(ReminderGrid::class)->state('branch_closed', $this->branch->id))
            ->toBe(['client' => null, 'reception' => true, 'manager' => true, 'director' => false]);
    });
});

describe('ce que voient l\'équipe et le client', function (): void {
    it('montre les jours de fermeture sur la fiche et sur « Mon abonnement »', function (): void {
        closeOn($this, '2026-12-25');
        app(BranchContext::class)->set($this->branch->id);

        Livewire::actingAs($this->manager)->test(ClientEntitlements::class, ['personId' => $this->person->id])
            ->assertSee('dont 1 jour de fermeture');

        $token = app(IssueCardToken::class)->handle($this->person);
        Livewire::test(MemberSubscription::class, ['token' => $token])
            ->assertSee('Salle fermée le ven. 25 déc. : 1 jour ajouté à votre abonnement.');
    });
});
