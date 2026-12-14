<?php

declare(strict_types=1);

use App\Modules\Clients\Actions\AnalyzeClientImport;
use App\Modules\Clients\Actions\CancelClientImport;
use App\Modules\Clients\Actions\ImportClientPhoto;
use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Actions\RunClientImport;
use App\Modules\Clients\Actions\SaveConvention;
use App\Modules\Clients\Actions\SaveTag;
use App\Modules\Clients\Actions\StartClientImport;
use App\Modules\Clients\Contracts\Clients;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Clients\Data\ConventionInput;
use App\Modules\Clients\Enums\DuplicateMode;
use App\Modules\Clients\Enums\Gender;
use App\Modules\Clients\Enums\ImportField;
use App\Modules\Clients\Enums\ImportOutcome;
use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Livewire\ClientImportPage;
use App\Modules\Clients\Livewire\ClientList;
use App\Modules\Clients\Models\ClientImport;
use App\Modules\Clients\Models\ClientNote;
use App\Modules\Clients\Models\Person;
use App\Modules\Clients\Queries\ClientImports;
use App\Modules\Clients\Support\ImportValues;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Permission;
use App\Modules\Identity\Enums\Role;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Actions\UpdateSetting;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Organization\Enums\SettingScope;
use App\Modules\Shell\Queries\ScanLookup;
use App\Support\Branches\BranchContext;
use App\Support\Spreadsheet\SpreadsheetReader;
use App\Support\Spreadsheet\SpreadsheetUnreadable;
use App\Support\Spreadsheet\SpreadsheetWriter;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    app()->setLocale('fr');
    Storage::fake('local');
    useLicence(['max_branches' => 2]);
    CarbonImmutable::setTestNow('2026-12-10 10:00:00');
    app(UpdateSetting::class)->handle('clients.phone_prefix', '+229', SettingScope::Organization);
    app(UpdateSetting::class)->handle('clients.code_prefix', 'LG', SettingScope::Organization);
    $this->branch = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'));
    $this->other = app(CreateBranch::class)->handle(new NewBranch('FDS', 'Club Démo Fidjrossè', 'Africa/Porto-Novo'));
    $this->director = app(InviteStaff::class)->handle(new NewStaff('Direction Démo', 'direction@example.test', Role::Director));
    $this->manager = app(InviteStaff::class)->handle(new NewStaff('Gérant Démo', 'gerant@example.test', Role::Manager, $this->branch->id));
    $this->reception = app(InviteStaff::class)->handle(new NewStaff('Accueil Démo', 'accueil@example.test', Role::Reception, $this->branch->id));
    app(BranchContext::class)->set($this->branch->id);

    $this->awa = app(RegisterClient::class)->handle(new ClientInput('Awa', 'Dossou', '+229 01 97 00 00 01'), $this->reception->id);
});

afterEach(fn () => CarbonImmutable::setTestNow());

/** Un fichier CSV fictif sur le disque, comme après l'envoi. */
function importCsv(string $csv, ?int $branchId = null, string $name = 'clients.csv'): ClientImport
{
    $path = tempnam(sys_get_temp_dir(), 'imp');
    file_put_contents((string) $path, $csv);

    return app(StartClientImport::class)->handle((string) $path, $name, $branchId);
}

/** @return array<string, int> */
function importCounts(ClientImport $import): array
{
    return array_filter(ClientImports::counts($import));
}

function importRun(ClientImport $import, int $limit = 250): array
{
    do {
        $progress = app(RunClientImport::class)->handle($import->refresh(), null, $limit);
    } while (! $progress['finished']);

    return $progress;
}

/** Un portrait dessiné (aucune vraie personne). */
function importJpeg(): string
{
    $image = imagecreatetruecolor(500, 600);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 220, 226, 214));
    imagefilledellipse($image, 250, 260, 200, 250, (int) imagecolorallocate($image, 120, 80, 52));
    ob_start();
    imagejpeg($image, null, 90);

    return (string) ob_get_clean();
}

