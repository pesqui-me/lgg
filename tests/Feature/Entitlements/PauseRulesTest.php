<?php

declare(strict_types=1);

use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Contracts\Clients;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Clients\Enums\DocumentKind;
use App\Modules\Clients\Models\ClientDocument;
use App\Modules\Clients\Models\Person;
use App\Modules\Entitlements\Actions\CopyEntitlementRules;
use App\Modules\Entitlements\Actions\GrantEntitlement;
use App\Modules\Entitlements\Actions\PauseEntitlement;
use App\Modules\Entitlements\Actions\UpdateEntitlementRules;
use App\Modules\Entitlements\Data\GrantInput;
use App\Modules\Entitlements\Data\PauseRules;
use App\Modules\Entitlements\Enums\PauseReason;
use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Entitlements\Livewire\ClientEntitlements;
use App\Modules\Entitlements\Livewire\EntitlementRulesSettings;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Models\EntitlementPause;
use App\Modules\Entitlements\Queries\BranchRules;
use App\Modules\Entitlements\Queries\PausePreview;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Permission;
use App\Modules\Identity\Enums\Role;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Actions\UpdateSetting;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Organization\Enums\SettingScope;
use App\Modules\Organization\Events\SettingChanged;
use App\Support\Branches\BranchContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    useLicence(['max_branches' => 2]);
    CarbonImmutable::setTestNow('2026-12-15 10:00:00');
    $this->branch = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'));
    $this->other = app(CreateBranch::class)->handle(new NewBranch('FID', 'Club Démo Fidjrossè', 'Africa/Porto-Novo'));
    $this->monthly = offerOnSale('Mensuel', OfferKind::Membership, [$this->branch->id => '15000'], 1, DurationUnit::Month);
    $this->quarter = offerOnSale('Trimestriel', OfferKind::Membership, [$this->branch->id => '42000'], 3, DurationUnit::Month);
    $this->person = app(RegisterClient::class)->handle(new ClientInput('Afi', 'Démo', '+229 01 97 00 00 05'));
    $this->reception = app(InviteStaff::class)->handle(new NewStaff('Accueil Démo', 'accueil@example.test', Role::Reception, $this->branch->id));
    $this->manager = app(InviteStaff::class)->handle(new NewStaff('Gérant Démo', 'gerant@example.test', Role::Manager, $this->branch->id));
    $this->director = app(InviteStaff::class)->handle(new NewStaff('Direction Démo', 'direction@example.test', Role::Director));
});

afterEach(fn () => CarbonImmutable::setTestNow());

function pauseRight(object $test, object $offer, string $start, ?Person $person = null): Entitlement
{
    return app(GrantEntitlement::class)->handle(new GrantInput(($person ?? $test->person)->id, $offer->public_id, $test->branch->id, CarbonImmutable::parse($start)));
}

function pauseCertificate(Person $person, ?string $expires = null, DocumentKind $kind = DocumentKind::MedicalCertificate): ClientDocument
{
    return ClientDocument::query()->create([
        'person_id' => $person->id, 'kind' => $kind, 'expires_on' => $expires,
        'path' => 'clients/documents/'.$person->public_id.'/certificat.jpg', 'mime' => 'image/jpeg', 'size' => 1200,
    ]);
}

function pauseRefusal(callable $action): string
{
    try {
        $action();
    } catch (EntitlementRefused $e) {
        return $e->getMessage();
    }

    return '';
}

function pauseFixRules(int $branchId, int $min = 7, int $max = 30, bool $month = true, bool $medical = true, int $medicalMax = 90, int $presale = 30): void
{
    app(UpdateEntitlementRules::class)->handle($branchId, new PauseRules($min, $max, $month, $medical, $medicalMax), $presale);
}

