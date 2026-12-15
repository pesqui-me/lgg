<?php

declare(strict_types=1);

use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Clients\Events\ClientErased;
use App\Modules\Entitlements\Actions\CancelBranchClosure;
use App\Modules\Entitlements\Actions\CloseBranch;
use App\Modules\Entitlements\Actions\GrantEntitlement;
use App\Modules\Entitlements\Actions\PauseEntitlement;
use App\Modules\Entitlements\Actions\RecordEntry;
use App\Modules\Entitlements\Actions\RequestPause;
use App\Modules\Entitlements\Actions\TransferEntitlement;
use App\Modules\Entitlements\Data\GrantInput;
use App\Modules\Entitlements\Data\TransferInput;
use App\Modules\Entitlements\Data\TransferPlan;
use App\Modules\Entitlements\Data\WeekGesture;
use App\Modules\Entitlements\Enums\ClosureReason;
use App\Modules\Entitlements\Enums\EntitlementSource;
use App\Modules\Entitlements\Enums\EntitlementStatus;
use App\Modules\Entitlements\Enums\TransferReason;
use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Entitlements\Journal\EntitlementJournal;
use App\Modules\Entitlements\Livewire\ClientEntitlements;
use App\Modules\Entitlements\Livewire\ClientTransfer;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Models\EntitlementEvent;
use App\Modules\Entitlements\Models\EntitlementTransfer;
use App\Modules\Entitlements\Queries\EndingRights;
use App\Modules\Entitlements\Queries\WeeklyFigures;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Notifications\Models\StaffNotification;
use App\Modules\Notifications\Queries\StaffInbox;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Sales\Actions\RecordSale;
use App\Modules\Sales\Actions\RefundSale;
use App\Modules\Sales\Data\NewSale;
use App\Modules\Sales\Data\PaymentInput;
use App\Modules\Sales\Data\SaleLineInput;
use App\Modules\Sales\Enums\PaymentMethod;
use App\Modules\Sales\Exceptions\SaleRefused;
use App\Support\Branches\BranchContext;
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
    $this->other = app(CreateBranch::class)->handle(new NewBranch('CTN', 'Club Démo Cotonou', 'Africa/Porto-Novo'));
    $this->monthly = offerOnSale('Mensuel', OfferKind::Membership, [$this->branch->id => '15000', $this->other->id => '15000'], 1, DurationUnit::Month);
    $this->pass = offerOnSale('Carnet', OfferKind::Pass, [$this->branch->id => '20000'], 3, DurationUnit::Month, 10);
    $this->person = app(RegisterClient::class)->handle(new ClientInput('Koffi', 'Démo', '+229 01 97 00 00 41'));
    $this->friend = app(RegisterClient::class)->handle(new ClientInput('Awa', 'Démo', '+229 01 97 00 00 42'));
    $this->reception = app(InviteStaff::class)->handle(new NewStaff('Aïcha Démo', 'accueil@example.test', Role::Reception, $this->branch->id));
    $this->manager = app(InviteStaff::class)->handle(new NewStaff('Rachid Démo', 'gerant@example.test', Role::Manager, $this->branch->id));
    $this->farDesk = app(InviteStaff::class)->handle(new NewStaff('Mireille Démo', 'accueil-ctn@example.test', Role::Reception, $this->other->id));
    $this->farManager = app(InviteStaff::class)->handle(new NewStaff('Paul Démo', 'gerant-ctn@example.test', Role::Manager, $this->other->id));
    $this->director = app(InviteStaff::class)->handle(new NewStaff('Direction Démo', 'direction@example.test', Role::Director));
    // Mensuel du 1er au 31 décembre : 17 jours restants, aujourd'hui compris.
    $this->right = transferGrant($this, $this->person->id, $this->monthly->public_id, '2026-12-01');
});

afterEach(fn () => CarbonImmutable::setTestNow());

function transferGrant(object $test, int $personId, string $offer, string $from, ?int $branchId = null): Entitlement
{
    return app(GrantEntitlement::class)->handle(new GrantInput($personId, $offer, $branchId ?? $test->branch->id, CarbonImmutable::parse($from), EntitlementSource::Desk));
}

