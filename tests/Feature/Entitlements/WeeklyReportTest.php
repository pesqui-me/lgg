<?php

declare(strict_types=1);

use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Entitlements\Actions\BlockAccess;
use App\Modules\Entitlements\Actions\CancelEntitlement;
use App\Modules\Entitlements\Actions\CloseBranch;
use App\Modules\Entitlements\Actions\GiftDays;
use App\Modules\Entitlements\Actions\GrantEntitlement;
use App\Modules\Entitlements\Actions\PauseEntitlement;
use App\Modules\Entitlements\Actions\RecordEntry;
use App\Modules\Entitlements\Actions\RecordRenewalAnswer;
use App\Modules\Entitlements\Actions\SendWeeklyReports;
use App\Modules\Entitlements\Actions\UndoEntry;
use App\Modules\Entitlements\Data\GrantInput;
use App\Modules\Entitlements\Data\WeekGesture;
use App\Modules\Entitlements\Enums\BlockReason;
use App\Modules\Entitlements\Enums\ClosureReason;
use App\Modules\Entitlements\Enums\EntitlementSource;
use App\Modules\Entitlements\Enums\GiftReason;
use App\Modules\Entitlements\Enums\PauseReason;
use App\Modules\Entitlements\Enums\RenewalAnswer;
use App\Modules\Entitlements\Livewire\EntitlementRulesSettings;
use App\Modules\Entitlements\Livewire\Renewals;
use App\Modules\Entitlements\Livewire\WeeklyReport;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Models\EntitlementWeeklyReport;
use App\Modules\Entitlements\Queries\WeeklyFigures;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Notifications\Models\StaffNotification;
use App\Modules\Notifications\Queries\StaffInbox;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Support\Branches\BranchContext;
use App\Support\Clients\EntrySource;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

/*
 * La semaine résumée : du lundi 7 au dimanche 13 décembre 2026 (Porto-Novo, UTC+1).
 * Arrivés à leur fin : Awa (9 déc., ne renouvelle pas : prix), Bruno (11 déc., renouvelé à la
 * suite), Céline (12 déc., rien de noté), Didier (7 déc., à rappeler). Hors semaine : Edem
 * (14 déc.). En pause : Grâce (10 au 16 déc.). Gestes : 3 jours offerts à Grâce, Céline
 * bloquée, l'abonnement d'Hervé annulé, une séance rendue à Inès, une fermeture notée.
 */
