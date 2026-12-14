<?php

declare(strict_types=1);

use App\Modules\Catalog\Actions\CreateOffer;
use App\Modules\Catalog\Actions\SetOfferPrice;
use App\Modules\Catalog\Data\OfferInput;
use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Clients\Actions\AddClientNote;
use App\Modules\Clients\Actions\CompleteClientReminder;
use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Contracts\Clients;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Clients\Enums\NoteAudience;
use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Livewire\ClientForm;
use App\Modules\Clients\Livewire\ClientJournalPanel;
use App\Modules\Clients\Models\ClientNote;
use App\Modules\Clients\Models\Person;
use App\Modules\Clients\Queries\ClientJournalFeed;
use App\Modules\Clients\Queries\ToKnowNotes;
use App\Modules\Entitlements\Actions\GrantEntitlement;
use App\Modules\Entitlements\Data\GrantInput;
use App\Modules\Entitlements\Livewire\ClientEntitlements;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Actions\UpdateSetting;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Organization\Enums\SettingScope;
use App\Modules\Sales\Actions\RecordSale;
use App\Modules\Sales\Actions\RefundSale;
use App\Modules\Sales\Data\NewSale;
use App\Modules\Sales\Data\PaymentInput;
use App\Modules\Sales\Data\SaleLineInput;
use App\Modules\Sales\Enums\PaymentMethod;
use App\Modules\Sales\Livewire\SaleDesk;
use App\Modules\Sales\Models\Sale;
use App\Modules\Shell\Queries\ScanLookup;
use App\Support\Branches\BranchContext;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    app()->setLocale('fr');
    Storage::fake('local');
    useLicence(['max_branches' => 2]);
    // Jeudi 10 décembre 2026, 11 h à Porto-Novo.
    CarbonImmutable::setTestNow('2026-12-10 10:00:00');
    app(UpdateSetting::class)->handle('clients.phone_prefix', '+229', SettingScope::Organization);
    $this->branch = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'));
    $this->other = app(CreateBranch::class)->handle(new NewBranch('CTN', 'Club Démo Cotonou', 'Africa/Porto-Novo'));
    $this->reception = app(InviteStaff::class)->handle(new NewStaff('Accueil Démo', 'accueil@example.test', Role::Reception, $this->branch->id));
    $this->coach = app(InviteStaff::class)->handle(new NewStaff('Coach Démo', 'coach@example.test', Role::Coach, $this->branch->id));
    $this->manager = app(InviteStaff::class)->handle(new NewStaff('Gérant Démo', 'gerant@example.test', Role::Manager, $this->branch->id));
    $this->monthly = app(CreateOffer::class)->handle(new OfferInput('MENSUEL', ['fr' => 'Mensuel musculation'], OfferKind::Membership, 1, DurationUnit::Month));
    app(SetOfferPrice::class)->handle($this->monthly, $this->branch->id, '15000');
    app(SetOfferPrice::class)->handle($this->monthly, $this->other->id, '15000');
    app(BranchContext::class)->set($this->branch->id);

    $this->awa = app(RegisterClient::class)->handle(new ClientInput('Awa', 'Dossou', '+229 01 97 00 00 01', 'awa@example.test', emergencyName: 'Koffi Dossou', emergencyPhone: '01 60 00 00 09'), $this->reception->id);
});

afterEach(fn () => CarbonImmutable::setTestNow());

function savoirNote(Person $person, string $body, ?int $by, NoteAudience $audience = NoteAudience::Team, bool $pinned = false, ?string $remindOn = null): ClientNote
{
    return app(AddClientNote::class)->handle($person, $body, $pinned, $by, $audience, $remindOn === null ? null : CarbonImmutable::parse($remindOn));
}

/** Ce que la personne connectée lit dans le journal (corps des notes, du plus récent au plus ancien). */
function savoirJournal(Person $person): array
{
    return array_column(app(ClientJournalFeed::class)->rows($person, ClientJournalFeed::NOTES, 20), 'text');
}

