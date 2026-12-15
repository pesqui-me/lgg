<?php

declare(strict_types=1);

use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Clients\Actions\EraseClient;
use App\Modules\Clients\Actions\MergeClients;
use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Clients\Livewire\ClientJournalPanel;
use App\Modules\Clients\Models\Person;
use App\Modules\Entitlements\Actions\CancelEntitlement;
use App\Modules\Entitlements\Actions\ClearRenewalAnswer;
use App\Modules\Entitlements\Actions\GrantEntitlement;
use App\Modules\Entitlements\Actions\PauseEntitlement;
use App\Modules\Entitlements\Actions\RecordEntry;
use App\Modules\Entitlements\Actions\RecordRenewalAnswer;
use App\Modules\Entitlements\Actions\RequestPause;
use App\Modules\Entitlements\Data\EndingRight;
use App\Modules\Entitlements\Data\FollowUp;
use App\Modules\Entitlements\Data\GrantInput;
use App\Modules\Entitlements\Enums\PauseReason;
use App\Modules\Entitlements\Enums\RenewalAnswer;
use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Entitlements\Livewire\Renewals;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Models\RenewalResponse;
use App\Modules\Entitlements\Queries\EndingRights;
use App\Modules\Entitlements\Queries\EntitlementFigures;
use App\Modules\Entitlements\Queries\EntitlementTodos;
use App\Modules\Entitlements\Queries\FollowUpMessage;
use App\Modules\Entitlements\Queries\FollowUps;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Payments\Actions\UpdatePaymentProviders;
use App\Support\Branches\BranchContext;
use App\Support\Clients\EntrySource;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    Mail::fake();
    useLicence(['max_branches' => 2]);
    app()->setLocale('fr');
    // Jeudi 10 décembre 2026 à Porto-Novo.
    CarbonImmutable::setTestNow('2026-12-10 10:00:00');
    $this->branch = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'));
    $this->other = app(CreateBranch::class)->handle(new NewBranch('FID', 'Club Démo Fidjrossè', 'Africa/Porto-Novo'));
    $this->monthly = offerOnSale('Mensuel', OfferKind::Membership, [$this->branch->id => '15000', $this->other->id => '15000'], 1, DurationUnit::Month);
    $this->single = offerOnSale('Séance', OfferKind::Single, [$this->branch->id => '2000'], public: false);
    $this->reception = app(InviteStaff::class)->handle(new NewStaff('Aïcha Démo', 'accueil@example.test', Role::Reception, $this->branch->id));

    // Un mois finit la veille du même jour du mois suivant : début le 14 novembre, fin le 13 décembre.
    [$this->bio, $this->bioRight] = renewalClient($this, 'Bio', '+229 01 97 00 00 11', '2026-11-14'); // finit dans 3 jours
    [$this->kofi] = renewalClient($this, 'Kofi', '97 00 00 12', '2026-11-12');                     // finit demain, déjà renouvelé
    renewalRight($this, $this->kofi, '2026-12-12');
    [$this->sika, $this->sikaRight] = renewalClient($this, 'Sika', '+229 01 97 00 00 13', '2026-11-13'); // finit le 12, en pause 7 jours
    app(PauseEntitlement::class)->handle($this->sikaRight, CarbonImmutable::parse('2026-12-11'), 7);
    [$this->yao, $this->yaoRight] = renewalClient($this, 'Yao', '97 00 00 14', '2026-11-11');      // finit aujourd'hui
    [$this->afi, $afiRight] = renewalClient($this, 'Afi', '+229 01 97 00 00 15', '2026-11-15');    // annulé
    app(CancelEntitlement::class)->handle($afiRight, 'Erreur de saisie');
    [$this->ema, $this->emaRight] = renewalClient($this, 'Ema', '+229 01 97 00 00 16', '2026-11-05'); // fini depuis 6 jours
    // Une séance à l'unité finit le jour même : ce n'est pas un abonnement à relancer.
    $this->noe = app(RegisterClient::class)->handle(new ClientInput('Noé', 'Démo', '+229 01 97 00 00 17', homeBranchId: $this->branch->id));
    app(GrantEntitlement::class)->handle(new GrantInput($this->noe->id, $this->single->public_id, $this->branch->id, CarbonImmutable::parse('2026-12-10')));
});

