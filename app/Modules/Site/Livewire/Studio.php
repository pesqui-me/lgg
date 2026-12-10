<?php

declare(strict_types=1);

namespace App\Modules\Site\Livewire;

use App\Modules\Site\Actions\UpdateSiteTexts;
use App\Modules\Site\Queries\SiteTexts;
use App\Support\I18n\Translate;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Studio du site : les textes de la page d'accueil, dans chaque langue.
 */
#[Layout('layouts::admin')]
final class Studio extends Component
{
    /** @var array<string, array<string, string>> */
    public array $texts = [];

    public function mount(SiteTexts $texts): void
    {
        $this->authorizeAccess();
        foreach (SiteTexts::KEYS as $key) {
            $this->texts[$key] = $texts->stored($key)->values ?? [];
        }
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

    public function render(SiteTexts $texts): View
    {
        return view('site::livewire.studio', [
            'locales' => (array) config('app.supported_locales', ['fr']),
            'keys' => SiteTexts::KEYS,
            'defaults' => $texts,
        ])->title(Translate::text('site::site.studio.title'));
    }

    private function authorizeAccess(): void
    {
        abort_unless(Gate::allows('site.manage'), 403);
    }
}
