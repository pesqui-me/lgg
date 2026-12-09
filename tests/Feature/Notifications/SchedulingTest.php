<?php

declare(strict_types=1);

use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Models\Staff;
use App\Modules\Notifications\Actions\EscalateOverdueItems;
use App\Modules\Notifications\Actions\SendDueDigests;
use App\Modules\Notifications\Actions\UpdateRule;
use App\Modules\Notifications\Enums\DeliveryStatus;
use App\Modules\Notifications\Mail\DigestMail;
use App\Modules\Notifications\Mail\NotificationMail;
use App\Modules\Notifications\Models\NotificationDelivery;
use App\Modules\Notifications\Models\StaffNotification;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Actions\UpdateSetting;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Organization\Enums\SettingScope;
use App\Support\Notifications\Channel;
use App\Support\Notifications\EventDefinition;
use App\Support\Notifications\Importance;
use App\Support\Notifications\NotificationCatalog;
use App\Support\Notifications\Recipient;
use App\Support\Notifications\Rule;
use App\Support\Notifications\Timing;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Tests\Fixtures\DemoActionResolved;
use Tests\Fixtures\DemoNotifiableEvent;

beforeEach(function (): void {
    useLicence(['max_branches' => 2]);
    // 10 h à Porto-Novo (UTC+1).
    $this->travelTo(CarbonImmutable::parse('2027-03-01 09:00:00', 'UTC'));

    $invite = fn (string $email, Role $role, ?int $branch): Staff => app(InviteStaff::class)
        ->handle(new NewStaff('Personne Démo', $email, $role, $branch));

    $this->owner = $invite('owner@example.test', Role::Owner, null);
    $this->branchA = app(CreateBranch::class)->handle(new NewBranch('A', 'Club Démo A', 'Africa/Porto-Novo'))->id;
    $this->managerA = $invite('gerant-a@example.test', Role::Manager, $this->branchA);

    app(NotificationCatalog::class)->declare(new EventDefinition(
        'demo.expense_submitted',
        DemoNotifiableEvent::class,
        'notifications',
        defaultRules: [
            new Rule('demo.expense.manager', 'demo.expense_submitted', [Recipient::role('manager')], [Channel::InApp, Channel::Mail], Importance::Action),
        ],
    ));

    NotificationDelivery::query()->delete();
    StaffNotification::query()->delete();
    Mail::fake();
});

it('retient un message pendant les heures calmes, sauf s\'il est urgent', function (): void {
    $update = app(UpdateSetting::class);
    $update->handle('notifications.quiet_enabled', true, SettingScope::Person, $this->managerA->id);
    $update->handle('notifications.quiet_start', '22:00', SettingScope::Person, $this->managerA->id);
    $update->handle('notifications.quiet_end', '06:00', SettingScope::Person, $this->managerA->id);

    $this->travelTo(CarbonImmutable::parse('2027-03-01 22:30:00', 'UTC')); // 23 h 30 à Porto-Novo
    event(new DemoNotifiableEvent($this->branchA));

    $delivery = NotificationDelivery::query()->sole();
    expect($delivery->status)->toBe(DeliveryStatus::Queued)
        ->and($delivery->available_at?->toIso8601String())->toBe('2027-03-02T05:00:00+00:00');
    Mail::assertNothingSent();

    app(UpdateRule::class)->handle('demo.expense.manager', null, ['importance' => Importance::Urgent->value]);
    event(new DemoNotifiableEvent($this->branchA));
    Mail::assertSent(NotificationMail::class, 1);
});

it('envoie le résumé à l\'heure de la succursale, en un seul message', function (): void {
    app(UpdateRule::class)->handle('demo.expense.manager', null, ['timing' => Timing::DailyDigest->value]);
    event(new DemoNotifiableEvent($this->branchA));
    event(new DemoNotifiableEvent($this->branchA, amount: 20_000));

    $digests = app(SendDueDigests::class);
    expect($digests->handle(CarbonImmutable::parse('2027-03-01 19:55:00', 'UTC')))->toBe(0); // 20 h 55
    Mail::assertNothingSent();

    expect($digests->handle(CarbonImmutable::parse('2027-03-01 20:00:00', 'UTC')))->toBe(1); // 21 h
    Mail::assertSent(DigestMail::class, fn (DigestMail $m): bool => count($m->messages) === 2 && $m->hasTo('gerant-a@example.test'));
    expect(NotificationDelivery::query()->where('status', DeliveryStatus::Sent->value)->count())->toBe(2)
        ->and($digests->handle(CarbonImmutable::parse('2027-03-01 20:05:00', 'UTC')))->toBe(0);
});

it('respecte l\'heure de résumé propre à une succursale', function (): void {
    app(UpdateSetting::class)->handle('notifications.digest_at', '19:00', SettingScope::Branch, $this->branchA);
    app(UpdateRule::class)->handle('demo.expense.manager', null, ['timing' => Timing::DailyDigest->value]);
    event(new DemoNotifiableEvent($this->branchA));

    expect(app(SendDueDigests::class)->handle(CarbonImmutable::parse('2027-03-01 18:00:00', 'UTC')))->toBe(1);
});

it('transmet au propriétaire un élément resté sans suite, une seule fois', function (): void {
    app(UpdateRule::class)->handle('demo.expense.manager', null, [
        'escalate_after_hours' => 2,
        'escalate_to_role' => Role::Owner->value,
    ]);
    event(new DemoNotifiableEvent($this->branchA, actionKey: 'expense:7'));

    $escalate = app(EscalateOverdueItems::class);
    expect($escalate->handle(CarbonImmutable::parse('2027-03-01 10:00:00', 'UTC')))->toBe(0)
        ->and($escalate->handle(CarbonImmutable::parse('2027-03-01 11:30:00', 'UTC')))->toBe(1)
        ->and($escalate->handle(CarbonImmutable::parse('2027-03-01 15:00:00', 'UTC')))->toBe(0);

    $escalated = StaffNotification::query()->where('rule_code', 'demo.expense.manager'.EscalateOverdueItems::SUFFIX)->sole();
    expect($escalated->staff_id)->toBe($this->owner->id)
        ->and($escalated->action_key)->toBe('expense:7');

    event(new DemoActionResolved('expense:7'));
    expect(StaffNotification::query()->whereNull('resolved_at')->count())->toBe(0);
});

it('n\'escalade pas un élément déjà traité', function (): void {
    app(UpdateRule::class)->handle('demo.expense.manager', null, [
        'escalate_after_hours' => 1,
        'escalate_to_role' => Role::Owner->value,
    ]);
    event(new DemoNotifiableEvent($this->branchA, actionKey: 'expense:8'));
    event(new DemoActionResolved('expense:8'));

    expect(app(EscalateOverdueItems::class)->handle(CarbonImmutable::parse('2027-03-02 09:00:00', 'UTC')))->toBe(0);
});
