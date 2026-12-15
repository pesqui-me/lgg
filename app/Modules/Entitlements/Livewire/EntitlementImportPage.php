<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Livewire;

use App\Modules\Catalog\Contracts\Offers;
use App\Modules\Clients\Contracts\Clients;
use App\Modules\Entitlements\Actions\AnalyzeEntitlementImport;
use App\Modules\Entitlements\Actions\CancelEntitlementImport;
use App\Modules\Entitlements\Actions\ChooseImportClient;
use App\Modules\Entitlements\Actions\MapImportOffer;
use App\Modules\Entitlements\Actions\StartEntitlementImport;
use App\Modules\Entitlements\Enums\ImportColumn;
use App\Modules\Entitlements\Enums\ImportRowOutcome;
use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Entitlements\Models\EntitlementImport;
use App\Modules\Entitlements\Models\EntitlementImportRow;
use App\Modules\Entitlements\Queries\EntitlementImports;
use App\Modules\Organization\Contracts\Branches;
use App\Support\Branches\BranchContext;
use App\Support\I18n\Translate;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Réglages › Reprendre des abonnements (direction). Le fichier d'une salle (export de l'ancien
 * logiciel ou modèle NOGYM) : NOGYM retrouve chaque client, propose la formule qui correspond à
 * chaque formule du fichier et montre ce qui va se passer ; rien n'est créé avant « Reprendre ».
 * La reprise avance par paquets, envoyés par le navigateur (barre de progression), et reprend si
 * elle a été interrompue.
 */
#[Layout('layouts::admin')]
final class EntitlementImportPage extends Component
{
    use WithFileUploads;

    private const array TABS = ['ready', 'choose', 'error', 'ignored', 'warned'];

    #[Locked]
    public ?string $importId = null;

    public ?TemporaryUploadedFile $file = null;

    public ?int $branchId = null;

    public string $tab = 'ready';

    public function mount(BranchContext $context, Branches $branches): void
    {
        abort_unless(Gate::allows('entitlements.import'), 403);
        // Dans une succursale, la reprise est pour elle ; en vue consolidée, la direction choisit.
        $this->branchId = $context->id() ?? array_key_first($branches->names());
        // Une reprise vérifiée mais pas terminée (onglet fermé, coupure) se retrouve à l'ouverture.
        $this->importId = EntitlementImports::open()?->public_id;
        if ($this->importId !== null) {
            $this->tab = $this->firstTab($this->import());
        }
    }

    public function updatedFile(StartEntitlementImport $start, BranchContext $context): void
    {
        abort_unless(Gate::allows('entitlements.import'), 403);
        $this->validate(['file' => ['required', 'file', 'max:10240']]);
        $file = $this->file;
        if ($file === null) {
            return;
        }
        $branchId = $context->id() ?? $this->branchId;

        try {
            if ($branchId === null) {
                throw EntitlementRefused::because('transfer_branch');
            }
            $import = $start->handle((string) $file->getRealPath(), $file->getClientOriginalName(), $branchId, $this->actorId());
        } catch (EntitlementRefused $e) {
            $this->addError('file', $e->getMessage());

            return;
        } finally {
            // Le fichier n'est pas gardé : les lignes sont dans la base le temps de la reprise.
            $file->delete();
            $this->file = null;
        }

        $this->importId = $import->public_id;
        $this->tab = $this->firstTab($import);
    }

    /** La formule NOGYM d'une formule du fichier (ou « skip » : ne pas reprendre ces lignes). */
    public function mapOffer(string $label, string $choice, MapImportOffer $map): void
    {
        try {
            $map->handle($this->import(), $label, $choice);
        } catch (EntitlementRefused $e) {
            $this->addError('offers', $e->getMessage());
        }
    }

    /** La bonne fiche parmi les homonymes d'une ligne. */
    public function choose(int $rowId, int $personId, ChooseImportClient $choose): void
    {
        $import = $this->import();
        $row = EntitlementImportRow::query()->where('import_id', $import->id)->find($rowId);
        abort_if($row === null, 404);

        try {
            $choose->handle($import, $row, $personId);
        } catch (EntitlementRefused $e) {
            $this->addError('choose', $e->getMessage());
        }
    }

    /** Attribue un champ à une colonne du fichier (« » : ignorer la colonne), puis revérifie. */
    public function assign(int $column, string $field, AnalyzeEntitlementImport $analyze): void
    {
        $import = $this->import();
        abort_if($import->started_at !== null, 409);
        $chosen = ImportColumn::tryFrom($field);
        $mapping = array_filter($import->mapping, fn (int $c, string $f): bool => $c !== $column && ($chosen === null || $f !== $chosen->value), ARRAY_FILTER_USE_BOTH);
        if ($chosen !== null) {
            $mapping[$chosen->value] = $column;
        }
        $analyze->handle($import, $mapping);
    }

    public function show(string $tab): void
    {
        $this->tab = in_array($tab, self::TABS, true) ? $tab : 'ready';
    }

