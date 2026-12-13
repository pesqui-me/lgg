<?php

declare(strict_types=1);

use App\Modules\Catalog\Actions\CreateOffer;
use App\Modules\Catalog\Actions\SetOfferPrice;
use App\Modules\Catalog\Data\OfferInput;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Clients\Actions\MergeClients;
use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Clients\Queries\ClientFigures;
use App\Modules\Identity\Actions\DeclareStation;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Actions\SwitchBranch;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Http\Middleware\SetBranchContext;
use App\Modules\Identity\Http\StationSession;
use App\Modules\Identity\Models\Staff;
use App\Modules\Identity\Queries\StationDevices;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Sales\Actions\RecordSale;
use App\Modules\Sales\Actions\RefundSale;
use App\Modules\Sales\Data\NewSale;
use App\Modules\Sales\Data\PaymentInput;
use App\Modules\Sales\Data\SaleLineInput;
use App\Modules\Sales\Enums\PaymentMethod;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Queries\SalesToday;
use App\Modules\Shell\Data\FigureView;
use App\Modules\Shell\Enums\Period;
use App\Modules\Shell\Queries\DayPoint;
use App\Modules\Shell\Queries\HomeFigures;
use App\Modules\Shell\Queries\HomeKindResolver;
use App\Modules\Shell\Queries\HomeTodos;
use App\Modules\Site\Models\SiteOrder;
use App\Support\Branches\BranchContext;
use App\Support\Home\HomeKind;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;

beforeEach(function (): void {
    $this->withoutVite();
    Mail::fake();
    useLicence(['max_branches' => 2]);
    app()->setLocale('fr');
    // Jeudi 10 décembre 2026, 11 h à Porto-Novo.
    CarbonImmutable::setTestNow('2026-12-10 10:00:00');
    $create = app(CreateBranch::class);
    $this->branchA = $create->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'))->id;
    $this->branchB = $create->handle(new NewBranch('FID', 'Club Démo Fidjrossè', 'Africa/Porto-Novo'))->id;
    $this->single = app(CreateOffer::class)->handle(new OfferInput('SEANCE', ['fr' => 'Séance'], OfferKind::Single, isPublic: false));
    app(SetOfferPrice::class)->handle($this->single, $this->branchA, '2000');
    app(SetOfferPrice::class)->handle($this->single, $this->branchB, '3000');
    $this->owner = homeMember(Role::Owner, null, 'proprio@example.test', 'Serge Démo');
    $this->manager = homeMember(Role::Manager, $this->branchA, 'gerant@example.test', 'Rachid Démo');
    $this->reception = homeMember(Role::Reception, $this->branchA, 'accueil@example.test', 'Aïcha Démo');
    $this->client = app(RegisterClient::class)->handle(new ClientInput('Awa', 'Démo', '+229 01 97 00 00 01', homeBranchId: $this->branchA));
});

afterEach(fn () => CarbonImmutable::setTestNow());

function homeMember(Role $role, ?int $branchId, string $email, string $name): Staff
{
    return app(InviteStaff::class)->handle(new NewStaff($name, $email, $role, $branchId));
}

/** Une séance vendue au moment donné (UTC), encaissée en espèces. */
function homeSale(object $test, string $at, int $branchId, ?Staff $by = null): Sale
{
    CarbonImmutable::setTestNow($at);
    $price = $branchId === $test->branchA ? 2000 : 3000;

    return app(RecordSale::class)->handle(new NewSale(
        $test->client->id,
        $branchId,
        [new SaleLineInput($test->single->public_id, CarbonImmutable::parse($at)->startOfDay())],
        [new PaymentInput(PaymentMethod::Cash, $price)],
    ), $by?->id);
}

/**
 * Deux jeudis passés avec des ventes, deux sans, puis la matinée d'aujourd'hui ; il est 11 h 30.
 */
function homeHistory(object $test): void
{
    homeSale($test, '2026-12-03 08:00:00', $test->branchA); // jeudi dernier, 9 h
    homeSale($test, '2026-12-03 15:00:00', $test->branchA); // plus tard que maintenant : hors comparaison
    homeSale($test, '2026-11-26 09:00:00', $test->branchA);
    homeSale($test, '2026-12-10 08:00:00', $test->branchA, $test->reception);
    homeSale($test, '2026-12-10 09:00:00', $test->branchA, $test->manager);
    CarbonImmutable::setTestNow('2026-12-10 10:30:00');
}

