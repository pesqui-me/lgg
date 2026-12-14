<?php

declare(strict_types=1);

use App\Modules\Clients\Actions\AddClientDocument;
use App\Modules\Clients\Actions\MergeClients;
use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Actions\RemoveClientDocument;
use App\Modules\Clients\Actions\UpdateClientDocument;
use App\Modules\Clients\Contracts\Clients;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Clients\Enums\DocumentKind;
use App\Modules\Clients\Enums\DocumentState;
use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Livewire\ClientDocumentsPanel;
use App\Modules\Clients\Livewire\ClientForm;
use App\Modules\Clients\Models\ClientDocument;
use App\Modules\Clients\Models\Person;
use App\Modules\Clients\Queries\ClientDocuments;
use App\Modules\Clients\Queries\ClientJournalFeed;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Actions\UpdateSetting;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Organization\Enums\SettingScope;
use App\Modules\Sales\Livewire\SaleDesk;
use App\Modules\Shell\Queries\ScanLookup;
use App\Support\Branches\BranchContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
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
    app(BranchContext::class)->set($this->branch->id);

    $this->awa = app(RegisterClient::class)->handle(new ClientInput('Awa', 'Dossou', '+229 01 97 00 00 01'), $this->reception->id);
});

afterEach(fn () => CarbonImmutable::setTestNow());

/** Une « photo » de document dessinée (aucune vraie pièce), au format voulu. */
function docJpeg(int $width = 1200, int $height = 760, int $type = IMAGETYPE_JPEG): string
{
    $image = imagecreatetruecolor($width, $height);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 240, 236, 228));
    imagefilledrectangle($image, (int) ($width * .08), (int) ($height * .15), (int) ($width * .3), (int) ($height * .7), (int) imagecolorallocate($image, 120, 110, 100));
    ob_start();
    $type === IMAGETYPE_PNG ? imagepng($image) : imagejpeg($image, null, 90);

    return (string) ob_get_clean();
}

function docPdf(): string
{
    return "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n";
}

function docAdd(Person $person, DocumentKind $kind, ?string $expires = null, ?string $label = null, ?string $contents = null, ?int $by = null, ?ClientDocument $replaces = null): ClientDocument
{
    return app(AddClientDocument::class)->handle($person, $kind, $contents ?? docJpeg(), $label, $expires === null ? null : CarbonImmutable::parse($expires), $by, $replaces);
}

