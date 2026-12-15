<?php

declare(strict_types=1);

use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Clients\Actions\EraseClient;
use App\Modules\Clients\Actions\MergeClients;
use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Clients\Models\Person;
use App\Modules\Entitlements\Actions\AcceptGiftRequest;
use App\Modules\Entitlements\Actions\CancelEntitlement;
use App\Modules\Entitlements\Actions\CopyEntitlementRules;
use App\Modules\Entitlements\Actions\GiftDays;
use App\Modules\Entitlements\Actions\GrantEntitlement;
use App\Modules\Entitlements\Actions\RefuseGiftRequest;
use App\Modules\Entitlements\Actions\RequestGiftDays;
use App\Modules\Entitlements\Actions\SwitchReminder;
use App\Modules\Entitlements\Actions\UpdateEntitlementRules;
use App\Modules\Entitlements\Actions\WithdrawGiftRequest;
use App\Modules\Entitlements\Data\GrantInput;
use App\Modules\Entitlements\Enums\GiftReason;
use App\Modules\Entitlements\Enums\GiftStatus;
use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Entitlements\Journal\EntitlementJournal;
use App\Modules\Entitlements\Livewire\ClientEntitlements;
use App\Modules\Entitlements\Livewire\ClientGiftRequests;
use App\Modules\Entitlements\Livewire\EntitlementRulesSettings;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Models\EntitlementEvent;
use App\Modules\Entitlements\Models\EntitlementGift;
use App\Modules\Entitlements\Queries\BranchRules;
use App\Modules\Entitlements\Queries\ReminderGrid;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Permission;
use App\Modules\Identity\Enums\Role;
use App\Modules\Notifications\Models\StaffNotification;
use App\Modules\Notifications\Queries\StaffInbox;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Actions\UpdateSetting;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Organization\Enums\SettingScope;
use App\Modules\Sales\Actions\RecordSale;
use App\Modules\Sales\Data\NewSale;
use App\Modules\Sales\Data\SaleLineInput;
use App\Modules\Sales\Exceptions\SaleRefused;
use App\Modules\Sales\Livewire\SaleDesk;
use App\Modules\Sales\Models\Sale;
use App\Support\Branches\BranchContext;
use App\Support\Notifications\RuleSwitches;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    useLicence(['max_branches' => 2]);
    // Mardi 15 décembre 2026.
    CarbonImmutable::setTestNow('2026-12-15 10:00:00');
    $this->branch = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'));
    $this->other = app(CreateBranch::class)->handle(new NewBranch('FID', 'Club Démo Fidjrossè', 'Africa/Porto-Novo'));
    $this->monthly = offerOnSale('Mensuel', OfferKind::Membership, [$this->branch->id => '15000'], 1, DurationUnit::Month);
    $this->quarter = offerOnSale('Trimestriel', OfferKind::Membership, [$this->branch->id => '42000'], 3, DurationUnit::Month);
    $this->pass = offerOnSale('Carnet', OfferKind::Pass, [$this->branch->id => '20000'], 3, DurationUnit::Month, 10);
    $this->person = app(RegisterClient::class)->handle(new ClientInput('Afi', 'Démo', '+229 01 97 00 00 05'));
    $this->reception = app(InviteStaff::class)->handle(new NewStaff('Accueil Démo', 'accueil@example.test', Role::Reception, $this->branch->id));
    $this->manager = app(InviteStaff::class)->handle(new NewStaff('Gérant Démo', 'gerant@example.test', Role::Manager, $this->branch->id));
    $this->director = app(InviteStaff::class)->handle(new NewStaff('Direction Démo', 'direction@example.test', Role::Director));
    // Mensuel du 1er au 31 décembre, puis Trimestriel déjà payé « à la suite » (1er janv. → 31 mars).
    $this->right = giftGrant($this, $this->monthly, '2026-12-01');
    $this->next = giftGrant($this, $this->quarter, '2027-01-01');
});

afterEach(fn () => CarbonImmutable::setTestNow());