function transferTo(object $test, Entitlement $right, int $personId, ?int $branchId = null, TransferReason $reason = TransferReason::Gift, string $detail = ''): Entitlement
{
    return app(TransferEntitlement::class)->handle(
        Entitlement::query()->withoutGlobalScope('branch')->findOrFail($right->id),
        new TransferInput($personId, $branchId ?? $test->branch->id, $reason, $detail),
        $test->director->id,
    );
}

function transferRefusal(callable $action): string
{
    try {
        $action();
    } catch (EntitlementRefused $e) {
        return $e->getMessage();
    }

    return '';
}

function freshRight(Entitlement $right): Entitlement
{
    return Entitlement::query()->withoutGlobalScope('branch')->with('pauses')->findOrFail($right->id);
}

/** Les dates affichées ne se coupent pas : espaces insécables. */
function transferDate(string $date): string
{
    return str_replace(' ', "\u{00A0}", $date);
}

describe('transférer à une autre personne', function (): void {
    it('arrête l\'abonnement hier et donne les jours restants à l\'autre client dès aujourd\'hui', function (): void {
        $plan = app(TransferEntitlement::class)->plan(freshRight($this->right), $this->friend->id, $this->branch->id);
        expect($plan->mode)->toBe(TransferPlan::CUT)
            ->and($plan->refusal)->toBeNull()
            ->and($plan->oldEnd?->toDateString())->toBe('2026-12-14')
            ->and($plan->startsOn->toDateString())->toBe('2026-12-15')
            ->and($plan->endsOn?->toDateString())->toBe('2026-12-31')
            ->and($plan->days)->toBe(17)
            ->and($plan->follows)->toBeFalse();

        $new = transferTo($this, $this->right, $this->friend->id, detail: 'Pour sa sœur');

        $old = freshRight($this->right);
        expect($old->endsOn()?->toDateString())->toBe('2026-12-14')
            ->and($old->cancelled_at)->toBeNull()
            ->and($old->statusOn(CarbonImmutable::parse('2026-12-15')))->toBe(EntitlementStatus::Expired)
            ->and($new->person_id)->toBe($this->friend->id)
            ->and($new->source)->toBe(EntitlementSource::Transfer)
            ->and($new->source_ref)->toBe($this->right->public_id)
            ->and($new->offer_name)->toBe($this->right->offer_name)
            ->and($new->starts_on->toDateString())->toBe('2026-12-15')
            ->and($new->endsOn()?->toDateString())->toBe('2026-12-31')
            ->and($new->statusOn(CarbonImmutable::parse('2026-12-15')))->toBe(EntitlementStatus::Active);

        $transfer = EntitlementTransfer::query()->sole();
        expect($transfer->from_entitlement_id)->toBe($this->right->id)
            ->and($transfer->to_entitlement_id)->toBe($new->id)
            ->and($transfer->days)->toBe(17)
            ->and($transfer->sessions)->toBeNull()
            ->and($transfer->reasonText())->toBe('Cadeau à un proche · Pour sa sœur')
            ->and($transfer->created_by)->toBe($this->director->id);
        expect(EntitlementEvent::query()->where('entitlement_id', $this->right->id)->where('type', 'transferred_out')->sole()->data)
            ->toMatchArray(['days' => -17, 'from' => '2026-12-31', 'to' => '2026-12-14', 'transfer' => $transfer->public_id]);

        $offer = $this->right->offer_name;
        $mine = collect(app(EntitlementJournal::class)->entries($this->person->id, 20))->firstWhere('icon', 'arrow-right-left');
        expect($mine?->text)->toBe($offer.' transféré à Awa Démo : 17 jours')
            ->and($mine?->detail)->toBe('Cadeau à un proche · Pour sa sœur');
        $hers = collect(app(EntitlementJournal::class)->entries($this->friend->id, 20))->firstWhere('icon', 'arrow-right-left');
        expect($hers?->text)->toBe('Reçu de Koffi Démo : '.$offer.', 17 jours à partir du 15 déc.');
    });

    it('s\'enchaîne à la suite quand l\'autre client est déjà couvert', function (): void {
        // Awa a déjà un mensuel du 10 décembre au 9 janvier.
        transferGrant($this, $this->friend->id, $this->monthly->public_id, '2026-12-10');

        $plan = app(TransferEntitlement::class)->plan(freshRight($this->right), $this->friend->id, $this->branch->id);
        expect($plan->follows)->toBeTrue()
            ->and($plan->startsOn->toDateString())->toBe('2027-01-10')
            ->and($plan->endsOn?->toDateString())->toBe('2027-01-26');

        $new = transferTo($this, $this->right, $this->friend->id);
        expect($new->starts_on->toDateString())->toBe('2027-01-10')
            ->and($new->endsOn()?->toDateString())->toBe('2027-01-26');
    });

    it('annule un abonnement pas encore commencé et garde ses dates ; on transfère d\'abord le dernier', function (): void {
        $january = transferGrant($this, $this->person->id, $this->monthly->public_id, '2027-01-01');

        expect(transferRefusal(fn () => transferTo($this, $this->right, $this->friend->id)))
            ->toBe($january->offer_name.' est déjà payé après celui-ci : transférez-le d\'abord.');

        $plan = app(TransferEntitlement::class)->plan(freshRight($january), $this->friend->id, $this->branch->id);
        expect($plan->mode)->toBe(TransferPlan::WHOLE)->and($plan->oldEnd)->toBeNull();

        $new = transferTo($this, $january, $this->friend->id, reason: TransferReason::Moving);
        $old = freshRight($january);
        expect($old->cancelled_at)->not->toBeNull()
            ->and($old->cancel_reason)->toBe('Transféré (Déménagement)')
            ->and($new->starts_on->toDateString())->toBe('2027-01-01')
            ->and($new->endsOn()?->toDateString())->toBe('2027-01-31');

        // Plus rien après lui : celui de décembre se transfère, et vient à la suite de janvier chez Awa,
        // comme une vente (on enchaîne sur la fin de tout ce que le client a déjà).
        $december = transferTo($this, $this->right, $this->friend->id);
        expect($december->starts_on->toDateString())->toBe('2027-02-01');

        // Le point de la semaine : deux transferts, pas d'annulation.
        $types = array_map(fn (WeekGesture $g): string => $g->type, app(WeeklyFigures::class)->for($this->branch->id, CarbonImmutable::parse('2026-12-14'))->gestures);
        expect($types)->toBe([WeekGesture::TRANSFER, WeekGesture::TRANSFER]);
    });

    it('passe les séances restantes d\'un carnet, avec la même date limite', function (): void {
        $afi = app(RegisterClient::class)->handle(new ClientInput('Afi', 'Démo', '+229 01 97 00 00 43'));
        $pass = transferGrant($this, $afi->id, $this->pass->public_id, '2026-12-10');
        foreach (['2026-12-10', '2026-12-11', '2026-12-12'] as $day) {
            CarbonImmutable::setTestNow($day.' 08:00:00');
            app(RecordEntry::class)->handle($afi->id, $this->branch->id, EntrySource::Desk, $this->reception->id);
        }
        CarbonImmutable::setTestNow('2026-12-15 10:00:00');

        $new = transferTo($this, $pass, $this->friend->id);

        expect($new->kind)->toBe(OfferKind::Pass)
            ->and($new->sessions_total)->toBe(7)
            ->and($new->sessionsLeft())->toBe(7)
            ->and($new->starts_on->toDateString())->toBe('2026-12-15')
            ->and($new->endsOn()?->toDateString())->toBe('2027-03-09')
            ->and(freshRight($pass)->endsOn()?->toDateString())->toBe('2026-12-14')
            ->and(EntitlementTransfer::query()->sole()->sessions)->toBe(7);
        $line = collect(app(EntitlementJournal::class)->entries($afi->id, 20))->firstWhere('icon', 'arrow-right-left');
        expect($line?->text)->toBe($pass->offer_name.' transféré à Awa Démo : 7 séances');
    });
});