describe('lecture des fichiers', function (): void {
    it('relit un classeur écrit par NOGYM et un CSV d\'un ancien Excel', function (): void {
        $xlsx = SpreadsheetWriter::xlsx(['Prénom', 'Nom', 'Téléphone'], [['Awa', 'Dossou', '0197000001'], ['', '', ''], ['Ké<&>', 'Ñandú', null]]);
        expect(SpreadsheetReader::read($xlsx, 'xlsx'))->toBe([
            1 => ['Prénom', 'Nom', 'Téléphone'],
            2 => ['Awa', 'Dossou', '0197000001'],
            4 => ['Ké<&>', 'Ñandú'],
        ]);
        unlink($xlsx);

        $csv = (string) tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($csv, mb_convert_encoding("Prénom;Nom;Tél\r\nÉlodie;\"Kpè;ssou\";97 00 00 01\r\n;;\r\n", 'Windows-1252', 'UTF-8'));
        expect(SpreadsheetReader::read($csv, 'csv'))->toBe([1 => ['Prénom', 'Nom', 'Tél'], 2 => ['Élodie', 'Kpè;ssou', '97 00 00 01']]);

        expect(fn () => SpreadsheetReader::read($csv, 'xls'))->toThrow(SpreadsheetUnreadable::class);
        file_put_contents($csv, ";;\r\n");
        expect(fn () => SpreadsheetReader::read($csv, 'csv'))->toThrow(SpreadsheetUnreadable::class);
    });

    it('lit les dates, le genre et les noms comme on les tape', function (): void {
        expect(ImportValues::date('04/03/1995')?->toDateString())->toBe('1995-03-04')
            ->and(ImportValues::date('1995-03-04 10:22')?->toDateString())->toBe('1995-03-04')
            ->and(ImportValues::date('34762')?->toDateString())->toBe('1995-03-04')
            ->and(ImportValues::date('04.03.95')?->toDateString())->toBe('1995-03-04')
            ->and(ImportValues::date('03/25/1990')?->toDateString())->toBe('1990-03-25')
            ->and(ImportValues::date('4 mars 1995')?->toDateString())->toBe('1995-03-04')
            ->and(ImportValues::date('1er août 2001')?->toDateString())->toBe('2001-08-01')
            ->and(ImportValues::date('1995'))->toBeFalse()
            ->and(ImportValues::date('31/02/1990'))->toBeFalse()
            ->and(ImportValues::date(''))->toBeNull()
            ->and(ImportValues::gender('Féminin'))->toBe(Gender::Female)
            ->and(ImportValues::gender('H'))->toBe(Gender::Male)
            ->and(ImportValues::gender('Inconnu'))->toBeFalse()
            ->and(ImportValues::splitName('DOSSOU Awa Grâce'))->toBe(['Awa Grâce', 'DOSSOU'])
            ->and(ImportValues::splitName('Dossou Awa'))->toBe(['Awa', 'Dossou'])
            ->and(ImportValues::splitName('Awa Dossou', firstNameFirst: true))->toBe(['Awa', 'Dossou'])
            ->and(ImportValues::sameName('Edwige', 'SOSSA', 'Edwige', 'Sossa-Ahyi'))->toBeTrue()
            ->and(ImportValues::sameName('Awa Grâce', 'DOSSOU', 'Awa', 'Dossou'))->toBeTrue()
            ->and(ImportValues::sameName('Kossi', 'DOSSOU', 'Awa', 'Dossou'))->toBeFalse()
            ->and(ImportValues::sameName('Romaric', 'DEGBEY', 'Mireille', 'Exemple'))->toBeFalse()
            ->and(ImportValues::sameName('Marie Claire', 'DOSSOU', 'Marie Claire', 'Agbo'))->toBeFalse()
            ->and(ImportValues::sameName('Dossou', 'Awa', 'Awa', 'Dossou'))->toBeTrue();
    });

    it('reconnaît les en-têtes du modèle dans les cinq langues', function (): void {
        foreach (['fr', 'en', 'de', 'es', 'zh'] as $locale) {
            foreach ([...ImportField::template(), ImportField::FullName, ImportField::FullNameReversed, ImportField::PhonePrefix] as $field) {
                $label = __('clients::clients.import.fields.'.$field->value, [], $locale);
                expect(ImportField::fromHeader($label))->toBe($field, "$locale : « $label »");
            }
        }
    });
});