function giftGrant(object $test, object $offer, string $from): Entitlement
{
    return app(GrantEntitlement::class)->handle(new GrantInput($test->person->id, $offer->public_id, $test->branch->id, CarbonImmutable::parse($from)));
}

function giftRefusal(callable $action): string
{
    try {
        $action();
    } catch (EntitlementRefused $e) {
        return $e->getMessage();
    }

    return '';
}

describe('offrir des jours', function (): void {
    it('recule la fin, décale la suite déjà payée et prévient la direction quand c\'est le gérant', function (): void {
        $gift = app(GiftDays::class)->handle($this->right, 3, GiftReason::Breakdown, 'Clim en panne', $this->manager->id);

        expect($this->right->fresh(['pauses'])->endsOn()->toDateString())->toBe('2027-01-03')
            ->and($this->next->fresh()->starts_on->toDateString())->toBe('2027-01-04')
            ->and($this->next->fresh(['pauses'])->endsOn()->toDateString())->toBe('2027-04-03')
            ->and($gift->status())->toBe(GiftStatus::Granted)
            ->and($gift->granted_on->toDateString())->toBe('2026-12-15')
            ->and($gift->decided_by)->toBe($this->manager->id)
            ->and($gift->requested_by)->toBeNull();

        // L'historique de l'abonnement garde les dates et la catégorie, jamais la précision.
        $event = EntitlementEvent::query()->where('type', 'gifted')->sole();
        expect($event->data)->toBe(['days' => 3, 'from' => '2026-12-31', 'to' => '2027-01-03', 'reason' => 'breakdown'])
            ->and(EntitlementEvent::query()->where('type', 'shifted')->where('entitlement_id', $this->next->id)->exists())->toBeTrue();

        $notified = StaffNotification::query()->where('event_key', 'entitlements.days_gifted')->get();
        expect($notified->pluck('staff_id')->all())->toBe([$this->director->id]);
        $item = app(StaffInbox::class)->latest($this->director->id)[0];
        expect($item->title)->toBe("Jours offerts\u{00A0}: Afi Démo")
            ->and($item->body)->toBe('3 j sur Mensuel · 1 mois · Panne ou travaux · par Gérant Démo.')
            ->and($item->link)->toBe('/admin/clients/'.$this->person->public_id);

        // La direction offre sans limite, et ne se prévient pas elle-même.
        app(GiftDays::class)->handle($this->right->fresh(), 20, GiftReason::Goodwill, null, $this->director->id, unlimited: true);
        expect($this->right->fresh(['pauses'])->endsOn()->toDateString())->toBe('2027-01-23')
            ->and(StaffNotification::query()->where('event_key', 'entitlements.days_gifted')->count())->toBe(1);
    });

    it('tient la limite du mois du gérant, tous abonnements compris, et repart à zéro le mois suivant', function (): void {
        app(GiftDays::class)->handle($this->right, 5, GiftReason::Goodwill, null, $this->manager->id);

        expect(giftRefusal(fn () => app(GiftDays::class)->handle($this->next->fresh(), 3, GiftReason::Goodwill, null, $this->manager->id)))
            ->toBe('Ce client a déjà reçu 5 jour(s) offert(s) ce mois-ci ; au-delà de 7, c\'est la direction qui décide.')
            ->and(app(GiftDays::class)->handle($this->next->fresh(), 2, GiftReason::Goodwill, null, $this->manager->id)->days)->toBe(2);

        // La direction règle la limite par succursale ; à 0, tout passe par elle.
        app(UpdateSetting::class)->handle(BranchRules::GIFT_MAX, 0, SettingScope::Branch, $this->branch->id);
        CarbonImmutable::setTestNow('2027-01-02 10:00:00');
        expect(giftRefusal(fn () => app(GiftDays::class)->handle($this->next->fresh(), 1, GiftReason::Goodwill, null, $this->manager->id)))
            ->toContain('au-delà de 0');
        app(UpdateSetting::class)->handle(BranchRules::GIFT_MAX, 7, SettingScope::Branch, $this->branch->id);
        expect(app(GiftDays::class)->handle($this->next->fresh(), 7, GiftReason::Goodwill, null, $this->manager->id)->days)->toBe(7);
    });

    it('refuse un carnet, un abonnement annulé ou fini, une durée hors bornes et « Autre » sans précision', function (): void {
        $pass = giftGrant($this, $this->pass, '2026-12-01');
        $old = giftGrant($this, $this->monthly, '2026-10-01');
        app(CancelEntitlement::class)->handle($this->next, 'Erreur de saisie', $this->director->id);
        $gift = app(GiftDays::class);

        expect(giftRefusal(fn () => $gift->handle($pass, 3, GiftReason::Goodwill, null, $this->manager->id)))->toBe('On ne peut offrir des jours que sur un abonnement avec une date de fin, ni annulé ni fini.')
            ->and(giftRefusal(fn () => $gift->handle($this->next->fresh(), 3, GiftReason::Goodwill, null, $this->manager->id)))->toBe('On ne peut offrir des jours que sur un abonnement avec une date de fin, ni annulé ni fini.')
            ->and(giftRefusal(fn () => $gift->handle($old, 3, GiftReason::Goodwill, null, $this->manager->id)))->toBe('Cet abonnement est fini : vendez-en un nouveau plutôt que d\'offrir des jours.')
            ->and(giftRefusal(fn () => $gift->handle($this->right, 0, GiftReason::Goodwill, null, $this->manager->id)))->toBe('Offrez entre 1 et 90 jours.')
            ->and(giftRefusal(fn () => $gift->handle($this->right, 91, GiftReason::Goodwill, null, $this->director->id, unlimited: true)))->toBe('Offrez entre 1 et 90 jours.')
            ->and(giftRefusal(fn () => $gift->handle($this->right, 2, GiftReason::Other, '  ', $this->manager->id)))->toBe("Pour «\u{00A0}Autre\u{00A0}», précisez en quelques mots.")
            ->and(EntitlementGift::query()->count())->toBe(0);
    });
});