beforeEach(function (): void {
    $this->withoutVite();
    useLicence(['max_branches' => 2]);
    app()->setLocale('fr');
    CarbonImmutable::setTestNow('2026-12-01 09:00:00');
    $this->branch = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'));
    $this->other = app(CreateBranch::class)->handle(new NewBranch('FID', 'Club Démo Fidjrossè', 'Africa/Porto-Novo'));
    $this->monthly = offerOnSale('Mensuel', OfferKind::Membership, [$this->branch->id => '15000', $this->other->id => '15000'], 1, DurationUnit::Month);
    $this->pass = offerOnSale('Carnet', OfferKind::Pass, [$this->branch->id => '20000'], 3, DurationUnit::Month, 10);
    $this->reception = app(InviteStaff::class)->handle(new NewStaff('Aïcha Démo', 'accueil@example.test', Role::Reception, $this->branch->id));
    $this->manager = app(InviteStaff::class)->handle(new NewStaff('Rachid Démo', 'gerant@example.test', Role::Manager, $this->branch->id));
    $this->otherManager = app(InviteStaff::class)->handle(new NewStaff('Koffi Démo', 'gerant2@example.test', Role::Manager, $this->other->id));
    $this->director = app(InviteStaff::class)->handle(new NewStaff('Direction Démo', 'direction@example.test', Role::Director));

    $n = 10;
    $client = function (string $first) use (&$n): int {
        return app(RegisterClient::class)->handle(new ClientInput($first, 'Démo', '+229 01 97 00 00 '.$n++))->id;
    };
    $grant = fn (int $person, string $from, ?int $branch = null, ?string $offer = null): Entitlement => app(GrantEntitlement::class)->handle(
        new GrantInput($person, $offer ?? $this->monthly->public_id, $branch ?? $this->branch->id, CarbonImmutable::parse($from), EntitlementSource::Desk),
    );

    $this->awa = $grant($client('Awa'), '2026-11-10');
    $bruno = $client('Bruno');
    $this->bruno = $grant($bruno, '2026-11-12');
    $grant($bruno, '2026-12-12');
    $this->celine = $grant($client('Céline'), '2026-11-13');
    $this->didier = $grant($client('Didier'), '2026-11-08');
    $grant($client('Edem'), '2026-11-15');
    $this->grace = $grant($client('Grâce'), '2026-12-01');
    $this->herve = $grant($client('Hervé'), '2026-12-01');
    $this->ines = $client('Inès');
    $grant($this->ines, '2026-12-01', offer: $this->pass->public_id);
    // À Fidjrossè, un mensuel qui finit le 10 décembre.
    $this->fid = $grant($client('Fifi'), '2026-11-11', $this->other->id);

    // La semaine, dans l'ordre.
    CarbonImmutable::setTestNow('2026-12-07 09:00:00');
    app(RecordRenewalAnswer::class)->handle($this->didier, RenewalAnswer::CallBack, callOn: CarbonImmutable::parse('2026-12-16'), by: $this->reception->id);
    CarbonImmutable::setTestNow('2026-12-08 10:00:00');
    app(GiftDays::class)->handle($this->grace, 3, GiftReason::Breakdown, 'Clim en panne', $this->manager->id);
    app(RecordRenewalAnswer::class)->handle($this->awa, RenewalAnswer::NotRenewing, 'price', by: $this->reception->id);
    CarbonImmutable::setTestNow('2026-12-09 09:00:00');
    $entry = app(RecordEntry::class)->handle($this->ines, $this->branch->id, EntrySource::Desk, $this->reception->id);
    CarbonImmutable::setTestNow('2026-12-09 10:00:00');
    app(UndoEntry::class)->handle($entry, $this->manager->id, 'Badge scanné deux fois');
    app(PauseEntitlement::class)->handle($this->grace->fresh() ?? $this->grace, CarbonImmutable::parse('2026-12-10'), 7, 'Voyage', $this->reception->id, PauseReason::Travel);
    CarbonImmutable::setTestNow('2026-12-11 11:00:00');
    app(CancelEntitlement::class)->handle($this->herve, 'Vendu par erreur', $this->director->id);
    CarbonImmutable::setTestNow('2026-12-12 16:00:00');
    app(CloseBranch::class)->handle($this->branch->id, CarbonImmutable::parse('2026-12-24'), CarbonImmutable::parse('2026-12-25'), ClosureReason::Holiday, 'Noël', $this->director->id);
    // Dimanche 13 à 23 h 30, heure de Porto-Novo : encore dans la semaine.
    CarbonImmutable::setTestNow('2026-12-13 22:30:00');
    app(BlockAccess::class)->handle($this->celine->person_id, $this->branch->id, BlockReason::LentCard, $this->manager->id);
    // Lundi 14 à 0 h 30, heure de Porto-Novo : hors semaine.
    CarbonImmutable::setTestNow('2026-12-13 23:30:00');
    app(GiftDays::class)->handle($this->grace->fresh() ?? $this->grace, 2, GiftReason::Goodwill, null, $this->manager->id);

    // Mardi 15 décembre 2026, 11 h à Porto-Novo.
    CarbonImmutable::setTestNow('2026-12-15 10:00:00');
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
    app(BranchContext::class)->set(null);
});

