<?php

declare(strict_types=1);

use App\Modules\Catalog\Actions\CreateOffer;
use App\Modules\Catalog\Actions\SetOfferPrice;
use App\Modules\Catalog\Data\OfferInput;
use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Clients\Livewire\ClientForm;
use App\Modules\Clients\Models\Person;
use App\Modules\Entitlements\Actions\CancelEntitlement;
use App\Modules\Entitlements\Actions\GrantEntitlement;
use App\Modules\Entitlements\Actions\PauseEntitlement;
use App\Modules\Entitlements\Data\GrantInput;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Models\Staff;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Sales\Actions\RecordSale;
use App\Modules\Sales\Actions\RefundSale;
use App\Modules\Sales\Data\NewSale;
use App\Modules\Sales\Data\PaymentInput;
use App\Modules\Sales\Data\SaleLineInput;
use App\Modules\Sales\Enums\PaymentMethod;
use App\Modules\Sales\Models\Sale;
use App\Modules\Shell\Data\CommandGroup;
use App\Modules\Shell\Data\CommandItem;
use App\Modules\Shell\Data\CommandShortcut;
use App\Modules\Shell\Livewire\CommandBar;
use App\Modules\Shell\Queries\CommandSearch;
use App\Support\Branches\BranchContext;
use App\Support\Clients\ClientStatus;
use App\Support\Clients\ClientStatuses;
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
    $create = app(CreateBranch::class);
    $this->branchA = $create->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'))->id;
    $this->branchB = $create->handle(new NewBranch('FID', 'Club Démo Fidjrossè', 'Africa/Porto-Novo'))->id;
    $this->monthly = app(CreateOffer::class)->handle(new OfferInput('MENSUEL', ['fr' => 'Mensuel'], OfferKind::Membership, 1, DurationUnit::Month));
    $this->single = app(CreateOffer::class)->handle(new OfferInput('SEANCE', ['fr' => 'Séance'], OfferKind::Single, isPublic: false));
    foreach ([$this->branchA, $this->branchB] as $branch) {
        app(SetOfferPrice::class)->handle($this->monthly, $branch, '15000');
        app(SetOfferPrice::class)->handle($this->single, $branch, '2000');
    }
    $this->reception = commandMember(Role::Reception, $this->branchA, 'accueil@example.test', 'Aïcha Démo');
    $this->coach = commandMember(Role::Coach, $this->branchA, 'coach@example.test', 'Koffi Démo');
    $this->awa = commandClient('Awa', '+229 01 97 00 00 01');
});

afterEach(fn () => CarbonImmutable::setTestNow());

function commandMember(Role $role, ?int $branchId, string $email, string $name): Staff
{
    return app(InviteStaff::class)->handle(new NewStaff($name, $email, $role, $branchId));
}

function commandClient(string $firstName, string $phone): Person
{
    return app(RegisterClient::class)->handle(new ClientInput($firstName, 'Démo', $phone, homeBranchId: test()->branchA));
}

function commandRight(Person $person, string $start, ?int $branchId = null, ?string $offer = null): Entitlement
{
    return app(GrantEntitlement::class)->handle(new GrantInput(
        $person->id,
        $offer ?? test()->monthly->public_id,
        $branchId ?? test()->branchA,
        CarbonImmutable::parse($start),
    ));
}

function commandSale(int $branchId, Person $person): Sale
{
    return app(RecordSale::class)->handle(new NewSale(
        $person->id,
        $branchId,
        [new SaleLineInput(test()->single->public_id, CarbonImmutable::parse('2026-12-10'))],
        [new PaymentInput(PaymentMethod::Cash, 2000)],
    ));
}

/** Se place comme la personne, dans la succursale A, et lance la recherche. */
function commandRun(Staff $staff, string $term): CommandSearch
{
    test()->actingAs($staff);
    app(BranchContext::class)->set(test()->branchA);

    return app(CommandSearch::class);
}

/**
 * @param  list<CommandGroup>  $groups
 * @return array<string, list<string>> titres par groupe
 */
function commandTitles(array $groups): array
{
    $titles = [];
    foreach ($groups as $group) {
        $titles[$group->label] = array_map(fn (CommandItem $i): string => $i->title, $group->items);
    }

    return $titles;
}

/** @param list<CommandGroup> $groups */
function commandItem(array $groups, string $title): ?CommandItem
{
    foreach ($groups as $group) {
        foreach ($group->items as $item) {
            if ($item->title === $title) {
                return $item;
            }
        }
    }

    return null;
}

