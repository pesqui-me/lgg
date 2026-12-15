<?php

declare(strict_types=1);

use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Clients\Actions\MergeClients;
use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Clients\Data\ListStatus;
use App\Modules\Clients\Models\Person;
use App\Modules\Entitlements\Actions\AlertBlockedAtDesk;
use App\Modules\Entitlements\Actions\BlockAccess;
use App\Modules\Entitlements\Actions\GrantEntitlement;
use App\Modules\Entitlements\Actions\LiftAccessBlock;
use App\Modules\Entitlements\Data\GrantInput;
use App\Modules\Entitlements\Enums\BlockReason;
use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Entitlements\Journal\EntitlementJournal;
use App\Modules\Entitlements\Livewire\ClientEntitlements;
use App\Modules\Entitlements\Models\AccessBlock;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Models\EntitlementEntry;
use App\Modules\Entitlements\Queries\ReminderGrid;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Notifications\Models\StaffNotification;
use App\Modules\Notifications\Queries\StaffInbox;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Shell\Livewire\Scan;
use App\Support\Branches\BranchContext;
use App\Support\Clients\AccessVerdict;
use App\Support\Clients\ClientAccess;
use App\Support\Clients\ClientEntries;
use App\Support\Clients\ClientSegment;
use App\Support\Clients\ClientSegments;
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
    $this->person = app(RegisterClient::class)->handle(new ClientInput('Josué', 'Démo', '+229 01 97 00 00 05'));
    $this->reception = app(InviteStaff::class)->handle(new NewStaff('Aïcha Démo', 'accueil@example.test', Role::Reception, $this->branch->id));
    $this->manager = app(InviteStaff::class)->handle(new NewStaff('Rachid Démo', 'gerant@example.test', Role::Manager, $this->branch->id));
    $this->director = app(InviteStaff::class)->handle(new NewStaff('Direction Démo', 'direction@example.test', Role::Director));
    // Mensuel du 1er au 31 décembre.
    $this->right = app(GrantEntitlement::class)->handle(new GrantInput($this->person->id, $this->monthly->public_id, $this->branch->id, CarbonImmutable::parse('2026-12-01')));
});

afterEach(fn () => CarbonImmutable::setTestNow());

function blockRefusal(callable $action): string
{
    try {
        $action();
    } catch (EntitlementRefused $e) {
        return $e->getMessage();
    }

    return '';
}

function blockNow(object $test, BlockReason $reason = BlockReason::LentCard): AccessBlock
{
    return app(BlockAccess::class)->handle($test->person->id, $test->branch->id, $reason, $test->manager->id);
}

