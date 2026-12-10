<?php

declare(strict_types=1);

use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Http\Middleware\SetBranchContext;
use App\Modules\Notifications\Livewire\Rules;
use App\Modules\Notifications\Models\NotificationRule;
use App\Modules\Notifications\Queries\EffectiveRules;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Support\Branches\BranchContext;
use App\Support\Notifications\Channel;
use App\Support\Notifications\Timing;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    Mail::fake();
    useLicence(['max_branches' => 2]);
    $this->branchA = app(CreateBranch::class)->handle(new NewBranch('A', 'Club Démo A', 'Africa/Porto-Novo'))->id;
    $this->owner = app(InviteStaff::class)->handle(new NewStaff('Propriétaire Démo', 'owner@example.test', Role::Owner));
    $this->manager = app(InviteStaff::class)->handle(new NewStaff('Gérant Démo', 'gerant@example.test', Role::Manager, $this->branchA));
    $this->cashier = app(InviteStaff::class)->handle(new NewStaff('Caisse Démo', 'caisse@example.test', Role::Cashier, $this->branchA));
});

const SUSPENDED = 'identity.staff_suspended.owners';

it('ouvre l\'écran au propriétaire au niveau organisation, et le refuse à la caisse', function (): void {
    $this->actingAs($this->owner)->get(route('notifications.rules'))
        ->assertOk()
        ->assertSee(__('notifications::notifications.rules.organization'));

    $this->actingAs($this->cashier)->get(route('notifications.rules'))->assertForbidden();
});

it('règle destinataires, canaux, moment et activation pour l\'organisation', function (): void {
    app(BranchContext::class)->set(null);

    Livewire::actingAs($this->owner)->test(Rules::class)
        ->call('toggleRole', SUSPENDED, Role::Director->value)
        ->call('toggleChannel', SUSPENDED, Channel::Mail->value)
        ->call('setTiming', SUSPENDED, Timing::DailyDigest->value)
        ->call('toggleActive', SUSPENDED)
        ->assertSet('error', '');

    $rule = app(EffectiveRules::class)->find(SUSPENDED, null);
    expect(array_map(fn ($r) => $r->value, $rule->recipients))->toBe(['owner', 'director'])
        ->and($rule->channels)->toBe([Channel::InApp, Channel::Mail])
        ->and($rule->timing)->toBe(Timing::DailyDigest)
        ->and($rule->active)->toBeFalse();
});

it('garde au moins un destinataire et un canal', function (): void {
    app(BranchContext::class)->set(null);

    Livewire::actingAs($this->owner)->test(Rules::class)
        ->call('toggleRole', SUSPENDED, Role::Owner->value)
        ->assertSet('error', __('notifications::notifications.rules.need_recipient'))
        ->call('toggleChannel', SUSPENDED, Channel::InApp->value)
        ->assertSet('error', __('notifications::notifications.rules.need_channel'));

    expect(NotificationRule::query()->count())->toBe(0);
});

it('laisse le gérant régler sa succursale, sans toucher aux canaux ni à l\'organisation', function (): void {
    app(BranchContext::class)->set($this->branchA);

    Livewire::actingAs($this->manager)->test(Rules::class)
        ->call('toggleRole', SUSPENDED, Role::Manager->value)
        ->call('toggleChannel', SUSPENDED, Channel::Mail->value);

    $override = NotificationRule::query()->sole();
    expect($override->branch_id)->toBe($this->branchA)
        ->and(array_keys($override->data))->toBe(['recipients']);

    Livewire::actingAs($this->manager)->test(Rules::class)->call('resetRule', SUSPENDED);
    expect(NotificationRule::query()->count())->toBe(0);
});

it('refuse au gérant la vue organisation', function (): void {
    $this->actingAs($this->manager)
        ->withSession([SetBranchContext::SESSION_KEY => SetBranchContext::ALL])
        ->get(route('notifications.rules'))
        ->assertOk(); // le gérant est ramené à sa succursale par le middleware

    app(BranchContext::class)->set(null);
    Livewire::actingAs($this->manager)->test(Rules::class)->assertForbidden();
});

it('ne coupe pas une règle obligatoire', function (): void {
    app(BranchContext::class)->set(null);

    Livewire::actingAs($this->owner)->test(Rules::class)
        ->call('toggleActive', 'identity.staff_invited.subject')
        ->assertNotSet('error', '');
});
