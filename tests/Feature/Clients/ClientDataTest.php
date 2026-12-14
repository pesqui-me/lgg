<?php

declare(strict_types=1);

use App\Modules\Clients\Actions\AddClientDocument;
use App\Modules\Clients\Actions\AddClientNote;
use App\Modules\Clients\Actions\ArchiveClient;
use App\Modules\Clients\Actions\ChangeClientPhoto;
use App\Modules\Clients\Actions\DeleteClientNote;
use App\Modules\Clients\Actions\MergeClients;
use App\Modules\Clients\Actions\RecordClientConsent;
use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Actions\StartClientImport;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Clients\Enums\ConsentKind;
use App\Modules\Clients\Enums\ConsentSource;
use App\Modules\Clients\Enums\DocumentKind;
use App\Modules\Clients\Enums\NoteAudience;
use App\Modules\Clients\Livewire\ClientConsentsPanel;
use App\Modules\Clients\Livewire\ClientForm;
use App\Modules\Clients\Livewire\ClientList;
use App\Modules\Clients\Models\ClientConsent;
use App\Modules\Clients\Models\Person;
use App\Modules\Clients\Queries\ClientConsents;
use App\Modules\Clients\Queries\ClientImports;
use App\Modules\Clients\Queries\ClientJournalFeed;
use App\Modules\Clients\Queries\ClientListing;
use App\Modules\Clients\Queries\MemberCards;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Permission;
use App\Modules\Identity\Enums\Role;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Actions\UpdateSetting;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Organization\Enums\SettingScope;
use App\Support\Branches\BranchContext;
use App\Support\Spreadsheet\SpreadsheetReader;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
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
    app(UpdateSetting::class)->handle('clients.code_prefix', 'LG', SettingScope::Organization);
    $this->branch = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'));
    $this->director = app(InviteStaff::class)->handle(new NewStaff('Direction Démo', 'direction@example.test', Role::Director));
    $this->manager = app(InviteStaff::class)->handle(new NewStaff('Gérant Démo', 'gerant@example.test', Role::Manager, $this->branch->id));
    $this->reception = app(InviteStaff::class)->handle(new NewStaff('Accueil Démo', 'accueil@example.test', Role::Reception, $this->branch->id));
    $this->coach = app(InviteStaff::class)->handle(new NewStaff('Coach Démo', 'coach@example.test', Role::Coach, $this->branch->id));
    app(BranchContext::class)->set($this->branch->id);

    $this->awa = app(RegisterClient::class)->handle(new ClientInput('Awa', 'Dossou', '+229 01 97 00 00 01', email: 'awa@example.test'), $this->reception->id);
    $this->koffi = app(RegisterClient::class)->handle(new ClientInput('Koffi', 'Mensah', '+229 01 97 00 00 02'), $this->reception->id);
});

afterEach(fn () => CarbonImmutable::setTestNow());

function dataConsent(Person $person, ConsentKind $kind, bool $granted, ?int $by = null, ConsentSource $source = ConsentSource::Desk): ?ClientConsent
{
    return app(RecordClientConsent::class)->handle($person, $kind, $granted, $source, $by);
}

/** Un portrait dessiné (aucune vraie personne). */
function dataJpeg(): string
{
    $image = imagecreatetruecolor(600, 600);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 214, 226, 233));
    imagefilledellipse($image, 300, 260, 220, 260, (int) imagecolorallocate($image, 110, 72, 48));
    ob_start();
    imagejpeg($image, null, 90);

    return (string) ob_get_clean();
}

/** @return array<int, list<string>> */
function dataExport(mixed $test, array $form = []): array
{
    $response = $test->post(route('clients.export'), $form)->assertOk()
        ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    expect($response->baseResponse->headers->get('Content-Disposition'))->toContain('clients-2026-12-10.xlsx');

    return SpreadsheetReader::read($response->baseResponse->getFile()->getPathname(), 'xlsx');
}

