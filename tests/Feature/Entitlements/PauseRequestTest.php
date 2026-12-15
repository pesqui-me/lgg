<?php

declare(strict_types=1);

use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Clients\Actions\EraseClient;
use App\Modules\Clients\Actions\IssueCardToken;
use App\Modules\Clients\Actions\MergeClients;
use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Actions\RenewCardToken;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Clients\Livewire\ClientCardPanel;
use App\Modules\Clients\Models\Person;
use App\Modules\Entitlements\Actions\AcceptPauseRequest;
use App\Modules\Entitlements\Actions\CancelEntitlement;
use App\Modules\Entitlements\Actions\GrantEntitlement;
use App\Modules\Entitlements\Actions\PauseEntitlement;
use App\Modules\Entitlements\Actions\RecordEntry;
use App\Modules\Entitlements\Actions\RefusePauseRequest;
use App\Modules\Entitlements\Actions\RequestPause;
use App\Modules\Entitlements\Actions\UpdateEntitlementRules;
use App\Modules\Entitlements\Actions\WithdrawPauseRequest;
use App\Modules\Entitlements\Data\GrantInput;
use App\Modules\Entitlements\Data\PauseRules;
use App\Modules\Entitlements\Enums\PauseReason;
use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Entitlements\Livewire\ClientPauseRequests;
use App\Modules\Entitlements\Livewire\EntitlementRulesSettings;
use App\Modules\Entitlements\Livewire\MemberSubscription;
use App\Modules\Entitlements\Livewire\MemberVisits;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Models\EntitlementEvent;
use App\Modules\Entitlements\Models\EntitlementPauseRequest;
use App\Modules\Entitlements\Queries\BranchRules;
use App\Modules\Entitlements\Queries\MemberRights;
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

beforeEach(function (): void {
    $this->withoutVite();
    useLicence(['max_branches' => 2]);
    // Mardi 15 décembre 2026.
    CarbonImmutable::setTestNow('2026-12-15 10:00:00');
    $this->branch = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'));
    $this->other = app(CreateBranch::class)->handle(new NewBranch('FID', 'Club Démo Fidjrossè', 'Africa/Porto-Novo'));
    $this->monthly = offerOnSale('Mensuel', OfferKind::Membership, [$this->branch->id => '15000'], 1, DurationUnit::Month);
    $this->quarter = offerOnSale('Trimestriel', OfferKind::Membership, [$this->branch->id => '42000'], 3, DurationUnit::Month);
    $this->person = app(RegisterClient::class)->handle(new ClientInput('Afi', 'Démo', '+229 01 97 00 00 05'));
    $this->reception = app(InviteStaff::class)->handle(new NewStaff('Accueil Démo', 'accueil@example.test', Role::Reception, $this->branch->id));
    $this->manager = app(InviteStaff::class)->handle(new NewStaff('Gérant Démo', 'gerant@example.test', Role::Manager, $this->branch->id));
    $this->elsewhere = app(InviteStaff::class)->handle(new NewStaff('Accueil Ailleurs', 'ailleurs@example.test', Role::Reception, $this->other->id));
    $this->director = app(InviteStaff::class)->handle(new NewStaff('Direction Démo', 'direction@example.test', Role::Director));
    // Mensuel du 1er au 31 décembre, puis Trimestriel déjà payé « à la suite ».
    $this->right = app(GrantEntitlement::class)->handle(new GrantInput($this->person->id, $this->monthly->public_id, $this->branch->id, CarbonImmutable::parse('2026-12-01')));
    $this->token = app(IssueCardToken::class)->handle($this->person);
});

afterEach(fn () => CarbonImmutable::setTestNow());

function requestRefusal(callable $action): string
{
    try {
        $action();
    } catch (EntitlementRefused $e) {
        return $e->getMessage();
    }

    return '';
}

/** Les morceaux apparaissent dans cet ordre dans le HTML. */
function seesInOrder(string $html, array $parts): void
{
    $at = 0;
    foreach ($parts as $part) {
        $found = mb_strpos($html, e($part), $at);
        expect($found)->not->toBeFalse('« '.$part.' » manque après la position '.$at);
        $at = (int) $found + mb_strlen(e($part));
    }
}