describe('changer de salle', function (): void {
    it('les jours d\'une fermeture à venir ne suivent pas ; la nouvelle salle rend les siens et la sait', function (): void {
        $close = app(CloseBranch::class);
        // Calavi fermé les 24 et 25 décembre : le mensuel finit le 2 janvier.
        $calavi = $close->handle($this->branch->id, CarbonImmutable::parse('2026-12-24'), CarbonImmutable::parse('2026-12-25'), ClosureReason::Holiday, null, $this->director->id);
        // Cotonou fermé le 31 décembre.
        $close->handle($this->other->id, CarbonImmutable::parse('2026-12-31'), CarbonImmutable::parse('2026-12-31'), ClosureReason::Works, null, $this->director->id);
        expect(freshRight($this->right)->endsOn()?->toDateString())->toBe('2027-01-02');
        StaffNotification::query()->delete();

        // La direction travaille dans la salle de Calavi : la fermeture de Cotonou et le nouveau droit
        // à Cotonou se lisent et s'écrivent quand même.
        app(BranchContext::class)->set($this->branch->id);
        $plan = app(TransferEntitlement::class)->plan(freshRight($this->right), $this->person->id, $this->other->id);
        expect($plan->dropped)->toBe(2)
            ->and($plan->days)->toBe(17)
            ->and($plan->closureDays)->toBe(1)
            ->and($plan->endsOn?->toDateString())->toBe('2027-01-01');

        $new = transferTo($this, $this->right, $this->person->id, $this->other->id, TransferReason::Moving);
        expect(app(BranchContext::class)->id())->toBe($this->branch->id);
        app(BranchContext::class)->set(null);
        $new = freshRight($new);
        expect($new->branch_id)->toBe($this->other->id)
            ->and($new->person_id)->toBe($this->person->id)
            ->and($new->endsOn()?->toDateString())->toBe('2027-01-01')
            ->and($new->closureDays())->toBe(1);

        $line = collect(app(EntitlementJournal::class)->entries($this->person->id, 20))->firstWhere('icon', 'arrow-right-left');
        expect($line?->text)->toBe($this->right->offer_name.' passe de Club Démo Calavi à Club Démo Cotonou : 17 jours à partir du 15 déc.');

        // La salle de Cotonou (accueil et gérant) est prévenue ; Calavi non.
        $notified = StaffNotification::query()->where('event_key', 'entitlements.transferred')->pluck('staff_id')->all();
        expect($notified)->toEqualCanonicalizing([$this->farDesk->id, $this->farManager->id]);
        $item = app(StaffInbox::class)->latest($this->farManager->id)[0];
        expect($item->title)->toBe('Abonnement transféré : Koffi Démo')
            ->and($item->body)->toBe($this->right->offer_name.' · du 15 déc. au 1 janv. · Vient de Club Démo Calavi · Déménagement · par Direction Démo.');

        // Calavi rouvre finalement à Noël : l'ancien abonnement, arrêté hier, ne bouge plus.
        app(CancelBranchClosure::class)->handle($calavi, $this->director->id);
        expect(freshRight($this->right)->endsOn()?->toDateString())->toBe('2026-12-14');
    });
});