describe('publics', function (): void {
    it('réserve les notes « coachs » aux coachs et à la direction, sauf pour leur auteur', function (): void {
        CarbonImmutable::setTestNow('2026-12-10 10:01:00');
        savoirNote($this->awa, 'Genou droit fragile', $this->coach->id, NoteAudience::Coaches, pinned: true);
        CarbonImmutable::setTestNow('2026-12-10 10:02:00');
        savoirNote($this->awa, 'Programme dos à reprendre', $this->reception->id, NoteAudience::Coaches);
        CarbonImmutable::setTestNow('2026-12-10 10:03:00');
        savoirNote($this->awa, 'Paie toujours en Mobile Money', $this->reception->id);

        $this->actingAs($this->coach);
        expect(savoirJournal($this->awa))->toBe(['Paie toujours en Mobile Money', 'Programme dos à reprendre', 'Genou droit fragile'])
            ->and(app(Clients::class)->toKnow($this->awa->id))->toBe(['Genou droit fragile']);

        // L'accueil lit ses propres notes, pas celle du coach.
        $this->actingAs($this->reception);
        expect(savoirJournal($this->awa))->toBe(['Paie toujours en Mobile Money', 'Programme dos à reprendre'])
            ->and(app(Clients::class)->toKnow($this->awa->id))->toBe([]);

        $this->actingAs($this->manager);
        expect(savoirJournal($this->awa))->toHaveCount(3);
    });

    it('réserve les notes « direction » au gérant, qui seul peut en écrire', function (): void {
        Livewire::actingAs($this->reception)->test(ClientJournalPanel::class, ['personId' => $this->awa->id])
            ->assertSee(['Pour qui', 'Toute l\'équipe', 'Coachs'])
            ->assertDontSeeHtml('value="management"')
            ->set('draft', 'Litige sur un remboursement')->set('audience', 'management')
            ->call('addNote')->assertForbidden();
        Livewire::actingAs($this->reception)->test(ClientJournalPanel::class, ['personId' => $this->awa->id])
            ->set('draft', 'Bizarre')->set('audience', 'nimporte')
            ->call('addNote')->assertForbidden();
        expect(ClientNote::query()->count())->toBe(0);

        Livewire::actingAs($this->manager)->test(ClientJournalPanel::class, ['personId' => $this->awa->id])
            ->assertSeeHtml('value="management"')
            ->set('draft', 'Litige sur un remboursement')->set('audience', 'management')->set('pin', true)
            ->call('addNote')
            ->assertHasNoErrors()
            ->assertSet('audience', 'team')
            ->assertSee(['Litige sur un remboursement', 'Pour la direction']);
        $note = ClientNote::query()->firstOrFail();
        expect($note->audience)->toBe(NoteAudience::Management)->and($note->isPinned())->toBeTrue();

        // Ni l'accueil ni le coach ne la lisent, ni ne peuvent agir dessus.
        Livewire::actingAs($this->reception)->test(ClientForm::class, ['client' => $this->awa->public_id])
            ->assertDontSee('Litige sur un remboursement');
        Livewire::actingAs($this->reception)->test(ClientJournalPanel::class, ['personId' => $this->awa->id])
            ->assertDontSee('Litige sur un remboursement');
        Livewire::actingAs($this->reception)->test(ClientJournalPanel::class, ['personId' => $this->awa->id])
            ->call('togglePin', $note->public_id)->assertNotFound();
        Livewire::actingAs($this->reception)->test(ClientForm::class, ['client' => $this->awa->public_id])
            ->call('unpin', $note->public_id)->assertNotFound();
        expect($note->refresh()->isPinned())->toBeTrue();

        Livewire::actingAs($this->manager)->test(ClientForm::class, ['client' => $this->awa->public_id])
            ->assertSee(['Litige sur un remboursement', 'Pour la direction', 'Gérant Démo']);
    });
});

