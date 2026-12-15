<?php

declare(strict_types=1);

use App\Modules\Catalog\Actions\CreateOffer;
use App\Modules\Catalog\Data\DurationInput;
use App\Modules\Catalog\Data\OfferInput;
use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Clients\Models\Person;
use App\Modules\Entitlements\Actions\CancelEntitlementImport;
use App\Modules\Entitlements\Actions\ChooseImportClient;
use App\Modules\Entitlements\Actions\GrantEntitlement;
use App\Modules\Entitlements\Actions\ImportEntitlement;
use App\Modules\Entitlements\Actions\MapImportOffer;
use App\Modules\Entitlements\Actions\RunEntitlementImport;
use App\Modules\Entitlements\Actions\StartEntitlementImport;
use App\Modules\Entitlements\Data\GrantInput;
use App\Modules\Entitlements\Enums\EntitlementSource;
use App\Modules\Entitlements\Enums\ImportColumn;
use App\Modules\Entitlements\Enums\ImportRowOutcome;
use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Entitlements\Journal\EntitlementJournal;
use App\Modules\Entitlements\Livewire\EntitlementImportPage;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Models\EntitlementImport;
use App\Modules\Entitlements\Models\EntitlementImportRow;
use App\Modules\Entitlements\Queries\EntitlementImports;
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
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    app()->setLocale('fr');
    Storage::fake('local');
    useLicence(['max_branches' => 2]);
    app(UpdateSetting::class)->handle('clients.phone_prefix', '+229', SettingScope::Organization);
    // Mardi 15 décembre 2026, 11 h à Porto-Novo.
    CarbonImmutable::setTestNow('2026-12-15 10:00:00');
    $this->branch = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'));
    $this->other = app(CreateBranch::class)->handle(new NewBranch('CTN', 'Club Démo Cotonou', 'Africa/Porto-Novo'));
    $this->monthly = offerOnSale('Mensuel', OfferKind::Membership, [$this->branch->id => '15000', $this->other->id => '15000'], 1, DurationUnit::Month);
    $this->quarter = offerOnSale('Trimestriel', OfferKind::Membership, [$this->branch->id => '40000'], 3, DurationUnit::Month);
    $this->pass = offerOnSale('Carnet', OfferKind::Pass, [$this->branch->id => '20000'], 3, DurationUnit::Month, 10);
    $this->farOnly = offerOnSale('Annuel Cotonou', OfferKind::Membership, [$this->other->id => '150000'], 1, DurationUnit::Year);
    $this->director = app(InviteStaff::class)->handle(new NewStaff('Direction Démo', 'direction@example.test', Role::Director));
    $this->manager = app(InviteStaff::class)->handle(new NewStaff('Gérant Démo', 'gerant@example.test', Role::Manager, $this->branch->id));
    $this->reception = app(InviteStaff::class)->handle(new NewStaff('Accueil Démo', 'accueil@example.test', Role::Reception, $this->branch->id));
    app(BranchContext::class)->set($this->branch->id);

    $this->koffi = app(RegisterClient::class)->handle(new ClientInput('Koffi', 'Mensah', '+229 01 97 00 00 41'));
    $this->awa = app(RegisterClient::class)->handle(new ClientInput('Awa', 'Dossou', '+229 01 97 00 00 42'));
    $this->awaToo = app(RegisterClient::class)->handle(new ClientInput('Awa', 'Dossou', '+229 01 97 00 00 43'));
    $this->fafa = app(RegisterClient::class)->handle(new ClientInput('Fafa', 'Houénou', '+229 01 97 00 00 44'));
    // Ancien code de carte (13 chiffres), repris avec les clients.
    Person::query()->whereKey($this->fafa->id)->update(['legacy_code' => '2004513687214']);
});

afterEach(fn () => CarbonImmutable::setTestNow());

/** Un fichier fictif sur le disque, comme après l'envoi. */
function subsFile(object $test, string $csv, ?int $branchId = null, string $name = 'abonnements_actifs.csv'): EntitlementImport
{
    $path = tempnam(sys_get_temp_dir(), 'sub');
    file_put_contents((string) $path, $csv);

    return app(StartEntitlementImport::class)->handle((string) $path, $name, $branchId ?? $test->branch->id, $test->director->id);
}