describe('demander à la direction', function (): void {
    it('envoie la demande à la direction, une à la fois, et ne change rien avant sa réponse', function (): void {
        app(GiftDays::class)->handle($this->right, 7, GiftReason::Goodwill, null, $this->manager->id);
        $request = app(RequestGiftDays::class)->handle($this->right->fresh(), 10, GiftReason::Breakdown, 'Douches fermées', $this->manager->id);

        expect($request->status())->toBe(GiftStatus::Pending)
            ->and($request->requested_by)->toBe($this->manager->id)
            ->and($this->right->fresh(['pauses'])->endsOn()->toDateString())->toBe('2027-01-07')
            ->and(giftRefusal(fn () => app(RequestGiftDays::class)->handle($this->next->fresh(), 2, GiftReason::Goodwill, null, $this->manager->id)))
            ->toBe('Une demande de jours offerts attend déjà la direction pour ce client.');

        $notified = StaffNotification::query()->where('event_key', 'entitlements.gift_requested')->sole();
        expect($notified->staff_id)->toBe($this->director->id)
            ->and($notified->action_key)->toBe('gift_request:'.$request->public_id);
        $item = app(StaffInbox::class)->latest($this->director->id)[0];
        expect($item->title)->toBe("Jours offerts à décider\u{00A0}: Afi Démo")
            ->and($item->body)->toBe('10 j sur Mensuel · 1 mois · Panne ou travaux · demandé par Gérant Démo. À accorder ou refuser sur sa fiche.')
            ->and($item->link)->toBe('/admin/clients/'.$this->person->public_id.'#jours-offerts')
            ->and($item->isOpenAction)->toBeTrue();
    });

    it('laisse la direction accorder depuis la fiche : la fin recule, le gérant le sait, le client peut être prévenu', function (): void {
        $request = app(RequestGiftDays::class)->handle($this->right, 10, GiftReason::Breakdown, 'Douches fermées', $this->manager->id);

        $panel = Livewire::actingAs($this->director)->test(ClientGiftRequests::class, ['personId' => $this->person->id])
            ->assertSeeInOrder(['Jours offerts à décider', 'demandé par Gérant Démo', '10 jours offerts', 'Mensuel · 1 mois', 'Panne ou travaux : Douches fermées',
                "Mensuel · 1 mois finit le dim.\u{00A0}10\u{00A0}janv. au lieu du 31\u{00A0}déc.", 'Offrir 10 jours', 'Refuser'])
            ->call('accept', $request->public_id)
            ->assertSet('error', '')
            ->assertDispatched('gift-request-answered')
            ->assertSee("10 jours offerts. Mensuel · 1 mois finit maintenant le dim.\u{00A0}10\u{00A0}janv.")
            ->assertSee('Prévenir sur WhatsApp');
        expect(urldecode((string) preg_match('/href="(https:\/\/wa\.me[^"]+)"/', $panel->html(), $m) ? $m[1] : ''))
            ->toContain('Bonjour Afi, nous vous offrons 10 jours : votre Mensuel · 1 mois finit maintenant le dim. 10 janv. À bientôt ! L\'équipe de');

        $request->refresh();
        expect($request->status())->toBe(GiftStatus::Granted)
            ->and($request->decided_by)->toBe($this->director->id)
            ->and($this->right->fresh(['pauses'])->endsOn()->toDateString())->toBe('2027-01-10')
            ->and($this->next->fresh()->starts_on->toDateString())->toBe('2027-01-11')
            ->and(StaffNotification::query()->where('event_key', 'entitlements.gift_requested')->whereNull('resolved_at')->count())->toBe(0);
        $item = app(StaffInbox::class)->latest($this->manager->id)[0];
        expect($item->title)->toBe("Jours offerts accordés\u{00A0}: Afi Démo")
            ->and($item->body)->toBe('La direction offre 10 j sur Mensuel · 1 mois. Vous pouvez prévenir le client.');

        // Une fois traitée, la demande ne se traite plus.
        expect(giftRefusal(fn () => app(AcceptGiftRequest::class)->handle($request, $this->director->id)))->toBe('Cette demande a déjà sa réponse.');
    });

    it('laisse la direction refuser avec un mot, et le gérant retirer sa demande', function (): void {
        app(BranchContext::class)->set($this->branch->id);
        $request = app(RequestGiftDays::class)->handle($this->right, 10, GiftReason::Goodwill, null, $this->manager->id);
        Livewire::actingAs($this->director)->test(ClientGiftRequests::class, ['personId' => $this->person->id])
            ->call('startRefusal', $request->public_id)
            ->set('why', 'Déjà 7 jours ce mois-ci, proposez une pause.')
            ->call('refuse')
            ->assertSet('error', '')
            ->assertDontSee('Jours offerts à décider');
        expect($request->fresh()->status())->toBe(GiftStatus::Refused)
            ->and($request->fresh()->refusal)->toBe('Déjà 7 jours ce mois-ci, proposez une pause.')
            ->and($this->right->fresh(['pauses'])->endsOn()->toDateString())->toBe('2026-12-31')
            ->and(app(StaffInbox::class)->latest($this->manager->id)[0]->title)->toBe("Jours offerts refusés\u{00A0}: Afi Démo");

        $again = app(RequestGiftDays::class)->handle($this->right->fresh(), 4, GiftReason::StaffError, null, $this->manager->id);
        Livewire::actingAs($this->manager)->test(ClientGiftRequests::class, ['personId' => $this->person->id])
            ->assertSee('Jours offerts : en attente de la direction')
            ->assertDontSee('Offrir 4 jours')
            ->call('withdraw', $again->public_id)
            ->assertSet('error', '');
        expect($again->fresh()->status())->toBe(GiftStatus::Withdrawn)
            ->and(StaffNotification::query()->where('event_key', 'entitlements.gift_requested')->whereNull('resolved_at')->count())->toBe(0);

        // Le gérant ne décide pas ; l'accueil ne voit pas ce bloc.
        $third = app(RequestGiftDays::class)->handle($this->right->fresh(), 4, GiftReason::StaffError, null, $this->manager->id);
        Livewire::actingAs($this->manager)->test(ClientGiftRequests::class, ['personId' => $this->person->id])
            ->call('accept', $third->public_id)
            ->assertForbidden();
        Livewire::actingAs($this->reception)->test(ClientGiftRequests::class, ['personId' => $this->person->id])
            ->assertForbidden();
        expect(app(RefuseGiftRequest::class)->handle($third, str_repeat('x', 10), $this->director->id)->status())->toBe(GiftStatus::Refused)
            ->and(giftRefusal(fn () => app(WithdrawGiftRequest::class)->handle($third, $this->manager->id)))->toBe('Cette demande a déjà sa réponse.');
    });
});

