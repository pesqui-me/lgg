<?php

declare(strict_types=1);

use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Clients\Data\ListStatus;
use App\Modules\Entitlements\Actions\GrantEntitlement;
use App\Modules\Entitlements\Actions\PauseEntitlement;
use App\Modules\Entitlements\Actions\ResumeEntitlement;
use App\Modules\Entitlements\Actions\ShiftFollowing;
use App\Modules\Entitlements\Actions\StartEntitlementToday;
use App\Modules\Entitlements\Data\GrantInput;
use App\Modules\Entitlements\Enums\EntitlementSource;
use App\Modules\Entitlements\Enums\EntitlementStatus;
use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Entitlements\Journal\EntitlementJournal;
use App\Modules\Entitlements\Livewire\ClientEntitlements;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Models\EntitlementEvent;
use App\Modules\Entitlements\Queries\AccessChecks;
use App\Modules\Entitlements\Queries\ClientTimeline;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Actions\UpdateSetting;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Organization\Enums\SettingScope;
use App\Support\Branches\BranchContext;
use App\Support\Clients\ClientSegment;
use App\Support\Clients\ClientSegments;
use App\Support\Offers\HolderStanding;
use App\Support\Offers\OfferHolders;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    useLicence(['max_branches' => 2]);
    CarbonImmutable::setTestNow('2026-12-15 10:00:00');
    $this->branch = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'));
    $this->monthly = offerOnSale('Mensuel', OfferKind::Membership, [$this->branch->id => '15000'], 1, DurationUnit::Month);
    $this->quarter = offerOnSale('Trimestriel', OfferKind::Membership, [$this->branch->id => '42000'], 3, DurationUnit::Month);
    $this->pass = offerOnSale('Carnet', OfferKind::Pass, [$this->branch->id => '20000'], 3, DurationUnit::Month, 10);
    $this->person = app(RegisterClient::class)->handle(new ClientInput('Koffi', 'Démo', '+229 01 97 00 00 02'));
    $this->reception = app(InviteStaff::class)->handle(new NewStaff('Accueil Démo', 'accueil@example.test', Role::Reception, $this->branch->id));
});

afterEach(fn () => CarbonImmutable::setTestNow());

function chainGrant(object $test, object $offer, string $start, EntitlementSource $source = EntitlementSource::Desk): Entitlement
{
    return app(GrantEntitlement::class)->handle(new GrantInput($test->person->id, $offer->public_id, $test->branch->id, CarbonImmutable::parse($start), $source));
}

/** Mensuel du 18 nov. au 17 déc., puis Trimestriel déjà payé du 18 déc. au 17 mars. */
function chainKoffi(object $test): array
{
    $month = chainGrant($test, $test->monthly, '2026-11-18');
    $quarter = chainGrant($test, $test->quarter, '2026-12-18');

    return [$month, $quarter];
}

function chainDates(Entitlement $e): string
{
    $e->refresh()->unsetRelation('pauses');

    return $e->starts_on->toDateString().'→'.$e->endsOn()?->toDateString();
}

it('dit ce que le client a déjà payé : périodes fusionnées, jours perdus et trou avant un début', function (): void {
    [$month, $quarter] = chainKoffi($this);
    $standing = app(OfferHolders::class)->standing($this->person->id, '2026-12-15');

    expect($standing->coverage)->toBe([['2026-11-18', '2027-03-17']])
        ->and($standing->coveredUntil)->toBe('2027-03-17')
        ->and($standing->lastOffer)->toBe('Trimestriel · 3 mois')
        ->and($standing->nextStart('2026-12-15'))->toBe('2027-03-18')
        ->and($standing->overlapFrom('2027-03-15'))->toBe(3)
        ->and($standing->overlapFrom('2027-03-18'))->toBe(0)
        ->and($standing->gapBefore('2027-03-25', '2026-12-15'))->toBe(['2027-03-18', '2027-03-24'])
        ->and($standing->gapBefore('2027-03-18', '2026-12-15'))->toBeNull();

    $empty = new HolderStanding;
    expect($empty->nextStart('2026-12-15'))->toBeNull()
        ->and($empty->gapBefore('2026-12-20', '2026-12-15'))->toBe(['2026-12-15', '2026-12-19']);
});