function requestFor(object $test, string $from = '2026-12-21', int $days = 14, PauseReason $why = PauseReason::Travel): EntitlementPauseRequest
{
    return app(RequestPause::class)->handle($test->right->fresh(['pauses']), CarbonImmutable::parse($from), $days, $why);
}

describe('« Mon abonnement » sur le téléphone', function (): void {
    it('montre l\'abonnement, les jours restants, ce qui est déjà payé ensuite et les venues', function (): void {
        app(GrantEntitlement::class)->handle(new GrantInput($this->person->id, $this->quarter->public_id, $this->branch->id, CarbonImmutable::parse('2027-01-01')));
        app(RecordEntry::class)->handle($this->person->id, $this->branch->id, EntrySource::Desk, $this->reception->id);

        $page = $this->get(route('clients.card.phone', $this->token));
        expect((string) $page->headers->get('Cache-Control'))->toContain('no-store');
        $page->assertOk()
            ->assertSeeInOrder(['Bonjour Afi', 'Mon abonnement', 'Actif', 'Mensuel', 'Club Démo Calavi', '17', 'jours restants', 'aujourd\'hui compris',
                'Ensuite : Trimestriel · 3 mois,', 'Déjà payé.', 'Demander une pause', 'Ma carte', 'Mes venues', 'Ce lien est personnel'])
            ->assertSee('wire:snapshot', false);

        Livewire::test(MemberVisits::class, ['token' => $this->token])
            ->assertSeeInOrder(['Mes venues', '1', 'en 30 jours', "16\u{00A0}nov.", 'Aujourd\'hui'])
            ->assertSeeHtml('aria-label="1 venue sur les 30 derniers jours"');
    });

    it('propose demain puis les lundis, dans l\'abonnement payé, et montre ce que la pause change', function (): void {
        $sheet = Livewire::test(MemberSubscription::class, ['token' => $this->token])
            ->call('ask')
            ->assertSet('asking', true)
            ->assertSet('from', '2026-12-16')
            ->assertSet('days', '14');

        seesInOrder($sheet->html(), ['À partir du', 'Demain', "Lun.\u{00A0}21\u{00A0}déc.", "Lun.\u{00A0}28\u{00A0}déc.", 'Pendant', '7 jours', '14 jours', '21 jours', '30 jours', 'Pourquoi', 'Voyage']);
        $sheet->assertSee("Vous reprenez le mer.\u{00A0}30\u{00A0}déc.</b>", false)
            ->assertSee("Votre Mensuel · 1 mois finit alors le jeu.\u{00A0}14\u{00A0}janv. au lieu du 31\u{00A0}déc.</p>", false)
            ->assertSee('De 7 à 30 jours, une pause par mois. L\'accueil valide.');

        // Pour raison de santé : au-delà, certificat à l'accueil.
        $sheet->set('why', 'health')->assertSee('Pour plus de 30 jours, apportez un certificat médical à l\'accueil.');
    });

    it('en pause, dit quand le client reprend et ne propose pas les jours déjà en pause', function (): void {
        app(PauseEntitlement::class)->handle($this->right->fresh(['pauses']), CarbonImmutable::parse('2026-12-15'), 14);

        $page = Livewire::test(MemberSubscription::class, ['token' => $this->token])
            ->assertSee('En pause')
            ->assertSee('après la pause')
            ->assertSee("En pause jusqu'au lun.\u{00A0}28\u{00A0}déc. Vous reprenez le mar.\u{00A0}29\u{00A0}déc.")
            ->call('ask');
        expect(array_keys(app(MemberRights::class)->starts(app(MemberRights::class)->rights($this->person->id))))
            ->toBe(['2027-01-04', '2027-01-11']);
        $page->assertSet('from', '2027-01-04')->assertDontSee('Demain');
    });

    it('rappelle de renouveler quand l\'abonnement finit bientôt, et parle des carnets', function (): void {
        CarbonImmutable::setTestNow('2026-12-27 10:00:00');
        $pass = offerOnSale('Carnet', OfferKind::Pass, [$this->branch->id => '20000'], 3, DurationUnit::Month, sessions: 2);
        app(GrantEntitlement::class)->handle(new GrantInput($this->person->id, $pass->public_id, $this->branch->id, CarbonImmutable::parse('2026-12-20')));
        app(RecordEntry::class)->handle($this->person->id, $this->branch->id, EntrySource::Desk);

        Livewire::test(MemberSubscription::class, ['token' => $this->token])
            ->assertSee('Bientôt fini : passez à l\'accueil pour renouveler à la suite, sans perdre de jour.')
            ->assertSee('Mon carnet');
    });

    it('envoie la demande : l\'accueil et le gérant ont un élément à traiter qui mène à la fiche', function (): void {
        Livewire::test(MemberSubscription::class, ['token' => $this->token])
            ->call('ask')
            ->set('from', '2026-12-21')
            ->set('days', '14')
            ->call('send')
            ->assertSet('asking', false)
            ->assertSet('error', '')
            ->assertSee('Pause demandée')
            ->assertSee("du 21\u{00A0}déc. au 3\u{00A0}janv. L'accueil vous répond")
            ->assertSee('Retirer ma demande')
            ->assertDontSee('Demander une pause</button>', false);

        $request = EntitlementPauseRequest::query()->withoutGlobalScope('branch')->sole();
        expect($request->starts_on->toDateString())->toBe('2026-12-21')
            ->and($request->days)->toBe(14)
            ->and($request->reason_code)->toBe(PauseReason::Travel)
            ->and($request->isPending())->toBeTrue();

        // L'historique garde les dates, jamais le motif.
        $event = EntitlementEvent::query()->where('type', 'pause_requested')->sole();
        expect($event->data)->toBe(['from' => '2026-12-21', 'to' => '2027-01-03', 'days' => 14]);

        $notified = StaffNotification::query()->where('event_key', 'entitlements.pause_requested')->get();
        expect($notified->pluck('staff_id')->sort()->values()->all())->toBe(collect([$this->reception->id, $this->manager->id])->sort()->values()->all())
            ->and($notified->first()->action_key)->toBe('pause_request:'.$request->public_id);

        $item = app(StaffInbox::class)->latest($this->reception->id)[0];
        expect($item->title)->toBe('Pause demandée : Afi Démo')
            ->and($item->body)->toBe("Mensuel · 1 mois, 14 jours à partir du lun. 21 déc.\u{00A0}: à accepter ou refuser sur sa fiche.")
            ->and($item->link)->toBe('/admin/clients/'.$this->person->public_id.'#demande-pause')
            ->and($item->isOpenAction)->toBeTrue();
    });

    it('suit les mêmes règles qu\'à l\'accueil, une demande à la fois', function (): void {
        expect(requestRefusal(fn () => requestFor($this, '2026-12-21', 40)))->toBe('Une pause dure au plus 30 jours.')
            ->and(requestRefusal(fn () => requestFor($this, '2026-12-14')))->toBe('Une pause ne peut pas commencer dans le passé.');

        requestFor($this);
        expect(requestRefusal(fn () => requestFor($this, '2026-12-28', 7)))->toBe('Une demande de pause attend déjà la réponse de l\'accueil.');

        // La direction ferme les demandes depuis le téléphone : le bouton disparaît.
        EntitlementPauseRequest::query()->withoutGlobalScope('branch')->update(['withdrawn_at' => now()]);
        $rules = app(BranchRules::class)->pause($this->branch->id);
        app(UpdateEntitlementRules::class)->handle($this->branch->id, $rules->switched($rules->onePerMonth, $rules->medical, false), 30);
        expect(requestRefusal(fn () => requestFor($this)))->toStartWith('Les demandes de pause depuis le téléphone ne sont pas ouvertes');
        Livewire::test(MemberSubscription::class, ['token' => $this->token])->assertDontSee('Demander une pause');
    });

    it('montre la feuille avec la raison quand la pause n\'est pas possible', function (): void {
        app(PauseEntitlement::class)->handle($this->right->fresh(['pauses']), CarbonImmutable::parse('2026-12-16'), 7);

        Livewire::test(MemberSubscription::class, ['token' => $this->token])
            ->call('ask')
            ->set('from', '2026-12-28')
            ->assertSee('Déjà une pause en décembre : une seule par mois, sauf exception médicale.')
            ->assertSeeHtml('disabled');
    });

    it('le client retire sa demande : plus rien à traiter', function (): void {
        $request = requestFor($this);

        Livewire::test(MemberSubscription::class, ['token' => $this->token])
            ->call('withdraw')
            ->assertSee('Demander une pause')
            ->assertDontSee('Pause demandée');

        expect($request->fresh()->withdrawn_at)->not->toBeNull()
            ->and(StaffNotification::query()->where('event_key', 'entitlements.pause_requested')->whereNull('resolved_at')->count())->toBe(0)
            ->and(EntitlementEvent::query()->where('type', 'pause_withdrawn')->exists())->toBeTrue()
            ->and(requestRefusal(fn () => app(WithdrawPauseRequest::class)->handle($request->fresh())))->toBe('Cette demande a déjà sa réponse, ou le client l\'a retirée.');
    });
});

