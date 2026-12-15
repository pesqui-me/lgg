<?php

declare(strict_types=1);

use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Entitlements\Actions\EndForPlanChange;
use App\Modules\Entitlements\Actions\GiftDays;
use App\Modules\Entitlements\Actions\GrantEntitlement;
use App\Modules\Entitlements\Actions\PauseEntitlement;
use App\Modules\Entitlements\Actions\RequestPause;
use App\Modules\Entitlements\Data\ChangeableRight;
use App\Modules\Entitlements\Data\GrantInput;
use App\Modules\Entitlements\Enums\GiftReason;
use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Models\EntitlementEvent;
use App\Modules\Entitlements\Queries\ChangeableRights;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Actions\SetStationPin;
use App\Modules\Identity\Contracts\StaffApprovals;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Exceptions\StationRefused;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Sales\Actions\RecordSale;
use App\Modules\Sales\Actions\RefundSale;
use App\Modules\Sales\Data\NewSale;
use App\Modules\Sales\Data\PaymentInput;
use App\Modules\Sales\Data\SaleLineInput;
use App\Modules\Sales\Enums\PaymentMethod;
use App\Modules\Sales\Exceptions\SaleRefused;
use App\Modules\Sales\Livewire\SaleDesk;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Queries\PlanChanges;
use App\Modules\Site\Models\SiteOrder;
use App\Support\Branches\BranchContext;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    useLicence(['max_branches' => 2]);
    $this->branch = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'));
    $this->monthly = offerOnSale('Mensuel', OfferKind::Membership, [$this->branch->id => '17500'], 1, DurationUnit::Month);
    $this->quarter = offerOnSale('Trimestriel', OfferKind::Membership, [$this->branch->id => '48000'], 3, DurationUnit::Month);
    $this->cheap = offerOnSale('Mensuel étudiant', OfferKind::Membership, [$this->branch->id => '12000'], 1, DurationUnit::Month);
    $this->pass = offerOnSale('Carnet', OfferKind::Pass, [$this->branch->id => '20000'], 3, DurationUnit::Month, 10);
    $this->person = app(RegisterClient::class)->handle(new ClientInput('Koffi', 'Démo', '+229 01 97 00 00 31'));
    $this->manager = app(InviteStaff::class)->handle(new NewStaff('Rachid Démo', 'gerant@example.test', Role::Manager, $this->branch->id));
    $this->reception = app(InviteStaff::class)->handle(new NewStaff('Aïcha Démo', 'accueil@example.test', Role::Reception, $this->branch->id));
    openDrawer($this->manager->id, $this->branch->id);
    openDrawer($this->reception->id, $this->branch->id);
    app(SetStationPin::class)->handle($this->manager, '2580');
    app(SetStationPin::class)->handle($this->reception, '1357');

    // Le Mensuel acheté le 18 nov. (30 jours, jusqu'au 17 déc.) ; aujourd'hui le 15 déc. : 3 jours restants.
    CarbonImmutable::setTestNow('2026-11-18 10:00:00');
    $this->first = changeSale($this, $this->monthly, '2026-11-18', $this->manager->id, pay: 17500);
    $this->old = Entitlement::query()->findOrFail($this->first->lines[0]->entitlement_id);
    CarbonImmutable::setTestNow('2026-12-15 10:00:00');
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
    RateLimiter::clear('identity:approval-pin:'.test()->manager->id);
});

function changeSale(object $test, object $offer, string $startsOn, ?int $by, bool $change = false, ?int $approvedBy = null, ?int $pay = null, int $discount = 0, ?string $reason = null): Sale
{
    $payments = $pay !== null ? [new PaymentInput(PaymentMethod::Cash, $pay)] : [];

    return app(RecordSale::class)->handle(new NewSale(
        $test->person->id,
        $test->branch->id,
        [new SaleLineInput($offer->public_id, CarbonImmutable::parse($startsOn), $change)],
        $payments,
        $discount,
        $reason,
        approvedBy: $approvedBy,
    ), $by);
}

