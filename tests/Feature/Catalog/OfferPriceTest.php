<?php

declare(strict_types=1);

use App\Modules\Catalog\Actions\ArchiveOffer;
use App\Modules\Catalog\Actions\CancelPriceSchedule;
use App\Modules\Catalog\Actions\ChangeOfferPrices;
use App\Modules\Catalog\Actions\CreateOffer;
use App\Modules\Catalog\Actions\PublishOffer;
use App\Modules\Catalog\Actions\RestoreOffer;
use App\Modules\Catalog\Actions\SetOfferPrice;
use App\Modules\Catalog\Actions\UpdateOffer;
use App\Modules\Catalog\Contracts\Offers;
use App\Modules\Catalog\Data\DurationInput;
use App\Modules\Catalog\Data\OfferInput;
use App\Modules\Catalog\Data\OfferSummary;
use App\Modules\Catalog\Data\PriceChangeInput;
use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferEventKind;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Catalog\Enums\OfferStatus;
use App\Modules\Catalog\Events\OfferPriceChanged;
use App\Modules\Catalog\Exceptions\InvalidOffer;
use App\Modules\Catalog\Models\Offer;
use App\Modules\Catalog\Models\OfferDuration;
use App\Modules\Catalog\Models\OfferEvent;
use App\Modules\Catalog\Models\OfferPrice;
use App\Modules\Entitlements\Events\EntitlementGranted;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Sales\Livewire\SaleDesk;
use App\Support\Branches\BranchContext;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

beforeEach(function (): void {
    Mail::fake();
    useLicence(['max_branches' => 2]);
    CarbonImmutable::setTestNow('2026-12-10 10:00:00');
    $this->branchA = app(CreateBranch::class)->handle(new NewBranch('A', 'Club Démo A', 'Africa/Porto-Novo'))->id;
    $this->branchB = app(CreateBranch::class)->handle(new NewBranch('B', 'Club Démo B', 'Africa/Porto-Novo'))->id;
});

afterEach(fn () => CarbonImmutable::setTestNow());

/** « Illimité » : 1 mois à 15 000 F dans A et B, 3 mois à 40 500 F dans A. */
function scheduleOffer(object $test, OfferStatus $status = OfferStatus::OnSale): Offer
{
    return app(CreateOffer::class)->handle(new OfferInput(['fr' => 'Illimité', 'en' => 'Unlimited'], OfferKind::Membership, [
        new DurationInput(1, DurationUnit::Month, prices: [$test->branchA => '15000', $test->branchB => '15000']),
        new DurationInput(3, DurationUnit::Month, prices: [$test->branchA => '40500']),
    ], status: $status));
}

function scheduleDuration(Offer $offer, int $months): OfferDuration
{
    return $offer->durations()->where('duration_value', $months)->firstOrFail();
}

function scheduleSummary(OfferDuration $duration, int $branchId): OfferSummary
{
    $summary = app(Offers::class)->find($duration->public_id, $branchId, 'fr');
    expect($summary)->not->toBeNull();

    return $summary;
}

function scheduleRow(OfferDuration $duration, int $branchId): OfferPrice
{
    return OfferPrice::query()->withoutGlobalScope('branch')->where('offer_duration_id', $duration->id)->where('branch_id', $branchId)->sole();
}

it('programme un nouveau prix : la caisse l\'annonce, puis l\'applique le jour venu dans le fuseau du club', function (): void {
    $offer = scheduleOffer($this);
    $one = scheduleDuration($offer, 1);
    $three = scheduleDuration($offer, 3);

    $lines = app(ChangeOfferPrices::class)->handle($offer, new PriceChangeInput([$this->branchA], [$one->public_id => '18000', $three->public_id => '45000'], '2027-01-01'), 7);

    expect($lines)->toHaveCount(2);
    $today = scheduleSummary($one, $this->branchA);
    expect($today->price->amountMinor)->toBe(15000)
        ->and($today->nextPrice?->amountMinor)->toBe(18000)
        ->and($today->nextFrom)->toBe('2027-01-01')
        ->and(scheduleSummary($one, $this->branchB)->nextPrice)->toBeNull();

    // 23 h 30 à Porto-Novo : encore le 31 décembre.
    CarbonImmutable::setTestNow('2026-12-31 22:30:00');
    expect(scheduleSummary($one, $this->branchA)->price->amountMinor)->toBe(15000);

    // 0 h 30 le 1er janvier à Porto-Novo, sans tâche planifiée.
    CarbonImmutable::setTestNow('2026-12-31 23:30:00');
    $then = scheduleSummary($one, $this->branchA);
    expect($then->price->amountMinor)->toBe(18000)
        ->and($then->nextPrice)->toBeNull()
        ->and(scheduleSummary($three, $this->branchA)->price->amountMinor)->toBe(45000)
        ->and(scheduleSummary($one, $this->branchB)->price->amountMinor)->toBe(15000);

    $event = OfferEvent::query()->where('kind', OfferEventKind::PriceScheduled)->sole();
    expect($event->data['from'] ?? null)->toBe('2027-01-01')
        ->and($event->data['lines'] ?? [])->toHaveCount(2)
        ->and($event->staff_id)->toBe(7);
});