describe('ce qui empêche un transfert', function (): void {
    it('refuse pendant une pause, avec une demande en attente, vers la même salle ou un abonnement fini', function (): void {
        $transfer = app(TransferEntitlement::class);
        $today = CarbonImmutable::parse('2026-12-15');
        $why = fn (Entitlement $right, int $to, ?int $branch = null): ?string => $transfer->refusal(freshRight($right), $today, $to, $branch ?? $this->branch->id)?->getMessage();

        expect($why($this->right, $this->person->id))->toBe('Choisissez une autre personne, ou une autre salle.')
            ->and($why($this->right, 999999))->toBe(__('entitlements::entitlements.errors.unknown_client'));

        app(RequestPause::class)->handle(freshRight($this->right), CarbonImmutable::parse('2026-12-20'), 7);
        expect($why($this->right, $this->friend->id))->toBe('Une demande attend une réponse (pause ou jours offerts) : répondez-y d\'abord.');
        DB::table('entitlement_pause_requests')->update(['withdrawn_at' => now()]);

        app(PauseEntitlement::class)->handle(freshRight($this->right), CarbonImmutable::parse('2026-12-20'), 7, by: $this->manager->id);
        expect($why($this->right, $this->friend->id))->toBe('Pas pendant une pause, en cours ou prévue : reprenez-la ou annulez-la d\'abord.');

        $ended = transferGrant($this, $this->friend->id, $this->monthly->public_id, '2026-12-15');
        $ended->forceFill(['starts_on' => '2026-10-01', 'base_ends_on' => '2026-10-31'])->save();
        expect($why($ended, $this->person->id))->toBe('Seul un abonnement ou un carnet en cours ou à venir se transfère.');
    });

    it('demande une précision pour « Autre »', function (): void {
        expect(transferRefusal(fn () => transferTo($this, $this->right, $this->friend->id, reason: TransferReason::Other)))->toBe('Précisez le motif.')
            ->and(EntitlementTransfer::query()->count())->toBe(0);
    });
});