function homeOrder(object $test, int $branchId): SiteOrder
{
    return SiteOrder::query()->create([
        'code' => 'ABC234', 'branch_id' => $branchId, 'offer_public_id' => $test->single->public_id, 'offer_code' => 'SEANCE',
        'offer_name' => 'Séance', 'amount' => Money::of(2000, 'XOF'), 'customer_name' => 'Kossi Exemple Démo',
        'customer_email' => 'kossi@example.test', 'customer_phone' => '+229 01 66 00 00 09', 'locale' => 'fr', 'paid_at' => now(),
    ]);
}

/**
 * @param  list<int>  $branchIds
 * @return array<string, FigureView>
 */
function homeFigures(array $branchIds, Period $period): array
{
    $figures = [];
    foreach (app(HomeFigures::class)->for($branchIds, $period) as $figure) {
        $figures[$figure->figure->key] = $figure;
    }

    return $figures;
}

describe('accueil selon la personne', function (): void {
    it('choisit le comptoir, le gérant ou le propriétaire selon le rôle, la succursale et le poste', function (): void {
        $resolver = app(HomeKindResolver::class);
        $context = app(BranchContext::class);

        $this->actingAs($this->reception);
        $context->set($this->branchA);
        expect($resolver->current())->toBe(HomeKind::Desk)
            ->and($resolver->canSeeAllBranches())->toBeFalse();

        $this->actingAs($this->manager);
        expect($resolver->current())->toBe(HomeKind::Manager)
            ->and($resolver->canSeeAllBranches())->toBeFalse();

        $this->actingAs($this->owner);
        $context->set(null);
        expect($resolver->current())->toBe(HomeKind::Owner)
            ->and($resolver->canSeeAllBranches())->toBeTrue();

        // Le propriétaire qui regarde un club voit la journée de ce club, comme le gérant.
        $context->set($this->branchA);
        expect($resolver->current())->toBe(HomeKind::Manager);

        // Sur un poste partagé, tout le monde a l'accueil du comptoir.
        StationSession::start(app(DeclareStation::class)->handle($this->owner, $this->branchA, 'Accueil')->station->id);
        expect($resolver->current())->toBe(HomeKind::Desk)
            ->and($resolver->canSeeAllBranches())->toBeFalse();
    });

    it('ouvre l\'accueil du comptoir avec ma journée et les dernières ventes', function (): void {
        homeSale($this, '2026-12-10 08:00:00', $this->branchA, $this->reception);
        CarbonImmutable::setTestNow('2026-12-10 10:30:00');

        $this->actingAs($this->reception)->get('/admin')->assertOk()
            ->assertSee('Bonjour Aïcha')
            ->assertSee(__('shell::shell.home.new_sale'))
            ->assertSee(__('shell::shell.home.search_placeholder'))
            ->assertSee(__('shell::shell.home.todo.title'))
            ->assertSee(__('sales::sales.home.my_day'))
            ->assertSee(__('sales::sales.home.recent_title'))
            ->assertSee('CAL-000001')
            ->assertSee(__('entitlements::entitlements.home.renewals_title'))
            ->assertDontSee(__('shell::shell.home.point.title'))
            ->assertDontSee(__('shell::shell.home.branches.title'));
    });

    it('ouvre l\'accueil du gérant avec la journée comparée, l\'encaissé par heure et le point du jour', function (): void {
        homeHistory($this);

        $this->actingAs($this->manager)->get('/admin')->assertOk()
            ->assertSee('Bonjour Rachid')
            ->assertSee(__('shell::shell.home.day.title', ['branch' => 'Club Démo Calavi']))
            ->assertSee(__('sales::sales.home.hourly_title'))
            ->assertSee(__('notifications::notifications.home.decide_title'))
            ->assertSee(__('shell::shell.home.point.title'))
            ->assertSee('+100', false)
            ->assertDontSee(__('sales::sales.home.my_day'))
            ->assertDontSee(__('shell::shell.home.branches.title'));
    });

    it('ouvre l\'accueil du propriétaire sur tous ses clubs, puis sur un club et retour', function (): void {
        homeSale($this, '2026-12-10 08:00:00', $this->branchA);
        homeSale($this, '2026-12-10 09:00:00', $this->branchB);
        CarbonImmutable::setTestNow('2026-12-10 10:30:00');

        $this->actingAs($this->owner)->get('/admin')->assertOk()
            ->assertSee('Bonjour Serge')
            ->assertSee(__('shell::shell.home.branches.title'))
            ->assertSee(__('shell::shell.home.branches.open', ['branch' => 'Club Démo Calavi']))
            ->assertSee(__('shell::shell.home.branches.open', ['branch' => 'Club Démo Fidjrossè']))
            ->assertSee(Money::of(5000, 'XOF')->format('fr'))
            ->assertDontSee(__('shell::shell.home.search_placeholder'))
            ->assertDontSee('name="branch" value=""', false);

        $this->actingAs($this->owner)->get('/admin?periode=mois')->assertOk()
            ->assertSee(__('shell::shell.home.branches.versus.mois'));

        $this->actingAs($this->owner)->post(route('branch.switch'), ['branch' => (string) $this->branchB])
            ->assertRedirect(route('admin.home'));

        $this->actingAs($this->owner)->get('/admin')->assertOk()
            ->assertSee(__('shell::shell.home.day.title', ['branch' => 'Club Démo Fidjrossè']))
            ->assertSee('name="branch" value=""', false);

        $this->actingAs($this->owner)->post(route('branch.switch'), ['branch' => ''])
            ->assertRedirect(route('admin.home'))
            ->assertSessionHas(SetBranchContext::SESSION_KEY, SetBranchContext::ALL);
    });
});