describe('accords datés', function (): void {
    it('note chaque changement, daté et signé, et rien quand la réponse ne change pas', function (): void {
        $consents = app(ClientConsents::class);
        $state = $consents->current($this->awa->id);
        expect($state['offers_sms'])->toMatchArray(['granted' => false, 'recorded' => false])
            ->and($state['card_photo'])->toMatchArray(['granted' => true, 'recorded' => false]);

        // Un premier « non » est noté : c'est aussi une preuve.
        expect(dataConsent($this->awa, ConsentKind::OffersSms, false, $this->reception->id))->not->toBeNull()
            ->and(dataConsent($this->awa, ConsentKind::OffersSms, false, $this->reception->id))->toBeNull();
        CarbonImmutable::setTestNow('2026-12-12 15:30:00');
        dataConsent($this->awa, ConsentKind::OffersSms, true, $this->director->id);

        $state = $consents->current($this->awa->id)['offers_sms'];
        expect($state['granted'])->toBeTrue()
            ->and($state['recorded'])->toBeTrue()
            ->and($state['by'])->toBe($this->director->id)
            ->and($state['source'])->toBe('desk')
            ->and($state['at']?->toDateTimeString())->toBe('2026-12-12 15:30:00')
            ->and(array_map(fn (ClientConsent $c): bool => $c->granted, $consents->history($this->awa->id)))->toBe([true, false])
            ->and($consents->current($this->koffi->id)['offers_sms']['recorded'])->toBeFalse();
    });

    it('enlève la photo de la carte quand le client la refuse', function (): void {
        app(ChangeClientPhoto::class)->handle($this->awa, dataJpeg());
        $cards = app(MemberCards::class);
        expect($cards->one($this->awa->refresh())->photoUrl)->not->toBeNull();

        dataConsent($this->awa, ConsentKind::CardPhoto, false, $this->reception->id);
        expect($cards->one($this->awa)->photoUrl)->toBeNull()
            ->and(app(ClientConsents::class)->cardPhoto($this->awa->id))->toBeFalse()
            // La photo reste sur la fiche, pour l'accueil.
            ->and($this->awa->refresh()->photo_path)->not->toBeNull();
    });

    it('suit la fiche gardée à la fusion, la réponse la plus récente comptant', function (): void {
        dataConsent($this->awa, ConsentKind::OffersEmail, true, $this->reception->id);
        CarbonImmutable::setTestNow('2026-12-11 09:00:00');
        dataConsent($this->koffi, ConsentKind::OffersEmail, false, $this->reception->id);
        dataConsent($this->koffi, ConsentKind::OffersWhatsApp, true, $this->reception->id);

        app(MergeClients::class)->handle($this->awa, $this->koffi, $this->director->id);

        $state = app(ClientConsents::class)->current($this->awa->id);
        expect($state['offers_email']['granted'])->toBeFalse()
            ->and($state['offers_whatsapp']['granted'])->toBeTrue()
            ->and(ClientConsent::query()->where('person_id', $this->koffi->id)->count())->toBe(0)
            ->and(ClientConsent::query()->where('person_id', $this->awa->id)->count())->toBe(3);
    });

    it('se note d\'un toucher à l\'accueil, et seulement sur une fiche en service', function (): void {
        $panel = Livewire::actingAs($this->reception)->test(ClientConsentsPanel::class, ['personId' => $this->awa->id])
            ->assertSee('Offres par SMS')
            ->assertSee('Pas encore demandé')
            ->assertSee('Oui, par défaut (pas de refus)');

        $panel->call('toggle', 'offers_sms')
            ->assertDispatched('client-consents-changed')
            ->assertSee('Oui depuis le 10 déc. 2026 · Accueil Démo');
        $panel->call('toggle', 'card_photo')->assertSee('Non depuis le 10 déc. 2026 · Accueil Démo');

        $row = ClientConsent::query()->where('kind', 'offers_sms')->sole();
        expect($row->granted)->toBeTrue()
            ->and($row->recorded_by)->toBe($this->reception->id)
            ->and($row->source)->toBe(ConsentSource::Desk);

        // Le coach ne voit pas les accords ; une fiche archivée ne se modifie pas.
        Livewire::actingAs($this->coach)->test(ClientConsentsPanel::class, ['personId' => $this->awa->id])->assertForbidden();
        app(ArchiveClient::class)->handle($this->koffi);
        Livewire::actingAs($this->reception)->test(ClientConsentsPanel::class, ['personId' => $this->koffi->id])
            ->assertDontSeeHtml('role="switch"')
            ->call('toggle', 'offers_sms')->assertForbidden();
        expect(ClientConsent::query()->where('person_id', $this->koffi->id)->exists())->toBeFalse();
    });

    it('apparaît dans le journal de la fiche, sauf pour le coach', function (): void {
        dataConsent($this->awa, ConsentKind::OffersWhatsApp, true, null, ConsentSource::PreRegistration);
        dataConsent($this->awa, ConsentKind::OffersSms, false, $this->reception->id);
        $texts = fn (): array => array_column(app(ClientJournalFeed::class)->rows($this->awa, ClientJournalFeed::ALL, 50), 'text');

        $this->actingAs($this->reception);
        expect($texts())->toContain('Accord donné : Offres sur WhatsApp')->toContain('Accord retiré : Offres par SMS');
        $rows = array_values(array_filter(app(ClientJournalFeed::class)->rows($this->awa, ClientJournalFeed::ALL, 50), fn (array $r): bool => $r['text'] === 'Accord donné : Offres sur WhatsApp'));
        expect($rows[0]['detail'])->toBe('pré-inscription');

        $this->actingAs($this->coach);
        expect($texts())->not->toContain('Accord retiré : Offres par SMS');
    });

    it('reprend l\'accord WhatsApp noté avant les accords datés', function (): void {
        $migration = require base_path('app/Modules/Clients/Database/Migrations/2026_12_14_000010_create_client_consents_table.php');
        app(RecordClientConsent::class)->handle($this->awa, ConsentKind::OffersWhatsApp, true, ConsentSource::PreRegistration, null, CarbonImmutable::parse('2026-12-01 08:00:00'));

        $migration->down();
        expect((string) DB::table('people')->where('id', $this->awa->id)->value('whatsapp_offers_at'))->toStartWith('2026-12-01 08:00')
            ->and(DB::table('people')->where('id', $this->koffi->id)->value('whatsapp_offers_at'))->toBeNull();

        $migration->up();
        $state = app(ClientConsents::class)->current($this->awa->id)['offers_whatsapp'];
        expect(Schema::hasColumn('people', 'whatsapp_offers_at'))->toBeFalse()
            ->and($state['granted'])->toBeTrue()
            ->and($state['source'])->toBe('pre_registration')
            ->and($state['at']?->toDateTimeString())->toBe('2026-12-01 08:00:00')
            ->and(app(ClientConsents::class)->current($this->koffi->id)['offers_whatsapp']['recorded'])->toBeFalse();
    });
});

