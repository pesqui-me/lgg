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
use App\Modules\Entitlements\Data\GrantInput;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Models\Staff;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Shell\Data\ScanAction;
use App\Modules\Shell\Data\ScanCard;
use App\Modules\Shell\Data\ScanFact;
use App\Modules\Shell\Enums\ScanResult;
use App\Modules\Shell\Livewire\Scan;
use App\Modules\Shell\Queries\ScanLookup;
use App\Support\Branches\BranchContext;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    Mail::fake();
    useLicence(['max_branches' => 2]);
    app()->setLocale('fr');
    // Jeudi 10 décembre 2026, 11 h à Porto-Novo.
    CarbonImmutable::setTestNow('2026-12-10 10:00:00');
    $this->branchA = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'))->id;
    $this->branchB = app(CreateBranch::class)->handle(new NewBranch('FID', 'Club Démo Fidjrossè', 'Africa/Porto-Novo'))->id;
    $this->monthly = app(CreateOffer::class)->handle(new OfferInput('MENSUEL', ['fr' => 'Mensuel'], OfferKind::Membership, 1, DurationUnit::Month));
    app(SetOfferPrice::class)->handle($this->monthly, $this->branchA, '17500');
    $this->reception = scanMember(Role::Reception, 'accueil@example.test', 'Aïcha Démo');
    $this->coach = scanMember(Role::Coach, 'coach@example.test', 'Koffi Démo');
    $this->awa = app(RegisterClient::class)->handle(new ClientInput('Awa', 'Démo', '+229 01 97 00 00 01'));
});

afterEach(fn () => CarbonImmutable::setTestNow());

function scanMember(Role $role, string $email, string $name): Staff
{
    return app(InviteStaff::class)->handle(new NewStaff($name, $email, $role, test()->branchA));
}

function scanRight(Person $person, string $start): void
{
    app(GrantEntitlement::class)->handle(new GrantInput($person->id, test()->monthly->public_id, test()->branchA, CarbonImmutable::parse($start)));
}

function scanAs(Staff $staff, string $code): ScanCard
{
    test()->actingAs($staff);
    app(BranchContext::class)->set(test()->branchA);

    return app(ScanLookup::class)->lookup($code);
}

/**
 * @param  list<ScanFact>  $facts
 * @return array<string, string>
 */
function scanFacts(array $facts): array
{
    $rows = [];
    foreach ($facts as $fact) {
        $rows[$fact->label] = $fact->value;
    }

    return $rows;
}

/**
 * @param  list<ScanAction>  $actions
 * @return list<string>
 */
function scanActions(array $actions): array
{
    return array_map(fn (ScanAction $a): string => ($a->primary ? '* ' : '').$a->label, $actions);
}