/** @return array<string, int> */
function subsCounts(EntitlementImport $import): array
{
    return array_filter(EntitlementImports::counts($import->refresh()));
}

function subsRow(EntitlementImport $import, int $line): EntitlementImportRow
{
    return EntitlementImportRow::query()->where('import_id', $import->id)->where('line', $line)->firstOrFail();
}

/** @return array{done: int, total: int, finished: bool} */
function subsRun(EntitlementImport $import, int $limit = 200): array
{
    do {
        $progress = app(RunEntitlementImport::class)->handle($import->refresh(), null, $limit);
    } while (! $progress['finished']);

    return $progress;
}

/** Export « abonnements actifs » de l'ancien logiciel : BOM, virgules, dates jj/mm/aaaa. */
function nogymActive(string ...$lines): string
{
    return "\xEF\xBB\xBFClient,Modèle,Début,Fin,Statut,En pause\n".implode("\n", $lines)."\n";
}

/** Export « abonnements en pause » : la fin comprend déjà les jours de pause. */
function nogymPaused(string ...$lines): string
{
    return "\xEF\xBB\xBFClient,Modèle,Début,Fin,En pause depuis,Reprise le,Motif pause\n".implode("\n", $lines)."\n";
}

function deskRight(object $test, int $personId, string $offer, string $from): Entitlement
{
    return app(GrantEntitlement::class)->handle(new GrantInput($personId, $offer, $test->branch->id, CarbonImmutable::parse($from), EntitlementSource::Desk));
}