afterEach(fn () => CarbonImmutable::setTestNow());

/** @return array{0: Person, 1: Entitlement} */
function renewalClient(object $test, string $firstName, string $phone, string $start, ?string $email = null): array
{
    $person = app(RegisterClient::class)->handle(new ClientInput($firstName, 'Démo', $phone, $email, homeBranchId: $test->branch->id));

    return [$person, renewalRight($test, $person, $start)];
}

function renewalRight(object $test, Person $person, string $start, ?string $duration = null): Entitlement
{
    return app(GrantEntitlement::class)->handle(new GrantInput($person->id, $duration ?? $test->monthly->public_id, $test->branch->id, CarbonImmutable::parse($start)));
}

/**
 * @param  list<EndingRight>  $rights
 * @return list<array{0: int, 1: string, 2: int}>
 */
function renewalRows(array $rights): array
{
    return array_map(fn (EndingRight $r): array => [$r->personId, $r->endsOn->toDateString(), $r->daysLeft], $rights);
}

/**
 * @param  list<FollowUp>  $rows
 * @return list<int>
 */
function followUpPeople(array $rows): array
{
    return array_map(fn (FollowUp $f): int => $f->personId, $rows);
}

function relances(object $test, ?string $tab = null): mixed
{
    app(BranchContext::class)->set($test->branch->id);

    return Livewire::actingAs($test->reception)->withQueryParams($tab === null ? [] : ['liste' => $tab])->test(Renewals::class);
}

it('liste les abonnements qui finissent, du plus proche au plus lointain, sans ceux déjà renouvelés', function (): void {
    $ending = app(EndingRights::class);
    $day = fn (string $d): CarbonImmutable => CarbonImmutable::parse($d);

    expect($ending->today($this->branch->id)->toDateString())->toBe('2026-12-10')
        ->and(renewalRows($ending->between($this->branch->id, $day('2026-12-10'), $day('2026-12-17'))))->toBe([
            [$this->yao->id, '2026-12-10', 0],
            [$this->bio->id, '2026-12-13', 3],
        ])
        // La pause recule la fin : du 12 au 19 décembre.
        ->and(renewalRows($ending->between($this->branch->id, $day('2026-12-18'), $day('2026-12-20'))))->toBe([
            [$this->sika->id, '2026-12-19', 9],
        ])
        ->and(renewalRows($ending->between($this->branch->id, $day('2026-12-03'), $day('2026-12-09'))))->toBe([
            [$this->ema->id, '2026-12-04', -6],
        ])
        ->and($ending->between($this->other->id, $day('2026-12-01'), $day('2026-12-31')))->toBe([])
        // Avec les renouvelés (chiffres du mois) : Kofi est compté, marqué renouvelé.
        ->and(array_map(fn (EndingRight $r): array => [$r->personId, $r->renewed], $ending->between($this->branch->id, $day('2026-12-11'), $day('2026-12-11'), withRenewed: true)))->toBe([
            [$this->kofi->id, true],
        ]);
});

it('met dans « Finit bientôt » les 7 jours à venir et les 7 jours passés, aujourd\'hui d\'abord', function (): void {
    expect(followUpPeople(app(FollowUps::class)->ending($this->branch->id)))->toBe([$this->yao->id, $this->bio->id, $this->ema->id])
        ->and(app(FollowUps::class)->ending($this->other->id))->toBe([]);

    relances($this)
        ->assertSee(['Relances', 'Finit bientôt', 'Pauses', 'Carnets presque finis', 'Réponses notées'])
        ->assertSee(['Yao Démo', 'Finit aujourd\'hui', 'Bio Démo', 'Finit dans 3 jours', "dim.\u{00A0}13\u{00A0}déc.", 'Ema Démo', 'Fini il y a 6 jours', "ven.\u{00A0}4\u{00A0}déc."])
        ->assertDontSee(['Kofi Démo', 'Afi Démo', 'Noé Démo', 'Sika Démo'])
        ->assertSee('tel:97000014', false)
        // « Sa réponse » : trois réponses, leurs précisions, et les jours de rappel (demain, lundi, vendredi).
        ->assertSee(['Sa réponse', 'Va renouveler', 'À rappeler', 'Ne renouvelle pas', 'Cette semaine', 'En ligne', 'Déménage', 'Santé', 'Ne vient plus'])
        ->assertSeeInOrder(['Demain', 'Lundi 14', 'Vendredi 18', 'Autre jour'])
        ->assertSee('Il est là ? Renouveler à la caisse');
});

