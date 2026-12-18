<?php

declare(strict_types=1);

use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Contracts\StaffDirectory;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Models\Staff;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Shell\View\Shell;
use App\Support\Branches\BranchContext;
use App\Support\Navigation\Navigation;
use App\Support\Navigation\NavSection;
use App\Support\Ui\Icons;
use Illuminate\Support\Facades\Mail;

beforeEach(function (): void {
    $this->withoutVite();
    Mail::fake();
    useLicence(['max_branches' => 2]);
    $create = app(CreateBranch::class);
    $this->branchA = $create->handle(new NewBranch('A', 'Club Démo A', 'Africa/Porto-Novo'))->id;
    $this->branchB = $create->handle(new NewBranch('B', 'Club Démo B', 'Africa/Porto-Novo'))->id;
});

function member(Role $role, ?int $branchId, string $email): Staff
{
    return app(InviteStaff::class)->handle(new NewStaff('Awa Démo Koné', $email, $role, $role->isOrganizationWide() ? null : $branchId));
}

/**
 * Menu calculé comme dans la page, succursale A choisie.
 *
 * @return list<string>
 */
function menuKeys(object $test, Staff $staff): array
{
    $test->actingAs($staff);
    app(BranchContext::class)->set($test->branchA);

    return array_map(fn ($entry): string => $entry->key, app(Shell::class)->main());
}

it('montre au plus 7 entrées de menu, quel que soit le rôle', function (Role $role): void {
    $keys = menuKeys($this, member($role, $this->branchA, $role->value.'@example.test'));

    expect($keys)->toContain('home')
        ->and(count($keys))->toBeLessThanOrEqual(7);
})->with(Role::cases());

it('ne montre que les entrées permises par le rôle', function (): void {
    expect(menuKeys($this, member(Role::Coach, $this->branchA, 'coach@example.test')))->toBe(['home', 'clients'])
        ->and(menuKeys($this, member(Role::Reception, $this->branchA, 'accueil@example.test')))->toBe(['home', 'clients', 'access', 'sales', 'sales-drawer', 'sales-tabs', 'site-orders']);

    // Le gérant voit « Caisses » (toutes les caisses de la salle, les ardoises de là) au lieu de
    // « Ma caisse » et « Ardoises » : le menu reste à 7 entrées.
    expect(menuKeys($this, member(Role::Manager, $this->branchA, 'gerant@example.test')))
        ->toContain('sales-drawers')
        ->not->toContain('sales-drawer')
        ->not->toContain('sales-tabs');
});

it('réserve la page des réglages à qui peut régler quelque chose', function (): void {
    $owner = member(Role::Owner, null, 'owner@example.test');
    $this->actingAs($owner)->get('/admin/reglages')
        ->assertOk()
        ->assertSee(__('organization::organization.profile.nav'))
        ->assertSee(__('payments::payments.settings.nav'))
        ->assertSee(__('site::site.studio.nav'))
        ->assertSee(__('notifications::notifications.rules.title'))
        ->assertSee(__('identity::station.admin.title'));

    // Le gérant règle les notifications de sa succursale et les codes de poste de son équipe.
    $manager = member(Role::Manager, $this->branchA, 'gerant@example.test');
    $this->actingAs($manager)->get('/admin/reglages')
        ->assertOk()
        ->assertSee(__('notifications::notifications.rules.title'))
        ->assertSee(__('identity::station.admin.title'))
        ->assertDontSee(__('payments::payments.settings.nav'));

    $reception = member(Role::Reception, $this->branchA, 'accueil@example.test');
    $this->actingAs($reception)->get('/admin/reglages')->assertForbidden();
    $this->actingAs($reception)->get('/admin')->assertOk()->assertDontSee(route('settings.index'));
});

it('affiche le menu sombre avec la personne connectée, son rôle et sa succursale', function (): void {
    $manager = member(Role::Manager, $this->branchA, 'gerant@example.test');

    $this->actingAs($manager)->get('/admin')
        ->assertOk()
        ->assertSee('aria-current="page"', false)
        ->assertSee('Awa Démo Koné')
        ->assertSee(__('identity::identity.roles.manager'))
        ->assertSee('Club Démo A')
        ->assertSee(__('clients::clients.nav'))
        ->assertDontSee(__('payments::payments.settings.nav'));
});

it('donne les rôles qui s\'appliquent dans une succursale, du plus large au plus restreint', function (): void {
    $staff = member(Role::Reception, $this->branchA, 'accueil@example.test');
    $directory = app(StaffDirectory::class);

    expect($directory->rolesIn($staff->id, $this->branchA))->toBe([Role::Reception])
        ->and($directory->rolesIn($staff->id, $this->branchB))->toBe([])
        ->and($directory->rolesIn(member(Role::Director, null, 'direction@example.test')->id, $this->branchB))->toBe([Role::Director]);
});

it('tire les initiales du nom', function (string $name, string $initials): void {
    expect(Shell::initials($name))->toBe($initials);
})->with([
    ['Awa Koné', 'AK'],
    ['jean-baptiste adjovi', 'JB'],
    ['Sènami', 'S'],
    ['Éloïse Ахмед Zinsou', 'ÉА'],
]);

it('n\'utilise dans les menus que des icônes connues', function (): void {
    foreach (NavSection::cases() as $section) {
        foreach (app(Navigation::class)->visible($section, fn (): bool => true) as $item) {
            expect(Icons::exists($item->icon))->toBeTrue("Icône inconnue : {$item->icon}");
        }
    }
});