describe('l\'abonnement remplacé', function (): void {
    it('compte les jours payés, restants (aujourd\'hui compris) et rendus en avoir', function (): void {
        $right = app(ChangeableRights::class)->for($this->person->id, $this->branch->id);

        expect($right)->not->toBeNull()
            ->and($right->id)->toBe($this->old->id)
            ->and($right->endsOn->toDateString())->toBe('2026-12-17')
            ->and($right->paidDays)->toBe(30)
            ->and($right->leftDays)->toBe(3)
            ->and($right->creditDays)->toBe(3)
            ->and($right->blocker)->toBeNull();
    });

    it('ne rend jamais en avoir les jours offerts : ils se consomment en dernier', function (): void {
        app(GiftDays::class)->handle($this->old, 2, GiftReason::Breakdown, 'Clim en panne', $this->manager->id);
        $right = app(ChangeableRights::class)->for($this->person->id, $this->branch->id);

        expect($right->endsOn->toDateString())->toBe('2026-12-19')
            ->and($right->paidDays)->toBe(30)
            ->and($right->leftDays)->toBe(5)
            ->and($right->bonusDays)->toBe(2)
            ->and($right->creditDays)->toBe(3);

        CarbonImmutable::setTestNow('2026-12-18 10:00:00');
        expect(app(ChangeableRights::class)->for($this->person->id, $this->branch->id)->creditDays)->toBe(0);
    });

    it('refuse un abonnement commencé aujourd\'hui, en pause, avec une demande en attente ou suivi d\'un autre', function (): void {
        $rights = app(ChangeableRights::class);
        $today = CarbonImmutable::parse('2026-12-15');

        $fresh = app(GrantEntitlement::class)->handle(new GrantInput($this->person->id, $this->quarter->public_id, $this->branch->id, $today));
        expect($rights->of($fresh->load(['pauses', 'gifts', 'closureRights']), $today)->blocker)->toBe(ChangeableRight::STARTED_TODAY);
        $fresh->forceFill(['cancelled_at' => now()])->save();

        app(PauseEntitlement::class)->handle($this->old, CarbonImmutable::parse('2026-12-16'), 7, by: $this->manager->id);
        expect($rights->for($this->person->id, $this->branch->id)->blocker)->toBe(ChangeableRight::PAUSED);
        $this->old->pauses()->delete();

        app(RequestPause::class)->handle($this->old->fresh(), CarbonImmutable::parse('2026-12-16'), 7);
        expect($rights->for($this->person->id, $this->branch->id)->blocker)->toBe(ChangeableRight::PENDING);
        DB::table('entitlement_pause_requests')->update(['withdrawn_at' => now()]);

        changeSale($this, $this->monthly, '2026-12-18', $this->manager->id, pay: 17500);
        expect($rights->for($this->person->id, $this->branch->id)->blocker)->toBe(ChangeableRight::SCHEDULED);
    });

    it('vérifie de nouveau sous verrou au moment d\'arrêter l\'abonnement', function (): void {
        app(PauseEntitlement::class)->handle($this->old, CarbonImmutable::parse('2026-12-16'), 7, by: $this->manager->id);

        expect(fn () => app(EndForPlanChange::class)->handle($this->old->id, 'VENTE', $this->manager->id))
            ->toThrow(EntitlementRefused::class, 'pause');
    });
});