describe('ranger une pièce', function (): void {
    it('refait une photo en JPEG léger sur le disque privé', function (): void {
        $doc = docAdd($this->awa, DocumentKind::StudentCard, '2027-09-30', "  Université   d'Abomey-Calavi ", docJpeg(3000, 2000, IMAGETYPE_PNG), $this->reception->id);

        expect($doc->only(['kind', 'label', 'mime', 'created_by']))->toBe([
            'kind' => DocumentKind::StudentCard, 'label' => "Université d'Abomey-Calavi", 'mime' => 'image/jpeg', 'created_by' => $this->reception->id,
        ])
            ->and($doc->expires_on?->toDateString())->toBe('2027-09-30')
            ->and($doc->path)->toStartWith('clients/documents/'.$this->awa->public_id.'/')->toEndWith('.jpg');
        Storage::disk('local')->assertExists((string) $doc->path);
        $size = getimagesizefromstring((string) Storage::disk('local')->get((string) $doc->path));
        expect([$size[0] ?? 0, $size[1] ?? 0, $size[2] ?? 0])->toBe([2000, 1333, IMAGETYPE_JPEG])
            ->and($doc->size)->toBe(strlen((string) Storage::disk('local')->get((string) $doc->path)));
    });

    it('garde un PDF tel quel', function (): void {
        $doc = docAdd($this->awa, DocumentKind::Contract, contents: docPdf());

        expect($doc->mime)->toBe('application/pdf')->and($doc->isPdf())->toBeTrue()
            ->and($doc->path)->toEndWith('.pdf')
            ->and(Storage::disk('local')->get((string) $doc->path))->toBe(docPdf());
    });

    it('refuse ce qui n\'est ni photo ni PDF, une image illisible, et une précision manquante', function (): void {
        $gif = base64_decode('R0lGODlhAQABAIAAAAAAAP///ywAAAAAAQABAAACAUwAOw==', true);

        expect(fn () => docAdd($this->awa, DocumentKind::IdDocument, contents: 'pas une image'))->toThrow(ClientRefused::class, 'n\'a pas pu être lu')
            ->and(fn () => docAdd($this->awa, DocumentKind::IdDocument, contents: (string) $gif))->toThrow(ClientRefused::class)
            ->and(fn () => docAdd($this->awa, DocumentKind::IdDocument, contents: docJpeg(200, 120)))->toThrow(ClientRefused::class, 'trop petite')
            ->and(fn () => docAdd($this->awa, DocumentKind::Other))->toThrow(ClientRefused::class, 'Pour « Autre »')
            ->and(fn () => docAdd($this->awa, DocumentKind::IdDocument, label: str_repeat('a', 81)))->toThrow(ClientRefused::class)
            ->and(fn () => docAdd($this->awa, DocumentKind::IdDocument, '1990-01-01'))->toThrow(ClientRefused::class, 'pas plausible');
        expect(ClientDocument::query()->count())->toBe(0)
            ->and(Storage::disk('local')->allFiles('clients/documents'))->toBe([]);
    });

    it('remplace une pièce : l\'ancienne est retirée et son fichier effacé', function (): void {
        $old = docAdd($this->awa, DocumentKind::StudentCard, '2026-12-03');
        $new = docAdd($this->awa, DocumentKind::StudentCard, '2027-12-03', by: $this->reception->id, replaces: $old);

        $old->refresh();
        expect($old->trashed())->toBeTrue()
            ->and($old->path)->toBeNull()
            ->and($old->deleted_by)->toBe($this->reception->id)
            ->and(ClientDocument::query()->pluck('id')->all())->toBe([$new->id])
            ->and(Storage::disk('local')->allFiles('clients/documents/'.$this->awa->public_id))->toBe([(string) $new->path])
            ->and(fn () => docAdd($this->awa, DocumentKind::StudentCard, replaces: $old))->toThrow(ClientRefused::class, 'déjà été retiré');
    });

    it('corrige le type et la date sans reprendre la photo, puis retire la pièce', function (): void {
        $doc = docAdd($this->awa, DocumentKind::IdDocument, '2027-01-01');
        app(UpdateClientDocument::class)->handle($doc, DocumentKind::WorkCard, 'Ministère', CarbonImmutable::parse('2026-12-31'));

        expect($doc->refresh()->only(['kind', 'label']))->toBe(['kind' => DocumentKind::WorkCard, 'label' => 'Ministère'])
            ->and($doc->expires_on?->toDateString())->toBe('2026-12-31');

        $path = (string) $doc->path;
        app(RemoveClientDocument::class)->handle($doc, $this->reception->id);
        Storage::disk('local')->assertMissing($path);
        expect(fn () => app(UpdateClientDocument::class)->handle($doc, DocumentKind::WorkCard, null, null))->toThrow(ClientRefused::class);
    });

    it('fait suivre les documents du doublon vers la fiche gardée', function (): void {
        $double = app(RegisterClient::class)->handle(new ClientInput('Awa', 'Dossou', null, 'awa@example.test'), confirmedNotDuplicate: true);
        $doc = docAdd($double, DocumentKind::MedicalCertificate);

        app(MergeClients::class)->handle($this->awa, $double);

        expect($doc->refresh()->person_id)->toBe($this->awa->id)
            ->and(fn () => docAdd($double->refresh(), DocumentKind::IdDocument))->toThrow(ClientRefused::class);
    });
});