it('décale tout seul les abonnements déjà payés quand celui en cours est mis en pause', function (): void {
    [$month, $quarter] = chainKoffi($this);

    app(PauseEntitlement::class)->handle($month->load('pauses'), CarbonImmutable::parse('2026-12-15'), 10, 'Voyage', $this->reception->id);

    expect(chainDates($month))->toBe('2026-11-18→2026-12-27')
        ->and(chainDates($quarter))->toBe('2026-12-28→2027-03-27');
    $event = EntitlementEvent::query()->where('entitlement_id', $quarter->id)->where('type', 'shifted')->firstOrFail();
    expect($event->data)->toMatchArray(['from' => '2026-12-18', 'to' => '2026-12-28', 'days' => 10])
        ->and($event->created_by)->toBe($this->reception->id);

    // Retour anticipé le 20 : seuls 5 jours de pause comptent, le trimestre avance d'autant.
    CarbonImmutable::setTestNow('2026-12-20 09:00:00');
    app(ResumeEntitlement::class)->handle($month->refresh()->load('pauses'));
    expect(chainDates($month))->toBe('2026-11-18→2026-12-22')
        ->and(chainDates($quarter))->toBe('2026-12-23→2027-03-22');
});

it('décale toute la chaîne, pauses comprises, mais jamais un abonnement déjà commencé', function (): void {
    [$month, $quarter] = chainKoffi($this);
    $third = chainGrant($this, $this->monthly, '2027-03-18');
    // Une pause déjà prévue dans le trimestre bouge avec lui.
    app(PauseEntitlement::class)->handle($quarter->load('pauses'), CarbonImmutable::parse('2027-01-04'), 7);
    expect(chainDates($quarter))->toBe('2026-12-18→2027-03-24')
        ->and(chainDates($third))->toBe('2027-03-25→2027-04-24');

    app(PauseEntitlement::class)->handle($month->refresh()->load('pauses'), CarbonImmutable::parse('2026-12-16'), 7);

    expect(chainDates($quarter))->toBe('2026-12-25→2027-03-31')
        ->and($quarter->pauses()->first()?->starts_on->toDateString())->toBe('2027-01-11')
        ->and(chainDates($third))->toBe('2027-04-01→2027-05-01');

    // Un abonnement qui a déjà commencé ne bouge pas.
    $moved = app(ShiftFollowing::class)->handle($third, CarbonImmutable::parse('2027-03-31'));
    expect($moved)->toBe(0);
});

it('ne décale pas un abonnement qui ne suit pas directement, ni un abonnement annulé', function (): void {
    $month = chainGrant($this, $this->monthly, '2026-11-18');
    $later = chainGrant($this, $this->monthly, '2026-12-20');
    $cancelled = chainGrant($this, $this->monthly, '2026-12-18');
    $cancelled->forceFill(['cancelled_at' => now(), 'cancel_reason' => 'Remboursé'])->save();

    app(PauseEntitlement::class)->handle($month->load('pauses'), CarbonImmutable::parse('2026-12-15'), 7);

    expect(chainDates($later))->toBe('2026-12-20→2027-01-19')
        ->and(chainDates($cancelled))->toBe('2026-12-18→2027-01-17');
});

it('fait commencer une prévente aujourd\'hui, la fin avance d\'autant', function (): void {
    $presale = chainGrant($this, $this->monthly, '2026-12-20');
    $next = chainGrant($this, $this->quarter, '2027-01-20');

    app(StartEntitlementToday::class)->handle($presale, by: $this->reception->id);

    expect(chainDates($presale))->toBe('2026-12-15→2027-01-14')
        ->and($presale->statusOn(CarbonImmutable::parse('2026-12-15')))->toBe(EntitlementStatus::Active)
        ->and(chainDates($next))->toBe('2027-01-15→2027-04-14')
        ->and(EntitlementEvent::query()->where('entitlement_id', $presale->id)->where('type', 'started_early')->value('data'))
        ->toMatchArray(['from' => '2026-12-20', 'to' => '2026-12-15', 'lost' => 0]);

    expect(fn () => app(StartEntitlementToday::class)->handle($presale->refresh()))
        ->toThrow(EntitlementRefused::class, 'Seul un abonnement à venir peut commencer plus tôt.');
});

it('demande de confirmer avant de faire commencer une prévente qui ferait perdre des jours', function (): void {
    [$month, $quarter] = chainKoffi($this);
    $action = app(StartEntitlementToday::class);

    expect($action->lostDays($quarter))->toBe(3)
        ->and(fn () => $action->handle($quarter))->toThrow(EntitlementRefused::class, 'Des jours déjà payés seraient perdus (3) : confirmez d\'abord.');

    $action->handle($quarter, loseDays: true);
    expect(chainDates($quarter))->toBe('2026-12-15→2027-03-14')
        ->and(EntitlementEvent::query()->where('entitlement_id', $quarter->id)->where('type', 'started_early')->value('data'))->toMatchArray(['lost' => 3]);
});

