<?php

declare(strict_types=1);

use App\Modules\Identity\Actions\AssignRole;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Mail\InvitationMail;
use App\Modules\Identity\Models\Staff;
use App\Modules\Notifications\Actions\MarkAsRead;
use App\Modules\Notifications\Actions\ResetRule;
use App\Modules\Notifications\Actions\UpdatePreference;
use App\Modules\Notifications\Actions\UpdateRule;
use App\Modules\Notifications\Enums\DeliveryStatus;
use App\Modules\Notifications\Exceptions\InvalidRule;
use App\Modules\Notifications\Mail\NotificationMail;
use App\Modules\Notifications\Models\NotificationDelivery;
use App\Modules\Notifications\Models\StaffNotification;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Support\Notifications\Channel;
use App\Support\Notifications\Condition;
use App\Support\Notifications\EventDefinition;
use App\Support\Notifications\Importance;
use App\Support\Notifications\NotificationCatalog;
use App\Support\Notifications\Recipient;
use App\Support\Notifications\Rule;
use App\Support\Notifications\Timing;
use Illuminate\Support\Facades\Mail;
use Tests\Fixtures\DemoActionResolved;
use Tests\Fixtures\DemoNotifiableEvent;

beforeEach(function (): void {
    Mail::fake();
    useLicence(['max_branches' => 2]);

    $invite = fn (string $email, Role $role, ?int $branch): Staff => app(InviteStaff::class)
        ->handle(new NewStaff('Personne Démo', $email, $role, $branch));

    $this->owner = $invite('owner@example.test', Role::Owner, null);
    $this->branchA = app(CreateBranch::class)->handle(new NewBranch('A', 'Club Démo A', 'Africa/Porto-Novo'))->id;
    $this->branchB = app(CreateBranch::class)->handle(new NewBranch('B', 'Club Démo B', 'Africa/Porto-Novo'))->id;
    $this->managerA = $invite('gerant-a@example.test', Role::Manager, $this->branchA);
    $this->managerB = $invite('gerant-b@example.test', Role::Manager, $this->branchB);
    $this->cashierA = $invite('caisse-a@example.test', Role::Cashier, $this->branchA);

    app(NotificationCatalog::class)->declare(new EventDefinition(
        'demo.expense_submitted',
        DemoNotifiableEvent::class,
        'notifications',
        ['label'],
        ['amount_minor'],
        [
            new Rule('demo.expense.manager', 'demo.expense_submitted', [Recipient::role('manager')], [Channel::InApp, Channel::Mail], Importance::Action),
            new Rule('demo.expense.owner', 'demo.expense_submitted', [Recipient::role('owner')], [Channel::InApp], condition: new Condition('amount_minor', '>', 100_000)),
        ],
    ));

    clearNotifications();
    Mail::fake();
});

function clearNotifications(): void
{
    NotificationDelivery::query()->delete();
    StaffNotification::query()->delete();
}

/**
 * @return list<int>
 */
function notifiedFor(string $ruleCode): array
{
    return StaffNotification::query()->where('rule_code', $ruleCode)->orderBy('staff_id')->pluck('staff_id')->map(intval(...))->all();
}

it('prévient le gérant de la succursale de l\'événement, jamais celui d\'une autre', function (): void {
    event(new DemoNotifiableEvent($this->branchA));

    expect(notifiedFor('demo.expense.manager'))->toBe([$this->managerA->id]);
    Mail::assertSent(NotificationMail::class, fn (NotificationMail $m): bool => $m->hasTo('gerant-a@example.test'));
    Mail::assertNotSent(NotificationMail::class, fn (NotificationMail $m): bool => $m->hasTo('gerant-b@example.test'));
});

it('n\'alerte la direction qu\'au-delà du seuil', function (): void {
    event(new DemoNotifiableEvent($this->branchA, amount: 50_000));
    expect(notifiedFor('demo.expense.owner'))->toBe([]);

    event(new DemoNotifiableEvent($this->branchA, amount: 150_000));
    expect(notifiedFor('demo.expense.owner'))->toBe([$this->owner->id]);
});

it('une succursale surcharge le seuil sans toucher aux autres', function (): void {
    app(UpdateRule::class)->handle('demo.expense.owner', $this->branchB, [
        'condition' => ['field' => 'amount_minor', 'operator' => '>', 'value' => 10_000],
    ]);

    event(new DemoNotifiableEvent($this->branchA, amount: 50_000));
    event(new DemoNotifiableEvent($this->branchB, amount: 50_000));

    expect(StaffNotification::query()->where('rule_code', 'demo.expense.owner')->pluck('branch_id')->all())->toBe([$this->branchB]);

    app(ResetRule::class)->handle('demo.expense.owner', $this->branchB);
    clearNotifications();
    event(new DemoNotifiableEvent($this->branchB, amount: 50_000));
    expect(notifiedFor('demo.expense.owner'))->toBe([]);
});

