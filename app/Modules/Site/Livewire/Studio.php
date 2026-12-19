<?php

declare(strict_types=1);

namespace App\Modules\Site\Livewire;

use App\Modules\Organization\Contracts\Branches;
use App\Modules\Organization\Contracts\Settings;
use App\Modules\Site\Actions\UpdateSiteButtons;
use App\Modules\Site\Actions\UpdateSiteTexts;
use App\Modules\Site\Exceptions\SiteRefused;
use App\Modules\Site\Queries\SiteButtons;
use App\Modules\Site\Queries\SiteTexts;
use App\Support\I18n\Translate;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Studio du site : le bouton principal, le WhatsApp de chaque club, les logos, les images et
 * les textes de la page d'accueil, dans chaque langue.
 */
#[Layout('layouts::admin')]
final class Studio extends Component
{
    /** @var array<string, array<string, string>> */
    public array $texts = [];

    public string $mainAction = 'trial';

    /** @var array<int, string> succursale => numéro WhatsApp */
    public array $whatsapp = [];

    public function mount(SiteTexts $texts, SiteButtons $buttons, Branches $branches, Settings $settings): void
    {
        $this->authorizeAccess();
        foreach (SiteTexts::KEYS as $key) {
            $this->texts[$key] = $texts->stored($key)->values ?? [];
        }
        $this->mainAction = $buttons->mainAction();
        foreach ($branches->directory() as $club) {
            $this->whatsapp[$club->id] = (string) $settings->get(SiteButtons::WHATSAPP, $club->id);
        }
    }

    public function saveButtons(UpdateSiteButtons $update): void
    {
        $this->authorizeAccess();
        $this->validate([
            'mainAction' => ['required', 'in:'.implode(',', SiteButtons::ACTIONS)],
            'whatsapp.*' => ['nullable', 'string', 'max:40'],
        ]);

        $numbers = [];
        foreach ($this->whatsapp as $branchId => $number) {
            $numbers[(int) $branchId] = (string) $number;
        }

        try {
            $update->handle($this->mainAction, $numbers, $this->actorId());
        } catch (SiteRefused $e) {
            $this->addError('whatsapp', $e->getMessage());

            return;
        }
        session()->flash('site.buttons_saved', true);
    }

    public function save(UpdateSiteTexts $update): void
    {
        $this->authorizeAccess();
        $this->validate([
            'texts.hero_title.*' => ['nullable', 'string', 'max:90'],
            'texts.hero_subtitle.*' => ['nullable', 'string', 'max:200'],
            'texts.about.*' => ['nullable', 'string', 'max:1200'],
        ]);
        $update->handle($this->texts);
        session()->flash('site.saved', true);
    }

    public function render(SiteTexts $texts, Branches $branches): View
    {
        return view('site::livewire.studio', [
            'locales' => (array) config('app.supported_locales', ['fr']),
            'keys' => SiteTexts::KEYS,
            'defaults' => $texts,
            'clubs' => $branches->directory(),
        ])->title(Translate::text('site::site.studio.title'));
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
