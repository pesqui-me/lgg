<?php

declare(strict_types=1);

use App\Modules\Catalog\Actions\CreateOffer;
use App\Modules\Catalog\Actions\SetOfferPrice;
use App\Modules\Catalog\Data\OfferInput;
use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Clients\Actions\AddClientNote;
use App\Modules\Clients\Actions\DeleteClientNote;
use App\Modules\Clients\Actions\MergeClients;
use App\Modules\Clients\Actions\PinClientNote;
use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Actions\SaveTag;
use App\Modules\Clients\Actions\SetClientTags;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Livewire\ClientForm;
use App\Modules\Clients\Livewire\ClientJournalPanel;
use App\Modules\Clients\Models\ClientNote;
use App\Modules\Clients\Models\Person;
use App\Modules\Clients\Queries\ClientJournalFeed;
use App\Modules\Entitlements\Actions\GrantEntitlement;
use App\Modules\Entitlements\Data\GrantInput;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Contracts\StaffDirectory;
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
use App\Support\Branches\BranchContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    app()->setLocale('fr');
    Storage::fake('local');
    useLicence(['max_branches' => 1]);
    // Jeudi 10 décembre 2026, 11 h à Porto-Novo.
    CarbonImmutable::setTestNow('2026-12-10 10:00:00');
    app(UpdateSetting::class)->handle('clients.phone_prefix', '+229', SettingScope::Organization);
    $this->branch = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'));
    $this->reception = app(InviteStaff::class)->handle(new NewStaff('Accueil Démo', 'accueil@example.test', Role::Reception, $this->branch->id));
    $this->coach = app(InviteStaff::class)->handle(new NewStaff('Coach Démo', 'coach@example.test', Role::Coach, $this->branch->id));
    $this->manager = app(InviteStaff::class)->handle(new NewStaff('Gérant Démo', 'gerant@example.test', Role::Manager, $this->branch->id));
    $this->monthly = app(CreateOffer::class)->handle(new OfferInput('MENSUEL', ['fr' => 'Mensuel musculation'], OfferKind::Membership, 1, DurationUnit::Month));
    app(SetOfferPrice::class)->handle($this->monthly, $this->branch->id, '15000');
    app(BranchContext::class)->set($this->branch->id);

    $this->awa = app(RegisterClient::class)->handle(new ClientInput('Awa', 'Dossou', '+229 01 97 00 00 01', emergencyName: 'Koffi Dossou', emergencyPhone: '01 60 00 00 09'), $this->reception->id);
});

afterEach(fn () => CarbonImmutable::setTestNow());

function ficheNote(Person $person, string $body, bool $pinned = false, ?int $by = null): ClientNote
{
    return app(AddClientNote::class)->handle($person, $body, $pinned, $by);
}

function ficheGrant(Person $person, string $start): void
{
    app(GrantEntitlement::class)->handle(new GrantInput($person->id, test()->monthly->public_id, test()->branch->id, CarbonImmutable::parse($start)));
}