describe('expiration', function (): void {
    it('calcule l\'état du jour, sans rien stocker', function (): void {
        $today = CarbonImmutable::parse('2026-12-10');
        $states = array_map(fn (?string $date): DocumentState => (new ClientDocument(['expires_on' => $date]))->stateOn($today),
            ['2026-12-09', '2026-12-10', '2027-01-09', '2027-01-10', null]);

        expect($states)->toBe([DocumentState::Expired, DocumentState::Expiring, DocumentState::Expiring, DocumentState::Valid, DocumentState::Undated]);
    });

    it('prévient pour une pièce expirée ou qui expire dans la semaine, la plus récente de chaque type', function (): void {
        $old = docAdd($this->awa, DocumentKind::StudentCard, '2026-12-03');
        docAdd($this->awa, DocumentKind::MedicalCertificate, '2026-12-15');
        docAdd($this->awa, DocumentKind::Contract, '2026-12-28');
        docAdd($this->awa, DocumentKind::IdDocument);

        $this->actingAs($this->reception);
        expect(app(Clients::class)->documentWarnings($this->awa->id))->toBe([
            'Carte étudiant a expiré le 3 déc.',
            'Certificat médical expire le 15 déc.',
        ]);

        // La nouvelle carte, ajoutée à côté de l'ancienne, fait taire l'avertissement.
        docAdd($this->awa, DocumentKind::StudentCard, '2027-12-03');
        expect(app(Clients::class)->documentWarnings($this->awa->id))->toBe(['Certificat médical expire le 15 déc.'])
            ->and($old->refresh()->trashed())->toBeFalse();

        // Le coach ne voit pas les pièces.
        $this->actingAs($this->coach);
        expect(app(Clients::class)->documentWarnings($this->awa->id))->toBe([]);
    });

    it('le dit en tête de fiche, au scan et à la caisse', function (): void {
        $card = docAdd($this->awa, DocumentKind::StudentCard, '2026-12-03');

        Livewire::actingAs($this->reception)->test(ClientForm::class, ['client' => $this->awa->public_id])
            ->assertSee(['Carte étudiant a expiré le 3 déc.', 'Demandez la nouvelle carte avant de vendre un tarif étudiant.', 'Remplacer'])
            ->assertSeeHtml('href="#doc-'.$card->public_id.'"');
        Livewire::actingAs($this->coach)->test(ClientForm::class, ['client' => $this->awa->public_id])
            ->assertDontSee(['Carte étudiant', 'Documents']);

        $this->actingAs($this->reception);
        $scan = app(ScanLookup::class)->lookup((string) $this->awa->code);
        expect($scan->warnings)->toBe(['Carte étudiant a expiré le 3 déc.'])
            ->and(view('shell::partials.scan-card', ['card' => $scan])->render())->toContain('Carte étudiant a expiré le 3 déc.');

        Livewire::actingAs($this->reception)->test(SaleDesk::class, ['clientRef' => $this->awa->code])
            ->assertSee('Carte étudiant a expiré le 3 déc.');
    });
});

