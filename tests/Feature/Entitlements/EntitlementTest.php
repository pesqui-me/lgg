<?php

declare(strict_types=1);

use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Clients\Actions\MergeClients;
use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Entitlements\Actions\CancelEntitlement;
use App\Modules\Entitlements\Actions\ComputeBaseEnd;
use App\Modules\Entitlements\Actions\GrantEntitlement;
use App\Modules\Entitlements\Actions\PauseEntitlement;
use App\Modules\Entitlements\Actions\ResumeEntitlement;
use App\Modules\Entitlements\Data\GrantInput;
use App\Modules\Entitlements\Enums\EntitlementStatus;
use App\Modules\Entitlements\Enums\PauseReason;
use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Entitlements\Livewire\ClientEntitlements;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Models\EntitlementEvent;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Support\Branches\BranchContext;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    useLicence(['max_branches' => 2]);
    CarbonImmutable::setTestNow('2026-12-10 10:00:00');
    $this->branch = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'));
    $this->other = app(CreateBranch::class)->handle(new NewBranch('FID', 'Club Démo Fidjrossè', 'Africa/Porto-Novo'));
    $this->monthly = offerOnSale('Mensuel', OfferKind::Membership, [$this->branch->id => '15000'], 1, DurationUnit::Month);
    $this->person = app(RegisterClient::class)->handle(new ClientInput('Awa', 'Démo', '+229 01 97 00 00 01'));
});

afterEach(fn () => CarbonImmutable::setTestNow());

function grantMonthly(object $test, string $start = '2026-12-10'): Entitlement
{
    return app(GrantEntitlement::class)->handle(new GrantInput($test->person->id, $test->monthly->public_id, $test->branch->id, CarbonImmutable::parse($start)));
}

it('calcule la fin sans pause selon la durée de l\'offre', function (): void {
    $end = app(ComputeBaseEnd::class);
    $d = CarbonImmutable::parse('2026-12-10');
    expect($end->handle($d, OfferKind::Membership, 1, DurationUnit::Month)?->toDateString())->toBe('2027-01-09')
        ->and($end->handle(CarbonImmutable::parse('2027-01-31'), OfferKind::Membership, 1, DurationUnit::Month)?->toDateString())->toBe('2027-02-27')
        ->and($end->handle($d, OfferKind::Membership, 2, DurationUnit::Week)?->toDateString())->toBe('2026-12-23')
        ->and($end->handle($d, OfferKind::Single, null, null)?->toDateString())->toBe('2026-12-10')
        ->and($end->handle($d, OfferKind::Pass, null, null))->toBeNull();
});

it('ouvre un droit avec l\'offre figée et calcule son statut au fil des jours', function (): void {
    $e = grantMonthly($this);
    expect($e->offer_code)->toBe('MENSUEL')
        ->and($e->base_ends_on?->toDateString())->toBe('2027-01-09')
        ->and($e->statusOn(CarbonImmutable::parse('2026-12-10')))->toBe(EntitlementStatus::Active)
        ->and($e->statusOn(CarbonImmutable::parse('2027-01-09')))->toBe(EntitlementStatus::Active)
        ->and($e->statusOn(CarbonImmutable::parse('2027-01-10')))->toBe(EntitlementStatus::Expired)
        ->and(EntitlementEvent::query()->where('entitlement_id', $e->id)->value('type'))->toBe('granted');
});

it('fait d\'un début futur une prévente, sans aucune tâche planifiée', function (): void {
    $e = grantMonthly($this, '2027-01-01');
    expect($e->statusOn(CarbonImmutable::parse('2026-12-10')))->toBe(EntitlementStatus::Scheduled)
        ->and($e->statusOn(CarbonImmutable::parse('2027-01-01')))->toBe(EntitlementStatus::Active);
});

it('refuse une offre non vendue dans la succursale', function (): void {
    expect(fn () => app(GrantEntitlement::class)->handle(new GrantInput($this->person->id, $this->monthly->public_id, $this->other->id, CarbonImmutable::parse('2026-12-10'))))
        ->toThrow(EntitlementRefused::class);
});

it('met en pause, recule la fin et respecte durée, chevauchements et une pause par mois', function (): void {
    $e = grantMonthly($this);
    $pause = app(PauseEntitlement::class);

    expect(fn () => $pause->handle($e, CarbonImmutable::parse('2026-12-09'), 10))->toThrow(EntitlementRefused::class, 'Une pause ne peut pas commencer dans le passé.')
        ->and(fn () => $pause->handle($e, CarbonImmutable::parse('2026-12-15'), 3))->toThrow(EntitlementRefused::class, 'Une pause dure au moins 7 jours.')
        ->and(fn () => $pause->handle($e, CarbonImmutable::parse('2026-12-15'), 31))->toThrow(EntitlementRefused::class, 'Une pause dure au plus 30 jours.');

    $pause->handle($e, CarbonImmutable::parse('2026-12-15'), 10, code: PauseReason::Travel);
    $e->load('pauses');
    expect($e->endsOn()?->toDateString())->toBe('2027-01-19')
        ->and($e->pauses->first()?->reason_code)->toBe(PauseReason::Travel)
        ->and($e->statusOn(CarbonImmutable::parse('2026-12-20')))->toBe(EntitlementStatus::Paused)
        ->and($e->statusOn(CarbonImmutable::parse('2027-01-15')))->toBe(EntitlementStatus::Active)
        ->and(fn () => $pause->handle($e, CarbonImmutable::parse('2026-12-20'), 7))->toThrow(EntitlementRefused::class, 'Une pause est déjà prévue du 15 déc. au 24 déc., sur ces jours-là.')
        ->and(fn () => $pause->handle($e, CarbonImmutable::parse('2026-12-28'), 7))->toThrow(EntitlementRefused::class, 'Déjà une pause en décembre : une seule par mois, sauf exception médicale.')
        ->and(fn () => $pause->handle($e, CarbonImmutable::parse('2027-01-25'), 7))->toThrow(EntitlementRefused::class, 'La pause doit commencer pendant l\'abonnement (du 10 déc. au 19 janv.).');

    // Le mois suivant, une nouvelle pause est possible : plus de « quota » par droit.
    $pause->handle($e, CarbonImmutable::parse('2027-01-01'), 21);
    expect($e->load('pauses')->endsOn()?->toDateString())->toBe('2027-02-09');
});