describe('règles de la succursale', function (): void {
    it('part de 7 à 30 jours, une pause par mois, exception médicale jusqu\'à 90 jours', function (): void {
        $rules = app(BranchRules::class)->pause($this->branch->id);

        expect([$rules->min, $rules->max, $rules->onePerMonth, $rules->medical, $rules->medicalMax])->toBe([7, 30, true, true, 90])
            ->and($rules->lengths())->toBe([7, 14, 21, 30])
            ->and($rules->lengths(medical: true))->toBe([7, 14, 30, 45, 60, 90])
            ->and(app(BranchRules::class)->presaleDays($this->branch->id))->toBe(30);
    });

    it('garde des durées cohérentes quand la direction en change une', function (): void {
        $rules = new PauseRules(7, 30, true, true, 90);

        expect((array) $rules->adjusted('min', 40))->toMatchArray(['min' => 40, 'max' => 40, 'medicalMax' => 90])
            ->and((array) $rules->adjusted('max', 5))->toMatchArray(['min' => 5, 'max' => 5, 'medicalMax' => 90])
            ->and((array) $rules->adjusted('max', 120))->toMatchArray(['min' => 7, 'max' => 120, 'medicalMax' => 120])
            ->and((array) $rules->adjusted('medicalMax', 10))->toMatchArray(['medicalMax' => 30])
            ->and((array) $rules->adjusted('min', 0))->toMatchArray(['min' => 1])
            ->and((array) $rules->adjusted('max', 999))->toMatchArray(['max' => 365, 'medicalMax' => 365])
            ->and((new PauseRules(10, 12, true, false, 12))->lengths())->toBe([10, 12]);
    });

    it('enregistre seulement ce qui change, et refuse des règles incohérentes', function (): void {
        Event::fake([SettingChanged::class]);
        pauseFixRules($this->branch->id, min: 5, max: 45, month: false, presale: 60);
        Event::assertDispatchedTimes(SettingChanged::class, 4);

        $rules = app(BranchRules::class)->pause($this->branch->id);
        expect([$rules->min, $rules->max, $rules->onePerMonth, $rules->medicalMax])->toBe([5, 45, false, 90])
            ->and(app(BranchRules::class)->presaleDays($this->branch->id))->toBe(60)
            ->and(app(BranchRules::class)->pause($this->other->id)->max)->toBe(30)
            ->and(pauseRefusal(fn () => pauseFixRules($this->branch->id, min: 20, max: 10)))->toBe('La durée d\'une pause va de 1 à 365 jours, le minimum avant le maximum.')
            ->and(pauseRefusal(fn () => pauseFixRules($this->branch->id, max: 60, medicalMax: 45)))->toBe('Une pause médicale va au moins jusqu\'à la durée maximale d\'une pause (60 jours), et au plus 365 jours.')
            ->and(pauseRefusal(fn () => pauseFixRules($this->branch->id, presale: 0)))->toBe('Une prévente commence au plus tard dans 1 à 365 jours.');
    });

    it('recopie les règles d\'une succursale vers les autres', function (): void {
        pauseFixRules($this->branch->id, min: 10, max: 21, month: false, medical: false, medicalMax: 60, presale: 14);
        app(CopyEntitlementRules::class)->handle($this->branch->id, [$this->other->id, $this->branch->id]);

        $rules = app(BranchRules::class)->pause($this->other->id);
        expect([$rules->min, $rules->max, $rules->onePerMonth, $rules->medical, $rules->medicalMax])->toBe([10, 21, false, false, 60])
            ->and(app(BranchRules::class)->presaleDays($this->other->id))->toBe(14);
    });

    it('applique le délai de prévente réglé par la direction', function (): void {
        pauseFixRules($this->branch->id, presale: 10);

        expect(pauseRefusal(fn () => pauseRight($this, $this->monthly, '2026-12-28')))->toContain('Trop loin')
            ->and(pauseRight($this, $this->monthly, '2026-12-25')->starts_on->toDateString())->toBe('2026-12-25');
    });
});

