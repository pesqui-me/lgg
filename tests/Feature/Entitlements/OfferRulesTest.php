<?php

declare(strict_types=1);

use App\Modules\Catalog\Actions\CreateOffer;
use App\Modules\Catalog\Data\DurationInput;
use App\Modules\Catalog\Data\OfferInput;
use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Catalog\Models\Offer;
use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Entitlements\Actions\CancelEntitlement;
use App\Modules\Entitlements\Actions\GrantEntitlement;
use App\Modules\Entitlements\Actions\PauseEntitlement;
use App\Modules\Entitlements\Data\GrantInput;
use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Sales\Actions\RecordSale;
use App\Modules\Sales\Data\NewSale;
use App\Modules\Sales\Data\PaymentInput;
use App\Modules\Sales\Data\SaleLineInput;
use App\Modules\Sales\Enums\PaymentMethod;
use App\Modules\Sales\Exceptions\SaleRefused;
use Carbon\CarbonImmutable;

// Les règles d'une offre suivent le droit d'accès vendu : découverte une seule fois, pause
// permise ou non, code figé à la première vente.

beforeEach(function (): void {
    useLicence(['max_branches' => 2]);
    CarbonImmutable::setTestNow('2026-12-10 10:00:00');
    $this->branch = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'))->id;
    $this->trial = offerOnSale('Semaine découverte', OfferKind::Trial, [$this->branch => '0'], 1, DurationUnit::Week);
    $this->monthly = offerOnSale('Mensuel', OfferKind::Membership, [$this->branch => '15000'], 1, DurationUnit::Month);
    $this->awa = app(RegisterClient::class)->handle(new ClientInput('Awa', 'Démo', '+229 01 97 00 00 01'));
    $this->bio = app(RegisterClient::class)->handle(new ClientInput('Bio', 'Démo', '+229 01 97 00 00 02'));
});

afterEach(fn () => CarbonImmutable::setTestNow());

function rulesGrant(object $test, int $personId, string $publicId, string $start = '2026-12-10'): Entitlement
{
    return app(GrantEntitlement::class)->handle(new GrantInput($personId, $publicId, $test->branch, CarbonImmutable::parse($start)));
}

it('vend une découverte une seule fois par personne', function (): void {
    $first = rulesGrant($this, $this->awa->id, $this->trial->public_id);
    expect($first->base_ends_on?->toDateString())->toBe('2026-12-16')
        ->and($first->offer_name)->toBe('Semaine découverte');

    expect(fn () => rulesGrant($this, $this->awa->id, $this->trial->public_id, '2027-02-01'))
        ->toThrow(EntitlementRefused::class, 'déjà utilisée le 10 décembre 2026');
});

it('réserve la découverte aux nouveaux clients, sans compter un droit annulé', function (): void {
    $monthly = rulesGrant($this, $this->bio->id, $this->monthly->public_id);
    expect(fn () => rulesGrant($this, $this->bio->id, $this->trial->public_id))
        ->toThrow(EntitlementRefused::class, 'réservée aux nouveaux clients');

    app(CancelEntitlement::class)->handle($monthly, 'Vente remboursée au client');
    expect(rulesGrant($this, $this->bio->id, $this->trial->public_id)->offer_code)->toBe('SEMAINE-DECOUVERTE');
});

it('annule la vente entière à la caisse si la découverte est refusée, avec la raison', function (): void {
    rulesGrant($this, $this->bio->id, $this->monthly->public_id);
    $sale = fn () => app(RecordSale::class)->handle(new NewSale(
        $this->bio->id,
        $this->branch,
        [new SaleLineInput($this->monthly->public_id, CarbonImmutable::parse('2027-01-10')), new SaleLineInput($this->trial->public_id, CarbonImmutable::parse('2026-12-10'))],
        [new PaymentInput(PaymentMethod::Cash, 15000)],
    ));

    expect($sale)->toThrow(SaleRefused::class, 'réservée aux nouveaux clients')
        ->and(Entitlement::query()->withoutGlobalScope('branch')->count())->toBe(1);
});

it('garde la règle de pause de l\'offre vendue', function (): void {
    $strict = app(CreateOffer::class)->handle(new OfferInput(['fr' => 'Mensuel sans pause'], OfferKind::Membership, [new DurationInput(1, DurationUnit::Month, prices: [$this->branch => '12000'])], allowPause: false));
    $strictRight = rulesGrant($this, $this->awa->id, $strict->durations()->firstOrFail()->public_id);
    $right = rulesGrant($this, $this->bio->id, $this->monthly->public_id);

    expect($strictRight->pausable)->toBeFalse()
        ->and($strictRight->isPausable())->toBeFalse()
        ->and($right->pausable)->toBeTrue()
        ->and(fn () => app(PauseEntitlement::class)->handle($strictRight, CarbonImmutable::parse('2026-12-15'), 10))
        ->toThrow(EntitlementRefused::class, 'ne peut pas être mis en pause');

    app(PauseEntitlement::class)->handle($right, CarbonImmutable::parse('2026-12-15'), 10);
    // Un droit vendu avant la règle par offre suit l'ancienne règle : un abonnement se met en pause.
    $right->forceFill(['pausable' => null])->save();
    expect($right->refresh()->isPausable())->toBeTrue();
});

it('fige le code d\'une offre à sa première vente', function (): void {
    $offer = Offer::query()->where('code', 'MENSUEL')->firstOrFail();
    expect($offer->code_locked_at)->toBeNull();

    rulesGrant($this, $this->awa->id, $this->monthly->public_id);

    expect($offer->refresh()->code_locked_at)->not->toBeNull()
        ->and(Offer::query()->where('code', 'SEMAINE-DECOUVERTE')->value('code_locked_at'))->toBeNull();
});