describe('statut d\'accès des clients en une ligne', function (): void {
    it('dit actif et les jours restants, en orange les deux derniers jours', function (): void {
        $bio = commandClient('Bio', '+229 01 97 00 00 02');
        $yao = commandClient('Yao', '+229 01 97 00 00 03');
        commandRight($this->awa, '2026-11-14');   // finit le 13 décembre
        commandRight($bio, '2026-11-12');         // finit demain
        commandRight($yao, '2026-11-11');         // finit aujourd'hui

        $statuses = app(ClientStatuses::class)->for([$this->awa->id, $bio->id, $yao->id], $this->branchA);

        expect($statuses[$this->awa->id])->toEqual(new ClientStatus('actif, 3 jours', 'success'))
            ->and($statuses[$bio->id])->toEqual(new ClientStatus('actif, encore 1 jour', 'warning'))
            ->and($statuses[$yao->id])->toEqual(new ClientStatus('actif, dernier jour', 'warning'));
    });

    it('dit en pause, abonné ailleurs, commence le, expiré le', function (): void {
        $sika = commandClient('Sika', '+229 01 97 00 00 04');
        $kofi = commandClient('Kofi', '+229 01 97 00 00 05');
        $ema = commandClient('Ema', '+229 01 97 00 00 06');
        app(PauseEntitlement::class)->handle(commandRight($this->awa, '2026-11-20'), CarbonImmutable::parse('2026-12-10'), 7);
        commandRight($sika, '2026-12-01', $this->branchB);
        commandRight($kofi, '2026-12-20');
        commandRight($ema, '2026-10-01');

        $statuses = app(ClientStatuses::class)->for([$this->awa->id, $sika->id, $kofi->id, $ema->id], $this->branchA);

        expect($statuses[$this->awa->id])->toEqual(new ClientStatus('en pause', 'warning'))
            ->and($statuses[$sika->id])->toEqual(new ClientStatus('abonné à Club Démo Fidjrossè', 'warning'))
            ->and($statuses[$kofi->id])->toEqual(new ClientStatus('commence le 20 déc. 2026', 'neutral'))
            ->and($statuses[$ema->id])->toEqual(new ClientStatus('expiré le 31 oct. 2026', 'danger'));

        // Vu de la succursale B, l'abonnement de Sika est le sien.
        expect(app(ClientStatuses::class)->for([$sika->id], $this->branchB)[$sika->id]->label)->toBe('actif, 21 jours');
    });

    it('ne compte ni les séances à l\'unité ni les droits annulés', function (): void {
        $noe = commandClient('Noé', '+229 01 97 00 00 07');
        commandRight($noe, '2026-12-10', offer: $this->single->public_id);
        app(CancelEntitlement::class)->handle(commandRight($this->awa, '2026-12-01'), 'Erreur de saisie');

        expect(app(ClientStatuses::class)->for([$noe->id, $this->awa->id], $this->branchA))->toBe([])
            ->and(app(ClientStatuses::class)->for([], $this->branchA))->toBe([]);
    });
});