it('vend une prévente au plus tard à J+30, réglable, sauf à la suite de ce qui est payé ou en reprise', function (): void {
    expect(fn () => chainGrant($this, $this->monthly, '2027-01-15'))
        ->toThrow(EntitlementRefused::class, 'Trop loin : une prévente commence au plus tard le 14 janvier 2027 (30 jours)');
    expect(chainGrant($this, $this->monthly, '2027-01-14')->starts_on->toDateString())->toBe('2027-01-14');

    // À la suite de ce qui est déjà payé, même au-delà de la fenêtre.
    $after = chainGrant($this, $this->quarter, '2027-02-14');
    expect($after->starts_on->toDateString())->toBe('2027-02-14');

    // Une reprise d'un ancien système garde ses dates.
    expect(chainGrant($this, $this->monthly, '2027-09-01', EntitlementSource::Import)->starts_on->toDateString())->toBe('2027-09-01');

    app(UpdateSetting::class)->handle('entitlements.presale_max_days', 7, SettingScope::Branch, $this->branch->id);
    $other = app(RegisterClient::class)->handle(new ClientInput('Ama', 'Démo', '+229 01 97 00 00 03'));
    expect(fn () => app(GrantEntitlement::class)->handle(new GrantInput($other->id, $this->monthly->public_id, $this->branch->id, CarbonImmutable::parse('2026-12-23'))))
        ->toThrow(EntitlementRefused::class, '22 décembre 2026 (7 jours)');
});

it('dit « puis Trimestriel, déjà payé » au lieu de « finit bientôt » quand la suite est payée', function (): void {
    [$month, $quarter] = chainKoffi($this);
    $check = app(AccessChecks::class)->for([$this->person->id], $this->branch->id)[$this->person->id];

    expect($check->offerName)->toBe('Mensuel · 1 mois')
        ->and($check->daysLeft)->toBe(2)
        ->and($check->thenOffer)->toBe('Trimestriel · 3 mois')
        ->and($check->thenUntil?->toDateString())->toBe('2027-03-17');
    // Sur la fiche et dans la liste : pas de « finit bientôt » ni de « Renouveler ».
    $line = ListStatus::of($check);
    expect($line->tone)->toBe('success')
        ->and($line->renew)->toBeFalse()
        ->and($line->detail)->toBe('Puis Trimestriel · 3 mois jusqu\'au 17 mars, déjà payé');
    // Ni dans « Expirent sous 7 jours » de la liste des clients.
    expect(app(ClientSegments::class)->people($this->branch->id)[ClientSegment::Ending->value] ?? [])->not->toContain($this->person->id);

    $quarter->forceFill(['cancelled_at' => now(), 'cancel_reason' => 'Remboursé'])->save();
    $check = app(AccessChecks::class)->for([$this->person->id], $this->branch->id)[$this->person->id];
    expect($check->thenOffer)->toBeNull()->and($check->thenUntil)->toBeNull();
});

it('garde « puis Trimestriel, déjà payé » pendant une pause, la date suit le décalage', function (): void {
    [$month, $quarter] = chainKoffi($this);
    app(PauseEntitlement::class)->handle($month->load('pauses'), CarbonImmutable::parse('2026-12-15'), 7, null, $this->reception->id);

    $check = app(AccessChecks::class)->for([$this->person->id], $this->branch->id)[$this->person->id];
    expect($check->thenOffer)->toBe('Trimestriel · 3 mois')
        ->and($check->thenUntil?->toDateString())->toBe('2027-03-24');
    $line = ListStatus::of($check);
    expect($line->label)->toBe('En pause · 21 déc.')
        ->and($line->detail)->toBe('Puis Trimestriel · 3 mois jusqu\'au 24 mars, déjà payé');
});