describe('rappels', function (): void {
    it('refuse un rappel passé ou à plus d\'un an', function (): void {
        expect(fn () => savoirNote($this->awa, 'Trop tard', null, remindOn: '2026-12-08'))->toThrow(ClientRefused::class, 'date de rappel')
            ->and(fn () => savoirNote($this->awa, 'Trop loin', null, remindOn: '2027-12-12'))->toThrow(ClientRefused::class)
            ->and(savoirNote($this->awa, 'La veille passe encore', null, remindOn: '2026-12-09')->isReminder())->toBeTrue()
            ->and(fn () => app(CompleteClientReminder::class)->handle(savoirNote($this->awa, 'Simple note', null)))->toThrow(ClientRefused::class);

        Livewire::actingAs($this->reception)->test(ClientJournalPanel::class, ['personId' => $this->awa->id])
            ->set('draft', 'Relancer')->set('remindOn', '12/12/2026')
            ->call('addNote')->assertHasErrors('remindOn');
    });

    it('fait monter un rappel en « à savoir » le jour venu, jusqu\'à « Fait »', function (): void {
        Livewire::actingAs($this->reception)->test(ClientJournalPanel::class, ['personId' => $this->awa->id])
            ->assertSee('Rappel')
            ->set('draft', 'Demander le certificat médical')->set('remindOn', '2026-12-12')
            ->call('addNote')
            ->assertHasNoErrors()
            ->assertSet('remindOn', '')
            ->assertSee(['Demander le certificat médical', 'Rappel le sam. 12 déc.']);
        $note = ClientNote::query()->firstOrFail();

        $this->actingAs($this->reception);
        expect(app(ToKnowNotes::class)->for($this->awa->id))->toHaveCount(0);
        Livewire::actingAs($this->reception)->test(ClientForm::class, ['client' => $this->awa->public_id])
            ->assertDontSee('Rappel du 12 déc.');

        // Samedi 12 décembre, 7 h à Porto-Novo : le rappel est là, au-dessus des épinglées plus anciennes.
        CarbonImmutable::setTestNow('2026-12-12 06:00:00');
        expect(app(Clients::class)->toKnow($this->awa->id))->toBe(['Demander le certificat médical']);
        Livewire::actingAs($this->reception)->test(ClientForm::class, ['client' => $this->awa->public_id])
            ->assertSee(['Demander le certificat médical', 'Rappel du 12 déc.', 'Fait'])
            ->call('done', $note->public_id)
            ->assertDispatched('client-notes-changed');

        expect($note->refresh()->done_at)->not->toBeNull()
            ->and($note->done_by)->toBe($this->reception->id)
            ->and(app(Clients::class)->toKnow($this->awa->id))->toBe([]);
        $row = app(ClientJournalFeed::class)->rows($this->awa, ClientJournalFeed::NOTES, 20)[0];
        expect($row['detail'])->toBe('Rappel fait')->and($row['icon'])->toBe('bell');
    });

    it('fait aussi « Fait » depuis le journal, pour le coach comme pour l\'accueil', function (): void {
        $note = savoirNote($this->awa, 'Refaire la pesée', $this->coach->id, NoteAudience::Coaches, remindOn: '2026-12-10');

        Livewire::actingAs($this->coach)->test(ClientJournalPanel::class, ['personId' => $this->awa->id])
            ->assertSee(['Refaire la pesée', 'Pour les coachs · Rappel le jeu. 10 déc.'])
            ->call('completeReminder', $note->public_id)
            ->assertDispatched('client-notes-changed');
        expect($note->refresh()->done_by)->toBe($this->coach->id);
    });
});

describe('scan et caisse', function (): void {
    it('montre les notes « à savoir » au scan et à la caisse', function (): void {
        savoirNote($this->awa, 'Allergie aux arachides', $this->reception->id, pinned: true);
        savoirNote($this->awa, 'Genou fragile', $this->coach->id, NoteAudience::Coaches, pinned: true);
        savoirNote($this->awa, 'Note simple, pas à savoir', $this->reception->id);

        $this->actingAs($this->reception);
        $card = app(ScanLookup::class)->lookup((string) $this->awa->code);
        expect($card->notes)->toBe(['Allergie aux arachides']);
        $html = view('shell::partials.scan-card', ['card' => $card])->render();
        expect($html)->toContain('À savoir')->toContain('Allergie aux arachides')->not->toContain('Genou fragile');

        Livewire::actingAs($this->reception)->test(SaleDesk::class, ['clientRef' => $this->awa->code])
            ->assertSee(['À savoir', 'Allergie aux arachides'])
            ->assertDontSee(['Genou fragile', 'Note simple, pas à savoir']);
    });
});