describe('une pause par mois', function (): void {
    it('compte les pauses du client sur tous ses abonnements, pas celles des autres', function (): void {
        $first = pauseRight($this, $this->monthly, '2026-12-01');
        $next = pauseRight($this, $this->quarter, '2026-12-31');
        $pause = app(PauseEntitlement::class);
        $pause->handle($first, CarbonImmutable::parse('2026-12-15'), 7);

        // Un autre client a sa propre pause dans le mois : elle ne compte pas pour Afi.
        $kossi = app(RegisterClient::class)->handle(new ClientInput('Kossi', 'Démo', '+229 01 97 00 00 06'));
        $pause->handle(pauseRight($this, $this->monthly, '2026-12-01', $kossi), CarbonImmutable::parse('2026-12-16'), 7);

        expect(pauseRefusal(fn () => $pause->handle($next->refresh(), CarbonImmutable::parse('2027-01-07'), 7)))->toBe('')
            ->and(pauseRefusal(fn () => $pause->handle($first->refresh(), CarbonImmutable::parse('2026-12-28'), 7)))->toBe('Déjà une pause en décembre : une seule par mois, sauf exception médicale.');

        pauseFixRules($this->branch->id, month: false);
        expect($pause->handle($first->refresh(), CarbonImmutable::parse('2026-12-28'), 7)->ends_on->toDateString())->toBe('2027-01-03');
    });
});

describe('exception médicale', function (): void {
    it('demande un certificat valable sur la fiche, va jusqu\'à 90 jours et ne compte pas dans le mois', function (): void {
        $right = pauseRight($this, $this->monthly, '2026-12-01');
        $pause = app(PauseEntitlement::class);
        $pause->handle($right, CarbonImmutable::parse('2026-12-15'), 7, code: PauseReason::Travel);

        expect(pauseRefusal(fn () => $pause->handle($right->refresh(), CarbonImmutable::parse('2026-12-23'), 60, code: PauseReason::Health, medical: true)))
            ->toBe('Il faut un certificat médical valable sur la fiche pour une exception médicale.');

        pauseCertificate($this->person, '2026-12-01'); // périmé
        pauseCertificate($this->person, null, DocumentKind::StudentCard);
        expect(app(Clients::class)->medicalCertificate($this->person->id, CarbonImmutable::parse('2026-12-23')))->toBeNull();

        pauseCertificate($this->person, '2027-06-30');
        expect(app(Clients::class)->medicalCertificate($this->person->id, CarbonImmutable::parse('2026-12-23'))?->toDateString())->toBe('2026-12-15')
            ->and(pauseRefusal(fn () => $pause->handle($right->refresh(), CarbonImmutable::parse('2026-12-23'), 91, code: PauseReason::Health, medical: true)))->toBe('Une pause dure au plus 90 jours.');

        $medical = $pause->handle($right->refresh(), CarbonImmutable::parse('2026-12-23'), 60, 'Plâtre au poignet', code: PauseReason::Health, medical: true);
        expect($medical->medical)->toBeTrue()
            ->and($medical->reason_code)->toBe(PauseReason::Health)
            ->and($right->refresh()->load('pauses')->endsOn()?->toDateString())->toBe('2027-03-08');

        pauseFixRules($this->branch->id, medical: false);
        expect(pauseRefusal(fn () => $pause->handle($right->refresh(), CarbonImmutable::parse('2027-03-01'), 7, code: PauseReason::Health, medical: true)))
            ->toBe('La direction n\'autorise pas d\'exception médicale dans cette succursale.');
    });
});

describe('ce que la pause change', function (): void {
    it('montre la reprise, la nouvelle fin et l\'abonnement payé qui suit', function (): void {
        $month = pauseRight($this, $this->monthly, '2026-11-18');
        $quarter = pauseRight($this, $this->quarter, '2026-12-18');
        $list = Entitlement::query()->with('pauses')->where('person_id', $this->person->id)->get();

        $preview = app(PausePreview::class)->for($list, $month, CarbonImmutable::parse('2026-12-16'), 10, fn (int $id): CarbonImmutable => CarbonImmutable::parse('2026-12-15'));

        expect($preview['back']->toDateString())->toBe('2026-12-26')
            ->and($preview['oldEnd']?->toDateString())->toBe('2026-12-17')
            ->and($preview['newEnd']?->toDateString())->toBe('2026-12-27')
            ->and($preview['shifted'])->toHaveCount(1)
            ->and($preview['shifted'][0]['name'])->toBe($quarter->offer_name)
            ->and($preview['shifted'][0]['from']->toDateString())->toBe('2026-12-28')
            ->and($preview['shifted'][0]['to']?->toDateString())->toBe('2027-03-27');
    });
});

