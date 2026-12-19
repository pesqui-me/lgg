<?php

declare(strict_types=1);

namespace App\Modules\Site\Livewire;

use App\Modules\Organization\Contracts\Branches;
use App\Modules\Site\Actions\RemoveSiteImage;
use App\Modules\Site\Actions\StoreSiteImage;
use App\Modules\Site\Enums\ImageSlot;
use App\Modules\Site\Exceptions\ImageRefused;
use App\Modules\Site\Queries\SiteImages;
use Illuminate\Contracts\View\View;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Studio du site, partie images : un emplacement par image, téléversement immédiat.
 * Les clés de formulaire remplacent « : » par « - » (club-12).
 */
final class ImageStudio extends Component
{
    use WithFileUploads;

    /** @var array<string, UploadedFile|null> */
    public array $files = [];

    public ?string $savedSlot = null;

    public function mount(): void
    {
        $this->authorizeAccess();
    }

    public function updatedFiles(mixed $value, string $field, StoreSiteImage $store): void
    {
        $this->authorizeAccess();
        $this->savedSlot = null;
        $this->validate(['files.'.$field => ['required', 'image', 'mimes:png,jpg,jpeg,webp', 'max:10240']]);

        [$slot, $branchId] = $this->parse($field);
        $file = $this->files[$field] ?? null;
        if ($slot === null || ! $file instanceof UploadedFile) {
            return;
        }

        try {
            $store->handle($slot, $file, $branchId, $this->actorId());
            $this->savedSlot = $field;
        } catch (ImageRefused $e) {
            $this->addError('files.'.$field, $e->getMessage());
        } finally {
            unset($this->files[$field]);
        }
    }

    public function remove(string $field, RemoveSiteImage $remove): void
    {
        $this->authorizeAccess();
        [$slot, $branchId] = $this->parse($field);
        if ($slot !== null) {
            $remove->handle($slot->key($branchId));
        }
        $this->savedSlot = null;
    }

    public function render(Branches $branches): View
    {
        // Lecture fraîche : l'image vient peut-être d'être remplacée dans cette requête.
        $images = new SiteImages;
        $places = [];
        foreach (ImageSlot::cases() as $slot) {
            if ($slot->perBranch()) {
                // La galerie d'un club se range d'un bloc : ses 4 photos à la suite, club par club.
                if ($slot !== ImageSlot::Club) {
                    continue;
                }
                foreach ($branches->directory() as $club) {
                    foreach (ImageSlot::gallery() as $photo) {
                        $places[] = ['field' => $photo->value.'-'.$club->id, 'slot' => $photo, 'club' => $club->name, 'image' => $images->get($photo, $club->id)];
                    }
                }

                continue;
            }
            $places[] = ['field' => $slot->value, 'slot' => $slot, 'club' => null, 'image' => $images->get($slot)];
        }

        return view('site::livewire.images', ['places' => $places, 'min' => StoreSiteImage::MIN_WIDTH]);
    }

    /**
     * @return array{ImageSlot|null, int|null}
     */
    private function parse(string $field): array
    {
        if (preg_match('/^([a-z0-9_]+?)(?:-(\d+))?$/', $field, $m) !== 1) {
            return [null, null];
        }
        $slot = ImageSlot::tryFrom($m[1]);
        $branchId = isset($m[2]) ? (int) $m[2] : null;
        if ($slot === null || $slot->perBranch() !== ($branchId !== null)) {
            return [null, null];
        }

        return [$slot, $branchId];
    }

    private function actorId(): ?int
    {
        $id = auth()->id();

        return is_int($id) ? $id : null;
    }

    private function authorizeAccess(): void
    {
        abort_unless(Gate::allows('site.manage'), 403);
    }
}
