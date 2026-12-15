<?php

declare(strict_types=1);

use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Notifications\Livewire\Bell;
use App\Modules\Notifications\Livewire\Inbox;
use App\Modules\Notifications\Models\StaffNotification;
use App\Modules\Notifications\Queries\StaffInbox;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Support\Notifications\Channel;
use App\Support\Notifications\EventDefinition;
use App\Support\Notifications\Importance;
use App\Support\Notifications\NotificationCatalog;
use App\Support\Notifications\Recipient;
use App\Support\Notifications\Rule;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\Fixtures\DemoNotifiableEvent;

beforeEach(function (): void {
    $this->withoutVite();
    Mail::fake();
    useLicence(['max_branches' => 2]);
    $this->branchA = app(CreateBranch::class)->handle(new NewBranch('A', 'Club Démo A', 'Africa/Porto-Novo'))->id;
    $this->manager = app(InviteStaff::class)->handle(new NewStaff('Gérant Démo', 'gerant@example.test', Role::Manager, $this->branchA));
    $this->other = app(InviteStaff::class)->handle(new NewStaff('Autre Démo', 'autre@example.test', Role::Cashier, $this->branchA));

    app(NotificationCatalog::class)->declare(new EventDefinition(
        'demo.expense_submitted',
        DemoNotifiableEvent::class,
        'notifications',
        ['label'],
        ['amount_minor'],
        [new Rule('demo.expense.manager', 'demo.expense_submitted', [Recipient::role('manager')], [Channel::InApp], Importance::Action)],
    ));
});

it('montre le mot d\'accueil et les nouvelles notifications dans la cloche', function (): void {
    event(new DemoNotifiableEvent($this->branchA));

    $inbox = app(StaffInbox::class);
    expect($inbox->unreadCount($this->manager->id))->toBe(2)
        ->and($inbox->latest($this->manager->id)[1]->title)->toBe(__('identity::notifications.identity.staff_invited.title'));

    Livewire::actingAs($this->manager)->test(Bell::class)
        ->assertSee(__('identity::notifications.identity.staff_invited.title'))
        ->call('markAllRead');

    expect($inbox->unreadCount($this->manager->id))->toBe(0)
        ->and($inbox->unreadCount($this->other->id))->toBe(1);
});

it('affiche la page des notifications et filtre ce qui reste à traiter', function (): void {
    event(new DemoNotifiableEvent($this->branchA, actionKey: 'expense:1'));

    $this->actingAs($this->manager)->get(route('notifications.inbox'))
        ->assertOk()
        ->assertSee(__('notifications::notifications.inbox.title'));

    Livewire::actingAs($this->manager)->test(Inbox::class)
        ->set('tab', 'todo')
        ->assertViewHas('items', fn ($items): bool => $items->total() === 1)
        ->set('tab', 'all')
        ->assertViewHas('items', fn ($items): bool => $items->total() === 2);
});

it('ne montre qu\'un seul « À traiter », et plus rien une fois l\'action faite', function (): void {
    event(new DemoNotifiableEvent($this->branchA, actionKey: 'expense:1'));
    $label = e(__('notifications::notifications.inbox.open_action'));

    $html = Livewire::actingAs($this->manager)->test(Inbox::class)->html();
    expect(substr_count($html, $label))->toBe(2); // l'onglet « À traiter (1) » et un seul badge

    StaffNotification::query()->where('action_key', 'expense:1')->update(['resolved_at' => now()]);
    $html = Livewire::actingAs($this->manager)->test(Inbox::class)->html();
    expect(substr_count($html, $label))->toBe(1); // l'onglet seul
});

it('marque une seule notification comme lue, jamais celle d\'un autre', function (): void {
    event(new DemoNotifiableEvent($this->branchA));
    $mine = StaffNotification::query()->where('staff_id', $this->manager->id)->where('rule_code', 'demo.expense.manager')->sole();
    $theirs = StaffNotification::query()->where('staff_id', $this->other->id)->sole();

    Livewire::actingAs($this->manager)->test(Inbox::class)
        ->call('markRead', $mine->public_id)
        ->call('markRead', $theirs->public_id);

    expect($mine->refresh()->read_at)->not->toBeNull()
        ->and($theirs->refresh()->read_at)->toBeNull();
});
