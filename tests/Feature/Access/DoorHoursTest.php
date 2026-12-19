<?php

declare(strict_types=1);

use App\Modules\Access\Actions\SetOpeningHours;
use App\Modules\Access\Exceptions\AccessRefused;
use App\Modules\Access\Livewire\AccessSettings;
use App\Modules\Access\Livewire\RoomPage;
use App\Modules\Access\Models\Passage;
use App\Modules\Access\Queries\AccessRules;
use App\Modules\Access\Queries\OpeningHours;
use App\Modules\Catalog\Actions\SetOfferAccess;
use App\Modules\Catalog\Contracts\Offers;
use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferEventKind;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Catalog\Exceptions\InvalidOffer;
use App\Modules\Catalog\Models\Offer;
use App\Modules\Catalog\Models\OfferDuration;
use App\Modules\Catalog\Models\OfferEvent;
use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Clients\Models\Person;
use App\Modules\Entitlements\Actions\GrantEntitlement;
use App\Modules\Entitlements\Actions\RecordEntry;
use App\Modules\Entitlements\Data\GrantInput;
use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Entitlements\Models\EntitlementEntry;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Shell\Livewire\Scan;
use App\Support\Branches\BranchContext;
use App\Support\Clients\AccessVerdict;
use App\Support\Clients\ClientAccess;
use App\Support\Clients\EntrySource;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    useLicence(['max_branches' => 3]);
    app()->setLocale('fr');
    // Vendredi 18 décembre 2026, 18 h 42 à Porto-Novo.
    CarbonImmutable::setTestNow('2026-12-18 17:42:00');
    $this->cal = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'))->id;
    $this->fid = app(CreateBranch::class)->handle(new NewBranch('FID', 'Club Démo Fidjrossè', 'Africa/Porto-Novo'))->id;
    $this->creuses = offerOnSale('Heures creuses', OfferKind::Membership, [$this->cal => '10000', $this->fid => '10000'], 1, DurationUnit::Month);
    $this->monthly = offerOnSale('Mensuel', OfferKind::Membership, [$this->cal => '15000', $this->fid => '15000'], 1, DurationUnit::Month);
    $this->reception = app(InviteStaff::class)->handle(new NewStaff('Aïcha Démo', 'accueil@example.test', Role::Reception, $this->cal));
    $this->director = app(InviteStaff::class)->handle(new NewStaff('Direction Démo', 'direction@example.test', Role::Director));
    app(BranchContext::class)->set($this->cal);
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
    app(BranchContext::class)->set(null);
});

function doorClient(string $first, OfferDuration $duration, int $branchId): Person
{
    static $n = 10;
    $n++;
    $person = app(RegisterClient::class)->handle(new ClientInput($first, 'Démo', '+229 01 97 00 07 '.str_pad((string) $n, 2, '0', STR_PAD_LEFT)));
    $context = app(BranchContext::class);
    $current = $context->id();
    $context->set($branchId);
    app(GrantEntitlement::class)->handle(new GrantInput($person->id, $duration->public_id, $branchId, CarbonImmutable::parse('2026-12-10')));
    $context->set($current);

    return $person;
}

function doorOffer(OfferDuration $duration): Offer
{
    return Offer::query()->findOrFail($duration->offer_id);
}

function doorCheck(Person $person, int $branchId): AccessVerdict
{
    return app(ClientAccess::class)->for([$person->id], $branchId)[$person->id]->verdict;
}