it('pose les abonnements sur une frise de mois, avec les pauses, et met les chevauchements sur deux lignes', function (): void {
    [$month, $quarter] = chainKoffi($this);
    app(PauseEntitlement::class)->handle($quarter->load('pauses'), CarbonImmutable::parse('2027-01-04'), 7);
    $overlap = chainGrant($this, $this->monthly, '2026-12-10');
    chainGrant($this, $this->pass, '2026-12-01');

    $rights = Entitlement::query()->with('pauses')->where('person_id', $this->person->id)->get();
    $frise = app(ClientTimeline::class)->for($rights, fn (int $id): CarbonImmutable => CarbonImmutable::parse('2026-12-15'), 'fr');

    expect($frise)->not->toBeNull()
        ->and(array_column($frise['months'], 'label'))->toBe(['nov. 2026', 'déc.', 'janv. 2027', 'févr.', 'mars'])
        ->and($frise['current'])->toBe($month->public_id)
        ->and(count($frise['lanes']))->toBe(2)
        ->and(array_column($frise['lanes'][0], 'state'))->toBe(['current', 'next'])
        ->and(array_column($frise['lanes'][1], 'id'))->toBe([$overlap->public_id])
        ->and($frise['lanes'][0][1]['pauses'])->toHaveCount(1)
        ->and(array_map(fn (Entitlement $e): string => $e->offer_name, $frise['passes']))->toBe(['Carnet · 10 séances']);
});

it('montre la frise sur la fiche et laisse l\'accueil faire commencer une prévente aujourd\'hui', function (): void {
    [$month, $quarter] = chainKoffi($this);
    app(BranchContext::class)->set($this->branch->id);

    Livewire::actingAs($this->reception)->test(ClientEntitlements::class, ['personId' => $this->person->id])
        ->assertSee(['Abonnements', 'En cours', 'Déjà payé, à venir', 'Auj. 15 déc.'])
        ->assertSee('Mensuel · 1 mois, du 18 nov. 2026 au 17 déc. 2026, en cours')
        ->assertSee('Trimestriel · 3 mois, du 18 déc. 2026 au 17 mars 2027, déjà payé, à venir')
        ->assertSee(['3 jours restants, aujourd\'hui compris', 'ensuite Trimestriel · 3 mois, déjà payé'])
        ->call('open', $month->public_id, 'pause')
        ->assertSee(['Ce qui change', "Reprise le mar.\u{00A0}29\u{00A0}déc.", "Mensuel · 1 mois finit le jeu.\u{00A0}31\u{00A0}déc. au lieu du 17\u{00A0}déc.", "Trimestriel · 3 mois, déjà payé, est décalé d'autant : 1\u{00A0}janv. → 31\u{00A0}mars"])
        ->call('select', $quarter->public_id)
        ->assertSee('Commence le ven. 18 déc., dans 3 jours')
        ->call('startToday', $quarter->public_id)
        ->assertSee('Commencer aujourd\'hui ferait perdre 3 jours déjà payés de l\'abonnement en cours.')
        ->call('startToday', $quarter->public_id, true)
        ->assertSet('error', '')
        ->assertDispatched('client-entitlements-changed');

    expect(chainDates($quarter))->toBe('2026-12-15→2027-03-14');
});

it('propose d\'annuler une pause prévue plutôt que de « reprendre »', function (): void {
    [$month, $quarter] = chainKoffi($this);
    app(PauseEntitlement::class)->handle($quarter->load('pauses'), CarbonImmutable::parse('2026-12-22'), 14);
    app(BranchContext::class)->set($this->branch->id);

    Livewire::actingAs($this->reception)->test(ClientEntitlements::class, ['personId' => $this->person->id])
        ->call('select', $quarter->public_id)
        ->assertSee('Annuler la pause prévue')
        ->assertDontSee('Reprendre maintenant')
        ->call('resume', $quarter->public_id)
        ->assertDispatched('client-entitlements-changed');

    expect(chainDates($quarter))->toBe('2026-12-18→2027-03-17');
});

it('raconte le décalage et le début avancé dans l\'historique du client', function (): void {
    [$month, $quarter] = chainKoffi($this);
    app(PauseEntitlement::class)->handle($month->load('pauses'), CarbonImmutable::parse('2026-12-15'), 10);
    $presale = chainGrant($this, $this->pass, '2026-12-20');
    app(StartEntitlementToday::class)->handle($presale);

    $texts = array_map(fn ($entry): string => $entry->text, app(EntitlementJournal::class)->entries($this->person->id, 10));
    expect($texts)->toContain('Trimestriel · 3 mois décalé au 28 déc., à la suite de Mensuel · 1 mois')
        ->toContain('Carnet · 10 séances commencé plus tôt (prévu le 20 déc.)');
});
