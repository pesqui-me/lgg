<?php

declare(strict_types=1);

use App\Modules\Access\Actions\PairKiosk;
use App\Modules\Access\Actions\SaveAccessPoint;
use App\Modules\Access\Enums\PassageKind;
use App\Modules\Access\Enums\PointDirection;
use App\Modules\Access\Enums\PointKind;
use App\Modules\Access\Http\Controllers\KioskController;
use App\Modules\Access\Livewire\RoomPage;
use App\Modules\Access\Models\StaffPassage;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Actions\IssueStaffBadge;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Livewire\Account;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Shell\Livewire\Scan;
use App\Support\Branches\BranchContext;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    useLicence(['max_branches' => 3]);
    app()->setLocale('fr');
    // Samedi 19 décembre 2026, 7 h 55 à Porto-Novo.
    CarbonImmutable::setTestNow('2026-12-19 06:55:00');
    $this->cal = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'))->id;
    $this->fid = app(CreateBranch::class)->handle(new NewBranch('FID', 'Club Démo Fidjrossè', 'Africa/Porto-Novo'))->id;
    $this->manager = app(InviteStaff::class)->handle(new NewStaff('Gérant Démo', 'gerant@example.test', Role::Manager, $this->cal));
    $this->reception = app(InviteStaff::class)->handle(new NewStaff('Aïcha Démo', 'accueil@example.test', Role::Reception, $this->cal));
    $this->coach = app(InviteStaff::class)->handle(new NewStaff('Gildas Démo', 'coach@example.test', Role::Reception, $this->cal));
    $this->other = app(InviteStaff::class)->handle(new NewStaff('Autre Démo', 'autre@example.test', Role::Reception, $this->fid));
    $this->badge = app(IssueStaffBadge::class)->handle($this->coach);
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
    app(BranchContext::class)->set(null);
});

it('montre à chacun son badge d\'équipe dans Mon compte, et en refait un', function (): void {
    expect($this->badge)->toMatch('/^EQ-[2-9A-HJKMNP-Z]{8}$/');

    $page = Livewire::actingAs($this->coach)->test(Account::class)
        ->assertSee('Badge d\'équipe')
        ->assertSee($this->badge);
    $page->call('renewBadge')->assertSee('Nouveau badge prêt.');
    $new = (string) $this->coach->fresh()?->badge_code;

    expect($new)->not->toBe($this->badge)->and(IssueStaffBadge::looksLike($new))->toBeTrue();
});

it('note l\'arrivée puis le départ quand le badge passe au scan de l\'accueil', function (): void {
    app(BranchContext::class)->set($this->cal);
    $scan = Livewire::actingAs($this->reception)->test(Scan::class, ['inline' => true]);

    $scan->call('scan', $this->badge)->assertReturned('allowed')->assertSee('Gildas Démo')->assertSee('Arrivée notée à 07:55');
    // La douchette relit : rien de plus.
    $scan->call('scan', $this->badge)->assertSee('Déjà passé à 07:55');
    expect(StaffPassage::query()->withoutGlobalScope('branch')->count())->toBe(1);

    CarbonImmutable::setTestNow('2026-12-19 15:10:00');
    $scan->call('scan', $this->badge)->assertSee('Départ noté à 16:10 (arrivée à 07:55)');
    $kinds = StaffPassage::query()->withoutGlobalScope('branch')->orderBy('id')->pluck('kind')->all();
    expect($kinds)->toBe([PassageKind::In, PassageKind::Out]);

    Livewire::actingAs($this->manager)->test(RoomPage::class)
        ->call('show', 'team')
        ->assertSee('Gildas Démo')
        ->assertSee('De 07:55 à 16:10 · 8 h 15 de présence')
        ->assertSee('Parti');
});

it('ne prend pas le badge de quelqu\'un d\'une autre salle pour celui d\'un client', function (): void {
    app(BranchContext::class)->set($this->cal);
    $other = app(IssueStaffBadge::class)->handle($this->other);

    Livewire::actingAs($this->reception)->test(Scan::class, ['inline' => true])
        ->call('scan', $other)->assertReturned('unknown');
    expect(StaffPassage::query()->withoutGlobalScope('branch')->count())->toBe(0);
});

it('note aussi l\'arrivée à la borne, avec le nom de la borne', function (): void {
    $point = app(SaveAccessPoint::class)->handle($this->cal, 'Borne de l\'entrée', PointKind::Kiosk, PointDirection::Both);
    [, $token] = app(PairKiosk::class)->handle((string) $point->pairing_code);

    $this->withCredentials()->withCookie(KioskController::COOKIE, $token)->postJson(route('access.kiosk.pass'), ['code' => $this->badge])
        ->assertOk()
        ->assertJsonPath('title', 'Gildas Démo')
        ->assertJsonPath('line', 'Arrivée notée à 07:55. Bonne journée !');
    expect(StaffPassage::query()->withoutGlobalScope('branch')->sole()->point_id)->toBe($point->id);
});