describe('fiche de scan', function (): void {
    it('laisse entrer un abonné actif et propose de renouveler, d\'ouvrir la fiche ou de vendre', function (): void {
        scanRight($this->awa, '2026-11-14'); // finit le 13 décembre

        $card = scanAs($this->reception, $this->awa->code);
        $price = Money::of(17500, 'XOF')->format('fr');

        expect($card->result)->toBe(ScanResult::Allowed)
            ->and($card->headline)->toBe('Accès autorisé')
            ->and($card->name)->toBe('Awa Démo')
            ->and($card->initials)->toBe('AD')
            ->and($card->subtitle)->toBe($this->awa->code.' · Mensuel')
            ->and(scanFacts($card->facts))->toBe(['Jours restants' => '3', 'Fin' => '13 déc. 2026', 'Client depuis' => 'déc. 2026'])
            ->and(scanActions($card->actions))->toBe(['* Renouveler · '.$price, 'Ouvrir la fiche', 'Vendre'])
            ->and($card->actions[0]->url)->toBe(route('sales.create', ['client' => $this->awa->code, 'offre' => 'MENSUEL']))
            ->and($card->actions[1]->url)->toBe(route('clients.show', $this->awa->public_id))
            ->and($card->actions[2]->url)->toBe(route('sales.create', ['client' => $this->awa->code]));
    });

    it('refuse un abonnement expiré en disant depuis quand', function (): void {
        scanRight($this->awa, '2026-11-09'); // fini le 8 décembre

        $card = scanAs($this->reception, $this->awa->code);

        expect($card->result)->toBe(ScanResult::Refused)
            ->and($card->headline)->toBe('Accès refusé · abonnement expiré depuis 2 jours')
            ->and(scanFacts($card->facts))->toHaveKey('Expiré le', '8 déc. 2026');

        CarbonImmutable::setTestNow('2026-12-09 10:00:00');
        expect(scanAs($this->reception, $this->awa->code)->headline)->toBe('Accès refusé · abonnement expiré hier');
    });

    it('refuse un client sans abonnement, et trouve le code tapé en minuscules ou avec des tirets', function (): void {
        $code = $this->awa->code;
        $spaced = mb_substr($code, 0, 3).'-'.mb_substr($code, 3);

        expect(scanAs($this->reception, ' '.mb_strtolower($code).' ')->headline)->toBe('Accès refusé · aucun abonnement')
            ->and(scanAs($this->reception, $spaced)->name)->toBe('Awa Démo');
    });

    it('propose de chercher ou de créer le client pour un code inconnu', function (): void {
        $card = scanAs($this->reception, 'zz123456');

        expect($card->result)->toBe(ScanResult::Unknown)
            ->and($card->headline)->toBe('Code inconnu : ZZ123456')
            ->and($card->name)->toBeNull()
            ->and(scanActions($card->actions))->toBe(['* Chercher', 'Créer le client'])
            ->and($card->actions[0]->url)->toBeNull()
            ->and($card->actions[0]->search)->toBe('ZZ123456')
            ->and(scanActions(scanAs($this->coach, 'zz123456')->actions))->toBe(['* Chercher']);
    });

    it('ne propose au coach que d\'ouvrir la fiche', function (): void {
        scanRight($this->awa, '2026-11-14');

        expect(scanActions(scanAs($this->coach, $this->awa->code)->actions))->toBe(['* Ouvrir la fiche']);
    });
});

describe('scan à l\'écran', function (): void {
    it('rend le verdict pour le son et garde les derniers scans', function (): void {
        scanRight($this->awa, '2026-11-14');
        app(BranchContext::class)->set($this->branchA);

        Livewire::actingAs($this->reception)->test(Scan::class)
            ->assertDontSee('Accès autorisé')
            ->call('scan', $this->awa->code)
            ->assertReturned('allowed')
            ->assertSet('code', $this->awa->code)
            ->assertSee('Accès autorisé')
            ->assertSee('Awa Démo')
            ->call('scan', 'ZZ123456')
            ->assertReturned('unknown')
            ->assertSee('Code inconnu : ZZ123456')
            ->call('close')
            ->assertSet('code', '');

        expect(session('shell.scans'))->toHaveCount(2)
            ->and(session('shell.scans')[0]['code'])->toBe('ZZ123456');

        // Sur l'accueil, la dernière fiche reste posée, sous les scans d'avant.
        Livewire::actingAs($this->reception)->test(Scan::class, ['inline' => true])
            ->assertSet('code', 'ZZ123456')
            ->assertSee('Awa Démo · Accès autorisé');

        CarbonImmutable::setTestNow('2026-12-10 10:20:00');
        Livewire::actingAs($this->reception)->test(Scan::class, ['inline' => true])
            ->assertSet('code', '')
            ->assertSee(__('shell::shell.scan.ready'));
    });

    it('pose la fiche dans l\'accueil du comptoir et la fait flotter ailleurs', function (): void {
        $this->actingAs($this->reception)->get('/admin')->assertOk()
            ->assertSee(__('shell::shell.scan.button'))
            ->assertSee(__('shell::shell.scan.ready'));

        $this->actingAs($this->reception)->get(route('clients.index'))->assertOk()
            ->assertSee(__('shell::shell.scan.button'))
            ->assertDontSee(__('shell::shell.scan.ready'))
            ->assertSee(__('shell::shell.scan.camera.title'));
    });
});