describe('la vente', function (): void {
    it('arrête l\'abonnement hier et déduit l\'avoir : prix payé ÷ jours achetés × jours restants', function (): void {
        $sale = changeSale($this, $this->quarter, '2026-12-15', $this->manager->id, change: true, pay: 46250);

        expect($sale->total_minor)->toBe(46250)
            ->and($sale->subtotal_minor)->toBe(48000)
            ->and($sale->credit()->amountMinor)->toBe(1750)
            ->and($sale->planChange->entitlement_id)->toBe($this->old->id)
            ->and($sale->planChange->offer_name)->toBe('Mensuel · 1 mois')
            ->and($sale->planChange->paid_minor)->toBe(17500)
            ->and($sale->planChange->paid_days)->toBe(30)
            ->and($sale->planChange->credit_days)->toBe(3)
            ->and($sale->planChange->approved_by)->toBe($this->manager->id);

        $old = $this->old->fresh()->load('pauses');
        $new = Entitlement::query()->findOrFail($sale->lines[0]->entitlement_id);
        expect($old->endsOn()->toDateString())->toBe('2026-12-14')
            ->and($new->starts_on->toDateString())->toBe('2026-12-15')
            ->and($new->base_ends_on->toDateString())->toBe('2027-03-14');

        $event = EntitlementEvent::query()->where('entitlement_id', $old->id)->where('type', 'plan_changed')->firstOrFail();
        expect($event->data)->toMatchArray(['days' => -3, 'from' => '2026-12-17', 'to' => '2026-12-14', 'sale' => $sale->public_id, 'credit_days' => 3]);
    });

    it('prend le prix payé remise déduite, et le prix d\'une commande en ligne', function (): void {
        $this->first->forceFill(['discount_minor' => 1750, 'total_minor' => 15750])->save();
        $quote = app(PlanChanges::class)->quote($this->person->id, $this->branch->id, Money::of(48000, 'XOF'));
        expect($quote->paid->amountMinor)->toBe(15750)->and($quote->credit->amountMinor)->toBe(1575);

        // Vendu sur le site : la commande payée dit le prix.
        DB::table('sale_lines')->update(['entitlement_id' => null]);
        expect(app(PlanChanges::class)->quote($this->person->id, $this->branch->id, Money::of(48000, 'XOF'))->refusal)->toBe('unknown_price');
        SiteOrder::query()->create([
            'code' => 'WEB777', 'branch_id' => $this->branch->id, 'offer_public_id' => $this->monthly->public_id, 'offer_code' => $this->monthly->code,
            'offer_name' => 'Mensuel', 'amount' => Money::of(16000, 'XOF'), 'customer_name' => 'Koffi Démo',
            'customer_email' => 'koffi@example.test', 'customer_phone' => '+229 01 97 00 00 31', 'locale' => 'fr', 'paid_at' => now(),
            'entitlement_id' => $this->old->id,
        ]);
        $quote = app(PlanChanges::class)->quote($this->person->id, $this->branch->id, Money::of(48000, 'XOF'));
        expect($quote->paid->amountMinor)->toBe(16000)->and($quote->credit->amountMinor)->toBe(1600)->and($quote->allowed())->toBeTrue();
    });

    it('refuse une formule moins chère, une formule offerte, un carnet, un début différé', function (): void {
        expect(fn () => changeSale($this, $this->cheap, '2026-12-15', $this->manager->id, change: true, pay: 12000))
            ->toThrow(SaleRefused::class, 'plus chère que Mensuel · 1 mois')
            ->and(fn () => app(RecordSale::class)->handle(new NewSale($this->person->id, $this->branch->id, [new SaleLineInput($this->quarter->public_id, CarbonImmutable::parse('2026-12-15'), true)], [], discountReason: 'Fidélité', gift: true), $this->manager->id))
            ->toThrow(SaleRefused::class, 'offerte')
            ->and(fn () => changeSale($this, $this->pass, '2026-12-15', $this->manager->id, change: true, pay: 20000))
            ->toThrow(SaleRefused::class, 'Seul un abonnement')
            ->and(fn () => changeSale($this, $this->quarter, '2026-12-18', $this->manager->id, change: true, pay: 46250))
            ->toThrow(SaleRefused::class, 'commence aujourd');

        expect($this->old->fresh()->load('pauses')->endsOn()->toDateString())->toBe('2026-12-17')
            ->and(Sale::query()->count())->toBe(1);
    });

    it('à l\'accueil, demande l\'accord d\'un gérant', function (): void {
        app(BranchContext::class)->set($this->branch->id);
        expect(Gate::forUser($this->reception)->allows('sales.change_plan'))->toBeFalse()
            ->and(Gate::forUser($this->manager)->allows('sales.change_plan'))->toBeTrue()
            ->and(fn () => changeSale($this, $this->quarter, '2026-12-15', $this->reception->id, change: true, pay: 46250))
            ->toThrow(SaleRefused::class, 'Un gérant doit confirmer')
            ->and(fn () => changeSale($this, $this->quarter, '2026-12-15', $this->reception->id, change: true, approvedBy: $this->reception->id, pay: 46250))
            ->toThrow(SaleRefused::class, 'Un gérant doit confirmer');

        $sale = changeSale($this, $this->quarter, '2026-12-15', $this->reception->id, change: true, approvedBy: $this->manager->id, pay: 46250);
        expect($sale->planChange->approved_by)->toBe($this->manager->id)->and($sale->created_by)->toBe($this->reception->id);
    });

    it('au remboursement, rend ses jours à l\'ancien abonnement ; l\'ancienne vente se rembourse après', function (): void {
        $sale = changeSale($this, $this->quarter, '2026-12-15', $this->manager->id, change: true, pay: 46250);

        expect(fn () => app(RefundSale::class)->handle($this->first, PaymentMethod::Cash, 'Erreur de caisse'))
            ->toThrow(SaleRefused::class, 'CAL-000002');

        app(RefundSale::class)->handle($sale, PaymentMethod::Cash, 'Le client a changé d\'avis');
        $old = $this->old->fresh()->load('pauses');
        expect($old->endsOn()->toDateString())->toBe('2026-12-17')
            ->and(Entitlement::query()->findOrFail($sale->lines[0]->entitlement_id)->cancelled_at)->not->toBeNull()
            ->and(EntitlementEvent::query()->where('entitlement_id', $old->id)->where('type', 'plan_change_undone')->count())->toBe(1);

        app(RefundSale::class)->handle($this->first->fresh(), PaymentMethod::Cash, 'Erreur de caisse');
        expect($this->old->fresh()->cancelled_at)->not->toBeNull();
    });

    it('écrit le changement dans l\'historique du client et sur le reçu', function (): void {
        $sale = changeSale($this, $this->quarter, '2026-12-15', $this->reception->id, change: true, approvedBy: $this->manager->id, pay: 46250);

        $this->actingAs($this->manager)->get(route('clients.show', $this->person->public_id))->assertOk()
            ->assertSee('Changement de formule : Mensuel · 1 mois s\'arrête le 14 déc., 3 jours en avoir');
        $this->actingAs($this->reception)->get(route('sales.receipt', $sale->public_id))->assertOk()
            ->assertSee('Avoir : 3 jours non utilisés de Mensuel · 1 mois')
            ->assertSee(Money::of(1750, 'XOF')->format('fr'))
            ->assertSee('Changement de formule confirmé par Rachid Démo.');
        $this->actingAs($this->manager)->get(route('sales.show', $sale->public_id))->assertOk()
            ->assertSee('Avoir : 3 jours non utilisés de Mensuel · 1 mois')
            ->assertSee('Changement de formule confirmé par Rachid Démo.');
    });
});