describe('vérification', function (): void {
    it('trouve la ligne des en-têtes et classe chaque ligne avant de rien créer', function (): void {
        $import = importCsv(implode("\n", [
            'Liste des adhérents;;;;',
            ';;;;',
            'Nom et prénoms;Téléphone;E-mail;Né le;Code',
            'AGBO Mariam;0197000010;mariam@example.test;12/05/1998;2004513687214',
            'DOSSOU Awa;97 00 00 01;;;',
            'Koffi;0197000011;;;',
            'MENSAH Kossi;;;;',
            'SALAMI Bio;0197000012;;31/02/1990;',
            'SALAMI Bio Junior;01 97 00 00 12;;;',
            'HOUNSOU Paul;97 / 01 97 00 00 13;;;',
            'DOSSOU Kossi;01 97 00 00 01;;;',
            'HOUNSOU Marc;0197000013;;;',
        ]), $this->branch->id);

        expect($import->header_line)->toBe(3)
            ->and($import->mapping)->toBe(['full_name' => 0, 'phone' => 1, 'email' => 2, 'birth_date' => 3, 'legacy_code' => 4])
            ->and(importCounts($import))->toBe(['ready' => 5, 'duplicate' => 1, 'error' => 3])
            ->and(Person::query()->count())->toBe(1);

        $rows = $import->rows()->orderBy('line')->get()->keyBy('line');
        expect($rows[5]->problem)->toBe('duplicate_phone')->and($rows[5]->person_id)->toBe($this->awa->id)
            ->and($rows[6]->problem)->toBe('name_required')
            ->and($rows[7]->problem)->toBe('contact_required')
            ->and($rows[8]->outcome)->toBe(ImportOutcome::Ready)->and($rows[8]->warnings)->toBe(['birth_date_invalid'])
            ->and($rows[9]->problem)->toBe('duplicate_in_file')->and($rows[9]->detail)->toBe('8')
            ->and($rows[10]->outcome)->toBe(ImportOutcome::Ready)->and($rows[10]->warnings)->toBe(['phone_extra'])
            // Un numéro de famille : même téléphone, autre nom → fiche à part, jamais complétée.
            ->and($rows[11]->outcome)->toBe(ImportOutcome::Ready)->and($rows[11]->warnings)->toBe(['shared_phone'])
            ->and($rows[12]->outcome)->toBe(ImportOutcome::Ready)->and($rows[12]->warnings)->toBe(['shared_phone']);
    });

    it('refuse un fichier illisible ou sans lignes, en le disant', function (): void {
        expect(fn () => importCsv("Prénom;Nom\n", null))->toThrow(ClientRefused::class, __('clients::clients.errors.import_empty'))
            ->and(fn () => importCsv('x', null, 'clients.xls'))->toThrow(ClientRefused::class, __('clients::clients.errors.import_format'));
    });
});