describe('les chiffres de la semaine', function (): void {
    it('prend la dernière semaine finie, et ne va ni dans le futur ni trop loin', function (): void {
        $figures = app(WeeklyFigures::class);

        expect($figures->lastWeek($this->branch->id)->toDateString())->toBe('2026-12-07')
            ->and($figures->week($this->branch->id, '2026-12-16')->toDateString())->toBe('2026-12-07')
            ->and($figures->week($this->branch->id, '2026-12-02')->toDateString())->toBe('2026-11-30')
            ->and($figures->week($this->branch->id, 'n\'importe quoi')->toDateString())->toBe('2026-12-07')
            ->and($figures->week($this->branch->id, '2020-01-06')->toDateString())->toBe('2025-12-08');

        // Lundi à 0 h 30 à Porto-Novo (dimanche 23 h 30 UTC) : la semaine qui vient de finir.
        CarbonImmutable::setTestNow('2026-12-13 23:30:00');
        expect($figures->lastWeek($this->branch->id)->toDateString())->toBe('2026-12-07');
    });

    it('compte les fins, les renouvelés, les réponses et les motifs de la succursale', function (): void {
        $week = app(WeeklyFigures::class)->for($this->branch->id, CarbonImmutable::parse('2026-12-07'));

        expect($week->due())->toBe(4)
            ->and($week->renewed())->toBe(1)
            ->and($week->rate())->toBe(25)
            ->and(array_map(fn ($r) => $r->entitlementId, $week->lost()))->toBe([$this->didier->id, $this->awa->id, $this->celine->id])
            ->and($week->answerCounts())->toBe(['will_renew' => 0, 'call_back' => 1, 'not_renewing' => 1, 'none' => 1])
            ->and($week->reasons())->toBe(['price' => 1])
            ->and($week->paused())->toBe(1);

        // Fidjrossè a sa propre semaine.
        $fid = app(WeeklyFigures::class)->for($this->other->id, CarbonImmutable::parse('2026-12-07'));
        expect($fid->due())->toBe(1)->and($fid->gestures)->toBe([])->and($fid->pauses)->toBe([]);
    });

    it('relève les gestes de l\'équipe de la semaine, les plus récents d\'abord', function (): void {
        $week = app(WeeklyFigures::class)->for($this->branch->id, CarbonImmutable::parse('2026-12-07'));

        expect(array_map(fn (WeekGesture $g): string => $g->type, $week->gestures))->toBe(['block', 'closure', 'cancel', 'session', 'gift']);
        [$block, $closure, $cancel, $session, $gift] = $week->gestures;
        expect($gift->days)->toBe(3)->and($gift->by)->toBe($this->manager->id)->and($gift->reason)->toBe('Panne ou travaux · Clim en panne')
            ->and($block->reason)->toBe('Badge prêté')->and($block->personId)->toBe($this->celine->person_id)
            ->and($cancel->reason)->toBe('Vendu par erreur')->and($cancel->by)->toBe($this->director->id)
            ->and($session->reason)->toBe('Badge scanné deux fois')->and($session->by)->toBe($this->manager->id)
            ->and($closure->days)->toBe(2)->and($closure->from?->toDateString())->toBe('2026-12-24')->and($closure->reason)->toBe('Jour férié · Noël');
    });

    it('ne compte pas l\'entrée annulée d\'un abonnement : aucune séance n\'est rendue', function (): void {
        CarbonImmutable::setTestNow('2026-12-08 09:00:00');
        $entry = app(RecordEntry::class)->handle($this->bruno->person_id, $this->branch->id, EntrySource::Desk, $this->reception->id);
        CarbonImmutable::setTestNow('2026-12-08 10:00:00');
        app(UndoEntry::class)->handle($entry, $this->manager->id, 'Entrée notée par erreur');
        CarbonImmutable::setTestNow('2026-12-15 10:00:00');

        $week = app(WeeklyFigures::class)->for($this->branch->id, CarbonImmutable::parse('2026-12-07'));
        expect(array_values(array_filter($week->gestures, fn (WeekGesture $g): bool => $g->type === WeekGesture::SESSION)))->toHaveCount(1);
    });

    it('compte un client qui renouvelle en retard comme renouvelé', function (): void {
        app(GrantEntitlement::class)->handle(new GrantInput($this->celine->person_id, $this->monthly->public_id, $this->branch->id, CarbonImmutable::parse('2026-12-15'), EntitlementSource::Desk));

        $week = app(WeeklyFigures::class)->for($this->branch->id, CarbonImmutable::parse('2026-12-07'));
        expect($week->renewed())->toBe(2)->and($week->answerCounts()['none'])->toBe(0);
    });

    it('écrit le résumé de la notification', function (): void {
        $week = app(WeeklyFigures::class)->for($this->branch->id, CarbonImmutable::parse('2026-12-07'));

        expect(SendWeeklyReports::summary($week, 'fr'))->toBe("1 renouvelé sur 4 (25\u{00A0}%), 3 pas renouvelés, 1 client en pause, 5 gestes de l'équipe.")
            ->and(SendWeeklyReports::summary($week, 'en'))->toBe('1 renewed of 4 (25%), 3 not renewed, 1 client on pause, 5 team actions.')
            ->and(SendWeeklyReports::period(CarbonImmutable::parse('2026-12-07'), CarbonImmutable::parse('2026-12-13'), 'fr'))->toBe("du 7 au 13\u{00A0}déc.")
            ->and(SendWeeklyReports::period(CarbonImmutable::parse('2026-11-30'), CarbonImmutable::parse('2026-12-06'), 'fr'))->toBe("du 30\u{00A0}nov. au 6\u{00A0}déc.")
            ->and(SendWeeklyReports::period(CarbonImmutable::parse('2026-12-28'), CarbonImmutable::parse('2027-01-03'), 'fr'))->toBe("du 28\u{00A0}déc.\u{00A0}2026 au 3\u{00A0}janv.\u{00A0}2027");

        $fid = app(WeeklyFigures::class)->for($this->other->id, CarbonImmutable::parse('2026-12-07'));
        expect(SendWeeklyReports::summary($fid, 'fr'))->toBe('0 renouvelé sur 1, 1 pas renouvelé.');
    });
});

