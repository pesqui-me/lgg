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
use App\Support\Clients\ClientSegments;
use Carbon\CarbonImmutable;

beforeEach(function (): void {
    useLicence(['max_branches' => 2]);
    app()->setLocale('fr');
    // Jeudi 10 décembre 2026 à Porto-Novo.
    CarbonImmutable::setTestNow('2026-12-10 10:00:00');
    $this->branch = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'))->id;
    $this->other = app(CreateBranch::class)->handle(new NewBranch('FID', 'Club Démo Fidjrossè', 'Africa/Porto-Novo'))->id;
    $this->monthly = app(CreateOffer::class)->handle(new OfferInput('MENSUEL', ['fr' => 'Mensuel'], OfferKind::Membership, 1, DurationUnit::Month));
    $this->single = app(CreateOffer::class)->handle(new OfferInput('SEANCE', ['fr' => 'Séance'], OfferKind::Single));
    app(SetOfferPrice::class)->handle($this->monthly, $this->branch, '15000');
    app(SetOfferPrice::class)->handle($this->single, $this->branch, '2000');
});

afterEach(fn () => CarbonImmutable::setTestNow());

function segmentPerson(string $firstName, int $n): Person
{
    return app(RegisterClient::class)->handle(new ClientInput($firstName, 'Démo', '+229 01 97 00 00 '.str_pad((string) $n, 2, '0', STR_PAD_LEFT)));
}

function segmentRight(Person $person, string $start, ?int $branchId = null, ?string $offer = null): Entitlement
{
    return app(GrantEntitlement::class)->handle(new GrantInput($person->id, $offer ?? test()->monthly->public_id, $branchId ?? test()->branch, CarbonImmutable::parse($start)));
}

it('range les clients par groupe, les plus urgents d\'abord', function (): void {
    $awa = segmentPerson('Awa', 1);     // finit le 13 décembre : 3 jours
    $bio = segmentPerson('Bio', 2);     // finit le 31 décembre
    $ama = segmentPerson('Ama', 3);     // finit le 11 décembre : 1 jour
    $sika = segmentPerson('Sika', 4);   // en pause
    $ema = segmentPerson('Ema', 5);     // fini le 24 novembre : 16 jours
    $yao = segmentPerson('Yao', 6);     // fini le 4 décembre : 6 jours
    $old = segmentPerson('Noé', 7);     // fini le 31 août : trop ancien pour relancer
    $once = segmentPerson('Uno', 8);    // une séance à l'unité ne compte pas
    segmentRight($awa, '2026-11-14');
    segmentRight($bio, '2026-12-01');
    segmentRight($ama, '2026-11-12');
    app(PauseEntitlement::class)->handle(segmentRight($sika, '2026-11-20'), CarbonImmutable::parse('2026-12-10'), 7);
    segmentRight($ema, '2026-10-25');
    segmentRight($yao, '2026-11-05');
    segmentRight($old, '2026-08-01');
    segmentRight($once, '2026-12-10', offer: $this->single->public_id);

    $segments = app(ClientSegments::class)->people($this->branch);

    expect($segments['active'])->toEqualCanonicalizing([$awa->id, $bio->id, $ama->id])
        ->and($segments['ending'])->toBe([$ama->id, $awa->id])
        ->and($segments['paused'])->toBe([$sika->id])
        ->and($segments['lapsed'])->toBe([$yao->id, $ema->id]);
});

it('regarde la succursale : un abonné d\'un autre club n\'est actif que dans la vue d\'ensemble', function (): void {
    $kofi = segmentPerson('Kofi', 1);
    app(SetOfferPrice::class)->handle($this->monthly, $this->other, '12000');
    segmentRight($kofi, '2026-12-01', $this->other);

    expect(app(ClientSegments::class)->people($this->branch)['active'])->toBe([])
        ->and(app(ClientSegments::class)->people(null)['active'])->toBe([$kofi->id])
        ->and(app(ClientSegments::class)->people($this->other)['active'])->toBe([$kofi->id]);
});