describe('import', function (): void {
    it('crée les fiches avec code, ancien code, date d\'inscription, convention, étiquettes et note', function (): void {
        $mj = app(SaveConvention::class)->handle(new ConventionInput('Ministère de la Justice', 'MJ', '#1D5FC4'));
        $student = app(SaveTag::class)->handle('Étudiant');
        $import = importCsv(implode("\n", [
            'Prénom;Nom;Téléphone;Indicatif;Genre;Code;Succursale;Convention;Étiquettes;Remarque;Inscrit le',
            'Mariam;Agbo;97000010;229;F;2004513687214;Club Démo Fidjrossè;MJ;Étudiant, VIP;Genou fragile;15/01/2024',
        ]), $this->branch->id);
        expect(importCounts($import))->toBe(['ready' => 1]);

        expect(importRun($import))->toBe(['done' => 1, 'total' => 1, 'finished' => true]);
        $mariam = Person::query()->where('first_name', 'Mariam')->firstOrFail();
        $row = $import->rows()->firstOrFail();

        expect($row->outcome)->toBe(ImportOutcome::Created)->and($row->person_id)->toBe($mariam->id)
            ->and($row->warnings)->toBe(['tag_unknown'])
            ->and($mariam->code)->toBe('LG'.str_pad((string) $mariam->id, 6, '0', STR_PAD_LEFT))
            ->and($mariam->legacy_code)->toBe('2004513687214')
            ->and($mariam->phone)->toBe('+22997000010')
            ->and($mariam->gender)->toBe(Gender::Female)
            ->and($mariam->home_branch_id)->toBe($this->other->id)
            ->and($mariam->convention_id)->toBe($mj->id)
            ->and($mariam->tags->pluck('id')->all())->toBe([$student->id])
            ->and($mariam->created_at->toIso8601String())->toBe('2024-01-15T11:00:00+00:00')
            ->and(ClientNote::query()->where('person_id', $mariam->id)->value('body'))->toBe('Genou fragile');
    });

    it('laisse les doublons, ou complète seulement leurs champs vides', function (): void {
        $csv = "Prénom;Nom;Téléphone;E-mail;Date de naissance;Ancien code\nAwa;DOSSOU-AHO;0197000001;awa@example.test;04/03/1995;2004513687299\n";

        $skip = importCsv($csv, $this->branch->id);
        importRun($skip);
        expect(importCounts($skip->refresh()))->toBe(['skipped' => 1])
            ->and($this->awa->refresh()->email)->toBeNull();

        $complete = importCsv($csv, $this->branch->id);
        app(AnalyzeClientImport::class)->handle($complete, null, DuplicateMode::Complete);
        importRun($complete);
        $awa = $this->awa->refresh();
        expect(importCounts($complete->refresh()))->toBe(['completed' => 1])
            ->and($awa->last_name)->toBe('Dossou')
            ->and($awa->email)->toBe('awa@example.test')
            ->and($awa->birth_date?->toDateString())->toBe('1995-03-04')
            ->and($awa->legacy_code)->toBe('2004513687299');
    });

    it('avance par paquets et revérifie au moment de créer', function (): void {
        $lines = ['Prénom;Nom;Téléphone'];
        foreach (range(1, 5) as $i) {
            $lines[] = "Client;Numéro $i;01960000".str_pad((string) $i, 2, '0', STR_PAD_LEFT);
        }
        $import = importCsv(implode("\n", $lines), $this->branch->id);
        // Inscrits au comptoir entre la vérification et l'import : la même personne, et une autre
        // personne au même numéro (qui ne doit pas empêcher la fiche).
        app(RegisterClient::class)->handle(new ClientInput('Client', 'Numéro 4', '0196000004'));
        app(RegisterClient::class)->handle(new ClientInput('Rose', 'Ahouansou', '0196000005'));

        $run = app(RunClientImport::class);
        expect($run->handle($import, null, 2))->toBe(['done' => 2, 'total' => 5, 'finished' => false])
            ->and($import->refresh()->started_at)->not->toBeNull()
            ->and($run->handle($import, null, 2))->toBe(['done' => 4, 'total' => 5, 'finished' => false])
            ->and($run->handle($import, null, 2))->toBe(['done' => 5, 'total' => 5, 'finished' => true])
            ->and(importCounts($import))->toBe(['created' => 4, 'skipped' => 1])
            ->and(Person::query()->where('last_name', 'Numéro 4')->count())->toBe(1)
            ->and(Person::query()->where('last_name', 'Numéro 5')->count())->toBe(1);
    });

    it('reconnaît au scan l\'ancien code des cartes nogymv2', function (): void {
        importRun(importCsv("Prénom;Nom;Téléphone;Code\nMariam;Agbo;0197000010;2004513687214\n", $this->branch->id));
        $mariam = Person::query()->where('first_name', 'Mariam')->firstOrFail();

        $this->actingAs($this->reception);
        expect(app(Clients::class)->find('2004513687214')?->id)->toBe($mariam->id)
            ->and(app(ScanLookup::class)->lookup('2004 5136 87214')->name)->toBe('Mariam Agbo')
            ->and(app(Clients::class)->find($mariam->code)?->id)->toBe($mariam->id);

        Livewire::actingAs($this->reception)->test(ClientList::class)->set('search', '2004513687214')->assertSee('Agbo');
    });

    it('s\'annule avant le début, et s\'arrête proprement après', function (): void {
        $csv = "Prénom;Nom;Téléphone\nA;Un;0196000001\nB;Deux;0196000002\nC;Trois;0196000003\n";
        $before = importCsv($csv);
        app(CancelClientImport::class)->handle($before);
        expect(ClientImport::query()->count())->toBe(0);

        $after = importCsv($csv);
        app(RunClientImport::class)->handle($after, null, 1);
        app(CancelClientImport::class)->handle($after->refresh());
        expect(importCounts($after))->toBe(['created' => 1, 'skipped' => 2])
            ->and($after->refresh()->finished_at)->not->toBeNull()
            ->and($after->rows()->where('outcome', 'skipped')->value('problem'))->toBe('stopped');
    });

    it('efface les imports de plus de 30 jours au suivant', function (): void {
        $old = importCsv("Prénom;Nom;Téléphone\nA;Un;0196000001\n");
        CarbonImmutable::setTestNow('2027-01-12 10:00:00');
        importCsv("Prénom;Nom;Téléphone\nB;Deux;0196000002\n");

        expect(ClientImport::query()->whereKey($old->id)->exists())->toBeFalse()
            ->and(ClientImport::query()->count())->toBe(1);
    });
});