describe('tiroir « Mettre en pause »', function (): void {
    it('propose les durées de la succursale, dit ce qui change et refuse avant de confirmer', function (): void {
        $right = pauseRight($this, $this->monthly, '2026-12-01');
        app(BranchContext::class)->set($this->branch->id);

        Livewire::actingAs($this->reception)->test(ClientEntitlements::class, ['personId' => $this->person->id])
            ->call('open', $right->public_id, 'pause')
            ->assertSet('pauseDays', '14')
            ->assertSee(['Mettre en pause', 'À partir du', 'Voyage', 'Maladie ou blessure', '7 jours', '21 jours', '30 jours'])
            ->assertSee('Règles de Club Démo Calavi : de 7 à 30 jours, une pause par mois.')
            ->assertSee(['Ce qui change', "Reprise le mar.\u{00A0}29\u{00A0}déc.", "Mensuel · 1 mois finit le jeu.\u{00A0}14\u{00A0}janv. au lieu du 31\u{00A0}déc.", 'Aucun jour payé n\'est perdu.', 'Mettre en pause 14 jours'])
            ->set('pauseDays', '45')
            ->assertSee(['Pas possible', 'Une pause dure au plus 30 jours.'])
            ->assertDontSee('Ce qui change')
            ->set('pauseWhy', 'health')
            ->assertSee('Au-delà des règles, le gérant peut accorder une exception médicale, avec un certificat sur la fiche.')
            ->set('pauseFrom', 'date')
            ->set('pauseStart', '2026-13-45')
            ->assertSee('Une pause dure au plus 30 jours.')
            ->set('pauseStart', '2026-12-20')
            ->set('pauseDays', '10')
            ->set('reason', 'Entorse')
            ->call('pause')
            ->assertSet('error', '')
            ->assertSet('openId', null);

        $saved = EntitlementPause::query()->sole();
        expect([$saved->starts_on->toDateString(), $saved->ends_on->toDateString(), $saved->reason, $saved->reason_code, $saved->medical])
            ->toBe(['2026-12-20', '2026-12-29', 'Entorse', PauseReason::Health, false]);
    });

    it('laisse le gérant accorder l\'exception médicale quand le certificat est sur la fiche', function (): void {
        $right = pauseRight($this, $this->monthly, '2026-12-01');
        app(PauseEntitlement::class)->handle($right, CarbonImmutable::parse('2026-12-15'), 7);
        app(BranchContext::class)->set($this->branch->id);

        $drawer = Livewire::actingAs($this->manager)->test(ClientEntitlements::class, ['personId' => $this->person->id])
            ->call('open', $right->public_id, 'pause')
            ->set('pauseFrom', 'date')->set('pauseStart', '2026-12-23')
            ->set('pauseWhy', 'health')
            ->assertSee("Pour une exception médicale, ajoutez d'abord le certificat dans «\u{00A0}Documents\u{00A0}», sur cette fiche.")
            ->assertSee('Déjà une pause en décembre : une seule par mois, sauf exception médicale.');

        pauseCertificate($this->person, '2027-06-30');
        $drawer->set('pauseDays', '60')
            ->assertSee(['Certificat médical du 15 déc. sur la fiche : exception médicale, jusqu\'à 90 jours.', '90 jours', 'Mettre en pause 60 jours'])
            ->assertSee("Exception médicale avec certificat : jusqu'à 90 jours, hors «\u{00A0}une pause par mois\u{00A0}».")
            ->assertDontSee('Pas possible')
            ->call('pause')
            ->assertSet('error', '');

        expect(EntitlementPause::query()->where('medical', true)->sole()->ends_on->toDateString())->toBe('2027-02-20');
    });

    it('ne donne pas l\'exception médicale à l\'accueil, même avec un certificat', function (): void {
        $right = pauseRight($this, $this->monthly, '2026-12-01');
        pauseCertificate($this->person);
        app(BranchContext::class)->set($this->branch->id);

        Livewire::actingAs($this->reception)->test(ClientEntitlements::class, ['personId' => $this->person->id])
            ->call('open', $right->public_id, 'pause')
            ->set('pauseWhy', 'health')->set('pauseDays', '60')
            ->assertSee('Une pause dure au plus 30 jours.')
            ->call('pause')
            ->assertSet('openId', $right->public_id);

        expect(EntitlementPause::query()->count())->toBe(0);
    });
});