it('change un prix tout de suite et remplace le changement programmé', function (): void {
    Event::fake([OfferPriceChanged::class]);
    $offer = scheduleOffer($this);
    $one = scheduleDuration($offer, 1);
    app(ChangeOfferPrices::class)->handle($offer, new PriceChangeInput([$this->branchA], [$one->public_id => '18000'], '2027-01-01'));

    app(ChangeOfferPrices::class)->handle($offer, new PriceChangeInput([$this->branchA, $this->branchB], [$one->public_id => '16000'], null), 7);

    foreach ([$this->branchA, $this->branchB] as $branchId) {
        $row = scheduleRow($one, $branchId);
        expect($row->price->amountMinor)->toBe(16000)
            ->and($row->next_amount_minor)->toBeNull()
            ->and($row->next_from)->toBeNull();
    }
    Event::assertDispatched(OfferPriceChanged::class, fn (OfferPriceChanged $e): bool => $e->branchId === $this->branchA && $e->previousMinor === 15000 && $e->amountMinor === 16000);
    expect(OfferEvent::query()->where('kind', OfferEventKind::PriceChanged)->sole()->data['lines'] ?? [])->toHaveCount(2);
});

it('refuse un changement de prix incomplet, hors délai ou sans effet', function (): void {
    $offer = scheduleOffer($this);
    $one = scheduleDuration($offer, 1)->public_id;
    $change = fn (array $branches, array $prices, ?string $from = null): Closure => fn () => app(ChangeOfferPrices::class)->handle($offer, new PriceChangeInput($branches, $prices, $from));

    expect($change([], [$one => '18000']))->toThrow(InvalidOffer::class, 'au moins une succursale')
        ->and($change([$this->branchA], [$one => '18000'], '2026-12-10'))->toThrow(InvalidOffer::class, 'à partir de demain')
        ->and($change([$this->branchA], [$one => '18000'], '2028-01-10'))->toThrow(InvalidOffer::class, 'douze prochains mois')
        ->and($change([$this->branchA], [$one => '18000'], 'demain'))->toThrow(InvalidOffer::class, 'date valable')
        ->and($change([$this->branchA], [$one => '']))->toThrow(InvalidOffer::class, 'chaque durée')
        ->and($change([$this->branchA], [$one => 'abc']))->toThrow(InvalidOffer::class, 'pas un prix valable')
        ->and($change([$this->branchA], ['inconnue' => '1000']))->toThrow(InvalidOffer::class, 'n\'existe plus')
        ->and($change([$this->branchA], [$one => '15000']))->toThrow(InvalidOffer::class, 'Aucun prix ne change')
        ->and($change([$this->branchA], [$one => '15000'], '2027-01-01'))->toThrow(InvalidOffer::class, 'Aucun prix ne change');

    expect(OfferEvent::query()->whereIn('kind', [OfferEventKind::PriceChanged, OfferEventKind::PriceScheduled])->count())->toBe(0);
});

it('annule un changement programmé et le note une seule fois', function (): void {
    $offer = scheduleOffer($this);
    $one = scheduleDuration($offer, 1);
    app(ChangeOfferPrices::class)->handle($offer, new PriceChangeInput([$this->branchA, $this->branchB], [$one->public_id => '18000'], '2027-01-01'));

    expect(app(CancelPriceSchedule::class)->handle($offer, 7))->toBe(2)
        ->and(OfferPrice::query()->withoutGlobalScope('branch')->whereNotNull('next_from')->count())->toBe(0)
        ->and(app(CancelPriceSchedule::class)->handle($offer, 7))->toBe(0);

    $event = OfferEvent::query()->where('kind', OfferEventKind::ScheduleCancelled)->sole();
    expect($event->data['from'] ?? null)->toBe('2027-01-01');
});