describe('lecture et vérification', function (): void {
    it('lit l\'export des abonnements actifs tel quel, sans rien créer', function (): void {
        $import = subsFile($this, nogymActive(
            'MENSAH Koffi,MENSUEL,01/12/2026,31/12/2026,active,Non',
            'Fafa Houénou,Trimestriel,15/11/2026,24/02/2027,active,Oui',
            'Ama Inconnue,MENSUEL,01/12/2026,31/12/2026,active,Non',
            'Awa Dossou,MENSUEL,05/12/2026,04/01/2027,active,Non',
            'MENSAH Koffi,MENSUEL,01/10/2026,31/10/2026,expired,Non',
        ));

        expect($import->mapping)->toBe(['name' => 0, 'offer' => 1, 'starts_on' => 2, 'ends_on' => 3, 'status' => 4, 'paused' => 5])
            ->and($import->header_line)->toBe(1)
            ->and($import->offers)->toBe(['mensuel' => $this->monthly->public_id, 'trimestriel' => $this->quarter->public_id])
            ->and(subsCounts($import))->toBe(['ready' => 2, 'choose' => 1, 'error' => 1, 'ignored' => 1])
            ->and(Entitlement::query()->withoutGlobalScope('branch')->count())->toBe(0);

        expect(subsRow($import, 2))->person_id->toBe($this->koffi->id)->action->toBe(EntitlementImportRow::CREATE)->warnings->toBeNull()
            ->and(subsRow($import, 3)->warnings)->toBe(['paused_no_dates'])
            ->and(subsRow($import, 4)->problem)->toBe('client_not_found')
            ->and(subsRow($import, 5)->candidates)->toBe([$this->awa->id, $this->awaToo->id])
            ->and(subsRow($import, 6)->problem)->toBe('closed');
    });

    it('retrouve les clients par code, ancien code, téléphone du même nom, puis nom dans le désordre', function (): void {
        $import = subsFile($this, "Code;Client;Téléphone;Formule;Début;Fin;Séances restantes\n"
            .$this->koffi->code.";;;Mensuel;01/12/2026;31/12/2026;\n"
            ."2004513687214;;;Carnet;01/12/2026;28/02/2027;6\n"
            .";Dossou Awa;01 97 00 00 43;Mensuel;01/12/2026;31/12/2026;\n"
            .";Ama Mensah;0197000041;Mensuel;01/12/2026;31/12/2026;\n"
            .";HOUENOU fafa (MJ);;Mensuel;03/12/2026;02/01/2027;\n"
            .";awa DOSSOU;;Mensuel;03/12/2026;02/01/2027;\n", name: 'modele.csv');

        expect(subsRow($import, 2)->person_id)->toBe($this->koffi->id)
            ->and(subsRow($import, 3)->person_id)->toBe($this->fafa->id)
            // Le téléphone départage les deux Awa Dossou.
            ->and(subsRow($import, 4)->person_id)->toBe($this->awaToo->id)
            // Téléphone de Koffi, mais un autre nom : ce n'est pas lui.
            ->and(subsRow($import, 5)->problem)->toBe('client_not_found')
            ->and(subsRow($import, 6)->person_id)->toBe($this->fafa->id)
            ->and(subsRow($import, 7)->outcome)->toBe(ImportRowOutcome::Choose);
    });

    it('fait choisir le bon homonyme, parmi ceux proposés seulement', function (): void {
        $import = subsFile($this, nogymActive('Awa Dossou,MENSUEL,05/12/2026,04/01/2027,active,Non'));
        $row = subsRow($import, 2);

        expect(fn () => app(ChooseImportClient::class)->handle($import, $row, $this->koffi->id))
            ->toThrow(EntitlementRefused::class, __('entitlements::entitlements.errors.unknown_client'));

        app(ChooseImportClient::class)->handle($import, $row, $this->awaToo->id);
        expect($row->refresh())->outcome->toBe(ImportRowOutcome::Ready)->person_id->toBe($this->awaToo->id)->chosen->toBeTrue();

        // Le choix tient quand on revérifie (une autre formule choisie, par exemple).
        app(MapImportOffer::class)->handle($import->refresh(), 'MENSUEL', $this->monthly->public_id);
        expect($row->refresh())->outcome->toBe(ImportRowOutcome::Ready)->person_id->toBe($this->awaToo->id);
    });

    it('devine la formule par le nom, même abrégé, puis par la durée des lignes ; jamais par la durée seule', function (): void {
        $offer = app(CreateOffer::class)->handle(new OfferInput(['fr' => 'Mensuel musculation'], OfferKind::Membership, [
            new DurationInput(1, DurationUnit::Month, null, [$this->branch->id => '15000']),
            new DurationInput(3, DurationUnit::Month, null, [$this->branch->id => '40000']),
        ]));
        [$long, $quarterly] = [$offer->durations()->where('duration_value', 1)->sole(), $offer->durations()->where('duration_value', 3)->sole()];

        $import = subsFile($this, nogymActive(
            'Koffi Mensah,MENSUEL MUSCU,01/12/2026,31/12/2026,active,Non',
            'Fafa Houénou,Mensuel muscu,05/12/2026,04/01/2027,active,Non',
            'Awa Dossou,MENS MUSCU,01/12/2026,28/02/2027,active,Non',
            'Fafa Houénou,VIP,01/12/2026,31/12/2026,active,Non',
        ));

        expect($import->offers)->toBe(['mensuel muscu' => $long->public_id, 'mens muscu' => $quarterly->public_id]);

        // Seule une ligne en pause : sa durée se compte sans la pause (la fin du fichier la comprend).
        $paused = subsFile($this, nogymPaused('Koffi Mensah,MUSCU,05/12/2026,14/01/2027,08/12/2026,18/12/2026,Malade'), $this->other->id);
        expect($paused->offers)->toBe([]);
        $paused = subsFile($this, nogymPaused('Koffi Mensah,MUSCU MENSUEL,05/12/2026,14/01/2027,08/12/2026,18/12/2026,Malade'));
        expect($paused->offers)->toBe(['mensuel muscu' => $long->public_id, 'mens muscu' => $quarterly->public_id, 'muscu mensuel' => $long->public_id]);
    });

    it('garde les formules choisies pour le fichier précédent de la salle, tant qu\'elles sont en vente', function (): void {
        $active = subsFile($this, nogymActive('Koffi Mensah,VIP OR,01/12/2026,31/12/2026,active,Non', 'Awa Dossou,ESSAI,01/12/2026,07/12/2026,active,Non'));
        app(MapImportOffer::class)->handle($active, 'VIP OR', $this->quarter->public_id);
        app(MapImportOffer::class)->handle($active->refresh(), 'ESSAI', EntitlementImport::SKIP);

        $paused = subsFile($this, nogymPaused('Fafa Houénou,VIP OR,15/11/2026,24/02/2027,10/12/2026,20/12/2026,Voyage'), name: 'abonnements_en_pause.csv');
        expect($paused->offers)->toBe(['vip or' => $this->quarter->public_id, 'essai' => EntitlementImport::SKIP])
            ->and(subsRow($paused, 2)->outcome)->toBe(ImportRowOutcome::Ready)
            ->and(EntitlementImports::labels($paused))->toBe([['key' => 'vip or', 'label' => 'VIP OR', 'rows' => 1, 'choice' => $this->quarter->public_id]]);

        // Une autre salle ne reprend pas ces choix ; une formule retirée de la vente redevient à choisir.
        $far = subsFile($this, nogymActive('Koffi Mensah,VIP OR,01/12/2026,31/12/2026,active,Non'), $this->other->id);
        expect($far->offers)->toBe([]);
        DB::table('offer_prices')->where('offer_duration_id', $this->quarter->id)->update(['is_available' => false]);
        $later = subsFile($this, nogymActive('Koffi Mensah,VIP OR,01/12/2026,31/12/2026,active,Non'));
        expect($later->offers)->toBe(['essai' => EntitlementImport::SKIP]);
    });

    it('fait choisir la formule NOGYM d\'une formule inconnue, ou ne pas la reprendre', function (): void {
        $import = subsFile($this, nogymActive('MENSAH Koffi,VIP OR,01/12/2026,31/12/2026,active,Non'));
        expect($import->offers)->toBe([])
            ->and(subsRow($import, 2))->outcome->toBe(ImportRowOutcome::Error)->problem->toBe('offer_unmapped')->detail->toBe('VIP OR');

        expect(fn () => app(MapImportOffer::class)->handle($import, 'VIP OR', $this->farOnly->public_id))
            ->toThrow(EntitlementRefused::class, __('entitlements::entitlements.errors.offer_not_sold'));

        app(MapImportOffer::class)->handle($import, 'vip or', $this->monthly->public_id);
        expect($import->refresh()->offers)->toBe(['vip or' => $this->monthly->public_id])
            ->and(subsRow($import, 2)->outcome)->toBe(ImportRowOutcome::Ready);

        app(MapImportOffer::class)->handle($import, 'VIP OR', EntitlementImport::SKIP);
        expect(subsRow($import, 2))->outcome->toBe(ImportRowOutcome::Ignored)->problem->toBe('offer_skipped');
    });

    it('laisse de côté ce qui est fini, déjà dans NOGYM ou en double, et signale un chevauchement', function (): void {
        deskRight($this, $this->koffi->id, $this->monthly->public_id, '2026-12-01');
        $import = subsFile($this, nogymActive(
            'Koffi Mensah,MENSUEL,01/12/2026,31/12/2026,active,Non',
            'Koffi Mensah,Trimestriel,20/12/2026,19/03/2027,active,Non',
            'Fafa Houénou,MENSUEL,10/11/2026,09/12/2026,active,Non',
            'Fafa Houénou,MENSUEL,10/12/2026,09/01/2027,active,Non',
            'Fafa Houénou,MENSUEL,10/12/2026,09/01/2027,active,Non',
        ));

        expect(subsRow($import, 2))->outcome->toBe(ImportRowOutcome::Ignored)->problem->toBe('already')
            ->and(subsRow($import, 3))->outcome->toBe(ImportRowOutcome::Ready)->warnings->toBe(['overlap'])
            ->and(subsRow($import, 4))->outcome->toBe(ImportRowOutcome::Ignored)->problem->toBe('ended')->detail->toBe('2026-12-09')
            ->and(subsRow($import, 5)->outcome)->toBe(ImportRowOutcome::Ready)
            ->and(subsRow($import, 6))->outcome->toBe(ImportRowOutcome::Ignored)->problem->toBe('duplicate_in_file')->detail->toBe('5')
            ->and(EntitlementImports::warned($import))->toBe(1);
    });

    it('dit ce qui ne va pas dans les dates, les séances et la pause', function (): void {
        $import = subsFile($this, "Client;Formule;Début;Fin;Séances restantes;En pause depuis;Reprise le\n"
            ."Koffi Mensah;Mensuel;;31/12/2026;;;\n"
            ."Koffi Mensah;Mensuel;31/02/2026;31/12/2026;;;\n"
            ."Koffi Mensah;Mensuel;01/12/2026;;;;\n"
            ."Koffi Mensah;Mensuel;01/12/2026;30/11/2026;;;\n"
            ."Koffi Mensah;Carnet;01/12/2026;28/02/2027;;;\n"
            ."Koffi Mensah;Carnet;01/12/2026;28/02/2027;0;;\n"
            ."Koffi Mensah;Mensuel;01/12/2026;31/12/2026;;10/12/2026;\n"
            ."Koffi Mensah;Mensuel;01/12/2026;31/12/2026;;25/11/2026;05/12/2026\n"
            ."Koffi Mensah;Carnet;05/12/2026;;4;;\n", name: 'a-corriger.csv');

        expect(collect(range(2, 9))->map(fn (int $line): ?string => subsRow($import, $line)->problem)->all())->toBe([
            'start_missing', 'start_unreadable', 'end_missing', 'end_before_start', 'sessions_missing', 'sessions_none', 'pause_unreadable', 'pause_outside',
        ])
            // Un carnet sans date limite se reprend tel quel.
            ->and(subsRow($import, 10)->outcome)->toBe(ImportRowOutcome::Ready);
    });

    it('refuse un fichier illisible ou sans lignes, en le disant', function (): void {
        expect(fn () => subsFile($this, "Client;Formule;Début\n"))
            ->toThrow(EntitlementRefused::class, __('entitlements::entitlements.errors.import_empty'));
        expect(fn () => subsFile($this, "\x00\x01PK\x03", name: 'abonnements.pdf'))
            ->toThrow(EntitlementRefused::class, __('entitlements::entitlements.errors.import_format'));
    });
});