describe('le point du lundi', function (): void {
    it('part le lundi à 8 h au gérant et à la direction, une seule fois', function (): void {
        // Lundi 14 décembre, 7 h 45 à Porto-Novo : trop tôt.
        CarbonImmutable::setTestNow('2026-12-14 06:45:00');
        expect(app(SendWeeklyReports::class)->handle())->toBe(0)
            ->and(EntitlementWeeklyReport::query()->withoutGlobalScope('branch')->count())->toBe(0);

        CarbonImmutable::setTestNow('2026-12-14 07:15:00');
        expect(app(SendWeeklyReports::class)->handle())->toBe(2)
            ->and(app(SendWeeklyReports::class)->handle())->toBe(0);

        $notified = StaffNotification::query()->where('event_key', 'entitlements.weekly_report')->get();
        expect($notified->pluck('staff_id')->all())->toEqualCanonicalizing([$this->manager->id, $this->director->id, $this->otherManager->id, $this->director->id]);

        $item = app(StaffInbox::class)->latest($this->manager->id)[0];
        expect($item->title)->toBe('Point de la semaine · Club Démo Calavi')
            ->and($item->body)->toBe("Semaine du 7 au 13\u{00A0}déc. : 1 renouvelé sur 4 (25\u{00A0}%), 3 pas renouvelés, 1 client en pause, 5 gestes de l'équipe.")
            ->and($item->link)->toBe('/admin/relances/semaine?semaine=2026-12-07&succursale=CAL');
    });

    it('rattrape le mardi, pas après ; une semaine sans rien ne dérange personne', function (): void {
        // Le mensuel de Fidjrossè annulé ce mardi : rien à dire sur sa semaine.
        app(CancelEntitlement::class)->handle($this->fid, 'Vendu par erreur', $this->director->id);

        CarbonImmutable::setTestNow('2026-12-15 20:00:00');
        expect(app(SendWeeklyReports::class)->handle())->toBe(1);
        $rows = EntitlementWeeklyReport::query()->withoutGlobalScope('branch')->orderBy('branch_id')->get();
        expect($rows->pluck('notified')->all())->toBe([true, false])
            ->and($rows->pluck('week_starts_on')->map->toDateString()->all())->toBe(['2026-12-07', '2026-12-07'])
            ->and(StaffNotification::query()->where('event_key', 'entitlements.weekly_report')->where('staff_id', $this->otherManager->id)->exists())->toBeFalse()
            ->and(StaffNotification::query()->where('event_key', 'entitlements.weekly_report')->where('staff_id', $this->manager->id)->exists())->toBeTrue();

        EntitlementWeeklyReport::query()->withoutGlobalScope('branch')->delete();
        CarbonImmutable::setTestNow('2026-12-16 08:00:00');
        expect(app(SendWeeklyReports::class)->handle())->toBe(0);
    });

    it('a sa ligne dans la grille « Qui est prévenu »', function (): void {
        Livewire::actingAs($this->director)->test(EntitlementRulesSettings::class)
            ->assertSee('Point du lundi, 8')
            ->assertSee('Renouvelés, perdus et pourquoi, pauses, gestes de l\'équipe');
    });
});