it('range un prix programmé passé avant la modification suivante', function (): void {
    Event::fake([OfferPriceChanged::class]);
    $offer = scheduleOffer($this);
    $one = scheduleDuration($offer, 1);
    app(ChangeOfferPrices::class)->handle($offer, new PriceChangeInput([$this->branchA], [$one->public_id => '18000'], '2027-01-01'));

    CarbonImmutable::setTestNow('2027-01-05 10:00:00');
    app(SetOfferPrice::class)->handle($one, $this->branchA, '19000');

    $row = scheduleRow($one, $this->branchA);
    expect($row->price->amountMinor)->toBe(19000)->and($row->next_from)->toBeNull();
    Event::assertDispatched(OfferPriceChanged::class, fn (OfferPriceChanged $e): bool => $e->previousMinor === 18000 && $e->amountMinor === 19000);
});

it('retrace la vie de l\'offre dans son historique', function (): void {
    $offer = scheduleOffer($this, OfferStatus::Draft);
    app(PublishOffer::class)->handle($offer, 7);
    $one = scheduleDuration($offer, 1);
    $three = scheduleDuration($offer, 3);

    app(UpdateOffer::class)->handle($offer->refresh(), new OfferInput(['fr' => 'Illimité Plus', 'en' => 'Unlimited'], OfferKind::Membership, [
        new DurationInput(1, DurationUnit::Month, prices: [$this->branchA => '16000', $this->branchB => '15000'], publicId: $one->public_id),
        new DurationInput(3, DurationUnit::Month, prices: [$this->branchA => '40500'], publicId: $three->public_id),
    ]), 7);
    event(new EntitlementGranted(1, 1, $this->branchA, $one->public_id, $one->code));
    app(ArchiveOffer::class)->handle($offer->refresh(), 7);
    app(RestoreOffer::class)->handle(Offer::onlyTrashed()->firstOrFail(), 7);

    $events = OfferEvent::query()->where('offer_id', $offer->id)->orderBy('id')->get();
    expect($events->pluck('kind')->all())->toBe([
        OfferEventKind::Created,
        OfferEventKind::Published,
        OfferEventKind::Updated,
        OfferEventKind::CodeLocked,
        OfferEventKind::Archived,
        OfferEventKind::Restored,
    ]);
    $updated = $events->firstWhere('kind', OfferEventKind::Updated);
    expect($updated?->data['name'] ?? null)->toBe(['Illimité', 'Illimité Plus'])
        ->and($updated?->data['prices'] ?? [])->toHaveCount(1)
        ->and($events->firstWhere('kind', OfferEventKind::Created)?->data['status'] ?? null)->toBe('draft');

    // Archiver ou remettre deux fois ne note rien de plus.
    app(RestoreOffer::class)->handle($offer->refresh(), 7);
    expect(OfferEvent::query()->where('offer_id', $offer->id)->count())->toBe(6);
});

it('annonce le prix à venir à la caisse et sur le site', function (): void {
    $this->withoutVite();
    $offer = scheduleOffer($this);
    $one = scheduleDuration($offer, 1);
    app(ChangeOfferPrices::class)->handle($offer, new PriceChangeInput([$this->branchA], [$one->public_id => '18000'], '2027-01-01'));
    $next = Money::of(18000, 'XOF')->format('fr');

    $cashier = app(InviteStaff::class)->handle(new NewStaff('Caisse Démo', 'caisse@example.test', Role::Cashier, $this->branchA));
    app(BranchContext::class)->set($this->branchA);
    Livewire::actingAs($cashier)->test(SaleDesk::class)
        ->assertSee($next.' dès le 1 janv.');

    // La carte de l'offre l'annonce, sa page le détaille avec le prix à garder.
    $this->get('/clubs/a?lang=fr')->assertOk()->assertSee('Nouveaux prix dès le 1 janvier 2027');
    $this->get(route('site.purchase', ['club' => 'a', 'offer' => $one->public_id]).'?lang=fr')->assertOk()
        ->assertSee('Nouveau prix le 1 janvier 2027 : '.$next.'. Achetez avant pour garder');
    $this->get('/clubs/b?lang=fr')->assertOk()->assertDontSee('Nouveaux prix');
});
