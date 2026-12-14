<?php

declare(strict_types=1);

use App\Modules\Catalog\Actions\CreateOffer;
use App\Modules\Catalog\Actions\SetOfferPrice;
use App\Modules\Catalog\Data\OfferInput;
use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Clients\Models\Person;
use App\Modules\Entitlements\Actions\GrantEntitlement;
use App\Modules\Entitlements\Actions\PauseEntitlement;
use App\Modules\Entitlements\Data\GrantInput;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Support\Clients\AccessCheck;
use App\Support\Clients\AccessVerdict;
use App\Support\Clients\ClientAccess;
use Carbon\CarbonImmutable;

beforeEach(function (): void {
    useLicence(['max_branches' => 2]);
    app()->setLocale('fr');
    // Jeudi 10 décembre 2026 à Porto-Novo.
    CarbonImmutable::setTestNow('2026-12-10 10:00:00');
    $this->branch = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'))->id;
    $this->other = app(CreateBranch::class)->handle(new NewBranch('FID', 'Club Démo Fidjrossè', 'Africa/Porto-Novo'))->id;
    $this->monthly = app(CreateOffer::class)->handle(new OfferInput('MENSUEL', ['fr' => 'Mensuel'], OfferKind::Membership, 1, DurationUnit::Month));
    $this->pass = app(CreateOffer::class)->handle(new OfferInput('PASS', ['fr' => 'Pass toutes salles'], OfferKind::Membership, 1, DurationUnit::Month, allBranchesAccess: true));
    // Le mensuel se vend dans les deux clubs ; le pass seulement à Fidjrossè.
    app(SetOfferPrice::class)->handle($this->monthly, $this->branch, '15000');
    app(SetOfferPrice::class)->handle($this->monthly, $this->other, '12000');
    app(SetOfferPrice::class)->handle($this->pass, $this->other, '25000');
});

afterEach(fn () => CarbonImmutable::setTestNow());

function accessPerson(string $firstName, string $phone): Person
{
    return app(RegisterClient::class)->handle(new ClientInput($firstName, 'Démo', $phone));
}

function accessRight(Person $person, string $start, int $branchId, ?string $offer = null): Entitlement
{
    return app(GrantEntitlement::class)->handle(new GrantInput($person->id, $offer ?? test()->monthly->public_id, $branchId, CarbonImmutable::parse($start)));
}

function accessCheck(Person $person, ?int $branchId): ?AccessCheck
{
    return app(ClientAccess::class)->for([$person->id], $branchId)[$person->id] ?? null;
}

it('laisse entrer un abonné actif, avec les jours restants et l\'offre à renouveler', function (): void {
    $awa = accessPerson('Awa', '+229 01 97 00 00 01');
    accessRight($awa, '2026-11-14', $this->branch); // finit le 13 décembre

    $check = accessCheck($awa, $this->branch);

    expect($check?->verdict)->toBe(AccessVerdict::Allowed)
        ->and($check?->offerName)->toBe('Mensuel')
        ->and($check?->endsOn?->toDateString())->toBe('2026-12-13')
        ->and($check?->daysLeft)->toBe(3)
        ->and($check?->renewOfferCode)->toBe('MENSUEL')
        ->and($check?->renewPrice?->amountMinor)->toBe(15000)
        // Renouveler à Fidjrossè se fait au prix de Fidjrossè.
        ->and(accessCheck($awa, $this->other)?->renewPrice?->amountMinor)->toBe(12000);
});

it('dit pourquoi refuser : en pause, abonné ailleurs, pas commencé, expiré', function (): void {
    $sika = accessPerson('Sika', '+229 01 97 00 00 02');
    $kofi = accessPerson('Kofi', '+229 01 97 00 00 03');
    $yao = accessPerson('Yao', '+229 01 97 00 00 04');
    $ema = accessPerson('Ema', '+229 01 97 00 00 05');
    app(PauseEntitlement::class)->handle(accessRight($sika, '2026-11-20', $this->branch), CarbonImmutable::parse('2026-12-10'), 7);
    accessRight($kofi, '2026-12-01', $this->other);
    accessRight($yao, '2026-12-20', $this->branch);
    accessRight($ema, '2026-10-01', $this->branch); // fini le 31 octobre

    $paused = accessCheck($sika, $this->branch);
    $elsewhere = accessCheck($kofi, $this->branch);
    $scheduled = accessCheck($yao, $this->branch);
    $expired = accessCheck($ema, $this->branch);

    expect($paused?->verdict)->toBe(AccessVerdict::Paused)
        ->and($paused?->pausedUntil?->toDateString())->toBe('2026-12-16')
        ->and($elsewhere?->verdict)->toBe(AccessVerdict::Elsewhere)
        ->and($elsewhere?->elsewhere)->toBe('Club Démo Fidjrossè')
        // Il peut se réabonner ici au mensuel de Calavi.
        ->and($elsewhere?->renewOfferCode)->toBe('MENSUEL')
        ->and($scheduled?->verdict)->toBe(AccessVerdict::Scheduled)
        ->and($scheduled?->startsOn?->toDateString())->toBe('2026-12-20')
        ->and($expired?->verdict)->toBe(AccessVerdict::Expired)
        ->and($expired?->daysAgo)->toBe(40)
        ->and(app(ClientAccess::class)->for([accessPerson('Noé', '+229 01 97 00 00 06')->id], $this->branch))->toBe([]);
});

it('compte un abonnement fini ailleurs comme expiré, et un pass toutes salles partout', function (): void {
    $awa = accessPerson('Awa', '+229 01 97 00 00 01');
    $bio = accessPerson('Bio', '+229 01 97 00 00 02');
    accessRight($awa, '2026-10-01', $this->other);
    accessRight($bio, '2026-12-01', $this->other, $this->pass->public_id);

    $expired = accessCheck($awa, $this->branch);
    $pass = accessCheck($bio, $this->branch);

    expect($expired?->verdict)->toBe(AccessVerdict::Expired)
        ->and($expired?->endsOn?->toDateString())->toBe('2026-10-31')
        ->and($pass?->verdict)->toBe(AccessVerdict::Allowed)
        ->and($pass?->offerName)->toBe('Pass toutes salles')
        // Le pass ne se vend pas à Calavi : rien à renouveler ici.
        ->and($pass?->renewOfferCode)->toBeNull()
        ->and(accessCheck($bio, $this->other)?->renewOfferCode)->toBe('PASS');
});
