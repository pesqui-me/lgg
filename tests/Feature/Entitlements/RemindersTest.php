<?php

declare(strict_types=1);

use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Clients\Actions\MergeClients;
use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Clients\Livewire\ClientJournalPanel;
use App\Modules\Clients\Models\Person;
use App\Modules\Entitlements\Actions\CancelEntitlement;
use App\Modules\Entitlements\Actions\CopyEntitlementRules;
use App\Modules\Entitlements\Actions\GrantEntitlement;
use App\Modules\Entitlements\Actions\PauseEntitlement;
use App\Modules\Entitlements\Actions\RecordEntry;
use App\Modules\Entitlements\Actions\RecordRenewalAnswer;
use App\Modules\Entitlements\Actions\SendDueReminders;
use App\Modules\Entitlements\Actions\SwitchReminder;
use App\Modules\Entitlements\Data\DueReminder;
use App\Modules\Entitlements\Data\GrantInput;
use App\Modules\Entitlements\Enums\ReminderKind;
use App\Modules\Entitlements\Enums\ReminderStatus;
use App\Modules\Entitlements\Enums\RenewalAnswer;
use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Entitlements\Jobs\SendMemberReminder;
use App\Modules\Entitlements\Livewire\EntitlementRulesSettings;
use App\Modules\Entitlements\Livewire\Renewals;
use App\Modules\Entitlements\Mail\MemberReminderMail;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Models\EntitlementReminder;
use App\Modules\Entitlements\Queries\BranchRules;
use App\Modules\Entitlements\Queries\DueReminders;
use App\Modules\Entitlements\Queries\ReminderGrid;
use App\Modules\Entitlements\Queries\ReminderMessage;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Notifications\Models\StaffNotification;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Payments\Actions\UpdatePaymentProviders;
use App\Support\Branches\BranchContext;
use App\Support\Clients\EntrySource;
use App\Support\Notifications\RuleSwitches;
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
    $this->branch = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'));
    $this->other = app(CreateBranch::class)->handle(new NewBranch('FID', 'Club Démo Fidjrossè', 'Africa/Porto-Novo'));
    $this->monthly = offerOnSale('Mensuel', OfferKind::Membership, [$this->branch->id => '15000', $this->other->id => '15000'], 1, DurationUnit::Month);
    $this->weekly = offerOnSale('Semaine', OfferKind::Membership, [$this->branch->id => '5000'], 1, DurationUnit::Week);
    $this->pass = offerOnSale('Carnet 3', OfferKind::Pass, [$this->branch->id => '8000'], 3, DurationUnit::Month, 3);
    $this->reception = app(InviteStaff::class)->handle(new NewStaff('Aïcha Démo', 'accueil@example.test', Role::Reception, $this->branch->id));
    $this->manager = app(InviteStaff::class)->handle(new NewStaff('Gérant Démo', 'gerant@example.test', Role::Manager, $this->branch->id));
    $this->director = app(InviteStaff::class)->handle(new NewStaff('Direction Démo', 'direction@example.test', Role::Director));

    // Un mois finit la veille du même jour du mois suivant.
    [$this->ada, $this->adaRight] = reminderClient($this, 'Ada', '2026-11-17', 'ada@example.test');   // finit le 16 : dans 6 jours
    [$this->ben, $this->benRight] = reminderClient($this, 'Ben', '2026-11-12', 'ben@example.test');   // finit le 11 : demain
    [$this->cid, $this->cidRight] = reminderClient($this, 'Cid', '2026-11-07');                       // fini le 6 : il y a 4 jours, sans e-mail
    [$this->dan, $this->danRight] = reminderClient($this, 'Dan', '2026-11-07', 'dan@example.test');   // fini le 6, ne renouvelle pas
    app(RecordRenewalAnswer::class)->handle($this->danRight, RenewalAnswer::NotRenewing, 'moving');
    [$this->eli] = reminderClient($this, 'Eli', '2026-11-17', 'eli@example.test');                   // finit le 16, suite déjà payée
    reminderRight($this, $this->eli, '2026-12-17');
    [$this->fay] = reminderClient($this, 'Fay', '2026-12-10', 'fay@example.test', $this->weekly);      // une semaine : pas de « 7 jours avant »
    // Gil : en pause du 1er au 12 décembre, reprend le 13 (dans 3 jours).
    [$this->gil, $this->gilRight] = reminderClient($this, 'Gil', '2026-11-20', 'gil@example.test');
    CarbonImmutable::setTestNow('2026-12-01 08:00:00');
    app(PauseEntitlement::class)->handle($this->gilRight, CarbonImmutable::parse('2026-12-01'), 12);
    // Hana : carnet de 3, une séance prise → 2 restantes. Gil aussi a un carnet à 2 séances.
    [$this->hana, $this->hanaPass] = reminderClient($this, 'Hana', '2026-12-01', 'hana@example.test', $this->pass);
    $this->gilPass = reminderRight($this, $this->gil, '2026-12-01', $this->pass);
    CarbonImmutable::setTestNow('2026-12-05 07:00:00');
    app(RecordEntry::class)->handle($this->hana->id, $this->branch->id, EntrySource::Desk);
    CarbonImmutable::setTestNow('2026-12-06 07:00:00');
    // Gil est en pause : la séance compte sur son carnet.
    app(RecordEntry::class)->handle($this->gil->id, $this->branch->id, EntrySource::Desk);
    CarbonImmutable::setTestNow('2026-12-10 10:00:00');
});