describe('la page du point', function (): void {
    it('montre au gérant sa semaine : chiffres, pas renouvelés, motifs, pauses et gestes', function (): void {
        app(BranchContext::class)->set($this->branch->id);
        $html = Livewire::actingAs($this->manager)->test(WeeklyReport::class)
            ->assertOk()
            ->assertSee('Point de la semaine')
            ->assertSee('Semaine du 7 au 13')
            ->assertSee('Dernière semaine finie')
            ->assertSee('sur 4')
            ->assertSee('Awa Démo')
            ->assertSee('Ne renouvelle pas · prix')
            ->assertSee('Pas de réponse notée')
            ->assertDontSee('Bruno Démo')
            ->assertDontSee('Edem Démo')
            ->assertSee('Grâce Démo : 3 jours offerts')
            ->assertSee('Céline Démo : accès bloqué')
            ->assertSee('Hervé Démo : abonnement annulé')
            ->assertSee('Inès Démo : séance rendue')
            ->assertSee('Salle fermée du 24 au 25')
            ->assertSee('par Rachid Démo')
            ->assertSee("Du 10 au 16\u{00A0}déc. · Voyage")
            ->assertDontSee('Toutes les succursales')
            ->html();

        seesInOrder($html, ['Didier Démo', 'Awa Démo', 'Céline Démo']);
    });

    it('remonte les semaines, sans aller au-delà de la dernière finie', function (): void {
        app(BranchContext::class)->set($this->branch->id);
        Livewire::withQueryParams(['semaine' => '2026-11-30'])->actingAs($this->manager)->test(WeeklyReport::class)
            ->assertSee('Semaine du 30')
            ->assertSee('Chiffres à ce jour')
            ->assertSee('semaine=2026-12-07')
            ->assertSee('semaine=2026-11-23');
        Livewire::withQueryParams([]);
    });

    it('montre à la direction le total et une carte par succursale, puis le détail d\'une', function (): void {
        Livewire::actingAs($this->director)->test(WeeklyReport::class)
            ->assertSee('Toutes les succursales : le total de la semaine')
            ->assertSee('Club Démo Calavi')
            ->assertSee('Club Démo Fidjrossè')
            ->assertSee('sur 5')
            ->assertSee('succursale=FID')
            ->assertDontSee('Awa Démo');

        Livewire::withQueryParams(['succursale' => 'fid'])->actingAs($this->director)->test(WeeklyReport::class)
            ->assertSee('Fifi Démo')
            ->assertDontSee('Awa Démo')
            ->assertSee('Toutes les succursales');
        Livewire::withQueryParams([]);
    });

    it('est réservée au gérant et à la direction', function (): void {
        app(BranchContext::class)->set($this->branch->id);
        Livewire::actingAs($this->reception)->test(WeeklyReport::class)->assertForbidden();

        Livewire::actingAs($this->manager)->test(Renewals::class)->assertSee('Point de la semaine');
        Livewire::actingAs($this->reception)->test(Renewals::class)->assertDontSee('Point de la semaine');

        $this->actingAs($this->manager)->get(route('entitlements.weekly'))->assertOk();
    });
});