describe('réponse de l\'accueil', function (): void {
    it('accepte depuis la fiche : la pause est posée et le client peut être prévenu sur WhatsApp', function (): void {
        $request = requestFor($this);
        app(BranchContext::class)->set($this->branch->id);

        $banner = Livewire::actingAs($this->reception)->test(ClientPauseRequests::class, ['personId' => $this->person->id])
            ->assertSeeInOrder(['Pause demandée depuis le téléphone', 'Mensuel', "14 jours à partir du lun.\u{00A0}21\u{00A0}déc.", 'Voyage', "Reprise le lun.\u{00A0}4\u{00A0}janv.", "Mensuel · 1 mois finit alors le jeu.\u{00A0}14\u{00A0}janv. au lieu du 31\u{00A0}déc.", 'Accepter la pause', 'Refuser…'])
            ->call('accept', $request->public_id)
            ->assertDispatched('client-entitlements-changed')
            ->assertDispatched('pause-request-answered')
            ->assertSee('Pause acceptée.')
            ->assertSee('Prévenir sur WhatsApp');
        expect($banner->html())->toContain('https://wa.me/2290197000005?text=Bonjour%20Afi%2C%20votre%20pause%20est%20accept%C3%A9e');

        $request->refresh();
        $pause = $this->right->fresh(['pauses'])->pauses->sole();
        expect($request->accepted)->toBeTrue()
            ->and($request->decided_by)->toBe($this->reception->id)
            ->and($request->pause_id)->toBe($pause->id)
            ->and([$pause->starts_on->toDateString(), $pause->ends_on->toDateString()])->toBe(['2026-12-21', '2027-01-03'])
            ->and($pause->reason_code)->toBe(PauseReason::Travel)
            ->and(StaffNotification::query()->where('event_key', 'entitlements.pause_requested')->whereNull('resolved_at')->count())->toBe(0);

        Livewire::test(MemberSubscription::class, ['token' => $this->token])
            ->assertSee('Pause acceptée :')
            ->assertSee("du 21\u{00A0}déc. au 3\u{00A0}janv. Vous reprenez le lun.\u{00A0}4\u{00A0}janv.</span>", false);
    });

    it('acceptée après le jour demandé, la pause part d\'aujourd\'hui pour le même nombre de jours', function (): void {
        $request = requestFor($this, '2026-12-16', 7);
        CarbonImmutable::setTestNow('2026-12-18 09:00:00');

        app(AcceptPauseRequest::class)->handle($request, $this->manager->id);

        $pause = $this->right->fresh(['pauses'])->pauses->sole();
        expect([$pause->starts_on->toDateString(), $pause->ends_on->toDateString()])->toBe(['2026-12-18', '2026-12-24'])
            ->and(requestRefusal(fn () => app(AcceptPauseRequest::class)->handle($request->fresh(), $this->manager->id)))->toBe('Cette demande a déjà sa réponse, ou le client l\'a retirée.');
    });

    it('refuse en disant pourquoi : le client lit le motif, l\'historique ne le garde pas', function (): void {
        $request = requestFor($this);
        app(BranchContext::class)->set($this->branch->id);

        Livewire::actingAs($this->reception)->test(ClientPauseRequests::class, ['personId' => $this->person->id])
            ->call('startRefusal', $request->public_id)
            ->set('why', 'ok')
            ->call('refuse')
            ->assertSee('Dites au client pourquoi, en quelques mots (300 caractères au plus).')
            ->set('why', 'Fin d\'année chargée, passez nous voir.')
            ->call('refuse')
            ->assertSee('Demande refusée.');

        expect($request->fresh()->accepted)->toBeFalse()
            ->and($request->fresh()->refusal)->toBe('Fin d\'année chargée, passez nous voir.')
            ->and(EntitlementEvent::query()->where('type', 'pause_refused')->sole()->data)->toBe(['from' => '2026-12-21', 'to' => '2027-01-03', 'days' => 14])
            ->and($this->right->fresh(['pauses'])->pauses)->toHaveCount(0);

        Livewire::test(MemberSubscription::class, ['token' => $this->token])
            ->assertSee('Pause refusée :')
            ->assertSee("«\u{00A0}Fin d'année chargée, passez nous voir.\u{00A0}»")
            ->assertSee('Demander une pause');
    });

    it('n\'apparaît qu\'à la succursale de l\'abonnement, et seulement pour qui peut mettre en pause', function (): void {
        requestFor($this);

        app(BranchContext::class)->set($this->other->id);
        Livewire::actingAs($this->elsewhere)->test(ClientPauseRequests::class, ['personId' => $this->person->id])
            ->assertDontSee('Pause demandée depuis le téléphone');

        app(BranchContext::class)->set($this->branch->id);
        $coach = app(InviteStaff::class)->handle(new NewStaff('Coach Démo', 'coach@example.test', Role::Coach, $this->branch->id));
        Livewire::actingAs($coach)->test(ClientPauseRequests::class, ['personId' => $this->person->id])
            ->assertSee('Pause demandée depuis le téléphone')
            ->assertDontSee('Accepter la pause')
            ->call('accept', EntitlementPauseRequest::query()->withoutGlobalScope('branch')->sole()->public_id)
            ->assertForbidden();
    });

    it('dit quand la demande n\'est plus possible telle quelle (abonnement annulé entre-temps)', function (): void {
        requestFor($this);
        app(CancelEntitlement::class)->handle($this->right->fresh(), 'Erreur de saisie', $this->manager->id);
        app(BranchContext::class)->set($this->branch->id);

        Livewire::actingAs($this->manager)->test(ClientPauseRequests::class, ['personId' => $this->person->id])
            ->assertSee('Plus possible telle quelle')
            ->assertDontSee('Accepter la pause')
            ->assertSee('Refuser…');
    });

    it('note la demande dans le journal de la fiche', function (): void {
        requestFor($this);
        app(BranchContext::class)->set($this->branch->id);

        $this->actingAs($this->reception)->get(route('clients.show', $this->person->public_id))
            ->assertOk()
            ->assertSee('Pause demandée depuis le téléphone (Mensuel · 1 mois), du 21 déc. au 3 janv.')
            ->assertSee('id="demande-pause"', false);
    });
});