describe('le tiroir de la fiche', function (): void {
    it('montre la limite et ce qui change, offre les jours et propose de prévenir le client', function (): void {
        app(BranchContext::class)->set($this->branch->id);
        $sheet = Livewire::actingAs($this->manager)->test(ClientEntitlements::class, ['personId' => $this->person->id])
            ->assertDontSee('Ajouter le droit')
            ->assertSee('Offrir des jours')
            ->call('open', $this->right->public_id, 'gift');
        seesInOrder($sheet->html(), ['Offrir des jours', 'Combien de jours', '3 jours', 'Vous offrez seul jusqu\'à 7 jours par client et par mois à Club Démo Calavi.',
            'Pourquoi', 'Panne ou travaux', 'Geste commercial', 'Ce qui change',
            "Mensuel · 1 mois finit le dim.\u{00A0}3\u{00A0}janv. au lieu du 31\u{00A0}déc.",
            "Trimestriel · 3 mois, déjà payé, est décalé d'autant : 4\u{00A0}janv. → 3\u{00A0}avr.",
            'Rien n\'est encaissé', 'Offrir 3 jours']);
        $sheet->set('giftWhy', 'other')
            ->assertSee("Précision (obligatoire pour «\u{00A0}Autre\u{00A0}»)")
            ->call('gift')
            ->assertHasErrors('giftDetail')
            ->set('giftWhy', 'breakdown')
            ->call('gift')
            ->assertSet('error', '')
            ->assertSet('openAction', '')
            ->assertSee("3 jours offerts. Mensuel · 1 mois finit maintenant le dim.\u{00A0}3\u{00A0}janv.")
            ->assertSee('Prévenir sur WhatsApp')
            ->assertSee('dont 3 jours offerts')
            // Au-delà de la limite : la demande part à la direction.
            ->call('open', $this->right->public_id, 'gift')
            ->set('giftDays', '5')
            ->assertSee('Au-delà de votre limite')
            ->assertSee('Ce client a déjà reçu 3 jours offerts en décembre.')
            ->assertSee('Demander à la direction')
            ->call('askDirection')
            ->assertSet('error', '')
            ->assertDispatched('gift-requested');
        expect(EntitlementGift::query()->pending()->sole()->days)->toBe(5);

        // L'accueil ne voit pas le geste, et ne peut pas l'appeler.
        Livewire::actingAs($this->reception)->test(ClientEntitlements::class, ['personId' => $this->person->id])
            ->assertDontSee('Offrir des jours')
            ->call('open', $this->right->public_id, 'gift')
            ->call('gift')
            ->assertForbidden();

        // La direction n'a pas de limite.
        Livewire::actingAs($this->director)->test(ClientEntitlements::class, ['personId' => $this->person->id])
            ->call('open', $this->right->public_id, 'gift')
            ->set('giftDays', '30')
            ->assertSee('Pour la direction, pas de limite.')
            ->assertDontSee('Au-delà de votre limite')
            ->assertSee('Offrir 30 jours');
    });

    it('écrit les jours offerts dans le journal, les suit à la fusion et oublie la précision à l\'effacement', function (): void {
        app(GiftDays::class)->handle($this->right, 2, GiftReason::StaffError, 'Badge mal activé', $this->manager->id);
        $request = app(RequestGiftDays::class)->handle($this->right->fresh(), 9, GiftReason::Goodwill, null, $this->manager->id);
        app(RefuseGiftRequest::class)->handle($request, 'Trop pour un geste.', $this->director->id);

        $texts = array_map(fn ($e) => [$e->text, $e->detail], app(EntitlementJournal::class)->entries($this->person->id, 20));
        expect($texts)->toContain(['2 jours offerts sur Mensuel · 1 mois · Erreur de l\'équipe', 'Badge mal activé'])
            ->and($texts)->toContain(['Demande à la direction : 9 jours offerts sur Mensuel · 1 mois · Geste commercial', null])
            ->and($texts)->toContain(['La direction a refusé 9 jours offerts sur Mensuel · 1 mois', 'Trop pour un geste.']);

        $double = app(RegisterClient::class)->handle(new ClientInput('Afi', 'Démo Bis', '+229 01 97 00 00 06'));
        app(MergeClients::class)->handle(Person::query()->findOrFail($this->person->id), $double, $this->director->id);
        expect(EntitlementGift::query()->where('person_id', $this->person->id)->count())->toBe(2);
    });
});