describe('reprise', function (): void {
    it('reprend les dates et les séances du fichier, sans paiement, et le dit dans le journal', function (): void {
        $import = subsFile($this, "Code;Client;Formule;Début;Fin;Séances restantes\n"
            .";Koffi Mensah;Mensuel;01/12/2026;31/12/2026;\n"
            ."2004513687214;;Carnet;01/12/2026;28/02/2027;6\n");
        $progress = subsRun($import);

        expect($progress)->toBe(['done' => 2, 'total' => 2, 'finished' => true])
            ->and(subsCounts($import))->toBe(['imported' => 2]);
        $koffi = Entitlement::query()->where('person_id', $this->koffi->id)->sole();
        expect($koffi)->source->toBe(EntitlementSource::Import)->offer_name->toBe('Mensuel · 1 mois')
            ->source_ref->toBe($import->public_id.':2')
            ->and($koffi->starts_on->toDateString())->toBe('2026-12-01')
            ->and($koffi->endsOn()?->toDateString())->toBe('2026-12-31')
            ->and(subsRow($import, 2)->entitlement_id)->toBe($koffi->id);
        $fafa = Entitlement::query()->where('person_id', $this->fafa->id)->sole();
        expect($fafa->sessions_total)->toBe(6)->and($fafa->sessionsLeft())->toBe(6)
            ->and(DB::table('sales')->count())->toBe(0);

        $journal = collect(app(EntitlementJournal::class)->entries($this->koffi->id, 10))->firstWhere('icon', 'calendar-clock');
        expect($journal?->text)->toBe($koffi->offer_name.', à partir du 1 déc. · repris de l\'ancien logiciel');
    });

    it('reprend un abonnement en pause : la fin du fichier comprend déjà la pause', function (): void {
        $import = subsFile($this, nogymPaused('Fafa Houénou,Trimestriel,15/11/2026,24/02/2027,10/12/2026,20/12/2026,Voyage'), name: 'abonnements_en_pause.csv');
        expect($import->mapping)->toBe(['name' => 0, 'offer' => 1, 'starts_on' => 2, 'ends_on' => 3, 'paused_from' => 4, 'resumes_on' => 5, 'pause_reason' => 6]);
        subsRun($import);

        $right = Entitlement::query()->with('pauses')->where('person_id', $this->fafa->id)->sole();
        $pause = $right->pauses->sole();
        expect($right->base_ends_on?->toDateString())->toBe('2027-02-14')
            ->and($right->endsOn()?->toDateString())->toBe('2027-02-24')
            ->and($pause->starts_on->toDateString())->toBe('2026-12-10')
            // « Reprise le 20 » : la pause va jusqu'au 19 inclus.
            ->and($pause->ends_on->toDateString())->toBe('2026-12-19')
            ->and($pause->reason)->toBe('Voyage');
    });

    it('ajoute la pause de l\'export suivant à l\'abonnement déjà repris, sans changer sa fin', function (): void {
        $active = subsFile($this, nogymActive('Fafa Houénou,Trimestriel,15/11/2026,24/02/2027,active,Oui'));
        subsRun($active);
        $right = Entitlement::query()->where('person_id', $this->fafa->id)->sole();
        expect($right->endsOn()?->toDateString())->toBe('2027-02-24');

        $paused = subsFile($this, nogymPaused('Fafa Houénou,Trimestriel,15/11/2026,24/02/2027,10/12/2026,20/12/2026,Voyage'), name: 'abonnements_en_pause.csv');
        expect(subsRow($paused, 2))->outcome->toBe(ImportRowOutcome::Ready)->action->toBe(EntitlementImportRow::PAUSE)->entitlement_id->toBe($right->id);
        subsRun($paused);

        $right = Entitlement::query()->with('pauses')->whereKey($right->id)->sole();
        expect($right->pauses)->toHaveCount(1)
            ->and($right->base_ends_on?->toDateString())->toBe('2027-02-14')
            ->and($right->endsOn()?->toDateString())->toBe('2027-02-24')
            ->and(Entitlement::query()->where('person_id', $this->fafa->id)->count())->toBe(1);

        // Le même export une seconde fois : la pause est déjà là.
        $again = subsFile($this, nogymPaused('Fafa Houénou,Trimestriel,15/11/2026,24/02/2027,10/12/2026,20/12/2026,Voyage'), name: 'abonnements_en_pause.csv');
        expect(subsRow($again, 2))->outcome->toBe(ImportRowOutcome::Ignored)->problem->toBe('already');
        expect(fn () => app(ImportEntitlement::class)->addPause($right, CarbonImmutable::parse('2026-12-21'), CarbonImmutable::parse('2026-12-22'), ''))
            ->toThrow(EntitlementRefused::class, __('entitlements::entitlements.errors.import_pause_taken'));
    });

    it('avance par paquets, revérifie au moment de créer, et ne reprend rien deux fois', function (): void {
        $csv = nogymActive(
            'Koffi Mensah,MENSUEL,01/12/2026,31/12/2026,active,Non',
            'Fafa Houénou,MENSUEL,10/12/2026,09/01/2027,active,Non',
            'Dossou Awa,MENSUEL,12/12/2026,11/01/2027,active,Non',
        );
        $import = subsFile($this, $csv);
        app(ChooseImportClient::class)->handle($import, subsRow($import, 4), $this->awa->id);

        // Vendu au comptoir entre la vérification et la reprise.
        deskRight($this, $this->fafa->id, $this->monthly->public_id, '2026-12-10');
        $first = app(RunEntitlementImport::class)->handle($import->refresh(), null, 1);
        expect($first)->toBe(['done' => 1, 'total' => 3, 'finished' => false]);
        expect(subsRun($import, 1))->toBe(['done' => 3, 'total' => 3, 'finished' => true])
            ->and(subsRow($import, 3))->outcome->toBe(ImportRowOutcome::Ignored)->problem->toBe('already_now')
            ->and(Entitlement::query()->where('source', EntitlementSource::Import->value)->count())->toBe(2);

        // Rappelée après la fin, l'étape ne fait plus rien ; le même fichier, plus tard, non plus.
        expect(app(RunEntitlementImport::class)->handle($import->refresh()))->toBe(['done' => 3, 'total' => 3, 'finished' => true]);
        $again = subsFile($this, $csv);
        expect(subsCounts($again))->toBe(['choose' => 1, 'ignored' => 2]);
    });

    it('s\'annule avant le début, et s\'arrête proprement après', function (): void {
        $csv = nogymActive('Koffi Mensah,MENSUEL,01/12/2026,31/12/2026,active,Non', 'Fafa Houénou,MENSUEL,10/12/2026,09/01/2027,active,Non');
        $import = subsFile($this, $csv);
        app(CancelEntitlementImport::class)->handle($import);
        expect(EntitlementImport::query()->count())->toBe(0)->and(EntitlementImportRow::query()->count())->toBe(0);

        $import = subsFile($this, $csv);
        app(RunEntitlementImport::class)->handle($import, null, 1);
        app(CancelEntitlementImport::class)->handle($import->refresh());
        expect($import->refresh()->finished_at)->not->toBeNull()
            ->and(subsCounts($import))->toBe(['ignored' => 1, 'imported' => 1])
            ->and(subsRow($import, 3)->problem)->toBe('stopped');
    });

    it('efface les reprises de plus de 30 jours à la suivante', function (): void {
        $old = subsFile($this, nogymActive('Koffi Mensah,MENSUEL,01/12/2026,31/12/2026,active,Non'));
        CarbonImmutable::setTestNow('2027-01-20 10:00:00');
        subsFile($this, nogymActive('Koffi Mensah,MENSUEL,15/01/2027,14/02/2027,active,Non'));

        expect(EntitlementImport::query()->whereKey($old->id)->exists())->toBeFalse()
            ->and(EntitlementImportRow::query()->where('import_id', $old->id)->exists())->toBeFalse();
    });
});