describe('lien de la carte et données du client', function (): void {
    it('« Nouveau lien » : l\'ancien lien ne marche plus, la fiche le dit', function (): void {
        app(BranchContext::class)->set($this->branch->id);
        Livewire::actingAs($this->reception)->test(ClientCardPanel::class, ['personId' => $this->person->id])
            ->assertSee('Nouveau lien')
            ->call('renew')
            ->assertSee('Nouveau lien créé : l\'ancien ne marche plus.');

        $fresh = Person::query()->findOrFail($this->person->id);
        expect($fresh->card_token)->not->toBe($this->token)
            ->and($fresh->card_renewed_by)->toBe($this->reception->id);

        $this->get(route('clients.card.phone', $this->token))->assertNotFound();
        $this->get(route('clients.card.phone', (string) $fresh->card_token))->assertOk()->assertSee('Bonjour Afi');
        Livewire::test(MemberSubscription::class, ['token' => $this->token])->assertSee('Ce lien ne marche plus.');

        Livewire::actingAs($this->reception)->test(ClientCardPanel::class, ['personId' => $this->person->id])
            ->assertSee('Nouveau lien depuis le 15 déc. : le client ne l\'a pas encore reçu.');
        $this->actingAs($this->reception)->get(route('clients.show', $this->person->public_id))
            ->assertSee('Nouveau lien de carte : l\'ancien ne marche plus');
    });

    it('éteint aussi le lien d\'un doublon fusionné dans la fiche', function (): void {
        $double = app(RegisterClient::class)->handle(new ClientInput('Afi', 'Démo-Double', '+229 01 97 00 00 06'));
        $old = app(IssueCardToken::class)->handle($double);
        app(MergeClients::class)->handle($this->person, $double);
        $this->get(route('clients.card.phone', $old))->assertOk();

        app(RenewCardToken::class)->handle($this->person->fresh());

        $this->get(route('clients.card.phone', $old))->assertNotFound();
    });

    it('suit une fusion et s\'efface avec le client', function (): void {
        $double = app(RegisterClient::class)->handle(new ClientInput('Afi', 'Démo-Double', '+229 01 97 00 00 06'));
        $doubleRight = app(GrantEntitlement::class)->handle(new GrantInput($double->id, $this->monthly->public_id, $this->branch->id, CarbonImmutable::parse('2026-12-01')));
        app(RequestPause::class)->handle($doubleRight->fresh(['pauses']), CarbonImmutable::parse('2026-12-21'), 7, PauseReason::Health);
        app(MergeClients::class)->handle($this->person, $double);

        $request = EntitlementPauseRequest::query()->withoutGlobalScope('branch')->sole();
        expect($request->person_id)->toBe($this->person->id);
        app(RefusePauseRequest::class)->handle($request, 'Pas de certificat pour une longue pause.', $this->manager->id);

        Entitlement::query()->withoutGlobalScope('branch')->update(['cancelled_at' => now()]);
        app(EraseClient::class)->handle($this->person->fresh(), $this->director->id);

        $request->refresh();
        expect($request->reason_code)->toBeNull()->and($request->refusal)->toBeNull();
    });

    it('la direction ouvre ou ferme les demandes depuis le téléphone, par succursale', function (): void {
        app(BranchContext::class)->set(null);
        Livewire::actingAs($this->director)->test(EntitlementRulesSettings::class)
            ->set('branchId', (string) $this->branch->id)
            ->assertSee('Le client demande sa pause depuis son téléphone')
            ->call('flip', 'phoneRequests');

        expect(app(BranchRules::class)->pause($this->branch->id)->phoneRequests)->toBeFalse()
            ->and(app(BranchRules::class)->pause($this->other->id)->phoneRequests)->toBeTrue()
            ->and((new PauseRules(7, 30, true, true, 90))->adjusted('max', 21)->phoneRequests)->toBeTrue()
            ->and((new PauseRules(7, 30, true, true, 90, false))->switched(false, true)->phoneRequests)->toBeFalse();
    });

    it('ne suit dans une notification qu\'un chemin de l\'application', function (): void {
        $request = requestFor($this);
        StaffNotification::query()->update(['data->link' => 'https://ailleurs.example.test/piege']);

        expect(app(StaffInbox::class)->latest($this->reception->id)[0]->link)->toBeNull();

        StaffNotification::query()->update(['data->link' => '//ailleurs.example.test']);
        expect(app(StaffInbox::class)->latest($this->reception->id)[0]->link)->toBeNull()
            ->and($request->public_id)->not->toBe('');
    });
});