describe('écran', function (): void {
    it('est réservé à la direction', function (): void {
        expect(Permission::station())->not->toContain(Permission::ClientsImport);
        $import = importCsv("Prénom;Nom;Téléphone\nA;Un;0196000001\n");

        foreach ([$this->manager, $this->reception] as $staff) {
            $this->actingAs($staff)->get(route('settings.clients-import'))->assertForbidden();
            $this->actingAs($staff)->get(route('settings.clients-import.template'))->assertForbidden();
            $this->actingAs($staff)->get(route('settings.clients-import.report', $import))->assertForbidden();
            $this->actingAs($staff)->post(route('settings.clients-import.step', $import))->assertForbidden();
            $this->actingAs($staff)->post(route('settings.clients-import.photo'), ['name' => 'x.jpg'])->assertForbidden();
        }
        Livewire::actingAs($this->reception)->test(ClientList::class)->assertDontSeeHtml(route('settings.clients-import'));
        Livewire::actingAs($this->director)->test(ClientList::class)->assertSeeHtml(route('settings.clients-import'));
        $this->actingAs($this->director)->get(route('settings.clients-import'))->assertOk()->assertSee(__('clients::clients.import.title'));
    });

    it('va du fichier au rapport : vérifier, changer une colonne, importer', function (): void {
        $csv = "Client;Portable;Commentaire\nAGBO Mariam;0197000010;Préfère le soir\nKouassi;0197000011;\n";
        $page = Livewire::actingAs($this->director)->test(ClientImportPage::class)
            ->set('file', UploadedFile::fake()->createWithContent('adherents.csv', $csv))
            ->assertHasNoErrors()
            ->assertSee('adherents.csv')
            ->assertSee(trans_choice('clients::clients.import.check.go', 1, ['count' => 1]));
        $import = ClientImport::query()->firstOrFail();
        expect($import->mapping)->toBe(['full_name' => 0, 'phone' => 1, 'note' => 2]);

        // « Client » est en fait le prénom et le nom dans l'autre ordre.
        $page->call('assign', 0, 'full_name_reversed')->call('show', 'error')->assertSee(__('clients::clients.import.problems.name_required'));
        expect($import->refresh()->mapping)->toBe(['phone' => 1, 'note' => 2, 'full_name_reversed' => 0]);

        $this->actingAs($this->director)->postJson(route('settings.clients-import.step', $import))
            ->assertOk()->assertExactJson(['done' => 1, 'total' => 1, 'finished' => true]);
        $page->call('finished')
            ->assertSet('tab', 'error')
            ->assertSee(__('clients::clients.import.done.title'))
            ->assertSee(__('clients::clients.import.done.report'));
        expect(Person::query()->where('last_name', 'Mariam')->where('first_name', 'AGBO')->exists())->toBeFalse()
            ->and(Person::query()->where('first_name', 'Mariam')->value('last_name'))->toBe('AGBO');
    });

    it('donne un modèle qui se réimporte tel quel, et un rapport des lignes écartées', function (): void {
        $template = $this->actingAs($this->director)->get(route('settings.clients-import.template'))->assertOk();
        $path = $template->baseResponse->getFile()->getPathname();
        $rows = SpreadsheetReader::read($path, 'xlsx');
        expect($rows[1][0])->toBe('Prénom')->and($rows[2][0])->toBe('Awa');

        $import = app(StartClientImport::class)->handle($path, 'modele.xlsx', $this->branch->id);
        expect(count($import->mapping))->toBe(count(ImportField::template()))
            ->and(importCounts($import))->toBe(['duplicate' => 1]);

        $import = importCsv("Prénom;Nom;Téléphone;Né le\nAwa;Dossou;0197000001;\n;Sans prénom;0196000009;\nAdjo;Bio;0196000008;32/13/1990\n");
        importRun($import);
        $report = $this->actingAs($this->director)->get(route('settings.clients-import.report', $import))->assertOk();
        $lines = SpreadsheetReader::read($report->baseResponse->getFile()->getPathname(), 'xlsx');

        expect($lines[1])->toBe(['Ligne', 'Résultat', 'Raison', 'Fiche', 'Prénom', 'Nom', 'Téléphone', 'Né le'])
            ->and($lines[2])->toBe(['2', 'Écartée', 'Même téléphone qu\'une fiche existante', $this->awa->code.' Awa Dossou', 'Awa', 'Dossou', '0197000001'])
            ->and($lines[3][2])->toBe('Prénom ou nom manquant')
            ->and($lines[4][1])->toBe('Créée')->and($lines[4][2])->toBe('Date de naissance illisible, écartée')
            ->and(count($lines))->toBe(4);
    });
});