describe('Réglages › Abonnements', function (): void {
    it('est réservé à la direction', function (): void {
        app(BranchContext::class)->set($this->branch->id);
        foreach ([$this->reception, $this->manager] as $staff) {
            Livewire::actingAs($staff)->test(EntitlementRulesSettings::class)->assertForbidden();
        }
        app(BranchContext::class)->set(null);

        $this->actingAs($this->director)->get(route('settings.entitlements'))->assertOk()->assertSee('Abonnements');
        $this->actingAs($this->director)->get(route('settings.index'))->assertSee('Pauses, exception médicale et préventes, par succursale.');
    });

    it('enregistre chaque changement aussitôt et le montre comme l\'accueil le verra', function (): void {
        Livewire::actingAs($this->director)->test(EntitlementRulesSettings::class)
            ->assertSet('branchId', $this->branch->id)
            ->assertSee(['Club Démo Calavi', 'Club Démo Fidjrossè', 'Copier ces règles vers Club Démo Fidjrossè', 'Durée d\'une pause', 'Ce que voit l\'accueil'])
            ->assertSee('Règles de Club Démo Calavi : de 7 à 30 jours, une pause par mois.')
            ->call('step', 'min', 1)
            ->assertSet('notice', 'Enregistré pour Club Démo Calavi.')
            ->call('put', 'max', '21')
            ->assertSee('Règles de Club Démo Calavi : de 8 à 21 jours, une pause par mois.')
            ->call('put', 'max', 'deux')
            ->assertSet('error', 'Indiquez un nombre de jours entier.')
            ->call('flip', 'onePerMonth')
            ->assertSee('Règles de Club Démo Calavi : de 8 à 21 jours.')
            ->call('flip', 'medical')
            ->assertDontSee('Exception médicale avec certificat')
            ->call('step', 'presale', -5)
            ->call('pick', $this->other->id)
            ->assertSee('Règles de Club Démo Fidjrossè : de 7 à 30 jours, une pause par mois.')
            ->call('pick', $this->branch->id)
            ->call('copy')
            ->assertSet('notice', 'Règles de Club Démo Calavi copiées vers Club Démo Fidjrossè.');

        $rules = app(BranchRules::class)->pause($this->other->id);
        expect([$rules->min, $rules->max, $rules->onePerMonth, $rules->medical])->toBe([8, 21, false, false])
            ->and(app(BranchRules::class)->presaleDays($this->other->id))->toBe(25);
    });

    it('ne montre que la succursale choisie en haut de l\'écran', function (): void {
        app(BranchContext::class)->set($this->other->id);
        app(UpdateSetting::class)->handle(BranchRules::MAX, 45, SettingScope::Branch, $this->other->id);

        Livewire::actingAs($this->director)->test(EntitlementRulesSettings::class)
            ->assertSet('branchId', $this->other->id)
            ->assertSee(['Règles de Club Démo Fidjrossè : de 7 à 45 jours, une pause par mois.', 'Copier ces règles vers Club Démo Calavi'])
            ->call('pick', $this->branch->id)
            ->assertNotFound();
    });
});

it('donne l\'exception médicale au gérant, et les règles à la direction seule', function (): void {
    expect(Role::Manager->defaultPermissions())->toContain(Permission::EntitlementsPauseException)
        ->not->toContain(Permission::EntitlementsManageRules)
        ->and(Role::Reception->defaultPermissions())->not->toContain(Permission::EntitlementsPauseException)
        ->and(Role::Director->defaultPermissions())->toContain(Permission::EntitlementsManageRules)
        ->and(Permission::station())->not->toContain(Permission::EntitlementsPauseException);
});