describe('les suites', function (): void {
    it('ne relance pas l\'ancien titulaire, et sa vente ne se rembourse plus', function (): void {
        $bea = app(RegisterClient::class)->handle(new ClientInput('Béa', 'Démo', '+229 01 97 00 00 44'));
        $sale = app(RecordSale::class)->handle(new NewSale(
            $bea->id,
            $this->branch->id,
            [new SaleLineInput($this->monthly->public_id, CarbonImmutable::parse('2026-12-15'))],
            [new PaymentInput(PaymentMethod::Cash, 15000)],
            skipFee: true,
        ), $this->manager->id);
        $sold = Entitlement::query()->findOrFail($sale->lines[0]->entitlement_id);
        // Un jour plus tard, Béa le donne à Awa.
        CarbonImmutable::setTestNow('2026-12-16 10:00:00');
        transferTo($this, $sold, $this->friend->id);

        $ending = app(EndingRights::class)->between($this->branch->id, CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-20'));
        expect(collect($ending)->pluck('entitlementId')->all())->not->toContain($sold->id);

        try {
            app(RefundSale::class)->handle($sale->fresh(), PaymentMethod::Cash, 'Erreur de saisie', $this->manager->id);
            $refused = '';
        } catch (SaleRefused $e) {
            $refused = $e->getMessage();
        }
        expect($refused)->toBe('Un abonnement de cette vente a été transféré par la direction : elle ne se rembourse plus.');
    });

    it('efface la précision avec le client', function (): void {
        transferTo($this, $this->right, $this->friend->id, detail: 'Pour sa sœur');
        event(new ClientErased($this->friend->id));

        expect(EntitlementTransfer::query()->sole()->detail)->toBeNull();
    });
});

describe('la fiche', function (): void {
    it('réserve le transfert à la direction', function (): void {
        app(BranchContext::class)->set($this->branch->id);
        $this->actingAs($this->manager);
        expect(Gate::allows('entitlements.transfer'))->toBeFalse();
        Livewire::test(ClientEntitlements::class, ['personId' => $this->person->id])->assertDontSee('Transférer');
        Livewire::test(ClientTransfer::class, ['personId' => $this->person->id])->assertForbidden();
    });

    it('la direction choisit le client, lit ce qui change, puis transfère', function (): void {
        app(BranchContext::class)->set($this->branch->id);
        $this->actingAs($this->director);
        $offer = $this->right->offer_name;

        Livewire::test(ClientEntitlements::class, ['personId' => $this->person->id])->assertSee('Transférer');

        $drawer = Livewire::test(ClientTransfer::class, ['personId' => $this->person->id])
            ->call('open', $this->right->public_id)
            ->assertSee('Transférer l\'abonnement')
            ->assertSee('À un autre client')
            ->assertSee('À Koffi, dans une autre salle')
            ->set('search', 'Awa')
            ->assertSee('Awa Démo')
            ->call('pick', $this->friend->public_id)
            ->assertSee('Ce qui change')
            ->assertSee($offer.' s\'arrête hier, le '.transferDate('lun. 14 déc.'))
            ->assertSee($offer.' · 17 jours, du '.transferDate('mar. 15 déc.').' au '.transferDate('jeu. 31 déc.'))
            ->assertSee('Transférer à Awa');

        $drawer->call('transfer')
            ->assertSet('rightId', '')
            ->assertDispatched('entitlement-transferred')
            ->assertDispatched('client-entitlements-changed');
        expect(EntitlementTransfer::query()->sole()->to_person_id)->toBe($this->friend->id);

        Livewire::test(ClientEntitlements::class, ['personId' => $this->person->id])
            ->call('transferred', $offer.' est transféré à Awa Démo.', '/admin/clients/x')
            ->assertSee($offer.' est transféré à Awa Démo.')
            ->assertSee('Ouvrir sa fiche')
            ->assertSee('Transféré à Awa Démo le '.transferDate('15 déc. 2026').' · Déménagement');
    });

    it('pour la même personne, propose d\'emblée une autre salle ; dans la même salle, les jours de fermeture restent', function (): void {
        app(BranchContext::class)->set($this->branch->id);
        $this->actingAs($this->director);
        // Calavi fermé les 24 et 25 décembre : le mensuel va du 1er décembre au 2 janvier.
        app(CloseBranch::class)->handle($this->branch->id, CarbonImmutable::parse('2026-12-24'), CarbonImmutable::parse('2026-12-25'), ClosureReason::Holiday, null, $this->director->id);
        $offer = $this->right->offer_name;

        $drawer = Livewire::test(ClientTransfer::class, ['personId' => $this->person->id])
            ->call('open', $this->right->public_id)
            ->call('pick', $this->friend->public_id)
            // Même salle : 19 jours du 15 décembre au 2 janvier, comme sur la fiche ; aucune ligne de fermeture.
            ->assertSee($offer.' · 19 jours, du '.transferDate('mar. 15 déc.').' au '.transferDate('sam. 2 janv.'))
            ->assertDontSee('fermeture')
            ->set('to', 'self')
            ->assertSet('toBranch', (string) $this->other->id)
            // Cotonou : les 2 jours de Noël de Calavi ne suivent pas.
            ->assertSee($offer.' · 17 jours, du '.transferDate('mar. 15 déc.').' au '.transferDate('jeu. 31 déc.'))
            ->assertSee('2 jours rendus pour une fermeture à venir de Club Démo Calavi ne suivent pas.');
        expect(substr_count($drawer->html(), 'wire:key="tb-'))->toBe(1);

        $drawer->set('to', 'other')->assertSet('toBranch', (string) $this->branch->id);
    });

    it('montre pourquoi c\'est impossible, sans bouton actif', function (): void {
        app(BranchContext::class)->set($this->branch->id);
        $this->actingAs($this->director);
        transferGrant($this, $this->person->id, $this->monthly->public_id, '2027-01-01');

        // Ce qui bloque l'abonnement lui-même s'affiche seul : ni « À qui ? » ni « Pourquoi ? ».
        Livewire::test(ClientTransfer::class, ['personId' => $this->person->id])
            ->call('open', $this->right->public_id)
            ->assertSee('Transfert impossible')
            ->assertSee('est déjà payé après celui-ci : transférez-le d\'abord.')
            ->assertDontSee('À qui ?')
            ->assertDontSee('Pourquoi ?')
            ->assertDontSeeHtml('type="submit"')
            ->call('pick', $this->friend->public_id)
            ->assertDontSee('Ce qui change')
            ->call('transfer')
            ->assertSet('error', fn (string $e): bool => str_contains($e, 'transférez-le d\'abord'));
        expect(EntitlementTransfer::query()->count())->toBe(0);
    });
});