describe('fiche', function (): void {
    it('annonce ce qui reste à payer, avec « Encaisser » dans la succursale de la vente', function (): void {
        app(UpdateSetting::class)->handle('sales.allow_credit', true, SettingScope::Branch, $this->branch->id);
        $sale = app(RecordSale::class)->handle(new NewSale($this->awa->id, $this->branch->id,
            [new SaleLineInput($this->monthly->public_id, CarbonImmutable::parse('2026-12-10'))],
            [new PaymentInput(PaymentMethod::Cash, 10000)]), $this->reception->id);

        Livewire::actingAs($this->reception)->test(ClientForm::class, ['client' => $this->awa->public_id])
            ->assertSee(['Reste à payer : '.Money::of(5000, 'XOF')->format('fr'), 'Vente CAL-000001 du 10 déc.', 'Encaisser'])
            ->assertSee(route('sales.show', $sale->public_id));

        // Le coach ne voit pas les montants.
        Livewire::actingAs($this->coach)->test(ClientForm::class, ['client' => $this->awa->public_id])
            ->assertDontSee(['Reste à payer', 'Encaisser']);

        // Depuis une autre succursale, le montant est dit mais l'encaissement se fait là-bas.
        $director = app(InviteStaff::class)->handle(new NewStaff('Direction Démo', 'direction@example.test', Role::Director));
        app(BranchContext::class)->set($this->other->id);
        Livewire::actingAs($director)->test(ClientForm::class, ['client' => $this->awa->public_id])
            ->assertSee('Reste à payer')->assertDontSee('Encaisser');

        app(BranchContext::class)->set($this->branch->id);
        app(RefundSale::class)->handle($sale, PaymentMethod::Cash, 'Erreur', $this->manager->id);
        Livewire::actingAs($this->reception)->test(ClientForm::class, ['client' => $this->awa->public_id])
            ->assertDontSee('Reste à payer');
        expect(Sale::query()->count())->toBe(1);
    });

    it('additionne plusieurs ventes non soldées', function (): void {
        app(UpdateSetting::class)->handle('sales.allow_credit', true, SettingScope::Branch, $this->branch->id);
        foreach (['2026-12-10', '2027-01-10'] as $start) {
            app(RecordSale::class)->handle(new NewSale($this->awa->id, $this->branch->id,
                [new SaleLineInput($this->monthly->public_id, CarbonImmutable::parse($start))],
                [new PaymentInput(PaymentMethod::Cash, 12000)]), $this->reception->id);
        }

        Livewire::actingAs($this->reception)->test(ClientForm::class, ['client' => $this->awa->public_id])
            ->assertSee(['Reste à payer : '.Money::of(6000, 'XOF')->format('fr'), 'Sur 2 ventes']);
    });

    it('montre au coach comment joindre le client sans ses coordonnées', function (): void {
        Livewire::actingAs($this->reception)->test(ClientForm::class, ['client' => $this->awa->public_id])
            ->assertSee(['+229 01 97 00 00 01', 'awa@example.test']);

        Livewire::actingAs($this->coach)->test(ClientForm::class, ['client' => $this->awa->public_id])
            ->assertSee(['Joindre le client', 'Koffi Dossou'])
            ->assertSee(['tel:+2290197000001', 'https://wa.me/2290197000001'], false)
            ->assertDontSee(['+229 01 97 00 00 01', 'awa@example.test']);
    });

    it('montre la formule en cours, où elle en est, et range les formules passées', function (): void {
        app(GrantEntitlement::class)->handle(new GrantInput($this->awa->id, $this->monthly->public_id, $this->branch->id, CarbonImmutable::parse('2026-10-01')));
        app(GrantEntitlement::class)->handle(new GrantInput($this->awa->id, $this->monthly->public_id, $this->branch->id, CarbonImmutable::parse('2026-11-14')));

        Livewire::actingAs($this->reception)->test(ClientEntitlements::class, ['personId' => $this->awa->id])
            ->assertSee(['Formule en cours', 'Mensuel musculation', 'du 14 nov. 2026 au 13 déc. 2026'])
            ->assertSee(['27 jours sur 30', 'Aucune formule déjà payée pour la suite.', 'Formule passée (1)'])
            ->assertSeeHtml('aria-valuenow="27"');

        // Une formule déjà payée pour la suite : plus d'avertissement.
        app(GrantEntitlement::class)->handle(new GrantInput($this->awa->id, $this->monthly->public_id, $this->branch->id, CarbonImmutable::parse('2026-12-14')));
        Livewire::actingAs($this->reception)->test(ClientEntitlements::class, ['personId' => $this->awa->id])
            ->assertSee(['du 14 déc. 2026 au 13 janv. 2027', 'À venir'])
            ->assertDontSee('Aucune formule déjà payée pour la suite.');
    });

    it('dit « aucune formule en cours » quand il n\'y a que du passé', function (): void {
        app(GrantEntitlement::class)->handle(new GrantInput($this->awa->id, $this->monthly->public_id, $this->branch->id, CarbonImmutable::parse('2026-09-01')));

        Livewire::actingAs($this->reception)->test(ClientEntitlements::class, ['personId' => $this->awa->id])
            ->assertSee(['Aucune formule en cours.', 'Formule passée (1)', 'Expiré']);
    });
});