describe('recherche dans la barre de commande', function (): void {
    it('propose les gestes utiles et les écrans quand rien n\'est saisi', function (): void {
        $titles = commandTitles(commandRun($this->reception, '')->run(''));

        expect($titles['Actions'])->toBe(['Nouvelle vente', 'Nouveau client', 'Relances'])
            ->and($titles['Aller à'])->toContain('Accueil', 'Clients', 'Ventes');
    });

    it('trouve un client avec son statut, puis propose de lui vendre ou de créer une fiche', function (): void {
        commandRight($this->awa, '2026-11-14');

        $groups = commandRun($this->reception, 'awa')->run('awa');
        $titles = commandTitles($groups);
        $client = commandItem($groups, 'Awa Démo');
        $sell = commandItem($groups, 'Vendre à Awa Démo');
        $create = commandItem($groups, 'Nouveau client « awa »');

        expect(array_keys($titles))->toBe(['Clients', 'Actions'])
            ->and($client?->subtitle)->toBe($this->awa->code.' · actif, 3 jours')
            ->and($client?->tone)->toBe('success')
            ->and($client?->initials)->toBe('AD')
            ->and($client?->url)->toBe(route('clients.show', $this->awa->public_id))
            ->and($sell?->url)->toBe(route('sales.create', ['client' => $this->awa->code]))
            ->and($sell?->shortcut)->toBe(['mod', 'shift', 's'])
            ->and($create?->url)->toBe(route('clients.create', ['q' => 'awa']))
            ->and($create?->shortcut)->toBe(['mod', 'shift', 'e']);
    });

    it('trouve un client par son code ou son téléphone', function (): void {
        $search = commandRun($this->reception, '');

        expect(commandTitles($search->run($this->awa->code))['Clients'])->toBe(['Awa Démo'])
            ->and(commandTitles($search->run('97 00 00 01'))['Clients'])->toBe(['Awa Démo'])
            // Un téléphone inconnu propose la fiche, un code n'en propose pas.
            ->and(commandItem($search->run('97 00 00 99'), 'Nouveau client « 97 00 00 99 »')?->url)->toBe(route('clients.create', ['q' => '97 00 00 99']))
            ->and(commandItem($search->run($this->awa->code), 'Nouveau client « '.$this->awa->code.' »'))->toBeNull();
    });

    it('trouve une vente par son numéro, avec ou sans le code de la succursale', function (): void {
        commandSale($this->branchA, $this->awa);
        $refunded = commandSale($this->branchA, $this->awa);
        app(RefundSale::class)->handle($refunded, PaymentMethod::Cash, 'Erreur de saisie');
        commandSale($this->branchB, $this->awa);

        $search = commandRun($this->reception, '');
        $sale = commandItem($search->run('CAL-1'), 'Vente CAL-000001');
        $cancelled = commandItem($search->run('cal 000002'), 'Vente CAL-000002');

        expect($sale?->subtitle)->toBe(Money::of(2000, 'XOF')->format('fr').' · Awa Démo · 10 déc.')
            ->and($sale?->tone)->toBe('neutral')
            ->and($sale?->icon)->toBe('receipt')
            ->and($cancelled?->tone)->toBe('danger')
            ->and(commandTitles($search->run('1'))['Ventes'])->toBe(['Vente CAL-000001'])
            // La vente de Fidjrossè n'est pas visible depuis Calavi, ni un code inconnu.
            ->and(commandTitles($search->run('FID-1')))->not->toHaveKey('Ventes')
            ->and(commandTitles($search->run('XYZ-1')))->not->toHaveKey('Ventes')
            // Un numéro de vente n'est pas le nom d'un nouveau client.
            ->and(commandItem($search->run('CAL-1'), 'Nouveau client « CAL-1 »'))->toBeNull();
    });

    it('ne propose que ce que la personne peut faire', function (): void {
        $coach = commandRun($this->coach, '');

        expect(commandTitles($coach->run('nouv')))->toBe([])
            ->and(commandTitles($coach->run('awa')))->toBe(['Clients' => ['Awa Démo']])
            ->and(commandTitles($coach->run('CAL-1')))->toBe([])
            ->and($coach->shortcuts())->toBe([]);

        $reception = commandRun($this->reception, '');
        expect(array_map(fn (CommandShortcut $s): string => $s->key.' '.$s->label, $reception->shortcuts()))
            ->toBe(['s Nouvelle vente', 'e Nouveau client']);
    });

    it('trouve les gestes et les écrans par leur nom ou leurs mots-clés', function (): void {
        $search = commandRun($this->reception, '');

        expect(commandTitles($search->run('nouv cl'))['Actions'])->toBe(['Nouveau client'])
            ->and(commandTitles($search->run('encaisser'))['Actions'])->toContain('Nouvelle vente')
            ->and(commandTitles($search->run('relan'))['Actions'])->toContain('Relances')
            ->and(commandTitles($search->run('ventes en'))['Aller à'])->toBe(['Ventes en ligne']);
    });
});

describe('barre de commande à l\'écran', function (): void {
    it('est présente sur chaque page du personnel', function (): void {
        $this->actingAs($this->reception)->get('/admin')->assertOk()
            ->assertSee(__('shell::shell.command.placeholder'))
            ->assertSee(__('shell::shell.command.open'));
    });

    it('cherche pendant la frappe', function (): void {
        app(BranchContext::class)->set($this->branchA);

        Livewire::actingAs($this->reception)->test(CommandBar::class)
            ->assertSee('Nouvelle vente')
            ->set('term', 'awa')
            ->assertSee('Awa Démo')
            ->assertSee('Vendre à Awa Démo')
            ->set('term', 'zzzz')
            ->assertDontSee('Awa Démo')
            ->assertSee('Nouveau client « zzzz »');

        // Sans rien à proposer, la barre le dit.
        Livewire::actingAs($this->coach)->test(CommandBar::class)
            ->set('term', 'zzzz')
            ->assertSee(__('shell::shell.command.empty', ['term' => 'zzzz']));
    });

    it('préremplit la fiche d\'un nouveau client avec ce qui a été tapé', function (): void {
        app(BranchContext::class)->set($this->branchA);

        Livewire::withQueryParams(['q' => 'kofi mensah démo'])->actingAs($this->reception)->test(ClientForm::class)
            ->assertSet('firstName', 'Kofi')
            ->assertSet('lastName', 'mensah démo')
            ->assertSet('phone', '');

        Livewire::withQueryParams(['q' => '+229 01 97 00 00 99'])->actingAs($this->reception)->test(ClientForm::class)
            ->assertSet('firstName', '')
            ->assertSet('phone', '+229 01 97 00 00 99');
    });
});
