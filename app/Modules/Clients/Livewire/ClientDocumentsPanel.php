<?php

declare(strict_types=1);

namespace App\Modules\Clients\Livewire;

use App\Modules\Clients\Actions\AddClientDocument;
use App\Modules\Clients\Actions\RemoveClientDocument;
use App\Modules\Clients\Actions\UpdateClientDocument;
use App\Modules\Clients\Enums\DocumentKind;
use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Models\ClientDocument;
use App\Modules\Clients\Models\Person;
use App\Modules\Clients\Queries\ClientDocuments;
use App\Modules\Clients\Support\ClientToday;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Bloc Documents de la fiche : les pièces du client avec leur état (valide, expire bientôt,
 * expirée), et une fenêtre pour en ajouter une (photo ou fichier), en remplacer une ou corriger
 * sa date. Réservé à qui gère les clients : le coach ne voit pas les pièces d'identité.
 */
final class ClientDocumentsPanel extends Component
{
    use WithFileUploads;

    #[Locked]
    public int $personId;

    /** '' (fermée), 'add' (nouvelle pièce, ou remplacement de $target) ou 'edit' (corriger $target). */
    public string $mode = '';

    public ?string $target = null;

    public string $kind = '';

    public string $label = '';

    public string $expiresOn = '';

    public ?TemporaryUploadedFile $file = null;

    public function mount(int $personId): void
    {
        abort_unless(Gate::allows('clients.manage'), 403);
        $this->personId = $personId;
    }

    public function add(): void
    {
        $this->open('add');
    }

    /** La nouvelle carte étudiant de la rentrée prend la place de l'ancienne. */
    public function replace(string $documentId): void
    {
        $document = $this->document($documentId);
        $this->open('add', $document);
        $this->expiresOn = '';
    }

    public function edit(string $documentId): void
    {
        $this->open('edit', $this->document($documentId));
    }

    public function close(): void
    {
        $this->reset('mode', 'target', 'kind', 'label', 'expiresOn', 'file');
        $this->resetErrorBag();
    }

    public function save(AddClientDocument $add, UpdateClientDocument $update): void
    {
        abort_unless(Gate::allows('clients.manage'), 403);
        $kind = DocumentKind::tryFrom($this->kind);
        $this->validate([
            'kind' => ['required', 'in:'.implode(',', array_map(fn (DocumentKind $k): string => $k->value, DocumentKind::cases()))],
            'expiresOn' => ['nullable', 'date_format:Y-m-d'],
            'file' => $this->mode === 'add' ? ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:10240'] : ['nullable'],
        ]);
        $expires = $this->expiresOn === '' ? null : CarbonImmutable::parse($this->expiresOn);
        try {
            if ($this->mode === 'edit') {
                $update->handle($this->document((string) $this->target), $kind ?? DocumentKind::Other, $this->label, $expires);
            } else {
                $file = $this->file;
                $add->handle($this->person(), $kind ?? DocumentKind::Other, (string) $file?->get(), $this->label, $expires, $this->actorId(),
                    $this->target === null ? null : $this->document($this->target));
                $file?->delete();
            }
        } catch (ClientRefused $e) {
            $this->addError(match ($e->reason) {
                'document_label', 'document_label_required' => 'label',
                'document_expiry' => 'expiresOn',
                default => 'file',
            }, $e->getMessage());

            return;
        }
        $this->close();
        $this->dispatch('client-documents-changed');
    }

    public function remove(string $documentId, RemoveClientDocument $remove): void
    {
        abort_unless(Gate::allows('clients.manage'), 403);
        $remove->handle($this->document($documentId), $this->actorId());
        if ($this->target === $documentId) {
            $this->close();
        }
        $this->dispatch('client-documents-changed');
    }

    public function render(ClientDocuments $documents, ClientToday $today): View
    {
        $person = Person::withTrashed()->findOrFail($this->personId);

        return view('clients::livewire.documents', [
            'documents' => $documents->for($person->id),
            'today' => $today->date(),
            'kinds' => DocumentKind::cases(),
            'archived' => $person->trashed(),
            'personPublicId' => $person->public_id,
            'locale' => app()->getLocale(),
            'replacing' => $this->mode === 'add' && $this->target !== null ? ClientDocument::query()->where('public_id', $this->target)->first() : null,
        ]);
    }

    private function open(string $mode, ?ClientDocument $document = null): void
    {
        abort_unless(Gate::allows('clients.manage'), 403);
        $this->close();
        $this->mode = $mode;
        $this->target = $document?->public_id;
        $this->kind = $document?->kind->value ?? '';
        $this->label = (string) $document?->label;
        $this->expiresOn = (string) $document?->expires_on?->toDateString();
    }

    private function person(): Person
    {
        return Person::query()->findOrFail($this->personId);
    }

    private function document(string $publicId): ClientDocument
    {
        return ClientDocument::query()->where('person_id', $this->personId)->where('public_id', $publicId)->firstOrFail();
    }

    private function actorId(): ?int
    {
        $id = auth()->id();

        return is_int($id) ? $id : null;
    }
}