describe('chiffres des accueils', function (): void {
    it('compare la journée au même jour des semaines passées, à la même heure', function (): void {
        homeHistory($this);

        $figures = homeFigures([$this->branchA], Period::Day);

        expect(array_keys($figures))->toBe(['sales.cashed', 'sales.count', 'clients.new', 'entitlements.members'])
            ->and($figures['sales.cashed']->figure->value)->toBe(4000)
            ->and($figures['sales.cashed']->value)->toBe(Money::of(4000, 'XOF')->format('fr'))
            ->and($figures['sales.cashed']->usual)->toBe(2000) // 2 jeudis actifs sur 4, la vente de 16 h ne compte pas
            ->and($figures['sales.cashed']->delta)->toBe(100)
            ->and($figures['sales.count']->figure->value)->toBe(2)
            ->and($figures['sales.count']->usual)->toBe(1)
            ->and($figures['clients.new']->figure->value)->toBe(1)
            ->and($figures['clients.new']->usual)->toBe(0)
            ->and($figures['clients.new']->delta)->toBeNull()
            // Une séance à l'unité ne fait pas un abonné, et le nombre d'abonnés ne se compare pas.
            ->and($figures['entitlements.members']->figure->value)->toBe(0)
            ->and($figures['entitlements.members']->usual)->toBeNull();
    });

    it('compare le mois au mois passé, au même moment', function (): void {
        homeSale($this, '2026-11-05 08:00:00', $this->branchA);
        homeSale($this, '2026-11-20 08:00:00', $this->branchA); // après le même moment du mois passé
        homeSale($this, '2026-12-02 08:00:00', $this->branchA);
        CarbonImmutable::setTestNow('2026-12-10 10:30:00');

        $figures = homeFigures([$this->branchA], Period::Month);

        expect($figures['sales.cashed']->figure->value)->toBe(2000)
            ->and($figures['sales.cashed']->usual)->toBe(2000)
            ->and($figures['sales.cashed']->delta)->toBe(0);
    });

    it('additionne les succursales, retire les remboursements et ne compare pas sans historique', function (): void {
        homeSale($this, '2026-12-10 08:00:00', $this->branchA);
        $refunded = homeSale($this, '2026-12-10 08:30:00', $this->branchA);
        homeSale($this, '2026-12-10 09:00:00', $this->branchB);
        app(RefundSale::class)->handle($refunded, PaymentMethod::Cash, 'Erreur de saisie');
        CarbonImmutable::setTestNow('2026-12-10 10:30:00');

        $all = homeFigures([$this->branchA, $this->branchB], Period::Day);
        $calavi = homeFigures([$this->branchA], Period::Day);

        expect($all['sales.cashed']->figure->value)->toBe(5000)
            ->and($all['sales.count']->figure->value)->toBe(2)
            ->and($all['sales.cashed']->usual)->toBeNull()
            ->and($all['sales.cashed']->delta)->toBeNull()
            ->and($calavi['sales.cashed']->figure->value)->toBe(2000);
    });

    it('donne ma journée de caisse et l\'encaissé par heure face au jour habituel', function (): void {
        homeHistory($this);
        $today = app(SalesToday::class);

        $mine = $today->mine($this->reception->id, $this->branchA);
        $hourly = $today->hourly($this->branchA);

        expect($mine['sales'])->toBe(1)
            ->and($mine['cashed']->amountMinor)->toBe(2000)
            ->and($hourly['now'])->toBe(11)
            ->and($hourly['today'][9])->toBe(2000)
            ->and($hourly['today'][10])->toBe(2000)
            ->and($hourly['today'][11])->toBe(0)
            // Moyenne des 2 jeudis qui ont eu des ventes, sur la journée entière.
            ->and($hourly['usual'])->not->toBeNull()
            ->and($hourly['usual'][9] ?? null)->toBe(1000)
            ->and($hourly['usual'][10] ?? null)->toBe(1000)
            ->and($hourly['usual'][16] ?? null)->toBe(1000);
    });

    it('compte les nouveaux clients de la succursale, sans les fiches fusionnées', function (): void {
        $twin = app(RegisterClient::class)->handle(new ClientInput('Awa', 'Démo Bis', '+229 01 97 00 00 02', homeBranchId: $this->branchA));
        app(RegisterClient::class)->handle(new ClientInput('Kossi', 'Démo', '+229 01 97 00 00 03', homeBranchId: $this->branchB));
        app(RegisterClient::class)->handle(new ClientInput('Ama', 'Démo', '+229 01 97 00 00 04', homeBranchId: $this->branchA));
        app(MergeClients::class)->handle($this->client, $twin);

        $figures = app(ClientFigures::class)->figures($this->branchA, CarbonImmutable::parse('2026-12-10 00:00'), CarbonImmutable::parse('2026-12-10 12:00'));

        expect($figures)->toHaveCount(1)
            ->and($figures[0]->key)->toBe('clients.new')
            ->and($figures[0]->value)->toBe(2);
    });
});