describe('l\'accord du gérant avec son code', function (): void {
    it('liste les gérants qui ont un code, et vérifie le code', function (): void {
        $approvals = app(StaffApprovals::class);
        app(InviteStaff::class)->handle(new NewStaff('Sans Code Démo', 'sanscode@example.test', Role::Manager, $this->branch->id));

        expect($approvals->approvers($this->branch->id, 'sales.change_plan'))->toBe([$this->manager->id => 'Rachid Démo']);
        $approvals->approve($this->manager->id, '2580', $this->branch->id, 'sales.change_plan');

        expect(fn () => $approvals->approve($this->reception->id, '1357', $this->branch->id, 'sales.change_plan'))
            ->toThrow(StationRefused::class, 'ne peut pas confirmer')
            ->and(fn () => $approvals->approve($this->manager->id, '0000', $this->branch->id, 'sales.change_plan'))
            ->toThrow(StationRefused::class, 'Essais restants : 4');
    });

    it('bloque après cinq codes faux', function (): void {
        $approvals = app(StaffApprovals::class);
        foreach (range(1, 4) as $i) {
            try {
                $approvals->approve($this->manager->id, '0000', $this->branch->id, 'sales.change_plan');
            } catch (StationRefused) {
            }
        }

        expect(fn () => $approvals->approve($this->manager->id, '0000', $this->branch->id, 'sales.change_plan'))->toThrow(StationRefused::class, 'bloquées 5')
            ->and(fn () => $approvals->approve($this->manager->id, '2580', $this->branch->id, 'sales.change_plan'))->toThrow(StationRefused::class, 'bloquées');
    });
});