describe('bloquer l\'accès', function (): void {
    it('refuse l\'entrée partout, garde les jours qui comptent et prévient la direction', function (): void {
        $block = blockNow($this);

        expect($block->isActive())->toBeTrue()
            ->and(blockRefusal(fn () => blockNow($this, BlockReason::Unpaid)))->toBe('L\'accès de ce client est déjà bloqué.');

        // Le verdict passe devant les droits, dans les deux succursales ; la fin ne bouge pas.
        $here = app(ClientAccess::class)->for([$this->person->id], $this->branch->id)[$this->person->id];
        $there = app(ClientAccess::class)->for([$this->person->id], $this->other->id)[$this->person->id];
        expect($here->verdict)->toBe(AccessVerdict::Blocked)
            ->and($here->rights())->toBe(AccessVerdict::Allowed)
            ->and($here->endsOn?->toDateString())->toBe('2026-12-31')
            ->and($here->block?->reason)->toBe('Badge prêté')
            ->and($here->block?->by)->toBe('Rachid Démo')
            ->and($here->block?->branch)->toBe('Club Démo Calavi')
            ->and($there->verdict)->toBe(AccessVerdict::Blocked)
            ->and($this->right->fresh(['pauses'])->endsOn()->toDateString())->toBe('2026-12-31');

        // Les entrées : ni au scan, ni avec « Entrée ».
        expect(blockRefusal(fn () => app(ClientEntries::class)->enter($this->person->id, $this->branch->id, EntrySource::Desk, $this->reception->id)))
            ->toBe('Accès bloqué par le gérant : pas d\'entrée.')
            ->and(EntitlementEntry::query()->count())->toBe(0);

        // Toujours un abonné actif pour les listes et les relances.
        app(BranchContext::class)->set($this->branch->id);
        expect(app(ClientSegments::class)->people($this->branch->id)[ClientSegment::Active->value] ?? [])->toContain($this->person->id);

        // La pastille de la liste et de l'en-tête.
        $status = ListStatus::of($here);
        expect($status->label)->toBe('Accès bloqué')
            ->and($status->tone)->toBe('danger')
            ->and($status->detail)->toBe('Badge prêté · Mensuel · 1 mois');

        $notified = StaffNotification::query()->where('event_key', 'entitlements.access_blocked')->sole();
        expect($notified->staff_id)->toBe($this->director->id);
        $item = app(StaffInbox::class)->latest($this->director->id)[0];
        expect($item->title)->toBe("Accès bloqué\u{00A0}: Josué Démo")
            ->and($item->body)->toBe('Badge prêté · par Rachid Démo. Le scan refuse ses entrées jusqu\'au déblocage.')
            ->and($item->link)->toBe('/admin/clients/'.$this->person->public_id);
    });

    it('bloque aussi un client sans abonnement, et le débloque', function (): void {
        $friend = app(RegisterClient::class)->handle(new ClientInput('Koffi', 'Démo', '+229 01 97 00 00 07'));
        $block = app(BlockAccess::class)->handle($friend->id, $this->branch->id, BlockReason::Behaviour, $this->manager->id);
        $check = app(ClientAccess::class)->for([$friend->id], $this->branch->id)[$friend->id];
        expect($check->verdict)->toBe(AccessVerdict::Blocked)
            ->and($check->rights())->toBe(AccessVerdict::None);

        app(LiftAccessBlock::class)->handle($block, $this->manager->id);
        expect(app(ClientAccess::class)->for([$friend->id], $this->branch->id))->toBe([])
            ->and(blockRefusal(fn () => app(LiftAccessBlock::class)->handle($block, $this->manager->id)))->toBe('Cet accès est déjà débloqué.');

        // Débloqué : il entre de nouveau.
        $lifted = app(LiftAccessBlock::class)->handle(blockNow($this), $this->manager->id);
        expect($lifted->lifted_by)->toBe($this->manager->id)
            ->and(app(ClientEntries::class)->enter($this->person->id, $this->branch->id, EntrySource::Desk, $this->reception->id)->counted)->toBeFalse();
    });
});

describe('à l\'accueil', function (): void {
    it('refuse au scan avec le motif, et prévient le gérant une seule fois', function (): void {
        blockNow($this);
        app(BranchContext::class)->set($this->branch->id);

        $scan = Livewire::actingAs($this->reception)->test(Scan::class)
            ->call('scan', $this->person->code)
            ->assertReturned('refused')
            ->assertSee('Accès bloqué')
            ->assertSee('Badge prêté')
            ->assertSee('15 déc. 2026')
            ->assertSee('Bloqué par')
            ->assertSee('Rachid Démo')
            ->assertDontSee('Client depuis')
            ->assertSee('Sa carte a été utilisée par quelqu\'un d\'autre. Vérifiez la photo, puis prévenez le gérant pour débloquer.')
            ->assertSee('Les jours de l\'abonnement continuent de compter pendant le blocage.')
            ->assertSee('Prévenir le gérant')
            ->assertDontSee('Renouveler');
        expect(EntitlementEntry::query()->count())->toBe(0);

        $scan->call('alertManager')
            ->assertSee('Le gérant est prévenu dans NOGYM. Restez avec le client en attendant.')
            ->assertDontSee('Prévenir le gérant');
        $notified = StaffNotification::query()->where('event_key', 'entitlements.blocked_at_desk')->sole();
        expect($notified->staff_id)->toBe($this->manager->id)
            ->and($notified->importance->value)->toBe('urgent');
        $item = app(StaffInbox::class)->latest($this->manager->id)[0];
        expect($item->title)->toBe("À l'accueil\u{00A0}: Josué Démo (accès bloqué)")
            ->and($item->body)->toBe('Badge prêté. Aïcha Démo vous attend à l\'accueil. Débloquez depuis sa fiche si c\'est réglé.');

        // L'accueil insiste : rien de plus pendant 10 minutes.
        expect(app(AlertBlockedAtDesk::class)->handle($this->person->id, $this->branch->id, $this->reception->id))->toBeFalse()
            ->and(StaffNotification::query()->where('event_key', 'entitlements.blocked_at_desk')->count())->toBe(1);
        // Un client qui n'est pas bloqué ne déclenche rien.
        $friend = app(RegisterClient::class)->handle(new ClientInput('Koffi', 'Démo', '+229 01 97 00 00 07'));
        expect(app(AlertBlockedAtDesk::class)->handle($friend->id, $this->branch->id, $this->reception->id))->toBeFalse();
    });
});