describe('dossier complet', function (): void {
    it('remet au client tout ce que le club garde sur lui', function (): void {
        app(ChangeClientPhoto::class)->handle($this->awa, dataJpeg());
        dataConsent($this->awa, ConsentKind::OffersSms, true, $this->reception->id);
        app(AddClientNote::class)->handle($this->awa, 'Préfère les cours du soir', false, $this->reception->id);
        $gone = app(AddClientNote::class)->handle($this->awa, 'Genou fragile, éviter les sauts', false, $this->manager->id, NoteAudience::Coaches);
        app(DeleteClientNote::class)->handle($gone, $this->manager->id, true);
        app(AddClientDocument::class)->handle($this->awa, DocumentKind::StudentCard, dataJpeg(), null, CarbonImmutable::parse('2027-06-30'), $this->reception->id);

        $page = $this->actingAs($this->director)->get(route('clients.record', $this->awa->public_id))->assertOk();
        $page->assertSee('Dossier de Awa Dossou')
            ->assertSee([(string) $this->awa->code, 'awa@example.test', '+229 01 97 00 00 01'])
            ->assertSee(['Identité et coordonnées', 'Accords', 'Notes de l\'équipe', 'Pièces jointes', 'Historique de la fiche'])
            ->assertSee(['Offres par SMS', 'depuis le 10 déc. 2026', 'Accord donné : Offres par SMS'])
            ->assertDontSee('clients::')
            // Toutes les notes, même celles réservées aux coachs ou supprimées depuis.
            ->assertSee(['Préfère les cours du soir', 'Genou fragile, éviter les sauts', 'supprimée le 10 déc. 2026'])
            ->assertSee(['Carte étudiant', '30 juin 2027', 'Gardé'])
            ->assertSee('il suffit de le dire à l\'accueil')
            ->assertSee('Direction Démo');

        // Une fiche archivée aussi ; une fiche fusionnée renvoie à la fiche gardée.
        app(ArchiveClient::class)->handle($this->koffi);
        $this->actingAs($this->director)->get(route('clients.record', $this->koffi->public_id))->assertOk()->assertSee('Koffi Mensah');
    });

    it('est réservé à la direction', function (): void {
        expect(Permission::station())->not->toContain(Permission::ClientsExport);
        foreach ([$this->manager, $this->reception, $this->coach] as $staff) {
            $this->actingAs($staff)->get(route('clients.record', $this->awa->public_id))->assertForbidden();
            $this->actingAs($staff)->post(route('clients.export'))->assertForbidden();
        }

        Livewire::actingAs($this->reception)->test(ClientForm::class, ['client' => $this->awa->public_id])
            ->assertDontSeeHtml(route('clients.record', $this->awa->public_id));
        Livewire::actingAs($this->director)->test(ClientForm::class, ['client' => $this->awa->public_id])
            ->assertSeeHtml(route('clients.record', $this->awa->public_id));
        Livewire::actingAs($this->reception)->test(ClientList::class)->assertDontSeeHtml(route('clients.export'));
        Livewire::actingAs($this->director)->test(ClientList::class)->assertSeeHtml(route('clients.export'))
            ->set('filter', ClientListing::PRE)->assertDontSeeHtml(route('clients.export'));
    });
});