it('compte les abonnés du jour, pauses comprises, sans les séances ni les droits annulés ou finis', function (): void {
    $figures = app(EntitlementFigures::class);
    $now = CarbonImmutable::now();

    // Bio, Kofi (une seule fois), Sika (sa pause commence demain) et Yao.
    expect($figures->figures($this->branch->id, $now->startOfDay(), $now)[0]->value)->toBe(4)
        ->and($figures->figures($this->branch->id, $now->startOfDay(), $now)[0]->comparable)->toBeFalse()
        ->and($figures->figures($this->branch->id, $now->startOfDay(), $now, flowsOnly: true))->toBe([])
        ->and($figures->figures($this->other->id, $now->startOfDay(), $now)[0]->value)->toBe(0);
});

it('met les clients à relancer aujourd\'hui dans les choses à faire de l\'accueil', function (): void {
    $todos = app(EntitlementTodos::class)->todos($this->branch->id);

    expect($todos)->toHaveCount(1)
        ->and($todos[0]->count)->toBe(1)
        ->and($todos[0]->route)->toBe('entitlements.renewals')
        ->and($todos[0]->parameters)->toBe([])
        ->and(app(EntitlementTodos::class)->todos($this->other->id))->toBe([]);

    // Une réponse notée retire Yao ; un rappel qui tombe aujourd'hui compte.
    app(RecordRenewalAnswer::class)->handle($this->yaoRight, RenewalAnswer::CallBack, callOn: CarbonImmutable::parse('2026-12-11'));
    expect(app(EntitlementTodos::class)->todos($this->branch->id))->toBe([]);
    CarbonImmutable::setTestNow('2026-12-11 08:00:00');
    expect(app(EntitlementTodos::class)->todos($this->branch->id)[0]->count)->toBe(1);
});

it('écrit le message WhatsApp de la relance, avec le lien wa.me pour un numéro international', function (): void {
    relances($this)
        ->call('whatsApp', $this->bioRight->public_id)
        ->assertSet('writing', $this->bioRight->public_id)
        ->assertSee('Bonjour Bio, votre abonnement « Mensuel · 1 mois » finit le dimanche 13 décembre. Passez à l\'accueil pour renouveler : il reprend à la suite, sans perdre de jours. L\'équipe de')
        ->assertSee('https://wa.me/2290197000011?text=', false)
        ->assertSee('Ouvrir dans WhatsApp')
        // Le numéro local de Yao : on ne devine pas le pays, le message se copie.
        ->call('whatsApp', $this->yaoRight->public_id)
        ->assertSet('waLink', null)
        ->assertSee('Bonjour Yao, votre abonnement « Mensuel · 1 mois » finit aujourd\'hui.')
        ->assertSee('Numéro sans indicatif pays')
        // Un second appui referme le message.
        ->call('whatsApp', $this->yaoRight->public_id)
        ->assertSet('writing', null);

    expect(app(FollowUpMessage::class)->for($this->emaRight, 'fr'))->toStartWith('Bonjour Ema, votre abonnement « Mensuel · 1 mois » a pris fin le vendredi 4 décembre. Vous nous manquez ! Passez à l\'accueil quand vous voulez pour reprendre.');
});

it('glisse le lien « Mon abonnement » dans le message quand le client peut renouveler en ligne', function (): void {
    useLicence(['max_branches' => 2, 'modules' => ['online_payments']]);
    config(['payments.fedapay' => ['sandbox' => true, 'secret_key' => 'sk_test_demo', 'webhook_secret' => 'wh']]);
    app(UpdatePaymentProviders::class)->handle(['fedapay' => true]);

    $message = app(FollowUpMessage::class)->for($this->bioRight->fresh(['pauses']), 'fr');
    $token = (string) $this->bio->fresh()?->card_token;

    expect($token)->not->toBe('')
        ->and($message)->toStartWith('Bonjour Bio, votre abonnement « Mensuel · 1 mois » finit le dimanche 13 décembre. Renouvelez en un clic, à la suite, sans perdre de jours : '.route('clients.card.phone', $token).' L\'équipe de ');
});