afterEach(fn () => CarbonImmutable::setTestNow());

/** @return array{0: Person, 1: Entitlement} */
function reminderClient(object $test, string $firstName, string $start, ?string $email = null, ?object $offer = null): array
{
    static $n = 30;
    $person = app(RegisterClient::class)->handle(new ClientInput($firstName, 'Démo', '+229 01 97 00 00 '.$n++, $email, homeBranchId: $test->branch->id));

    return [$person, reminderRight($test, $person, $start, $offer)];
}

function reminderRight(object $test, Person $person, string $start, ?object $offer = null): Entitlement
{
    return app(GrantEntitlement::class)->handle(new GrantInput($person->id, ($offer ?? $test->monthly)->public_id, $test->branch->id, CarbonImmutable::parse($start)));
}

/** @return list<array{0: int, 1: string}> */
function dueRows(object $test): array
{
    return array_map(fn (DueReminder $d): array => [$d->personId, $d->kind->value], app(DueReminders::class)->for($test->branch->id));
}

/** @return array<string, string> prénom => statut */
function reminderStatuses(): array
{
    return EntitlementReminder::query()->withoutGlobalScope('branch')->orderBy('id')->get()
        ->mapWithKeys(fn (EntitlementReminder $r): array => [explode(' ', (string) Person::query()->find($r->person_id)?->first_name)[0].':'.$r->kind->value => $r->status->value])
        ->all();
}

it('trouve les rappels du jour, les plus pressants d\'abord, sans les renouvelés ni ceux qui ont dit non', function (): void {
    expect(dueRows($this))->toBe([
        [$this->ben->id, 'ends_tomorrow'],
        [$this->cid->id, 'ended'],
        [$this->ada->id, 'ends_soon'],
        [$this->gil->id, 'pause_ends'],
        [$this->hana->id, 'pass_low'],
        [$this->gil->id, 'pass_low'],
    ])
        ->and(app(DueReminders::class)->for($this->other->id))->toBe([]);
});

it('envoie un e-mail par client et par jour, note les clients sans e-mail et prévient l\'équipe', function (): void {
    expect(app(SendDueReminders::class)->handle())->toBe(5);

    expect(reminderStatuses())->toBe([
        'Ben:ends_tomorrow' => 'sent',
        'Cid:ended' => 'no_email',
        'Ada:ends_soon' => 'sent',
        'Gil:pause_ends' => 'sent',
        'Hana:pass_low' => 'sent',
    ]);
    Mail::assertSent(MemberReminderMail::class, 4);
    Mail::assertSent(MemberReminderMail::class, fn (MemberReminderMail $m): bool => $m->hasTo('ben@example.test') && $m->content->subject === 'Votre abonnement finit demain');
    Mail::assertSent(MemberReminderMail::class, fn (MemberReminderMail $m): bool => $m->hasTo('ada@example.test') && $m->content->subject === 'Votre abonnement finit le mercredi 16 décembre');
    Mail::assertSent(MemberReminderMail::class, fn (MemberReminderMail $m): bool => $m->hasTo('gil@example.test') && $m->content->subject === 'Votre abonnement reprend le dimanche 13 décembre');
    Mail::assertSent(MemberReminderMail::class, fn (MemberReminderMail $m): bool => $m->hasTo('hana@example.test') && $m->content->subject === 'Plus que 2 séances sur votre carnet');

    // L'équipe : une notification par moment, pas une par client.
    $team = StaffNotification::query()->orderBy('id')->get();
    expect($team->where('event_key', 'entitlements.reminder_ends_soon')->pluck('staff_id')->all())->toBe([$this->manager->id])
        ->and($team->where('event_key', 'entitlements.reminder_ended')->first()?->data)->toMatchArray(['count' => 1, 'clients' => 'Cid Démo', 'link' => '/admin/relances'])
        ->and($team->where('event_key', 'entitlements.reminder_pause_ends')->pluck('staff_id')->all())->toBe([$this->reception->id])
        ->and($team->where('event_key', 'entitlements.reminder_pass_low')->first()?->data)->toMatchArray(['count' => 1, 'clients' => 'Hana Démo', 'link' => '/admin/relances?liste=carnets'])
        // La veille de la fin : le client seul, par défaut.
        ->and($team->where('event_key', 'entitlements.reminder_ends_tomorrow')->count())->toBe(0);

    // Un deuxième passage le même jour ne renvoie rien.
    expect(app(SendDueReminders::class)->handle())->toBe(0);
    Mail::assertSent(MemberReminderMail::class, 4);

    // Le lendemain, le carnet de Gil part à son tour.
    CarbonImmutable::setTestNow('2026-12-11 08:00:00');
    app(SendDueReminders::class)->handle();
    expect(reminderStatuses())->toHaveKey('Gil:pass_low', 'sent');
});