describe('notes', function (): void {
    it('écrit une note propre et limite les notes « à savoir » à trois', function (): void {
        $note = ficheNote($this->awa, "  Genou   droit fragile \r\n pas de squat lourd ", by: $this->coach->id);
        expect($note->body)->toBe("Genou droit fragile \n pas de squat lourd")
            ->and($note->isPinned())->toBeFalse()
            ->and($note->created_by)->toBe($this->coach->id)
            ->and(fn () => ficheNote($this->awa, '   '))->toThrow(ClientRefused::class)
            ->and(fn () => ficheNote($this->awa, str_repeat('a', AddClientNote::MAX_LENGTH + 1)))->toThrow(ClientRefused::class);

        ficheNote($this->awa, 'Allergie aux arachides', true);
        ficheNote($this->awa, 'Paie toujours en Mobile Money', true);
        $third = ficheNote($this->awa, 'Vient avec sa sœur', true);
        expect(fn () => ficheNote($this->awa, 'Une de trop', true))->toThrow(ClientRefused::class, 'Il y a déjà 3 notes « à savoir »')
            ->and(fn () => app(PinClientNote::class)->handle($note))->toThrow(ClientRefused::class);

        app(PinClientNote::class)->handle($third, false);
        expect(app(PinClientNote::class)->handle($note)->isPinned())->toBeTrue()
            ->and(ClientNote::query()->pinned()->count())->toBe(3);
    });

    it('laisse l\'auteur retirer sa note le jour même, puis seulement un responsable', function (): void {
        $note = ficheNote($this->awa, 'Mauvaise fiche', by: $this->reception->id);
        $other = ficheNote($this->awa, 'Note du coach', by: $this->coach->id);

        expect(fn () => app(DeleteClientNote::class)->handle($other, $this->reception->id))->toThrow(ClientRefused::class, 'Seul son auteur');
        app(DeleteClientNote::class)->handle($note, $this->reception->id);
        expect(ClientNote::query()->count())->toBe(1)
            ->and(ClientNote::withTrashed()->count())->toBe(2);

        CarbonImmutable::setTestNow('2026-12-11 10:00:00');
        expect(fn () => app(DeleteClientNote::class)->handle($other, $this->coach->id))->toThrow(ClientRefused::class);
        app(DeleteClientNote::class)->handle($other, $this->manager->id, canManageAll: true);
        expect(ClientNote::query()->count())->toBe(0);
    });

    it('fait suivre notes et étiquettes du doublon vers la fiche gardée', function (): void {
        $tag = app(SaveTag::class)->handle('Matinal');
        $vip = app(SaveTag::class)->handle('VIP');
        $double = app(RegisterClient::class)->handle(new ClientInput('Awa', 'Dossou', null, 'awa@example.test'), confirmedNotDuplicate: true);
        ficheNote($double, 'Préfère le matin', true);
        app(SetClientTags::class)->handle($this->awa, [$tag->id]);
        app(SetClientTags::class)->handle($double, [$tag->id, $vip->id]);

        app(MergeClients::class)->handle($this->awa, $double);

        expect(ClientNote::query()->where('person_id', $this->awa->id)->pluck('body')->all())->toBe(['Préfère le matin'])
            ->and(DB::table('client_person_tag')->where('person_id', $this->awa->id)->orderBy('tag_id')->pluck('tag_id')->all())->toBe([$tag->id, $vip->id])
            ->and(DB::table('client_person_tag')->where('person_id', $double->id)->count())->toBe(0)
            ->and($this->awa->refresh()->email)->toBe('awa@example.test');
    });

    it('transforme une remarque saisie à l\'inscription en note du journal', function (): void {
        $person = app(RegisterClient::class)->handle(new ClientInput('Bio', 'Mensah', '+229 01 97 00 00 02', notes: 'Vient pour une rééducation'), $this->reception->id);

        expect($person->notes)->toBeNull()
            ->and(ClientNote::query()->where('person_id', $person->id)->first()?->only(['body', 'created_by']))
            ->toBe(['body' => 'Vient pour une rééducation', 'created_by' => $this->reception->id]);
    });
});