it('note « va renouveler cette semaine » : le client sort de la liste jusqu\'à lundi, puis revient s\'il n\'a pas renouvelé', function (): void {
    relances($this)
        ->call('answer', $this->bioRight->public_id, 'will_renew', 'this_week')
        ->assertSet('error', '')
        ->assertSet('notice', 'Bio va renouveler (cette semaine), c\'est noté.')
        ->assertDontSee('Bio Démo');

    $answer = RenewalResponse::query()->sole();
    expect($answer->answer)->toBe(RenewalAnswer::WillRenew)
        ->and($answer->detail)->toBe('this_week')
        ->and($answer->follow_up_on?->toDateString())->toBe('2026-12-14')
        ->and($answer->created_by)->toBe($this->reception->id)
        ->and($answer->branch_id)->toBe($this->branch->id);

    relances($this, 'notees')
        ->assertSee(['Bio Démo', 'Va renouveler · cette semaine', "Revient dans la liste le lun.\u{00A0}14\u{00A0}déc.", 'Noté par Aïcha Démo', 'Modifier']);
    CarbonImmutable::setTestNow('2026-12-14 08:00:00');
    relances($this, 'notees')->assertSee('De nouveau à relancer');
    CarbonImmutable::setTestNow('2026-12-10 10:00:00');

    // Lundi : toujours pas renouvelé, Bio revient, en tête, avec ce qu'il avait dit.
    CarbonImmutable::setTestNow('2026-12-14 08:00:00');
    expect(followUpPeople(app(FollowUps::class)->ending($this->branch->id))[0])->toBe($this->bio->id);
    relances($this)->assertSee(['Bio Démo', "Réponse du 10\u{00A0}déc.\u{00A0}: «\u{00A0}Va renouveler · cette semaine\u{00A0}». Pas encore renouvelé."]);
});

it('note un rappel : le client revient le jour choisi, en tête de liste', function (): void {
    relances($this)
        ->call('answer', $this->emaRight->public_id, 'call_back', '2026-12-12')
        ->assertSet('notice', "Rappel de Ema noté pour sam.\u{00A0}12\u{00A0}déc..")
        ->assertDontSee('Ema Démo');

    CarbonImmutable::setTestNow('2026-12-12 08:00:00');
    expect(followUpPeople(app(FollowUps::class)->ending($this->branch->id))[0])->toBe($this->ema->id);
    relances($this)->assertSee(['Ema Démo', 'À rappeler aujourd\'hui']);

    // Oublié ce jour-là : Ema reste en tête, même une fois sortie des 7 jours après sa fin.
    CarbonImmutable::setTestNow('2026-12-15 08:00:00');
    expect(followUpPeople(app(FollowUps::class)->ending($this->branch->id))[0])->toBe($this->ema->id);
    relances($this)->assertSee("À rappeler depuis le 12\u{00A0}déc.");
});

it('refuse un rappel aujourd\'hui ou dans plus d\'un mois, et une réponse inconnue', function (): void {
    relances($this)
        ->call('answer', $this->bioRight->public_id, 'call_back', '2026-12-10')
        ->assertSet('error', 'Choisissez un jour entre demain et dans 30 jours.')
        ->call('answer', $this->bioRight->public_id, 'call_back', '2027-01-10')
        ->assertSet('error', 'Choisissez un jour entre demain et dans 30 jours.')
        ->call('answer', $this->bioRight->public_id, 'will_renew', 'demain')
        ->assertSet('error', 'Choisissez une réponse dans la liste.')
        ->call('answer', $this->bioRight->public_id, 'maybe', 'today')
        ->assertSet('error', 'Choisissez une réponse dans la liste.')
        ->assertSee('Bio Démo');

    expect(RenewalResponse::query()->count())->toBe(0);
});