describe('sur la fiche', function (): void {
    it('laisse le gérant bloquer avec un motif puis débloquer ; l\'accueil voit le bandeau sans les boutons', function (): void {
        app(BranchContext::class)->set($this->branch->id);

        $sheet = Livewire::actingAs($this->manager)->test(ClientEntitlements::class, ['personId' => $this->person->id])
            ->assertSee('Bloquer l\'accès')
            ->call('toggleBlock')
            ->assertSet('blockAsk', true);
        seesInOrder($sheet->html(), ['Bloquer l\'accès de Josué, pour quel motif ?', 'Badge prêté', 'Comportement', 'Impayé', 'Annuler',
            'Ses abonnements ne bougent pas : les jours continuent de compter.']);
        $sheet->call('block', 'unpaid')
            ->assertSet('error', '')
            ->assertSet('blockAsk', false)
            ->assertDispatched('client-entitlements-changed');
        seesInOrder($sheet->html(), ["Accès bloqué\u{00A0}: Impayé", "Par Rachid Démo le mar.\u{00A0}15\u{00A0}déc. à Club Démo Calavi.", 'Débloquer l\'accès', 'Mensuel · 1 mois', 'Actif', 'Accès bloqué']);
        $sheet->assertDontSee('wire:click="enter"', false);
        expect(AccessBlock::activeFor($this->person->id)?->reason)->toBe(BlockReason::Unpaid);

        Livewire::actingAs($this->reception)->test(ClientEntitlements::class, ['personId' => $this->person->id])
            ->assertSee("Accès bloqué\u{00A0}: Impayé")
            ->assertDontSee('Débloquer l\'accès')
            ->call('unblock')
            ->assertForbidden();
        Livewire::actingAs($this->reception)->test(ClientEntitlements::class, ['personId' => $this->person->id])
            ->call('block', 'unpaid')
            ->assertForbidden();

        $this->actingAs($this->manager);
        $sheet->call('unblock')->assertOk()->assertSet('error', '')->assertDontSee("Accès bloqué\u{00A0}: Impayé");
        expect(AccessBlock::activeFor($this->person->id))->toBeNull();
    });

    it('écrit le blocage dans le journal et le suit à la fusion', function (): void {
        app(LiftAccessBlock::class)->handle(blockNow($this, BlockReason::Behaviour), $this->director->id);
        $texts = array_map(fn ($e) => [$e->text, $e->by], app(EntitlementJournal::class)->entries($this->person->id, 20));
        expect($texts)->toContain(["Accès bloqué\u{00A0}: Comportement", $this->manager->id])
            ->and($texts)->toContain(['Accès débloqué', $this->director->id]);

        $twin = app(RegisterClient::class)->handle(new ClientInput('Josué', 'Démo', '+229 01 97 00 00 09'));
        app(BlockAccess::class)->handle($twin->id, $this->branch->id, BlockReason::LentCard, $this->manager->id);
        app(MergeClients::class)->handle(Person::query()->findOrFail($this->person->id), Person::query()->findOrFail($twin->id), $this->director->id);
        expect(AccessBlock::activeFor($this->person->id)?->reason)->toBe(BlockReason::LentCard)
            ->and(AccessBlock::query()->withoutGlobalScope('branch')->where('person_id', $twin->id)->count())->toBe(0);
    });
});

describe('les règles', function (): void {
    it('réserve le blocage au gérant et à la direction, et l\'ajoute à la grille « Qui est prévenu »', function (): void {
        app(BranchContext::class)->set($this->branch->id);
        expect(Gate::forUser($this->manager)->allows('entitlements.block'))->toBeTrue()
            ->and(Gate::forUser($this->director)->allows('entitlements.block'))->toBeTrue()
            ->and(Gate::forUser($this->reception)->allows('entitlements.block'))->toBeFalse();

        $grid = app(ReminderGrid::class);
        expect(ReminderGrid::rows())->toContain('access_blocked', 'blocked_at_desk')
            ->and($grid->state('access_blocked', $this->branch->id))->toBe(['client' => null, 'reception' => false, 'manager' => false, 'director' => true])
            ->and($grid->state('blocked_at_desk', $this->branch->id))->toBe(['client' => null, 'reception' => false, 'manager' => true, 'director' => false]);
        expect(Entitlement::query()->count())->toBe(1);
    });
});