describe('photos en lot', function (): void {
    it('pose chaque photo sur la fiche qui porte son code, sans écraser', function (): void {
        $this->awa->forceFill(['legacy_code' => '2004513687214'])->save();
        $koffi = app(RegisterClient::class)->handle(new ClientInput('Koffi', 'Mensah', '0197000002'));
        $photo = app(ImportClientPhoto::class);

        expect($photo->handle('2004513687214 (1).JPG', importJpeg())->id)->toBe($this->awa->id)
            ->and($this->awa->refresh()->photo_path)->not->toBeNull()
            ->and($photo->handle(strtolower((string) $koffi->code).'.png', importJpeg())->id)->toBe($koffi->id)
            ->and(fn () => $photo->handle('9999.jpg', importJpeg()))->toThrow(ClientRefused::class, __('clients::clients.errors.photo_no_match'))
            ->and(fn () => $photo->handle('2004513687214.jpg', importJpeg()))->toThrow(ClientRefused::class, __('clients::clients.errors.photo_exists'));

        $first = $this->awa->refresh()->photo_path;
        $photo->handle('2004513687214.jpg', importJpeg(), replace: true);
        expect($this->awa->refresh()->photo_path)->not->toBe($first);

        $this->actingAs($this->director)
            ->post(route('settings.clients-import.photo'), ['name' => 'inconnu.jpg', 'photo' => UploadedFile::fake()->createWithContent('photo.jpg', importJpeg())])
            ->assertOk()->assertJson(['ok' => false, 'reason' => 'photo_no_match']);
        $this->actingAs($this->director)
            ->post(route('settings.clients-import.photo'), ['name' => $koffi->code.'.jpg', 'replace' => '1', 'photo' => UploadedFile::fake()->createWithContent('photo.jpg', importJpeg())])
            ->assertOk()->assertJson(['ok' => true, 'code' => $koffi->code]);
    });
});