describe('choses à faire et point du jour', function (): void {
    it('ne montre une chose à faire qu\'à qui peut la traiter, dans sa succursale', function (): void {
        $order = homeOrder($this, $this->branchA);
        $coach = homeMember(Role::Coach, $this->branchA, 'coach@example.test', 'Koffi Démo');
        app(BranchContext::class)->set($this->branchA);

        $this->actingAs($this->reception);
        $todos = app(HomeTodos::class)->for($this->branchA);
        expect(array_map(fn ($t): string => $t->key, $todos))->toBe(['site.orders'])
            ->and($todos[0]->count)->toBe(1)
            ->and(app(HomeTodos::class)->for($this->branchB))->toBe([]);

        $this->actingAs($coach);
        expect(app(HomeTodos::class)->for($this->branchA))->toBe([]);

        // Une commande activée à l'accueil n'est plus à faire.
        $order->forceFill(['handled_at' => now()])->save();
        $this->actingAs($this->reception);
        expect(app(HomeTodos::class)->for($this->branchA))->toBe([]);
    });

    it('prépare le point du jour à coller dans WhatsApp', function (): void {
        homeHistory($this);
        homeOrder($this, $this->branchA);
        $this->actingAs($this->manager);
        app(BranchContext::class)->set($this->branchA);

        $text = app(DayPoint::class)->text($this->branchA);

        expect($text)->toStartWith('*'.__('shell::shell.home.point.heading', ['branch' => 'Club Démo Calavi']).'*')
            ->toContain('jeudi 10 décembre, 11 h 30')
            ->toContain(__('shell::shell.home.point.line', ['label' => __('sales::sales.home.figure_cashed'), 'value' => Money::of(4000, 'XOF')->format('fr')])
                .' ('.__('shell::shell.home.point.usual', ['value' => Money::of(2000, 'XOF')->format('fr')]).')')
            ->toContain(__('shell::shell.home.point.todo')."\n• ".trans_choice('site::site.desk.todo_orders', 1, ['count' => 1]));
    });
});

describe('changement de succursale', function (): void {
    it('reste dans les succursales que la personne voit', function (): void {
        $switch = app(SwitchBranch::class);

        expect($switch->handle($this->manager, $this->branchB))->toBeFalse()
            ->and($switch->handle($this->manager, null))->toBeFalse()
            ->and($switch->handle($this->manager, $this->branchA))->toBeTrue()
            ->and(session(SetBranchContext::SESSION_KEY))->toBe($this->branchA)
            ->and($switch->handle($this->owner, 999))->toBeFalse()
            ->and($switch->handle($this->owner, $this->branchB))->toBeTrue()
            ->and(session(SetBranchContext::SESSION_KEY))->toBe($this->branchB)
            ->and($switch->handle($this->owner, null))->toBeTrue()
            ->and(session(SetBranchContext::SESSION_KEY))->toBe(SetBranchContext::ALL);
    });

    it('refuse de changer de succursale depuis un poste partagé', function (): void {
        $declared = app(DeclareStation::class)->handle($this->owner, $this->branchA, 'Accueil');

        $this->actingAs($this->manager)
            ->withSession(['identity.station' => $declared->station->id, 'identity.station_seen' => now()->getTimestamp()])
            ->withCookie(StationDevices::COOKIE, $declared->token)
            ->post(route('branch.switch'), ['branch' => (string) $this->branchA])
            ->assertForbidden();
    });
});