describe('journal', function (): void {
    it('mêle notes, abonnement, ventes et vie de la fiche, du plus récent au plus ancien', function (): void {
        ficheGrant($this->awa, '2026-11-14');
        CarbonImmutable::setTestNow('2026-12-10 10:05:00');
        ficheNote($this->awa, 'Genou fragile', by: $this->coach->id);
        CarbonImmutable::setTestNow('2026-12-10 10:10:00');
        $sale = app(RecordSale::class)->handle(new NewSale($this->awa->id, $this->branch->id,
            [new SaleLineInput($this->monthly->public_id, CarbonImmutable::parse('2026-12-14'))],
            [new PaymentInput(PaymentMethod::Cash, 15000)]), $this->reception->id);
        CarbonImmutable::setTestNow('2026-12-10 10:20:00');
        app(RefundSale::class)->handle($sale, PaymentMethod::Cash, 'Erreur de formule', $this->manager->id);

        $this->actingAs($this->reception);
        $rows = app(ClientJournalFeed::class)->rows($this->awa, ClientJournalFeed::ALL, 20);
        // À la même minute, la conséquence (droit annulé, droit ouvert) passe au-dessus de sa cause.
        expect(array_column($rows, 'kind'))->toBe(['rights', 'sales', 'rights', 'sales', 'notes', 'rights', 'record'])
            ->and($rows[0]['text'])->toBe('Annulation de Mensuel musculation')
            ->and($rows[1]['text'])->toBe('Remboursement de la vente CAL-000001')
            ->and($rows[1]['who'])->toBe('Gérant Démo')
            ->and($rows[1]['detail'])->toBe('Erreur de formule')
            ->and($rows[2]['text'])->toBe('Mensuel musculation, à partir du 14 déc.')
            ->and($rows[3]['text'])->toContain('Achat de')
            ->and($rows[3]['who'])->toBe('Accueil Démo')
            ->and($rows[3]['url'])->toBe(route('sales.show', $sale->public_id))
            ->and($rows[3]['detail'])->toBe('Mensuel musculation')
            ->and($rows[4]['text'])->toBe('Genou fragile')
            ->and($rows[4]['who'])->toBe('Coach Démo')
            ->and($rows[5]['text'])->toBe('Mensuel musculation, à partir du 14 nov.')
            ->and($rows[6]['text'])->toBe('Fiche créée')
            ->and($rows[6]['who'])->toBe('Accueil Démo');

        expect(array_column(app(ClientJournalFeed::class)->rows($this->awa, ClientJournalFeed::NOTES, 20), 'kind'))->toBe(['notes'])
            ->and(array_column(app(ClientJournalFeed::class)->rows($this->awa, 'rights', 20), 'kind'))->toBe(['rights', 'rights', 'rights'])
            ->and(app(ClientJournalFeed::class)->filters())->toBe(['all', 'notes', 'rights', 'sales', 'record']);

        // Le coach ne voit pas les ventes : ni le filtre, ni les lignes.
        $this->actingAs($this->coach);
        expect(app(ClientJournalFeed::class)->filters())->toBe(['all', 'notes', 'rights', 'record'])
            ->and(array_column(app(ClientJournalFeed::class)->rows($this->awa, ClientJournalFeed::ALL, 20), 'kind'))->not->toContain('sales');
    });

    it('laisse toute l\'équipe écrire, mais réserve « à savoir » à l\'accueil et au-dessus', function (): void {
        Livewire::actingAs($this->coach)->test(ClientJournalPanel::class, ['personId' => $this->awa->id])
            ->assertSee(['Journal', 'Fiche créée'])
            ->assertDontSee('Mettre dans « À savoir »')
            ->set('draft', 'Douleur à l\'épaule gauche')->set('pin', true)
            ->call('addNote')
            ->assertHasNoErrors()
            ->assertSet('draft', '')
            ->assertDispatched('client-notes-changed')
            ->assertSee('Douleur à l\'épaule gauche');
        expect(ClientNote::query()->firstOrFail()->isPinned())->toBeFalse();

        $note = ClientNote::query()->firstOrFail();
        Livewire::actingAs($this->coach)->test(ClientJournalPanel::class, ['personId' => $this->awa->id])
            ->call('togglePin', $note->public_id)->assertForbidden();

        Livewire::actingAs($this->reception)->test(ClientJournalPanel::class, ['personId' => $this->awa->id])
            ->call('togglePin', $note->public_id)
            ->assertDispatched('client-notes-changed')
            ->set('draft', '')->call('addNote')
            ->assertHasErrors('draft')
            ->call('deleteNote', $note->public_id)
            ->assertSee('Seul son auteur peut supprimer cette note');
        expect($note->refresh()->isPinned())->toBeTrue();

        Livewire::actingAs($this->manager)->test(ClientJournalPanel::class, ['personId' => $this->awa->id])
            ->call('show', 'notes')->assertSet('filter', 'notes')
            ->call('show', 'inconnu')->assertSet('filter', 'all')
            ->call('deleteNote', $note->public_id)
            ->assertDontSee('Douleur à l\'épaule gauche');
    });

    it('montre les vingt dernières lignes, puis la suite à la demande', function (): void {
        foreach (range(1, 22) as $i) {
            CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-10 10:00:00')->addMinutes($i));
            ficheNote($this->awa, 'Note numéro '.$i);
        }

        Livewire::actingAs($this->reception)->test(ClientJournalPanel::class, ['personId' => $this->awa->id])
            ->assertSee(['Note numéro 22', 'Note numéro 3', 'Voir plus'])
            ->assertDontSeeHtml('>Note numéro 2</span>')
            ->assertDontSee('Fiche créée')
            ->call('more')
            ->assertSeeHtml(['>Note numéro 2</span>', '>Note numéro 1</span>'])
            ->assertSee('Fiche créée')
            ->assertDontSee('Voir plus');
    });
});