it('note « ne renouvelle pas » avec son motif : le client ne revient plus, et le motif compte dans le mois', function (): void {
    relances($this)
        ->call('answer', $this->emaRight->public_id, 'not_renewing', 'price')
        ->assertSet('notice', 'Ema ne renouvelle pas (prix), c\'est noté.');

    CarbonImmutable::setTestNow('2026-12-11 08:00:00');
    expect(followUpPeople(app(FollowUps::class)->ending($this->branch->id)))->not->toContain($this->ema->id);

    $month = app(FollowUps::class)->month($this->branch->id);
    expect($month['reasons'])->toBe(['price' => 1])
        ->and($month['from']->toDateString())->toBe('2026-12-01')
        ->and($month['to']->toDateString())->toBe('2026-12-10');

    relances($this)->assertSee(['Décembre à Club Démo Calavi', 'Pourquoi ils ne renouvellent pas', 'Prix']);
});

it('compte le mois jusqu\'à hier : arrivés à leur fin, et renouvelés', function (): void {
    // Lia finit le 5 décembre et a repris le 6 : renouvelée.
    [$lia] = renewalClient($this, 'Lia', '+229 01 97 00 00 18', '2026-11-06');
    renewalRight($this, $lia, '2026-12-06');

    $month = app(FollowUps::class)->month($this->branch->id);
    // Du 1er au 9 décembre : Ema (pas renouvelée) et Lia (renouvelée).
    expect([$month['due'], $month['renewed']])->toBe([2, 1]);

    relances($this)->assertSee(['Décembre à Club Démo Calavi', 'sur 2 a renouvelé', "Fins du 1\u{00A0}déc. au 9\u{00A0}déc."]);

    // Le 1er du mois, c'est le mois d'avant.
    CarbonImmutable::setTestNow('2027-01-01 08:00:00');
    expect(app(FollowUps::class)->month($this->branch->id)['from']->toDateString())->toBe('2026-12-01');
});

it('« Modifier » retire la réponse sans l\'effacer et rouvre « Sa réponse » sur la ligne', function (): void {
    app(RecordRenewalAnswer::class)->handle($this->bioRight, RenewalAnswer::NotRenewing, 'moving', by: $this->reception->id);

    relances($this, 'notees')
        ->call('change', $this->bioRight->public_id)
        ->assertSet('tab', 'fin')
        ->assertSet('answering', $this->bioRight->public_id)
        ->assertSet('notice', 'Réponse de Bio retirée : à relancer de nouveau.')
        ->assertSee('Bio Démo');

    $answer = RenewalResponse::query()->sole();
    expect($answer->cleared_at)->not->toBeNull()
        ->and($answer->cleared_by)->toBe($this->reception->id)
        ->and(app(ClearRenewalAnswer::class)->handle($this->bioRight))->toBeFalse();
});

it('garde une seule réponse active par droit, et refuse les droits annulés ou à l\'unité', function (): void {
    $record = app(RecordRenewalAnswer::class);
    $record->handle($this->bioRight, RenewalAnswer::WillRenew, 'today');
    $record->handle($this->bioRight, RenewalAnswer::WillRenew, 'online');

    expect(RenewalResponse::query()->count())->toBe(2)
        ->and(RenewalResponse::query()->active()->sole()->detail)->toBe('online')
        ->and(RenewalResponse::query()->active()->sole()->follow_up_on?->toDateString())->toBe('2026-12-13');

    $cancelled = Entitlement::query()->where('person_id', $this->afi->id)->sole();
    $single = Entitlement::query()->where('person_id', $this->noe->id)->sole();
    expect(fn () => $record->handle($cancelled, RenewalAnswer::WillRenew, 'today'))->toThrow(EntitlementRefused::class, 'Ce droit n\'est pas à relancer')
        ->and(fn () => $record->handle($single, RenewalAnswer::NotRenewing, 'price'))->toThrow(EntitlementRefused::class)
        ->and(fn () => $record->handle($this->bioRight, RenewalAnswer::CallBack, 'today', CarbonImmutable::parse('2026-12-11')))->toThrow(EntitlementRefused::class);
});