describe('la caisse', function (): void {
    it('à l\'accueil : avoir affiché, code du gérant, puis vente avec l\'avoir', function (): void {
        app(BranchContext::class)->set($this->branch->id);
        $avoir = Money::of(1750, 'XOF')->format('fr');

        $desk = Livewire::actingAs($this->reception)->test(SaleDesk::class, ['clientRef' => $this->person->code])
            ->call('pickOffer', $this->quarter->offer->public_id)
            ->assertSee('Changer de formule')
            ->assertSee('Commence aujourd\'hui · avoir de '.$avoir.' (3 jours)')
            ->call('startChange', 0)
            ->assertSee('Changement de formule : avoir de '.$avoir)
            ->assertSee('Mensuel · 1 mois est remplacé dès aujourd\'hui : ses 3 jours payés restants, aujourd\'hui compris, sont déduits du prix.')
            ->assertSee('Confirmation du gérant')
            ->assertSee('Rachid Démo')
            ->assertSee('Avoir : 3 jours non utilisés de Mensuel · 1 mois')
            ->assertSee('Encaisser '.Money::of(46250, 'XOF')->format('fr'));

        $desk->call('save')->assertSet('sold', '')->assertSee('Un gérant doit confirmer');
        $desk->set('approverId', (string) $this->manager->id)->set('approvalPin', '1111')->call('approveChange')
            ->assertSee('Code incorrect. Essais restants : 4.')
            ->set('approvalPin', '2580')->call('approveChange')
            ->assertSee('Confirmé par Rachid Démo')
            ->assertSet('error', '')
            ->assertDontSee('Un gérant doit confirmer');

        $desk->call('save')->assertSet('error', '')->assertSee('Changement de formule confirmé par Rachid Démo.');
        $sale = Sale::query()->with('planChange')->latest('id')->firstOrFail();
        expect($sale->total_minor)->toBe(46250)->and($sale->planChange->approved_by)->toBe($this->manager->id);
    });

    it('l\'accord se perd si la formule change', function (): void {
        app(BranchContext::class)->set($this->branch->id);
        $six = offerOnSale('Semestriel', OfferKind::Membership, [$this->branch->id => '90000'], 6, DurationUnit::Month);

        $desk = Livewire::actingAs($this->reception)->test(SaleDesk::class, ['clientRef' => $this->person->code])
            ->call('pickOffer', $this->quarter->offer->public_id)
            ->call('startChange', 0)
            ->set('approverId', (string) $this->manager->id)->set('approvalPin', '2580')->call('approveChange')
            ->assertSee('Confirmé par Rachid Démo')
            ->call('pickOffer', $six->offer->public_id);

        expect($desk->get('lines')[0]['change'])->toBeFalse()->and($desk->get('approvedBy'))->toBeNull();
    });

    it('au gérant : sans code ; la carte se grise vers une formule moins chère', function (): void {
        app(BranchContext::class)->set($this->branch->id);

        Livewire::actingAs($this->manager)->test(SaleDesk::class, ['clientRef' => $this->person->code])
            ->call('pickOffer', $this->cheap->offer->public_id)
            ->assertSee('Seulement vers une formule plus chère ('.Money::of(17500, 'XOF')->format('fr').' payé).')
            ->call('startChange', 0)
            ->assertSet('lines.0.change', false)
            ->call('pickOffer', $this->quarter->offer->public_id)
            ->call('startChange', 0)
            ->assertSet('lines.0.change', true)
            ->assertDontSee('Confirmation du gérant')
            ->call('save')
            ->assertSet('error', '');

        expect(Sale::query()->with('planChange')->latest('id')->firstOrFail()->planChange->approved_by)->toBe($this->manager->id);
    });
});