describe('fiche', function (): void {
    it('montre formule, gestes et contact en haut de la fiche', function (): void {
        ficheGrant($this->awa, '2026-11-14');
        ficheNote($this->awa, 'Allergie aux arachides', true, $this->reception->id);
        $tag = app(SaveTag::class)->handle('Matinal');
        app(SetClientTags::class)->handle($this->awa, [$tag->id]);

        Livewire::actingAs($this->reception)->test(ClientForm::class, ['client' => $this->awa->public_id])
            ->assertSee(['Awa Dossou', $this->awa->code, 'Client depuis décembre 2026', 'Matinal'])
            ->assertSee(['Expire dans 3 j', 'jusqu\'au dim. 13 déc.', 'Renouveler', 'Autre vente'])
            ->assertSee(route('sales.create', ['client' => $this->awa->code, 'offre' => 'MENSUEL']))
            ->assertSee(['À savoir', 'Allergie aux arachides', 'Accueil Démo'])
            ->assertSee(['+229 01 97 00 00 01', 'tel:+2290197000001', 'https://wa.me/2290197000001'], false)
            ->assertSee(['Urgence', 'Koffi Dossou', '+229 01 60 00 00 09'])
            ->assertSee('tel:+2290160000009', false)
            ->assertSee('Journal');
    });

    it('propose seulement « Vendre » à un client sans formule, et rien au coach', function (): void {
        Livewire::actingAs($this->reception)->test(ClientForm::class, ['client' => $this->awa->public_id])
            ->assertSee('Vendre')->assertDontSee('Renouveler')
            ->assertSee(route('sales.create', ['client' => $this->awa->code]));

        Livewire::actingAs($this->coach)->test(ClientForm::class, ['client' => $this->awa->public_id])
            ->assertDontSee(['Vendre', 'Renouveler', 'Modifier la fiche'])
            ->assertSee('Koffi Dossou');
    });

    it('enregistre la fenêtre « Modifier » et la referme', function (): void {
        Livewire::actingAs($this->reception)->test(ClientForm::class, ['client' => $this->awa->public_id])
            ->set('editing', true)
            ->set('email', 'awa@example.test')
            ->set('emergencyName', 'Ama Dossou')
            ->set('emergencyPhone', '01 60 00 00 10')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('editing', false)
            ->assertSee(['Ama Dossou', '+229 01 60 00 00 10']);

        expect($this->awa->refresh()->only(['email', 'emergency_name', 'emergency_phone']))
            ->toBe(['email' => 'awa@example.test', 'emergency_name' => 'Ama Dossou', 'emergency_phone' => '+2290160000010']);
    });

    it('retire une note « à savoir » depuis le bandeau', function (): void {
        $note = ficheNote($this->awa, 'Allergie aux arachides', true);

        Livewire::actingAs($this->coach)->test(ClientForm::class, ['client' => $this->awa->public_id])
            ->call('unpin', $note->public_id)->assertForbidden();
        Livewire::actingAs($this->reception)->test(ClientForm::class, ['client' => $this->awa->public_id])
            ->call('unpin', $note->public_id)
            ->assertDispatched('client-notes-changed');

        expect($note->refresh()->isPinned())->toBeFalse();
    });
});

it('donne les noms de l\'équipe, même d\'un membre parti', function (): void {
    $this->coach->delete();

    expect(app(StaffDirectory::class)->names([$this->reception->id, $this->coach->id, $this->reception->id, 9999]))
        ->toBe([$this->reception->id => 'Accueil Démo', $this->coach->id => 'Coach Démo'])
        ->and(app(StaffDirectory::class)->names([]))->toBe([]);
});

it('reprend l\'ancien champ « notes internes » en note « à savoir »', function (): void {
    $migration = require base_path('app/Modules/Clients/Database/Migrations/2026_12_14_000006_create_client_notes_table.php');
    $migration->down();
    DB::table('people')->where('id', $this->awa->id)->update(['notes' => 'Ancienne note']);

    $migration->up();

    expect(DB::table('people')->where('id', $this->awa->id)->value('notes'))->toBeNull()
        ->and(ClientNote::query()->where('person_id', $this->awa->id)->first()?->only(['body']))->toBe(['body' => 'Ancienne note'])
        ->and(ClientNote::query()->firstOrFail()->isPinned())->toBeTrue();
});
