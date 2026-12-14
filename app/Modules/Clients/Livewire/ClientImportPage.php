<?php

declare(strict_types=1);

namespace App\Modules\Clients\Livewire;

use App\Modules\Clients\Actions\AnalyzeClientImport;
use App\Modules\Clients\Actions\CancelClientImport;
use App\Modules\Clients\Actions\StartClientImport;
use App\Modules\Clients\Enums\DuplicateMode;
use App\Modules\Clients\Enums\ImportField;
use App\Modules\Clients\Enums\ImportOutcome;
use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Models\ClientImport;
use App\Modules\Clients\Queries\ClientImports;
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
 * Réglages › Importer des clients (direction). Un fichier Excel ou CSV : NOGYM reconnaît les
 * colonnes, vérifie chaque ligne et montre ce qui va se passer ; rien n'est créé avant « Importer ».
 * L'import avance par paquets, envoyés par le navigateur à ClientImportStepController (barre de
 * progression), et reprend s'il a été interrompu.
 * Les photos se posent ensuite en lot, d'après le nom de chaque fichier (code du client).
 */
#[Layout('layouts::admin')]
final class ClientImportPage extends Component
{
    use WithFileUploads;

    private const array TABS = ['ready', 'duplicate', 'error', 'warned'];

    #[Locked]
    public ?string $importId = null;

    public ?TemporaryUploadedFile $file = null;

    public ?int $branchId = null;

    public string $tab = 'ready';

    public bool $columnsOpen = false;

    public function mount(BranchContext $context): void
    {
        abort_unless(Gate::allows('clients.import'), 403);
        $this->branchId = $context->id();
        // Un import vérifié mais pas terminé (onglet fermé, coupure) se retrouve à l'ouverture.
        $this->importId = ClientImports::open()?->public_id;
    }

    public function updatedFile(StartClientImport $start, Branches $branches): void
    {
        abort_unless(Gate::allows('clients.import'), 403);
        $this->validate(['file' => ['required', 'file', 'max:10240']]);
        $file = $this->file;
        if ($file === null) {
            return;
        }
        if ($this->branchId !== null && ! $branches->exists($this->branchId)) {
            $this->branchId = null;
        }

        try {
            $import = $start->handle((string) $file->getRealPath(), $file->getClientOriginalName(), $this->branchId, $this->actorId());
        } catch (ClientRefused $e) {
            $this->addError('file', $e->getMessage());

            return;
        } finally {
            // Le fichier n'est pas gardé : les lignes sont dans la base le temps de l'import.
            $file->delete();
            $this->file = null;
        }

        $this->importId = $import->public_id;
        $counts = ClientImports::counts($import);
        $this->tab = $counts[ImportOutcome::Ready->value] > 0 ? 'ready' : ($counts[ImportOutcome::Error->value] > 0 ? 'error' : 'duplicate');
        $this->columnsOpen = ! self::hasNames($import);
    }

    /** Attribue un champ à une colonne du fichier (« » : ignorer la colonne), puis revérifie. */
    public function assign(int $column, string $field, AnalyzeClientImport $analyze): void
    {
        $import = $this->import();
        abort_if($import->started_at !== null, 409);
        $chosen = ImportField::tryFrom($field);
        $mapping = array_filter($import->mapping, fn (int $c, string $f): bool => $c !== $column && ($chosen === null || $f !== $chosen->value), ARRAY_FILTER_USE_BOTH);
        if ($chosen !== null) {
            $mapping[$chosen->value] = $column;
        }

        try {
            $analyze->handle($import, $mapping);
        } catch (ClientRefused $e) {
            $this->addError('columns', $e->getMessage());
        }
    }

    public function duplicates(string $mode, AnalyzeClientImport $analyze): void
    {
        $import = $this->import();
        abort_if($import->started_at !== null, 409);
        $analyze->handle($import, null, DuplicateMode::tryFrom($mode) ?? DuplicateMode::Skip);
    }

    public function show(string $tab): void
    {
        $this->tab = in_array($tab, self::TABS, true) ? $tab : 'ready';
    }

    /** L'import vient de finir (paquets envoyés par le navigateur) : on montre ce qui a été écarté d'abord. */
    public function finished(): void
    {
        $counts = ClientImports::counts($this->import());
        $this->tab = $counts[ImportOutcome::Error->value] + $counts[ImportOutcome::Skipped->value] > 0 ? 'error' : 'ready';
    }

    public function cancel(CancelClientImport $cancel): void
    {
        $cancel->handle($this->import());
        $this->importId = null;
        $this->reset('tab', 'columnsOpen');
    }

    public function again(): void
    {
        abort_unless(Gate::allows('clients.import'), 403);
        $this->importId = null;
        $this->reset('tab', 'columnsOpen');
    }

    public function render(Branches $branches): View
    {
        $import = $this->importId === null ? null : ClientImport::query()->where('public_id', $this->importId)->first();
        if ($import === null) {
            $this->importId = null;
        }

        $data = [
            'import' => $import,
            'branches' => $branches->names(),
            'recent' => $import === null ? ClientImports::recent() : collect(),
            'fields' => ImportField::cases(),
        ];
        if ($import !== null) {
            $counts = ClientImports::counts($import);
            $data += [
                'counts' => $counts,
                'warned' => ClientImports::warned($import),
                'samples' => ClientImports::samples($import),
                'hasNames' => self::hasNames($import),
                'rows' => match ($this->tab) {
                    // Avant l'import : doublons repérés ; après : fiches complétées.
                    'duplicate' => ClientImports::rows($import, [ImportOutcome::Duplicate, ImportOutcome::Completed]),
                    // Avant : lignes à corriger ; après : toutes les lignes écartées.
                    'error' => ClientImports::rows($import, [ImportOutcome::Error, ImportOutcome::Skipped]),
                    'warned' => ClientImports::rows($import, [ImportOutcome::Ready, ImportOutcome::Created, ImportOutcome::Completed], warnedOnly: true),
                    default => ClientImports::rows($import, [ImportOutcome::Ready, ImportOutcome::Created]),
                },
            ];
        }

        return view('clients::livewire.import', $data)->title(Translate::text('clients::clients.import.title'));
    }

    private function import(): ClientImport
    {
        abort_unless(Gate::allows('clients.import'), 403);
        $import = $this->importId === null ? null : ClientImport::query()->where('public_id', $this->importId)->first();
        abort_if($import === null, 404);

        return $import;
    }

    private static function hasNames(ClientImport $import): bool
    {
        $mapped = array_keys($import->mapping);

        return (in_array(ImportField::FirstName->value, $mapped, true) && in_array(ImportField::LastName->value, $mapped, true))
            || in_array(ImportField::FullName->value, $mapped, true)
            || in_array(ImportField::FullNameReversed->value, $mapped, true);
    }

    private function actorId(): ?int
    {
        $id = auth()->id();

        return is_int($id) ? $id : null;
    }
}