describe('écran', function (): void {
    it('est réservé à la direction', function (): void {
        expect(Permission::station())->not->toContain(Permission::EntitlementsImport);
        $import = subsFile($this, nogymActive('Koffi Mensah,MENSUEL,01/12/2026,31/12/2026,active,Non'));

        foreach ([$this->manager, $this->reception] as $staff) {
            $this->actingAs($staff)->get(route('settings.entitlements-import'))->assertForbidden();
            $this->actingAs($staff)->get(route('settings.entitlements-import.template'))->assertForbidden();
            $this->actingAs($staff)->get(route('settings.entitlements-import.report', $import))->assertForbidden();
            $this->actingAs($staff)->post(route('settings.entitlements-import.step', $import))->assertForbidden();
        }
        $this->actingAs($this->manager)->get(route('entitlements.renewals'))->assertOk()->assertDontSee(route('settings.entitlements-import'));
        $this->actingAs($this->director)->get(route('settings.entitlements-import'))->assertOk()
            ->assertSee(__('entitlements::entitlements.import.title'))
            ->assertSee(route('settings.entitlements-import'));
        expect(Entitlement::query()->count())->toBe(0);
    });

    it('ne montre pas la reprise d\'une autre salle à la direction placée dans une salle', function (): void {
        $far = subsFile($this, nogymActive('Koffi Mensah,MENSUEL,01/12/2026,31/12/2026,active,Non'), $this->other->id);
        expect($far->branch_id)->toBe($this->other->id);

        $this->actingAs($this->director)->get(route('settings.entitlements-import.report', $far->public_id))->assertNotFound();
        Livewire::actingAs($this->director)->test(EntitlementImportPage::class)->assertSet('importId', null);
        app(BranchContext::class)->set($this->other->id);
        Livewire::actingAs($this->director)->test(EntitlementImportPage::class)->assertSet('importId', $far->public_id);
    });

    it('va du fichier au rapport : formule, homonyme, reprise par paquets', function (): void {
        $csv = nogymActive(
            'MENSAH Koffi,MENSUEL,01/12/2026,31/12/2026,active,Non',
            'Awa Dossou,VIP OR,05/12/2026,04/01/2027,active,Non',
            'Ama Inconnue,MENSUEL,01/12/2026,31/12/2026,active,Non',
        );
        $page = Livewire::actingAs($this->director)->test(EntitlementImportPage::class)
            ->assertSee(__('entitlements::entitlements.import.file.for_branch', ['branch' => '<strong>Club Démo Calavi</strong>']), false)
            ->set('file', UploadedFile::fake()->createWithContent('abonnements_actifs.csv', $csv))
            ->assertHasNoErrors()
            ->assertSee('abonnements_actifs.csv')
            ->assertSee(trans_choice('entitlements::entitlements.import.offers.unmapped', 1, ['count' => 1]))
            ->assertSee(trans_choice('entitlements::entitlements.import.check.map_first', 1, ['count' => 1]));
        $import = EntitlementImport::query()->sole();

        $page->call('mapOffer', 'VIP OR', $this->quarter->public_id)
            ->assertSee(__('entitlements::entitlements.import.offers.all_set'))
            ->call('show', 'choose')
            ->assertSee('Awa Dossou')->assertSee($this->awaToo->code)->assertSee('+229 01 97 00 00 43')
            ->call('choose', subsRow($import, 3)->id, $this->awaToo->id)
            ->assertSet('tab', 'choose')
            ->assertSee(__('entitlements::entitlements.import.rows.empty.choose'))
            ->assertSee(trans_choice('entitlements::entitlements.import.check.go', 2, ['count' => 2]));

        $this->actingAs($this->director)->postJson(route('settings.entitlements-import.step', $import))
            ->assertOk()->assertExactJson(['done' => 2, 'total' => 2, 'finished' => true]);
        $page->call('finished')
            ->assertSet('tab', 'error')
            ->assertSee(__('entitlements::entitlements.import.done.title'))
            ->assertSee(trans_choice('entitlements::entitlements.import.done.summary', 2, ['count' => 2, 'branch' => 'Club Démo Calavi']))
            ->assertSee(trans_choice('entitlements::entitlements.import.done.left', 1, ['count' => 1]))
            ->assertSee(__('entitlements::entitlements.import.problems.client_not_found'))
            ->assertSee(__('entitlements::entitlements.import.done.report'));
        expect(Entitlement::query()->where('person_id', $this->awaToo->id)->value('offer_name'))->toBe('Trimestriel · 3 mois');

        $page->call('show', 'ready')->assertSee(__('entitlements::entitlements.import.rows.imported'))->assertSee($this->koffi->code);
    });

    it('signale une colonne qui manque et la laisse attribuer', function (): void {
        $page = Livewire::actingAs($this->director)->test(EntitlementImportPage::class)
            ->set('file', UploadedFile::fake()->createWithContent('export.csv', "Client;Abo du;Formule;Fin\nKoffi Mensah;01/12/2026;Mensuel;31/12/2026\n"))
            ->assertSee(__('entitlements::entitlements.import.columns.missing', ['list' => __('entitlements::entitlements.import.columns.need.starts_on')]))
            ->assertSee(__('entitlements::entitlements.import.check.columns_first'));

        $page->call('assign', 1, ImportColumn::StartsOn->value)
            ->assertDontSee(__('entitlements::entitlements.import.check.columns_first'))
            ->assertSee(trans_choice('entitlements::entitlements.import.check.will_create', 1, ['count' => 1]));
    });

    it('donne un modèle qui se relit tel quel, et un rapport des lignes non reprises', function (): void {
        $template = $this->actingAs($this->director)->get(route('settings.entitlements-import.template'))->assertOk();
        $path = $template->baseResponse->getFile()->getPathname();
        $rows = SpreadsheetReader::read($path, 'xlsx');
        expect($rows[1])->toBe(['Code', 'Client', 'Téléphone', 'Formule', 'Début', 'Fin', 'Séances restantes', 'En pause depuis', 'Reprise le', 'Motif pause'])
            ->and($rows[2][3])->toBe('Mensuel')->and($rows[3][6])->toBe('6');

        $import = app(StartEntitlementImport::class)->handle($path, 'modele.xlsx', $this->branch->id);
        expect(count($import->mapping))->toBe(count(ImportColumn::template()))
            ->and($import->offers)->toBe(['mensuel' => $this->monthly->public_id, 'carnet 10 seances' => $this->pass->public_id]);

        $import = subsFile($this, nogymActive(
            'Koffi Mensah,MENSUEL,01/12/2026,31/12/2026,active,Non',
            'Ama Inconnue,MENSUEL,01/12/2026,31/12/2026,active,Non',
            'Awa Dossou,MENSUEL,05/12/2026,04/01/2027,active,Non',
        ));
        subsRun($import);
        $report = $this->actingAs($this->director)->get(route('settings.entitlements-import.report', $import))->assertOk();
        $lines = SpreadsheetReader::read($report->baseResponse->getFile()->getPathname(), 'xlsx');

        expect($lines[1])->toBe(['Ligne', 'Résultat', 'Raison', 'Fiche NOGYM', 'Client', 'Modèle', 'Début', 'Fin', 'Statut', 'En pause'])
            ->and(array_slice($lines[2], 0, 4))->toBe(['3', 'À corriger', __('entitlements::entitlements.import.problems.client_not_found'), ''])
            ->and(array_slice($lines[3], 0, 3))->toBe(['4', 'Homonymes', __('entitlements::entitlements.import.problems.choose')])
            ->and(count($lines))->toBe(3);
    });
});