    /** La reprise vient de finir (paquets envoyés par le navigateur) : ce qui n'a pas été repris d'abord. */
    public function finished(): void
    {
        $counts = EntitlementImports::counts($this->import());
        $this->tab = $counts[ImportRowOutcome::Error->value] + $counts[ImportRowOutcome::Choose->value] > 0 ? 'error' : 'ready';
    }

    public function cancel(CancelEntitlementImport $cancel): void
    {
        $cancel->handle($this->import());
        $this->importId = null;
        $this->reset('tab');
    }

    public function again(): void
    {
        abort_unless(Gate::allows('entitlements.import'), 403);
        $this->importId = null;
        $this->reset('tab');
    }

    public function render(Branches $branches, BranchContext $context, Offers $offers, Clients $clients): View
    {
        $import = $this->importId === null ? null : EntitlementImport::query()->where('public_id', $this->importId)->first();
        if ($import === null) {
            $this->importId = null;
        }

        $names = $branches->names();
        $data = [
            'import' => $import,
            'branches' => $names,
            // En vue consolidée, la direction choisit la salle du fichier ; sinon, c'est celle où elle est.
            'pickBranch' => $context->id() === null && count($names) > 1,
            'branchName' => $names[$import->branch_id ?? $context->id() ?? $this->branchId ?? 0] ?? '',
            'recent' => $import === null ? EntitlementImports::recent() : collect(),
            'columns' => ImportColumn::cases(),
        ];
        if ($import !== null) {
            $counts = EntitlementImports::counts($import);
            $rows = match ($this->tab) {
                'choose' => EntitlementImports::rows($import, [ImportRowOutcome::Choose]),
                'error' => EntitlementImports::rows($import, [ImportRowOutcome::Error, ...($import->finished_at !== null ? [ImportRowOutcome::Choose] : [])]),
                'ignored' => EntitlementImports::rows($import, [ImportRowOutcome::Ignored]),
                'warned' => EntitlementImports::rows($import, [ImportRowOutcome::Ready, ImportRowOutcome::Imported], warnedOnly: true),
                default => EntitlementImports::rows($import, [ImportRowOutcome::Ready, ImportRowOutcome::Imported]),
            };
            $people = [];
            foreach ($rows as $row) {
                foreach ([$row->person_id, ...($row->candidates ?? [])] as $id) {
                    if (is_int($id)) {
                        $people[$id] = true;
                    }
                }
            }
            $labels = EntitlementImports::labels($import);
            $data += [
                'counts' => $counts,
                'warned' => EntitlementImports::warned($import),
                'samples' => EntitlementImports::samples($import),
                'labels' => $labels,
                'unmapped' => count(array_filter($labels, fn (array $l): bool => $l['choice'] === null)),
                'catalog' => $offers->forBranch($import->branch_id, app()->getLocale()),
                'rows' => $rows,
                'people' => $cards = $clients->findMany(array_keys($people)),
                'phones' => array_map(fn ($card): string => $clients->phoneLabel($card->phone), $cards),
                'missing' => self::missing($import),
                'pauses' => $import->rows()->where('outcome', ImportRowOutcome::Ready->value)->where('action', EntitlementImportRow::PAUSE)->count(),
                // Lignes à reprendre au départ (elles gardent leur action) : la progression d'une reprise interrompue.
                'actionable' => $import->rows()->whereNotNull('action')->count(),
            ];
        }

        return view('entitlements::livewire.import', $data)->title(Translate::text('entitlements::entitlements.import.title'));
    }

    /**
     * Ce que le fichier doit dire et qu'aucune colonne ne donne : qui, quelle formule, à partir de quand.
     *
     * @return list<string>
     */
    private static function missing(EntitlementImport $import): array
    {
        $has = fn (ImportColumn ...$columns): bool => array_filter($columns, fn (ImportColumn $c): bool => $import->column($c) !== null) !== [];
        $missing = [];
        if (! $has(ImportColumn::Name, ImportColumn::FirstName, ImportColumn::LastName, ImportColumn::Code, ImportColumn::Phone)) {
            $missing[] = 'who';
        }
        if (! $has(ImportColumn::Offer)) {
            $missing[] = ImportColumn::Offer->value;
        }
        if (! $has(ImportColumn::StartsOn)) {
            $missing[] = ImportColumn::StartsOn->value;
        }

        return $missing;
    }

    private function firstTab(EntitlementImport $import): string
    {
        $counts = EntitlementImports::counts($import);

        return match (true) {
            $counts[ImportRowOutcome::Ready->value] + $counts[ImportRowOutcome::Imported->value] > 0 => 'ready',
            $counts[ImportRowOutcome::Choose->value] > 0 => 'choose',
            $counts[ImportRowOutcome::Error->value] > 0 => 'error',
            default => 'ignored',
        };
    }

    private function import(): EntitlementImport
    {
        abort_unless(Gate::allows('entitlements.import'), 403);
        $import = $this->importId === null ? null : EntitlementImport::query()->where('public_id', $this->importId)->first();
        abort_if($import === null, 404);

        return $import;
    }

    private function actorId(): ?int
    {
        $id = auth()->id();

        return is_int($id) ? $id : null;
    }
}
