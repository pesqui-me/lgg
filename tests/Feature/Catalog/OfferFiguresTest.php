<?php

declare(strict_types=1);

use App\Modules\Catalog\Actions\CreateOffer;
use App\Modules\Catalog\Data\DurationInput;
use App\Modules\Catalog\Data\OfferInput;
use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Catalog\Models\Offer;
use App\Modules\Catalog\Models\OfferDuration;
use App\Modules\Catalog\Queries\OfferFigures;
use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Entitlements\Actions\GrantEntitlement;
use App\Modules\Entitlements\Data\GrantInput;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Sales\Actions\RecordSale;
use App\Modules\Sales\Actions\RefundSale;
use App\Modules\Sales\Data\NewSale;
use App\Modules\Sales\Data\PaymentInput;
use App\Modules\Sales\Data\SaleLineInput;
use App\Modules\Sales\Enums\PaymentMethod;
use App\Modules\Site\Models\SiteOrder;
use App\Support\Money\Money;
use App\Support\Offers\OfferHolders;
use Carbon\CarbonImmutable;

beforeEach(function (): void {
    useLicence(['max_branches' => 2]);
    CarbonImmutable::setTestNow('2026-12-10 10:00:00');
    $this->cal = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'))->id;
    $this->fid = app(CreateBranch::class)->handle(new NewBranch('FID', 'Club Démo Fidjrossè', 'Africa/Porto-Novo'))->id;
    $this->offer = app(CreateOffer::class)->handle(new OfferInput(['fr' => 'Illimité'], OfferKind::Membership, [
        new DurationInput(1, DurationUnit::Month, prices: [$this->cal => '15000', $this->fid => '12000']),
        new DurationInput(3, DurationUnit::Month, prices: [$this->cal => '40000']),
    ]));
    $this->month = $this->offer->durations()->where('duration_value', 1)->firstOrFail();
    $this->quarter = $this->offer->durations()->where('duration_value', 3)->firstOrFail();
    $this->people = [];
    foreach (range(1, 8) as $n) {
        $this->people[$n] = app(RegisterClient::class)->handle(new ClientInput('Client'.$n, 'Démo', sprintf('+229 01 97 00 00 %02d', $n)))->id;
    }
});

afterEach(fn () => CarbonImmutable::setTestNow());

function figuresGrant(object $test, int $person, OfferDuration $duration, int $branchId, string $startsOn): void
{
    app(GrantEntitlement::class)->handle(new GrantInput($test->people[$person], $duration->public_id, $branchId, CarbonImmutable::parse($startsOn)));
}

/** @return list<string> */
function figuresCodes(Offer $offer): array
{
    return $offer->durations()->pluck('code')->all();
}

it('compte les clients actifs, les nouveaux du mois et la part de renouvellement', function (): void {
    figuresGrant($this, 1, $this->month, $this->cal, '2026-12-01');
    figuresGrant($this, 2, $this->month, $this->fid, '2026-11-20');
    // Cinq formules finies le 14 octobre ; trois clients ont repris trois mois le lendemain.
    foreach ([3, 4, 5, 6, 7] as $n) {
        figuresGrant($this, $n, $this->month, $this->cal, '2026-09-15');
    }
    foreach ([3, 4, 5] as $n) {
        figuresGrant($this, $n, $this->quarter, $this->cal, '2026-10-15');
    }
    // Une autre offre ne compte pas.
    $other = offerOnSale('Mensuel', OfferKind::Membership, [$this->cal => '10000'], 1, DurationUnit::Month);
    figuresGrant($this, 8, $other, $this->cal, '2026-12-05');

    $holders = app(OfferHolders::class);
    $all = $holders->usage(['illimite' => figuresCodes($this->offer)])['illimite'];
    expect($all->active)->toBe(5)
        ->and($all->newThisMonth)->toBe(1)
        ->and($all->renewRate)->toBe(60);

    $fid = $holders->usage(['illimite' => figuresCodes($this->offer)], [$this->fid])['illimite'];
    expect($fid->active)->toBe(1)->and($fid->newThisMonth)->toBe(0)->and($fid->renewRate)->toBeNull();

    expect($holders->endingBetween(figuresCodes($this->offer), '2027-01-01', '2027-01-31'))->toBe(3)
        ->and($holders->endingBetween(figuresCodes($this->offer), '2027-01-01', '2027-01-31', [$this->fid]))->toBe(0)
        ->and($holders->endingBetween([], '2027-01-01', '2027-01-31'))->toBe(0);
});

it('additionne les ventes de 30 jours, caisse et site, remise déduite et remboursements exclus', function (): void {
    $sell = fn (int $person, array $durations, int $paid, int $discount = 0, ?string $reason = null) => app(RecordSale::class)->handle(new NewSale(
        $this->people[$person],
        $this->cal,
        array_map(fn (OfferDuration $d): SaleLineInput => new SaleLineInput($d->public_id, CarbonImmutable::parse('2026-12-10')), $durations),
        [new PaymentInput(PaymentMethod::Cash, $paid)],
        $discount,
        $reason,
    ));
    $sell(1, [$this->month], 12000, 3000, 'Fidélité');
    $sell(2, [$this->month, $this->quarter], 55000);
    app(RefundSale::class)->handle($sell(3, [$this->month], 15000), PaymentMethod::Cash, 'Déménagement du client');

    $order = fn (string $code, ?CarbonImmutable $paidAt) => SiteOrder::query()->create([
        'code' => $code, 'branch_id' => $this->fid, 'offer_public_id' => $this->month->public_id, 'offer_code' => $this->month->code,
        'offer_name' => 'Illimité · 1 mois', 'amount' => Money::of(12000, 'XOF'), 'customer_name' => 'Kossi Exemple Démo',
        'customer_email' => 'kossi@example.test', 'customer_phone' => '+229 01 66 00 00 09', 'locale' => 'fr', 'paid_at' => $paidAt,
    ]);
    $order('WEB234', now());
    $order('WEB235', null);
    $order('WEB236', now()->subDays(40));

    $figures = app(OfferFigures::class)->handle([$this->offer->id => $this->offer->public_id])[$this->offer->public_id];
    expect($figures['sales']->count)->toBe(4)
        ->and($figures['sales']->amountMinor)->toBe(79000)
        ->and($figures['sales']->byBranch)->toBe([$this->cal => 67000, $this->fid => 12000])
        ->and($figures['amount']->amountMinor)->toBe(79000)
        ->and($figures['amount']->currency->code)->toBe('XOF')
        ->and($figures['usage']->active)->toBe(2);

    $fid = app(OfferFigures::class)->handle([$this->offer->id => $this->offer->public_id], [$this->fid])[$this->offer->public_id];
    expect($fid['sales']->count)->toBe(1)->and($fid['sales']->amountMinor)->toBe(12000);
});