describe('les règles et les droits', function (): void {
    it('laisse la direction régler la limite du gérant, la recopier, et choisir qui est prévenu', function (): void {
        Livewire::actingAs($this->director)->test(EntitlementRulesSettings::class)
            ->assertSee('Ce que le gérant fait seul')
            ->assertSee('Direction seule : annuler un abonnement')
            ->call('step', 'gift', -2)
            ->assertSet('error', '')
            ->call('put', 'gift', '40')
            ->assertSet('error', '');
        expect(app(BranchRules::class)->giftMax($this->branch->id))->toBe(30)
            ->and(fn () => app(UpdateEntitlementRules::class)->handle($this->branch->id, app(BranchRules::class)->pause($this->branch->id), 30, null, null, 31))
            ->toThrow(EntitlementRefused::class, 'Les jours offerts par le gérant vont de 0 à 30 par mois.');

        app(CopyEntitlementRules::class)->handle($this->branch->id, [$this->other->id]);
        expect(app(BranchRules::class)->giftMax($this->other->id))->toBe(30);

        // Les gestes de l'équipe : la direction (propriétaire et directeurs ensemble) est prévenue.
        $grid = app(ReminderGrid::class);
        expect($grid->state('days_gifted', $this->branch->id))->toBe(['client' => null, 'reception' => false, 'manager' => false, 'director' => true])
            ->and($grid->state('gift_requested', $this->branch->id)['director'])->toBeTrue();
        app(SwitchReminder::class)->handle($this->branch->id, 'days_gifted', 'director', false);
        expect(app(RuleSwitches::class)->roles('entitlements.days_gifted.direction', $this->branch->id))->toBe([])
            ->and(fn () => app(SwitchReminder::class)->handle($this->branch->id, 'days_gifted', 'client', true))->toThrow(EntitlementRefused::class);
        app(SwitchReminder::class)->handle($this->branch->id, 'days_gifted', 'director', true);
        expect(app(RuleSwitches::class)->roles('entitlements.days_gifted.direction', $this->branch->id))->toEqualCanonicalizing(['director', 'owner']);
    });

    it('réserve l\'annulation et les jours sans limite à la direction ; le poste d\'accueil n\'offre rien', function (): void {
        app(BranchContext::class)->set($this->branch->id);
        expect(Gate::forUser($this->manager)->allows('entitlements.gift'))->toBeTrue()
            ->and(Gate::forUser($this->manager)->allows('entitlements.gift_any'))->toBeFalse()
            ->and(Gate::forUser($this->manager)->allows('entitlements.cancel'))->toBeFalse()
            ->and(Gate::forUser($this->director)->allows('entitlements.gift_any'))->toBeTrue()
            ->and(Gate::forUser($this->reception)->allows('entitlements.gift'))->toBeFalse()
            ->and(Permission::station())->not->toContain(Permission::EntitlementsGift)
            ->and(Gate::forUser($this->manager)->allows('sales.give'))->toBeFalse()
            ->and(Gate::forUser($this->director)->allows('sales.give'))->toBeTrue();
    });
});