describe('bloc Documents', function (): void {
    it('liste les pièces, les plus urgentes d\'abord, et le réserve à qui gère les clients', function (): void {
        docAdd($this->awa, DocumentKind::IdDocument, label: 'CNI');
        docAdd($this->awa, DocumentKind::MedicalCertificate, '2027-06-30');
        docAdd($this->awa, DocumentKind::WorkCard, '2026-12-31', 'Ministère de la Justice');

        Livewire::actingAs($this->reception)->test(ClientDocumentsPanel::class, ['personId' => $this->awa->id])
            ->assertSeeInOrder(['Carte professionnelle', 'Expire le 31 déc.', 'Ministère de la Justice', 'Certificat médical', 'Valide', 'jusqu\'au 30 juin 2027', 'Pièce d\'identité', 'CNI', 'Sans date d\'expiration']);

        Livewire::actingAs($this->coach)->test(ClientDocumentsPanel::class, ['personId' => $this->awa->id])->assertForbidden();
    });

    it('ajoute une pièce depuis la fenêtre', function (): void {
        Livewire::actingAs($this->reception)->test(ClientDocumentsPanel::class, ['personId' => $this->awa->id])
            ->assertSee(['Documents', 'Carte étudiant, pièce d\'identité'])
            ->call('add')
            ->assertSet('mode', 'add')
            ->call('save')
            ->assertHasErrors(['kind', 'file'])
            ->set('kind', 'student_card')
            ->set('expiresOn', '2027-09-30')
            ->set('file', UploadedFile::fake()->createWithContent('carte.jpg', docJpeg()))
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('mode', '')
            ->assertDispatched('client-documents-changed')
            ->assertSee(['Carte étudiant', 'jusqu\'au 30 sept. 2027']);

        $doc = ClientDocument::query()->firstOrFail();
        expect($doc->kind)->toBe(DocumentKind::StudentCard)->and($doc->created_by)->toBe($this->reception->id);
    });

    it('place les refus sous le bon champ', function (): void {
        Livewire::actingAs($this->reception)->test(ClientDocumentsPanel::class, ['personId' => $this->awa->id])
            ->call('add')
            ->set('kind', 'other')
            ->set('file', UploadedFile::fake()->createWithContent('scan.pdf', docPdf()))
            ->call('save')
            ->assertHasErrors('label')
            ->assertSee('Pour « Autre », dites de quel document il s\'agit.')
            ->set('label', 'Autorisation parentale')
            ->call('save')
            ->assertHasNoErrors();

        expect(ClientDocument::query()->firstOrFail()->only(['kind', 'label', 'mime']))
            ->toBe(['kind' => DocumentKind::Other, 'label' => 'Autorisation parentale', 'mime' => 'application/pdf']);
    });

    it('remplace, corrige et retire depuis le menu de la pièce', function (): void {
        $old = docAdd($this->awa, DocumentKind::StudentCard, '2026-12-03', 'UAC');

        $panel = Livewire::actingAs($this->reception)->test(ClientDocumentsPanel::class, ['personId' => $this->awa->id])
            ->call('replace', $old->public_id)
            ->assertSet('mode', 'add')->assertSet('kind', 'student_card')->assertSet('label', 'UAC')->assertSet('expiresOn', '')
            ->assertSee('Remplacer : Carte étudiant')
            ->set('expiresOn', '2027-12-03')
            ->set('file', UploadedFile::fake()->createWithContent('carte.jpg', docJpeg()))
            ->call('save')
            ->assertHasNoErrors();
        $new = ClientDocument::query()->firstOrFail();
        expect($old->refresh()->trashed())->toBeTrue()->and($new->id)->not->toBe($old->id);

        $panel->call('edit', $new->public_id)
            ->assertSet('expiresOn', '2027-12-03')
            ->set('expiresOn', '2027-11-30')
            ->call('save')
            ->assertHasNoErrors();
        expect($new->refresh()->expires_on?->toDateString())->toBe('2027-11-30');

        $panel->call('remove', $new->public_id)->assertDispatched('client-documents-changed');
        expect(ClientDocument::query()->count())->toBe(0);
    });

    it('écrit les ajouts et retraits dans le journal, pas pour le coach', function (): void {
        $doc = docAdd($this->awa, DocumentKind::StudentCard, '2027-09-30', by: $this->reception->id);
        CarbonImmutable::setTestNow('2026-12-10 10:05:00');
        app(RemoveClientDocument::class)->handle($doc, $this->reception->id);

        $this->actingAs($this->reception);
        $rows = app(ClientJournalFeed::class)->rows($this->awa, ClientJournalFeed::RECORD, 10);
        expect(array_column($rows, 'text'))->toBe(['Document retiré : Carte étudiant', 'Document ajouté : Carte étudiant', 'Fiche créée'])
            ->and($rows[1]['detail'])->toBe('expire le 30 sept. 2027')
            ->and($rows[0]['who'])->toBe('Accueil Démo');

        $this->actingAs($this->coach);
        expect(array_column(app(ClientJournalFeed::class)->rows($this->awa, ClientJournalFeed::RECORD, 10), 'text'))->toBe(['Fiche créée']);
    });
});

describe('fichier', function (): void {
    it('ne sert le fichier qu\'à l\'équipe qui gère les clients', function (): void {
        $doc = docAdd($this->awa, DocumentKind::IdDocument, label: 'CNI');
        $url = route('clients.document', ['client' => $this->awa->public_id, 'document' => $doc->public_id]);

        $this->get($url)->assertRedirect();
        $this->actingAs($this->coach)->get($url)->assertForbidden();
        $this->actingAs($this->reception)->get($url)
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('Content-Disposition', 'inline; filename="piece-didentite-'.$this->awa->code.'.jpg"')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        expect((string) $this->actingAs($this->reception)->get($url)->headers->get('Content-Security-Policy'))->toStartWith('sandbox');

        // Une pièce d'un autre client, ou retirée : introuvable.
        $other = app(RegisterClient::class)->handle(new ClientInput('Bio', 'Mensah', '+229 01 97 00 00 02'), $this->reception->id);
        $this->actingAs($this->reception)->get(route('clients.document', ['client' => $other->public_id, 'document' => $doc->public_id]))->assertNotFound();
        app(RemoveClientDocument::class)->handle($doc);
        $this->actingAs($this->reception)->get($url)->assertNotFound();
    });

    it('trie avec ClientDocuments::for et nomme une pièce « Autre » par sa précision', function (): void {
        $other = docAdd($this->awa, DocumentKind::Other, label: 'Autorisation parentale');

        expect(ClientDocuments::name($other))->toBe('Autorisation parentale')
            ->and(app(ClientDocuments::class)->for($this->awa->id)->pluck('public_id')->all())->toBe([$other->public_id]);
    });
});