describe('heures d’accès de la formule', function (): void {
    beforeEach(function (): void {
        // 6 h – 16 h en semaine, toute la journée le week-end.
        app(SetOfferAccess::class)->handle(doorOffer($this->creuses), [
            ['days' => [1, 2, 3, 4, 5], 'from' => '06:00', 'to' => '16:00'],
            ['days' => [6, 7], 'from' => '00:00', 'to' => '24:00'],
        ], 0, $this->director->id);
        $this->brice = doorClient('Brice', $this->creuses, $this->cal);
    });

    it('refuse hors créneau, avec les heures de la formule, et laisse entrer quand même', function (): void {
        $check = app(ClientAccess::class)->for([$this->brice->id], $this->cal)[$this->brice->id];
        expect($check->verdict)->toBe(AccessVerdict::OffHours)
            ->and($check->hours)->toBe('6 h – 16 h en semaine, toute la journée le week-end')
            ->and(in_array('off_hours', AccessRules::LET_IN_VERDICTS, true))->toBeTrue();

        expect(fn () => app(RecordEntry::class)->handle($this->brice->id, $this->cal, EntrySource::Desk))
            ->toThrow(EntitlementRefused::class, 'Hors des heures d\'accès de sa formule');

        Livewire::actingAs($this->reception)->test(Scan::class)
            ->call('scan', $this->brice->code)
            ->assertReturned('refused')
            ->assertSee('Hors horaires : formule Heures creuses')
            ->assertSee('Sa formule donne accès : 6 h – 16 h en semaine, toute la journée le week-end.')
            ->assertSee('Laisser entrer');
        expect(Passage::query()->sole()->reason)->toBe('off_hours');
    });

    it('ouvre dans le créneau et le week-end ; une formule sans créneau ouvre à toute heure', function (): void {
        CarbonImmutable::setTestNow('2026-12-18 09:15:00');
        expect(doorCheck($this->brice, $this->cal))->toBe(AccessVerdict::Allowed);
        CarbonImmutable::setTestNow('2026-12-19 21:30:00');
        expect(doorCheck($this->brice, $this->cal))->toBe(AccessVerdict::Allowed);
        CarbonImmutable::setTestNow('2026-12-18 17:42:00');
        expect(doorCheck(doorClient('Rose', $this->monthly, $this->cal), $this->cal))->toBe(AccessVerdict::Allowed);
        // La liste des clients garde « actif » : l'heure ne change pas son statut.
        expect(app(ClientAccess::class)->for([$this->brice->id], $this->cal)[$this->brice->id]->daysLeft)->toBe(22);
    });

    it('note le réglage dans l’historique de l’offre et refuse les créneaux mal formés', function (): void {
        $offer = doorOffer($this->creuses);
        expect(OfferEvent::query()->where('offer_id', $offer->id)->where('kind', OfferEventKind::AccessChanged)->count())->toBe(1);

        $set = app(SetOfferAccess::class);
        expect(fn () => $set->handle($offer, [['days' => [], 'from' => '06:00', 'to' => '16:00']], 0))->toThrow(InvalidOffer::class, 'au moins un jour')
            ->and(fn () => $set->handle($offer, [['days' => [1], 'from' => '16:00', 'to' => '06:00']], 0))->toThrow(InvalidOffer::class, 'la fin après le début')
            ->and(fn () => $set->handle($offer, [['days' => [1], 'from' => '6h', 'to' => '16:00']], 0))->toThrow(InvalidOffer::class)
            ->and(fn () => $set->handle($offer, [], 40))->toThrow(InvalidOffer::class, 'entre 0 et 31');

        // Rien de changé : pas de nouvelle ligne d'historique.
        $set->handle($offer->refresh(), [
            ['days' => [5, 4, 3, 2, 1], 'from' => '06:00', 'to' => '16:00'],
            ['days' => [6, 7], 'from' => '00:00', 'to' => '24:00'],
        ], 0);
        expect(OfferEvent::query()->where('offer_id', $offer->id)->where('kind', OfferEventKind::AccessChanged)->count())->toBe(1);
    });
});

describe('visites dans une autre salle', function (): void {
    it('compte les visites du mois, puis refuse en proposant de vendre une séance', function (): void {
        app(SetOfferAccess::class)->handle(doorOffer($this->monthly), [], 2);
        $nadia = doorClient('Nadia', $this->monthly, $this->fid);

        $check = app(ClientAccess::class)->for([$nadia->id], $this->cal)[$nadia->id];
        expect($check->verdict)->toBe(AccessVerdict::Allowed)
            ->and($check->visit)->toBeTrue()
            ->and($check->elsewhere)->toBe('Club Démo Fidjrossè')
            ->and($check->visitsUsed)->toBe(0)
            ->and($check->visitsAllowed)->toBe(2);

        Livewire::actingAs($this->reception)->test(Scan::class)
            ->call('scan', $nadia->code)
            ->assertReturned('allowed')
            ->assertSee('visite d\'une autre salle (abonné à Club Démo Fidjrossè)')
            ->assertSee('1 sur 2 ce mois');
        $entry = EntitlementEntry::query()->withoutGlobalScope('branch')->sole();
        expect($entry->branch_id)->toBe($this->cal)->and($entry->counted)->toBeFalse();

        CarbonImmutable::setTestNow('2026-12-18 18:30:00');
        app(RecordEntry::class)->handle($nadia->id, $this->cal, EntrySource::Desk);
        CarbonImmutable::setTestNow('2026-12-18 19:30:00');
        $check = app(ClientAccess::class)->for([$nadia->id], $this->cal)[$nadia->id];
        expect($check->verdict)->toBe(AccessVerdict::Elsewhere)
            ->and($check->visitsUsed)->toBe(2)
            ->and($check->visitsAllowed)->toBe(2)
            ->and(fn () => app(RecordEntry::class)->handle($nadia->id, $this->cal, EntrySource::Desk))->toThrow(EntitlementRefused::class, 'Visites du mois');

        // Dans sa salle, rien ne change ; le mois suivant, les visites reviennent.
        expect(doorCheck($nadia, $this->fid))->toBe(AccessVerdict::Allowed);
        CarbonImmutable::setTestNow('2027-01-02 10:00:00');
        expect(app(ClientAccess::class)->for([$nadia->id], $this->cal)[$nadia->id]->visit)->toBeTrue();
    });

    it('montre la dernière visite du mois comme une entrée, pas comme un refus', function (): void {
        app(SetOfferAccess::class)->handle(doorOffer($this->monthly), [], 1);
        $awa = doorClient('Awa', $this->monthly, $this->fid);

        Livewire::actingAs($this->reception)->test(Scan::class)
            ->call('scan', $awa->code)
            ->assertReturned('allowed')
            ->assertSee('1 sur 1 ce mois')
            ->assertSee('Annuler cette entrée')
            ->assertDontSee('Accès refusé');
    });

    it('refuse sans visite permise, comme avant', function (): void {
        $paul = doorClient('Paul', $this->monthly, $this->fid);
        $check = app(ClientAccess::class)->for([$paul->id], $this->cal)[$paul->id];
        expect($check->verdict)->toBe(AccessVerdict::Elsewhere)->and($check->visitsAllowed)->toBeNull()
            ->and(fn () => app(RecordEntry::class)->handle($paul->id, $this->cal, EntrySource::Desk))->toThrow(EntitlementRefused::class, 'Aucun abonnement');
    });
});