describe('export de la liste', function (): void {
    it('donne la liste affichée, avec les colonnes du modèle d\'import', function (): void {
        dataConsent($this->awa, ConsentKind::OffersWhatsApp, true, $this->reception->id);
        app(ChangeClientPhoto::class)->handle($this->koffi, dataJpeg());
        $this->awa->forceFill(['birth_date' => '1994-03-08', 'legacy_code' => '2004513687001'])->save();

        $this->actingAs($this->director);
        $lines = dataExport($this);
        expect($lines[1])->toBe([
            'Code', 'Prénom', 'Nom', 'Téléphone', 'E-mail', 'Date de naissance', 'Genre', 'Succursale', 'Contact d\'urgence', 'Téléphone d\'urgence',
            'Convention', 'Étiquettes', 'Date d\'inscription', 'Ancien code', 'Formule', 'Photo',
            'Offres sur WhatsApp', 'Offres par SMS', 'Offres par e-mail', 'Photo sur la carte',
        ])->and(count($lines))->toBe(3);
        // Les plus récentes d'abord, comme la liste.
        expect($lines[2][0])->toBe((string) $this->koffi->code)
            ->and($lines[2][15])->toBe('Oui')
            ->and($lines[3])->toMatchArray([0 => (string) $this->awa->code, 1 => 'Awa', 2 => 'Dossou', 3 => '+229 01 97 00 00 01', 4 => 'awa@example.test', 5 => '1994-03-08', 12 => '2026-12-10', 13 => '2004513687001', 15 => 'Non', 16 => 'Oui', 17 => 'Non', 19 => 'Oui']);

        // La recherche et le tri de l'écran suivent.
        $lines = dataExport($this, ['q' => 'dossou', 'tri' => ClientListing::SORT_NAME]);
        expect(count($lines))->toBe(2)->and($lines[2][1])->toBe('Awa');
        $this->post(route('clients.export'), ['filtre' => ClientListing::PRE])->assertNotFound();
    });

    it('se réimporte : chaque ligne retrouve sa fiche', function (): void {
        $this->actingAs($this->director);
        $response = $this->post(route('clients.export'))->assertOk();
        $import = app(StartClientImport::class)->handle($response->baseResponse->getFile()->getPathname(), 'clients.xlsx', $this->branch->id);

        expect(array_filter(ClientImports::counts($import)))->toBe(['duplicate' => 2]);
    });
});