it('montre les venues des 30 derniers jours, et « vient moins » pour un habitué qui ralentit', function (): void {
    // Ema : 6 venues du 5 au 10 novembre, 2 sur les 30 derniers jours.
    foreach (['2026-11-05', '2026-11-06', '2026-11-07', '2026-11-08', '2026-11-09', '2026-11-10', '2026-11-20', '2026-12-01'] as $day) {
        CarbonImmutable::setTestNow($day.' 07:00:00');
        app(RecordEntry::class)->handle($this->ema->id, $this->branch->id, EntrySource::Desk);
    }
    CarbonImmutable::setTestNow('2026-12-10 10:00:00');

    relances($this)->assertSee(['2 venues en 30 jours', 'vient moins', 'Aucune venue notée']);
});

it('liste les carnets presque finis, sans ceux déjà repris', function (): void {
    $pass = offerOnSale('Carnet 10', OfferKind::Pass, [$this->branch->id => '20000'], 3, DurationUnit::Month, 10);
    $few = offerOnSale('Carnet 3', OfferKind::Pass, [$this->branch->id => '8000'], 3, DurationUnit::Month, 3);
    // Sènan : 2 séances restantes sur 3.
    $senan = app(RegisterClient::class)->handle(new ClientInput('Sènan', 'Démo', '+229 01 97 00 00 19', homeBranchId: $this->branch->id));
    renewalRight($this, $senan, '2026-12-01', $few->public_id);
    CarbonImmutable::setTestNow('2026-12-09 07:00:00');
    app(RecordEntry::class)->handle($senan->id, $this->branch->id, EntrySource::Desk);
    CarbonImmutable::setTestNow('2026-12-10 10:00:00');
    // Grâce : carnet de 10 tout neuf, pas à relancer.
    $grace = app(RegisterClient::class)->handle(new ClientInput('Grâce', 'Démo', '+229 01 97 00 00 20', homeBranchId: $this->branch->id));
    renewalRight($this, $grace, '2026-12-01', $pass->public_id);

    expect(followUpPeople(app(FollowUps::class)->passes($this->branch->id)))->toBe([$senan->id]);
    relances($this, 'carnets')
        ->assertSee(['Sènan Démo', '2 séances restantes', "jusqu'au dim.\u{00A0}28\u{00A0}févr."])
        ->assertDontSee('Grâce Démo')
        ->call('whatsApp', Entitlement::query()->where('person_id', $senan->id)->sole()->public_id)
        ->assertSee('Bonjour Sènan, il vous reste 2 séances sur votre carnet « Carnet 3 · 3 séances ». Il est valable jusqu\'au dimanche 28 février.');

    // Un nouveau carnet pris : Sènan sort de la liste.
    renewalRight($this, $senan, '2026-12-10', $pass->public_id);
    expect(app(FollowUps::class)->passes($this->branch->id))->toBe([]);
});

it('montre les demandes de pause à traiter et les clients en pause, avec la reprise en un geste', function (): void {
    app(RequestPause::class)->handle($this->bioRight->fresh(['pauses']), CarbonImmutable::parse('2026-12-11'), 7, PauseReason::Travel);

    $page = relances($this, 'pauses')
        ->assertSee(['Demandes à traiter', 'Bio Démo', 'En pause', 'Sika Démo', "en pause du ven.\u{00A0}11\u{00A0}déc. au jeu.\u{00A0}17\u{00A0}déc.", 'Annuler la pause'])
        ->assertSeeHtml('wire:name="entitlements.client-requests"');
    expect(app(FollowUps::class)->pauseRequesters($this->branch->id))->toBe([$this->bio->id]);

    // La pause de Sika a commencé : la reprendre aujourd'hui l'arrête hier.
    CarbonImmutable::setTestNow('2026-12-14 08:00:00');
    relances($this, 'pauses')
        ->assertSee(["reprend le ven.\u{00A0}18\u{00A0}déc.", 'Reprendre aujourd\'hui'])
        ->call('resume', $this->sikaRight->public_id)
        ->assertSet('error', '')
        ->assertSet('notice', "Sika : reprise aujourd'hui, fin le mar.\u{00A0}15\u{00A0}déc..");

    expect($this->sikaRight->fresh(['pauses'])?->endsOn()?->toDateString())->toBe('2026-12-15');
    unset($page);
});