describe('horaires d’ouverture de la salle', function (): void {
    it('accepte la carte après la fermeture, mais marque le passage « hors horaires »', function (): void {
        $week = [];
        foreach (range(1, 7) as $d) {
            $week[$d] = ['open' => $d !== 7, 'from' => '06:00', 'to' => '18:00'];
        }
        app(SetOpeningHours::class)->handle($this->cal, $week, $this->director->id);
        $hours = app(OpeningHours::class);
        expect($hours->isOpen($this->cal, CarbonImmutable::parse('2026-12-18 16:00:00')))->toBeTrue()
            ->and($hours->isOpen($this->cal, CarbonImmutable::parse('2026-12-18 17:42:00')))->toBeFalse()
            ->and($hours->isOpen($this->cal, CarbonImmutable::parse('2026-12-20 10:00:00')))->toBeFalse()
            ->and($hours->isOpen($this->fid, CarbonImmutable::parse('2026-12-18 17:42:00')))->toBeTrue();

        $rose = doorClient('Rose', $this->monthly, $this->cal);
        Livewire::actingAs($this->reception)->test(Scan::class)->call('scan', $rose->code)->assertReturned('allowed');
        expect(Passage::query()->sole()->off_hours)->toBeTrue();
        Livewire::actingAs($this->reception)->test(RoomPage::class)->call('narrow', 'in')->assertSee('Hors horaires');

        $week[3]['to'] = '05:00';
        expect(fn () => app(SetOpeningHours::class)->handle($this->cal, $week))->toThrow(AccessRefused::class, 'la fermeture après l\'ouverture');
        unset($week[3]);
        expect(fn () => app(SetOpeningHours::class)->handle($this->cal, $week))->toThrow(AccessRefused::class, 'Il manque un jour');
    });
});

describe('Réglages › Accès', function (): void {
    it('règle les horaires de la salle et les heures d’accès d’une formule', function (): void {
        $creuses = doorOffer($this->creuses);
        Livewire::actingAs($this->director)->test(AccessSettings::class)
            ->assertSee('Horaires d\'ouverture')
            ->assertSee('Ce que donne chaque formule')
            ->assertSee('Toute heure d\'ouverture')
            ->set('week.1.to', '21:00')
            ->call('flipDay', 7)
            ->call('saveHours')
            ->assertSee('Enregistré pour Club Démo Calavi.')
            ->call('editOffer', $creuses->public_id)
            ->call('addSlot')
            ->call('flipSlotDay', 0, 1)
            ->set('ranges.0.to', '15:30')
            ->set('visits', 3)
            ->call('saveOffer')
            ->assertSee('« Heures creuses » enregistrée.')
            ->assertSee('6 h – 15 h 30 (Ma, Me, Je, Ve)')
            ->call('editOffer', $creuses->public_id)
            ->call('addSlot')
            ->set('ranges.1.from', '18:00')
            ->set('ranges.1.to', '21:00')
            ->call('flipSlotDay', 1, 1)
            ->call('saveOffer')
            ->assertSee('6 h – 15 h 30 et 18 h – 21 h (Ma, Me, Je, Ve)')
            ->assertSee('3 visites par mois')
            ->call('editOffer', $creuses->public_id)
            ->set('ranges.0.from', '18:00')
            ->call('saveOffer')
            ->assertSee('la fin après le début');

        $week = app(OpeningHours::class)->week($this->cal);
        expect($week[0])->toBe(['day' => 1, 'open' => true, 'from' => '06:00', 'to' => '21:00'])
            ->and($week[6]['open'])->toBeFalse();
        $access = app(Offers::class)->accessRules([$this->creuses->code])[$this->creuses->code];
        expect($access->slots)->toBe([['days' => [2, 3, 4, 5], 'from' => '06:00', 'to' => '15:30'], ['days' => [2, 3, 4, 5], 'from' => '18:00', 'to' => '21:00']])
            ->and($access->visitsElsewhere)->toBe(3);
    });

    it('est réservé à la direction', function (): void {
        Livewire::actingAs($this->reception)->test(AccessSettings::class)->assertForbidden();
    });
});