it('l\'organisation peut ajouter des destinataires et couper une règle', function (): void {
    app(UpdateRule::class)->handle('demo.expense.manager', null, [
        'recipients' => [Recipient::role('manager')->toArray(), Recipient::role('cashier')->toArray()],
    ]);
    event(new DemoNotifiableEvent($this->branchA));
    expect(notifiedFor('demo.expense.manager'))->toBe([$this->managerA->id, $this->cashierA->id]);

    app(UpdateRule::class)->handle('demo.expense.manager', null, ['active' => false]);
    clearNotifications();
    event(new DemoNotifiableEvent($this->branchA));
    expect(notifiedFor('demo.expense.manager'))->toBe([]);
});

it('refuse ce qu\'une succursale ne peut pas régler et les valeurs invalides', function (array $changes, ?bool $branch): void {
    app(UpdateRule::class)->handle('demo.expense.manager', $branch ? $this->branchA : null, $changes);
})->with([
    'canaux au niveau succursale' => [['channels' => ['sms']], true],
    'moment inconnu' => [['timing' => 'plus_tard'], null],
    'seuil invalide' => [['condition' => ['field' => 'amount_minor', 'operator' => '~', 'value' => 1]], null],
    'champ inconnu' => [['mandatory' => false], null],
])->throws(InvalidRule::class);

it('une personne choisit ses canaux ou coupe une règle', function (): void {
    app(UpdatePreference::class)->handle($this->managerA->id, 'demo.expense.manager', [Channel::InApp]);
    event(new DemoNotifiableEvent($this->branchA));
    Mail::assertNothingSent();
    expect(notifiedFor('demo.expense.manager'))->toBe([$this->managerA->id]);

    app(UpdatePreference::class)->handle($this->managerA->id, 'demo.expense.manager', null, muted: true);
    clearNotifications();
    event(new DemoNotifiableEvent($this->branchA));
    expect(notifiedFor('demo.expense.manager'))->toBe([]);
});

it('une règle obligatoire ne se coupe pas', function (): void {
    expect(fn () => app(UpdatePreference::class)->handle($this->managerA->id, 'identity.staff_invited.subject', null, muted: true))
        ->toThrow(InvalidRule::class)
        ->and(fn () => app(UpdateRule::class)->handle('identity.staff_invited.subject', null, ['active' => false]))
        ->toThrow(InvalidRule::class);
});

it('un élément à traiter disparaît pour tous quand l\'un le traite', function (): void {
    app(UpdateRule::class)->handle('demo.expense.manager', null, [
        'recipients' => [Recipient::role('manager')->toArray(), Recipient::role('owner')->toArray()],
    ]);
    event(new DemoNotifiableEvent($this->branchA, actionKey: 'expense:42'));
    expect(StaffNotification::query()->where('action_key', 'expense:42')->whereNull('resolved_at')->count())->toBe(2);

    event(new DemoActionResolved('expense:42'));

    expect(StaffNotification::query()->where('action_key', 'expense:42')->whereNull('resolved_at')->count())->toBe(0);
});

it('regroupe les envois rapprochés et met de côté ceux du résumé', function (): void {
    app(UpdateRule::class)->handle('demo.expense.manager', null, ['timing' => Timing::Grouped->value, 'group_minutes' => 30]);
    event(new DemoNotifiableEvent($this->branchA));
    event(new DemoNotifiableEvent($this->branchA));

    expect(NotificationDelivery::query()->orderBy('id')->pluck('status')->map->value->all())
        ->toBe([DeliveryStatus::Sent->value, DeliveryStatus::Grouped->value]);

    app(UpdateRule::class)->handle('demo.expense.manager', null, ['timing' => Timing::DailyDigest->value]);
    event(new DemoNotifiableEvent($this->branchA));
    expect(NotificationDelivery::query()->latest('id')->value('status'))->toBe(DeliveryStatus::Digest);
});

it('note un canal non configuré comme sauté dans le journal', function (): void {
    app(UpdateRule::class)->handle('demo.expense.manager', null, ['channels' => [Channel::InApp->value, Channel::WhatsApp->value]]);
    event(new DemoNotifiableEvent($this->branchA));

    $delivery = NotificationDelivery::query()->sole();
    expect($delivery->channel)->toBe(Channel::WhatsApp)
        ->and($delivery->status)->toBe(DeliveryStatus::Skipped)
        ->and($delivery->error)->toBe('channel_unavailable');
});

it('marque les notifications comme lues', function (): void {
    event(new DemoNotifiableEvent($this->branchA));

    expect(app(MarkAsRead::class)->handle($this->managerA->id))->toBe(1)
        ->and(StaffNotification::query()->whereNull('read_at')->count())->toBe(0);
});

it('accueille un nouveau membre (lien par e-mail, mot dans la cloche), et le prévient quand son rôle change', function (): void {
    $staff = app(InviteStaff::class)->handle(new NewStaff('Coach Démo', 'coach@example.test', Role::Coach, $this->branchA));

    Mail::assertSent(InvitationMail::class, fn (InvitationMail $mail): bool => $mail->hasTo('coach@example.test'));
    Mail::assertNotSent(NotificationMail::class);
    expect(notifiedFor('identity.staff_invited.subject'))->toBe([$staff->id])
        ->and(notifiedFor('identity.staff_role_assigned.subject'))->toBe([]);

    app(AssignRole::class)->handle($staff, Role::Reception, $this->branchA);

    expect(notifiedFor('identity.staff_role_assigned.subject'))->toBe([$staff->id]);
    Mail::assertSent(NotificationMail::class, 1);
});