it('reprend plus tôt : seuls les jours réellement en pause comptent', function (): void {
    $e = grantMonthly($this);
    app(PauseEntitlement::class)->handle($e, CarbonImmutable::parse('2026-12-10'), 14);
    CarbonImmutable::setTestNow('2026-12-14 09:00:00');

    app(ResumeEntitlement::class)->handle($e->load('pauses'));
    $e->load('pauses');
    expect($e->pausedDays())->toBe(4)
        ->and($e->endsOn()?->toDateString())->toBe('2027-01-13')
        ->and($e->statusOn(CarbonImmutable::parse('2026-12-14')))->toBe(EntitlementStatus::Active);

    // Une pause pas encore commencée est simplement retirée.
    app(PauseEntitlement::class)->handle($e, CarbonImmutable::parse('2027-01-05'), 7);
    app(ResumeEntitlement::class)->handle($e->load('pauses'));
    expect($e->load('pauses')->pauses)->toHaveCount(1)
        ->and(fn () => app(ResumeEntitlement::class)->handle($e->load('pauses')))->toThrow(EntitlementRefused::class);
});

it('annule avec un motif et garde l\'historique', function (): void {
    $e = grantMonthly($this);
    expect(fn () => app(CancelEntitlement::class)->handle($e, 'non'))->toThrow(EntitlementRefused::class);
    app(CancelEntitlement::class)->handle($e, 'Déménagement du client');

    expect($e->refresh()->statusOn(CarbonImmutable::parse('2026-12-11')))->toBe(EntitlementStatus::Cancelled)
        ->and(EntitlementEvent::query()->where('entitlement_id', $e->id)->pluck('type')->all())->toBe(['granted', 'cancelled'])
        ->and(fn () => EntitlementEvent::query()->firstOrFail()->delete())->toThrow(LogicException::class);
});

it('déplace les droits d\'un doublon fusionné vers la fiche gardée', function (): void {
    $double = app(RegisterClient::class)->handle(new ClientInput('Awa', 'Démo', '0197000001'), confirmedNotDuplicate: true);
    $e = app(GrantEntitlement::class)->handle(new GrantInput($double->id, $this->monthly->public_id, $this->branch->id, CarbonImmutable::parse('2026-12-10')));

    app(MergeClients::class)->handle($this->person, $double);

    expect($e->refresh()->person_id)->toBe($this->person->id)
        ->and(EntitlementEvent::query()->where('entitlement_id', $e->id)->where('type', 'moved')->exists())->toBeTrue();
});

it('affiche les droits sur la fiche client et laisse l\'accueil mettre en pause, pas annuler', function (): void {
    $e = grantMonthly($this);
    $reception = app(InviteStaff::class)->handle(new NewStaff('Accueil Démo', 'accueil@example.test', Role::Reception, $this->branch->id));
    app(BranchContext::class)->set($this->branch->id);

    $this->actingAs($reception)->get(route('clients.show', $this->person->public_id))->assertOk()->assertSee('Mensuel');

    Livewire::actingAs($reception)->test(ClientEntitlements::class, ['personId' => $this->person->id])
        ->assertSee('Actif')
        ->call('open', $e->public_id, 'pause')
        ->set('pauseDays', '7')
        ->call('pause')
        ->assertSet('error', '')
        ->assertSee('En pause')
        ->call('open', $e->public_id, 'cancel')
        ->set('reason', 'Essai accueil')
        ->call('cancel')
        ->assertForbidden();
    expect($e->load('pauses')->pauses)->toHaveCount(1);
});

it('laisse le gérant ajouter un droit depuis la fiche client', function (): void {
    $manager = app(InviteStaff::class)->handle(new NewStaff('Gérant Démo', 'gerant@example.test', Role::Manager, $this->branch->id));
    app(BranchContext::class)->set($this->branch->id);

    Livewire::actingAs($manager)->test(ClientEntitlements::class, ['personId' => $this->person->id])
        ->set('offer', $this->monthly->public_id)
        ->set('startsOn', '2027-01-01')
        ->call('grant')
        ->assertSet('error', '')
        ->assertSee('À venir');
    expect(Entitlement::query()->count())->toBe(1);
});