it('n\'envoie rien avant 8 h ni après 20 h, heure de la succursale', function (): void {
    CarbonImmutable::setTestNow('2026-12-10 06:30:00'); // 7 h 30 à Porto-Novo
    expect(app(SendDueReminders::class)->handle())->toBe(0);
    CarbonImmutable::setTestNow('2026-12-10 19:05:00'); // 20 h 05
    expect(app(SendDueReminders::class)->handle())->toBe(0);
    CarbonImmutable::setTestNow('2026-12-10 07:00:00'); // 8 h
    expect(app(SendDueReminders::class)->handle())->toBe(5);
    $this->artisan('entitlements:send-reminders')->assertSuccessful();
});

it('écrit le rappel dans la langue de la salle, avec le lien « Mon abonnement »', function (): void {
    app(SendDueReminders::class)->handle();
    $token = (string) $this->ada->fresh()?->card_token;

    Mail::assertSent(MemberReminderMail::class, function (MemberReminderMail $mail) use ($token): bool {
        $html = $mail->render();

        return $mail->hasTo('ada@example.test')
            && str_contains($html, 'Bonjour Ada,')
            && str_contains($html, "Votre abonnement «\u{00A0}Mensuel · 1 mois\u{00A0}» finit le mercredi 16 décembre.")
            && str_contains($html, "Pour continuer sans interruption, renouvelez-le à l'accueil de Club Démo Calavi.")
            && str_contains($html, 'Voir mon abonnement')
            && str_contains($html, route('clients.card.phone', $token))
            && str_contains($html, 'Message automatique de ');
    });
    // Sans e-mail, pas de jeton de carte créé pour rien.
    expect($this->cid->fresh()?->card_token)->toBeNull();
});

it('propose de renouveler en un clic quand le paiement en ligne est actif', function (): void {
    useLicence(['max_branches' => 2, 'modules' => ['online_payments']]);
    config(['payments.fedapay' => ['sandbox' => true, 'secret_key' => 'sk_test_demo', 'webhook_secret' => 'wh']]);
    app(UpdatePaymentProviders::class)->handle(['fedapay' => true]);

    app(SendDueReminders::class)->handle();

    Mail::assertSent(MemberReminderMail::class, fn (MemberReminderMail $m): bool => $m->hasTo('ada@example.test')
        && $m->content->button === 'Renouveler mon abonnement'
        && $m->content->lines[1] === 'Renouvelez-le en un clic depuis votre téléphone : il reprend à la suite, sans perdre de jours.');
    // Un carnet ne se renouvelle pas en ligne : l'accueil.
    Mail::assertSent(MemberReminderMail::class, fn (MemberReminderMail $m): bool => $m->hasTo('hana@example.test')
        && $m->content->button === 'Voir mon carnet'
        && $m->content->lines === ["Il vous reste 2 séances sur votre carnet «\u{00A0}Carnet 3 · 3 séances\u{00A0}». Il est valable jusqu'au dimanche 28 février.", "Pour continuer, prenez un nouveau carnet à l'accueil de Club Démo Calavi."]);
});