it('laisse le coach voir Relances sans noter de réponse', function (): void {
    $coach = app(InviteStaff::class)->handle(new NewStaff('Coach Démo', 'coach@example.test', Role::Coach, $this->branch->id));
    app(BranchContext::class)->set($this->branch->id);

    Livewire::actingAs($coach)->test(Renewals::class)
        ->assertSee('Bio Démo')
        ->assertDontSee('Sa réponse')
        ->call('answer', $this->bioRight->public_id, 'will_renew', 'today')
        ->assertForbidden();

    expect(RenewalResponse::query()->count())->toBe(0);
});

it('ne touche pas aux droits d\'une autre succursale', function (): void {
    $elsewhere = app(InviteStaff::class)->handle(new NewStaff('Accueil Fidjrossè', 'fid@example.test', Role::Reception, $this->other->id));
    app(BranchContext::class)->set($this->other->id);

    Livewire::actingAs($elsewhere)->test(Renewals::class)
        ->assertDontSee('Bio Démo')
        ->call('answer', $this->bioRight->public_id, 'will_renew', 'today')
        ->assertNotFound();

    expect(RenewalResponse::query()->count())->toBe(0);
});

it('efface le motif avec le client, et suit le client fusionné', function (): void {
    app(RecordRenewalAnswer::class)->handle($this->emaRight, RenewalAnswer::NotRenewing, 'health');
    $owner = app(InviteStaff::class)->handle(new NewStaff('Propriétaire Démo', 'owner@example.test', Role::Owner));
    $this->actingAs($owner);
    app(EraseClient::class)->handle($this->ema->fresh(), $owner->id);

    expect(RenewalResponse::query()->sole()->detail)->toBeNull()
        ->and(RenewalResponse::query()->sole()->answer)->toBe(RenewalAnswer::NotRenewing);

    app(RecordRenewalAnswer::class)->handle($this->bioRight, RenewalAnswer::WillRenew, 'today');
    $double = app(RegisterClient::class)->handle(new ClientInput('Bio', 'Doublon', '+229 01 97 00 00 99', homeBranchId: $this->branch->id));
    app(MergeClients::class)->handle($double, $this->bio->fresh(), $owner->id);

    expect(RenewalResponse::query()->active()->where('entitlement_id', $this->bioRight->id)->sole()->person_id)->toBe($double->id);
});

it('montre la réponse dans le journal de la fiche', function (): void {
    app(RecordRenewalAnswer::class)->handle($this->bioRight, RenewalAnswer::WillRenew, 'online', by: $this->reception->id);

    app(BranchContext::class)->set($this->branch->id);
    Livewire::actingAs($this->reception)->test(ClientJournalPanel::class, ['personId' => $this->bio->id])
        ->assertSee('Relance (Mensuel · 1 mois) : Va renouveler · en ligne');
});

it('résume les relances sur l\'accueil, sans ceux qui ont répondu', function (): void {
    $this->actingAs($this->reception)->get('/admin')->assertOk()
        ->assertSee(__('entitlements::entitlements.home.renewals_title'))
        ->assertSee(trans_choice('entitlements::entitlements.home.renewals_count', 2, ['days' => 7]))
        ->assertSee('clients à relancer d\'ici 7 jours')
        ->assertSee(trans_choice('entitlements::entitlements.home.todo_ending_today', 1, ['count' => 1]));

    app(RecordRenewalAnswer::class)->handle($this->bioRight, RenewalAnswer::WillRenew, 'today');
    $this->actingAs($this->reception)->get('/admin')->assertOk()
        ->assertSee(trans_choice('entitlements::entitlements.home.renewals_count', 1, ['days' => 7]));
});

it('renvoie vers la connexion sans session, et revient à « Finit bientôt » pour une liste inconnue', function (): void {
    $this->get(route('entitlements.renewals'))->assertRedirect(route('login'));

    relances($this, 'nimporte')->assertSet('tab', 'fin')->assertSee('Bio Démo');
});