describe('un abonnement offert en entier', function (): void {
    it('devient une vente à 0 F avec un motif, par la direction seule', function (): void {
        app(BranchContext::class)->set($this->branch->id);
        $friend = app(RegisterClient::class)->handle(new ClientInput('Koffi', 'Démo', '+229 01 97 00 00 07'));

        Livewire::actingAs($this->manager)->test(SaleDesk::class, ['clientRef' => $friend->code])
            ->call('pickOffer', $this->monthly->offer->public_id)
            ->assertDontSee('Offrir (vente à 0 F)')
            ->call('toggleGift')
            ->assertForbidden();

        $desk = Livewire::actingAs($this->director)->test(SaleDesk::class, ['clientRef' => $friend->code])
            ->call('pickOffer', $this->monthly->offer->public_id)
            ->call('toggleGift')
            ->assertSet('gift', true)
            ->assertSee('Pourquoi c\'est offert (obligatoire)')
            ->assertSee('Offert')
            ->assertSee('Enregistrer · offert')
            ->assertDontSee('Espèces reçues')
            ->call('save')
            ->assertSee('Indiquez pourquoi c\'est offert.')
            ->set('discountReason', 'Gagnant du concours de Noël')
            ->call('save')
            ->assertSet('error', '')
            ->assertSee('Offert : rien encaissé')
            ->assertDontSee('Encaissé');
        $sale = Sale::query()->where('public_id', $desk->get('sold'))->sole();
        expect($sale->total_minor)->toBe(0)
            ->and($sale->discount_minor)->toBe($sale->subtotal_minor)
            ->and($sale->discount_reason)->toBe('Gagnant du concours de Noël')
            ->and($sale->payments()->count())->toBe(0)
            ->and(Entitlement::query()->where('person_id', $friend->id)->sole()->offer_code)->toBe($this->monthly->code);

        $this->actingAs($this->director)->get(route('sales.receipt', $sale->public_id))->assertOk()->assertSee('Offert');

        expect(fn () => app(RecordSale::class)->handle(new NewSale($friend->id, $this->branch->id, [new SaleLineInput($this->monthly->public_id, CarbonImmutable::parse('2027-02-01'))], [], gift: true)))
            ->toThrow(SaleRefused::class, 'Indiquez pourquoi c\'est offert.');
    });
});

it('efface la précision et le mot d\'un refus avec le client, et garde le motif', function (): void {
    app(GiftDays::class)->handle($this->right, 2, GiftReason::StaffError, 'Badge mal activé', $this->manager->id);
    $request = app(RequestGiftDays::class)->handle($this->right->fresh(), 9, GiftReason::Goodwill, 'Ami du gérant', $this->manager->id);
    app(RefuseGiftRequest::class)->handle($request, 'Non.', $this->director->id);
    app(CancelEntitlement::class)->handle($this->right->fresh(), 'Fin anticipée', $this->director->id);
    app(CancelEntitlement::class)->handle($this->next->fresh(), 'Fin anticipée', $this->director->id);

    app(EraseClient::class)->handle(Person::query()->findOrFail($this->person->id), $this->director->id);

    expect(EntitlementGift::query()->whereNotNull('detail')->orWhereNotNull('refusal')->count())->toBe(0)
        ->and(EntitlementGift::query()->pluck('reason')->map->value->all())->toBe(['staff_error', 'goodwill']);
});