it('garde le moment sans e-mail quand la direction a coupé le rappel, et prévient l\'équipe', function (): void {
    app(SwitchReminder::class)->handle($this->branch->id, 'ends_soon', 'client', false);

    app(SendDueReminders::class)->handle();

    expect(reminderStatuses()['Ada:ends_soon'])->toBe('off');
    Mail::assertNotSent(MemberReminderMail::class, fn (MemberReminderMail $m): bool => $m->hasTo('ada@example.test'));
    expect(StaffNotification::query()->where('event_key', 'entitlements.reminder_ends_soon')->count())->toBe(1);
});

it('ne renvoie pas un e-mail en file pour un abonnement annulé entre-temps, ni à une adresse disparue', function (): void {
    $queued = fn (Entitlement $right, ReminderKind $kind): EntitlementReminder => EntitlementReminder::query()->create([
        'entitlement_id' => $right->id, 'person_id' => $right->person_id, 'branch_id' => $this->branch->id,
        'kind' => $kind, 'due_on' => '2026-12-16', 'status' => ReminderStatus::Queued,
    ]);
    $ada = $queued($this->adaRight, ReminderKind::EndsSoon);
    app(CancelEntitlement::class)->handle($this->adaRight, 'Erreur de saisie');
    $cid = $queued($this->cidRight, ReminderKind::Ended);

    dispatch_sync(new SendMemberReminder($ada->id));
    dispatch_sync(new SendMemberReminder($cid->id));
    (new SendMemberReminder($ada->id))->failed(new RuntimeException('550 ada@example.test unknown'));

    expect($ada->fresh()?->status)->toBe(ReminderStatus::Failed)
        ->and($ada->fresh()?->error)->toBe('RuntimeException')
        ->and($cid->fresh()?->status)->toBe(ReminderStatus::NoEmail);
    Mail::assertNotSent(MemberReminderMail::class);
});

it('allume et éteint les cases de la grille « Qui est prévenu, et quand »', function (): void {
    $grid = app(ReminderGrid::class);
    $switch = app(SwitchReminder::class);
    $id = $this->branch->id;

    expect($grid->state('ends_soon', $id))->toBe(['client' => true, 'reception' => false, 'manager' => true, 'director' => false])
        ->and($grid->state('ends_tomorrow', $id))->toBe(['client' => true, 'reception' => false, 'manager' => false, 'director' => false])
        ->and($grid->state('pause_requested', $id))->toBe(['client' => null, 'reception' => true, 'manager' => true, 'director' => false]);

    $switch->handle($id, 'ends_soon', 'client', false);
    $switch->handle($id, 'ends_soon', 'director', true);
    $switch->handle($id, 'ends_soon', 'manager', false);
    // Le dernier rôle retiré coupe la règle ; en rallumer un la remet en route.
    $switch->handle($id, 'ends_soon', 'director', false);
    expect($grid->state('ends_soon', $id))->toBe(['client' => false, 'reception' => false, 'manager' => false, 'director' => false])
        ->and(app(BranchRules::class)->reminds(ReminderKind::EndsSoon, $id))->toBeFalse()
        ->and(app(BranchRules::class)->reminds(ReminderKind::EndsSoon, $this->other->id))->toBeTrue();
    $switch->handle($id, 'ends_tomorrow', 'reception', true);
    expect(app(RuleSwitches::class)->roles('entitlements.reminder_ends_tomorrow.team', $id))->toBe(['reception'])
        ->and(app(RuleSwitches::class)->roles('entitlements.reminder_ends_tomorrow.team', $this->other->id))->toBe([]);

    // Recopié vers l'autre succursale avec les autres règles.
    app(CopyEntitlementRules::class)->handle($id, [$this->other->id]);
    expect($grid->state('ends_soon', $this->other->id))->toBe($grid->state('ends_soon', $id))
        ->and($grid->state('ends_tomorrow', $this->other->id))->toBe($grid->state('ends_tomorrow', $id));

    $refused = function (callable $action): string {
        try {
            $action();
        } catch (EntitlementRefused $e) {
            return $e->getMessage();
        }

        return '';
    };
    expect($refused(fn () => $switch->handle($id, 'pause_requested', 'client', true)))->toBe('Cette case n\'existe pas.')
        ->and($refused(fn () => $switch->handle($id, 'ends_soon', 'coach', true)))->toBe('Cette case n\'existe pas.');
});

