<?php

declare(strict_types=1);

use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Notifications\Actions\UpdateQuietHours;
use App\Modules\Notifications\Livewire\Preferences;
use App\Modules\Notifications\Models\NotificationPreference;
use App\Modules\Notifications\Queries\PersonalPreferences;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Contracts\Settings;
use App\Modules\Organization\Data\NewBranch;
use App\Support\Notifications\Channel;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    Mail::fake();
    useLicence(['max_branches' => 2]);
    $this->branchA = app(CreateBranch::class)->handle(new NewBranch('A', 'Club Démo A', 'Africa/Porto-Novo'))->id;
    $this->owner = app(InviteStaff::class)->handle(new NewStaff('Propriétaire Démo', 'owner@example.test', Role::Owner));
    $this->cashier = app(InviteStaff::class)->handle(new NewStaff('Caisse Démo', 'caisse@example.test', Role::Cashier, $this->branchA));
});

/**
 * @return list<string>
 */
function ruleCodes(int $staffId): array
{
    return array_map(fn ($row): string => $row->code, app(PersonalPreferences::class)->rows($staffId));
}

it('ne montre à chacun que les règles qui le concernent', function (): void {
    expect(ruleCodes($this->owner->id))->toContain('identity.staff_suspended.owners', 'organization.branch_created.direction')
        ->and(ruleCodes($this->cashier->id))->not->toContain('identity.staff_suspended.owners')
        ->and(ruleCodes($this->cashier->id))->toContain('identity.staff_role_assigned.subject');
});

it('affiche la page des réglages', function (): void {
    $this->actingAs($this->owner)->get(route('notifications.preferences'))
        ->assertOk()
        ->assertSee(__('notifications::notifications.preferences.title'))
        ->assertSee(__('identity::notifications.identity.staff_suspended.label'));
});

it('retire un canal, puis coupe la règle quand il n\'en reste aucun', function (): void {
    $component = Livewire::actingAs($this->cashier)->test(Preferences::class)
        ->call('toggleChannel', 'identity.staff_role_assigned.subject', Channel::Mail->value);

    $preference = NotificationPreference::query()->where('staff_id', $this->cashier->id)->sole();
    expect($preference->channels)->toBe([Channel::InApp->value])->and($preference->is_muted)->toBeFalse();

    $component->call('toggleChannel', 'identity.staff_role_assigned.subject', Channel::InApp->value);
    expect($preference->refresh()->is_muted)->toBeTrue();

    $component->call('toggleMuted', 'identity.staff_role_assigned.subject');
    expect($preference->refresh()->is_muted)->toBeFalse();
});

it('laisse intacte une règle obligatoire', function (): void {
    Livewire::actingAs($this->cashier)->test(Preferences::class)
        ->call('toggleMuted', 'identity.staff_invited.subject')
        ->call('toggleChannel', 'identity.staff_invited.subject', Channel::InApp->value);

    expect(NotificationPreference::query()->count())->toBe(0);
});

it('enregistre les heures calmes de la personne seulement', function (): void {
    Livewire::actingAs($this->cashier)->test(Preferences::class)
        ->set('quietEnabled', true)
        ->set('quietStart', '21:30')
        ->set('quietEnd', '07:00')
        ->call('saveQuietHours')
        ->assertHasNoErrors()
        ->assertSet('saved', true);

    $settings = app(Settings::class);
    expect($settings->get('notifications.quiet_enabled', null, $this->cashier->id))->toBeTrue()
        ->and($settings->get('notifications.quiet_start', null, $this->cashier->id))->toBe('21:30')
        ->and($settings->get('notifications.quiet_enabled', null, $this->owner->id))->toBeFalse();
});

it('refuse des heures calmes invalides', function (): void {
    Livewire::actingAs($this->cashier)->test(Preferences::class)
        ->set('quietStart', '25:00')
        ->call('saveQuietHours')
        ->assertHasErrors('quietStart');

    expect(fn () => app(UpdateQuietHours::class)->handle($this->cashier->id, true, 'midi', '07:00'))->toThrow(Exception::class);
});