it('montre la grille à la direction, avec l\'aperçu de l\'e-mail', function (): void {
    Livewire::actingAs($this->director)->test(EntitlementRulesSettings::class)
        ->assertSee(['Qui est prévenu, et quand', 'Fin d\'abonnement · 7 jours avant', 'Carnet presque fini', 'Toutes les notifications'])
        ->assertSee('Votre abonnement finit le {date}')
        ->assertSee("Votre abonnement «\u{00A0}{formule}\u{00A0}» finit le {date}.")
        ->assertSee("Pour continuer sans interruption, renouvelez-le à l'accueil de Club Démo Calavi.")
        ->call('pick', $this->branch->id)
        ->call('notify', 'pass_low', 'manager')
        ->assertSet('notice', 'Gérant : prévenu')
        ->call('notify', 'pass_low', 'client')
        ->assertSet('notice', 'Client : plus d\'e-mail pour ce moment')
        ->assertSee('Pas de message au client : la case Client est éteinte.');

    expect(app(ReminderGrid::class)->state('pass_low', $this->branch->id))->toBe(['client' => false, 'reception' => true, 'manager' => true, 'director' => false]);

    foreach ([$this->reception, $this->manager] as $staff) {
        Livewire::actingAs($staff)->test(EntitlementRulesSettings::class)->assertForbidden();
    }
});

it('dit dans Relances quels e-mails sont partis et qui prévenir à la main', function (): void {
    app(SendDueReminders::class)->handle();
    app(BranchContext::class)->set($this->branch->id);

    Livewire::actingAs($this->reception)->test(Renewals::class)
        ->assertSee(['Messages automatiques', 'Partis seuls ces 7 derniers jours', 'Fins d\'abonnement', 'Ici, il ne reste que les relances à faire à la main.'])
        ->assertSee("1 client sans e-mail\u{00A0}: à prévenir sur WhatsApp, il est signalé dans la liste.")
        ->assertSeeInOrder(['Ben Démo', 'E-mail de rappel parti aujourd\'hui', 'Cid Démo', "Pas d'e-mail sur sa fiche\u{00A0}: prévenez-le sur WhatsApp"])
        ->assertDontSee('Qui est prévenu, et quand');

    Livewire::actingAs($this->reception)->withQueryParams(['liste' => 'pauses'])->test(Renewals::class)
        ->assertSee(['Gil Démo', 'E-mail de rappel parti aujourd\'hui']);

    // Le lendemain : « parti hier ».
    CarbonImmutable::setTestNow('2026-12-11 08:00:00');
    Livewire::withQueryParams([])->actingAs($this->director)->test(Renewals::class)
        ->assertSee(['Ben Démo', 'E-mail de rappel parti hier', 'Qui est prévenu, et quand']);
});

it('note les rappels dans le journal du client et les garde à la fusion', function (): void {
    app(SendDueReminders::class)->handle();
    app(BranchContext::class)->set($this->branch->id);

    Livewire::actingAs($this->reception)->test(ClientJournalPanel::class, ['personId' => $this->ada->id])
        ->assertSee("E-mail automatique (Mensuel · 1 mois)\u{00A0}: fin dans 7 jours");
    Livewire::actingAs($this->reception)->test(ClientJournalPanel::class, ['personId' => $this->cid->id])
        ->assertSee("Rappel automatique non envoyé, pas d'e-mail (Mensuel · 1 mois)\u{00A0}: fini depuis 3 jours");

    app(MergeClients::class)->handle($this->ada->fresh(), $this->cid->fresh(), $this->director->id);
    expect(EntitlementReminder::query()->withoutGlobalScope('branch')->where('person_id', $this->ada->id)->count())->toBe(2);
});

it('n\'affiche « Renouveler » dans l\'aperçu que pour un abonnement', function (): void {
    $message = app(ReminderMessage::class);

    expect($message->sample(ReminderKind::EndsSoon, 'Club Démo Calavi', 'fr', true)->button)->toBe('Renouveler mon abonnement')
        ->and($message->sample(ReminderKind::Ended, 'Club Démo Calavi', 'fr', true)->button)->toBe('Reprendre mon abonnement')
        ->and($message->sample(ReminderKind::PassLow, 'Club Démo Calavi', 'fr', true)->button)->toBe('Voir mon carnet')
        ->and($message->sample(ReminderKind::PauseEnds, 'Club Démo Calavi', 'fr', true)->button)->toBe('Voir mon abonnement')
        ->and($message->sample(ReminderKind::EndsSoon, 'Club Démo Calavi', 'en', false)->lines)->toBe([
            'Your membership “{plan}” ends on {date}.',
            'To carry on without a break, renew it at the Club Démo Calavi front desk.',
        ]);
});
