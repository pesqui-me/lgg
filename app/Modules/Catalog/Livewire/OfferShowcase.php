<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Livewire;

use App\Modules\Catalog\Actions\NormalizeOffer;
use App\Modules\Catalog\Actions\UpdateOfferShowcase;
use App\Modules\Catalog\Exceptions\InvalidOffer;
use App\Modules\Catalog\Models\Offer;
use App\Modules\Catalog\Queries\OfferDirectory;
use App\Modules\Organization\Contracts\Branches;
use App\Support\Branches\BranchContext;
use App\Support\I18n\Translate;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * L'onglet Vitrine d'une offre : l'accroche et les points forts dans la langue principale (ordre
 * par glisser), les autres langues repliées, et le lien d'achat en code QR avec son affiche A4.
 * La direction modifie ; le gérant consulte et imprime l'affiche de sa succursale.
 */
final class OfferShowcase extends Component
{
    #[Locked]
    public string $offerId = '';

    /** @var array<string, string> Accroche, par langue. */
    public array $pitch = [];

    /** @var list<string> Points forts dans la langue principale, dans l'ordre. */
    public array $lines = [];

    /** @var array<string, string> Points forts des autres langues, un par ligne. */
    public array $translated = [];

    /** Succursale du lien d'achat et de l'affiche. */
    public ?int $club = null;

    public string $notice = '';

    public string $error = '';

    public function mount(string $offer): void
    {
        abort_unless(Gate::any(['catalog.manage_offers', 'catalog.view']), 403);
        $model = Offer::withTrashed()->where('public_id', $offer)->firstOrFail();
        $this->offerId = $model->public_id;
        $main = $this->main();
        foreach ($this->locales() as $locale) {
            $this->pitch[$locale] = $model->description->values[$locale] ?? '';
            if ($locale !== $main) {
                $this->translated[$locale] = implode("\n", $model->highlights->values[$locale] ?? []);
            }
        }
        $this->lines = $model->highlights->values[$main] ?? [];
    }

    public function addLine(): void
    {
        if (count($this->lines) < NormalizeOffer::HIGHLIGHTS_MAX) {
            $this->lines[] = '';
        }
    }

    public function removeLine(int $index): void
    {
        if ($index >= 0 && $index < count($this->lines)) {
            array_splice($this->lines, $index, 1);
        }
    }

    /** Déplace un point fort (glisser-déposer ou flèche). */
    public function moveLine(int $from, int $to): void
    {
        $count = count($this->lines);
        if ($from < 0 || $from >= $count || $to < 0 || $to >= $count || $from === $to) {
            return;
        }
        $line = $this->lines[$from];
        array_splice($this->lines, $from, 1);
        array_splice($this->lines, $to, 0, [$line]);
    }

    public function pickClub(int $branchId): void
    {
        $this->club = $branchId;
    }

    public function save(UpdateOfferShowcase $update): void
    {
        abort_unless(Gate::allows('catalog.manage_offers'), 403);
        $this->reset('notice', 'error');
        $main = $this->main();
        $highlights = [$main => $this->lines];
        foreach ($this->translated as $locale => $text) {
            $highlights[$locale] = array_values(array_filter(array_map('trim', preg_split('/\R/u', $text) ?: []), fn (string $l): bool => $l !== ''));
        }
        try {
            $offer = $update->handle($this->offer(), $this->pitch, $highlights, $this->actorId());
        } catch (InvalidOffer $e) {
            $this->error = $e->getMessage();

            return;
        }
        $this->lines = $offer->highlights->values[$main] ?? [];
        $this->notice = Translate::text('catalog::catalog.showcase.saved');
    }

    public function render(Branches $branches, BranchContext $context, OfferDirectory $directory): View
    {
        $offer = $this->offer();
        $main = $this->main();
        $locale = app()->getLocale();
        $name = fn (string $code): string => Translate::text('catalog::catalog.showcase.languages.'.$code);

        $others = [];
        foreach ($this->locales() as $code) {
            if ($code === $main) {
                continue;
            }
            $hasPitch = trim($this->pitch[$code] ?? '') !== '';
            $hasLines = trim($this->translated[$code] ?? '') !== '';
            $others[] = [
                'code' => $code,
                'name' => $name($code),
                'state' => $hasPitch && ($hasLines || $this->lines === []) ? 'translated' : ($hasPitch || $hasLines ? 'partial' : 'to_translate'),
            ];
        }

        // Le lien d'achat : seulement là où l'offre se vend en ligne.
        $allowed = Gate::allows('catalog.manage_offers') ? $branches->activeIds() : ($context->id() !== null ? [$context->id()] : []);
        $reason = match (true) {
            $offer->trashed() => 'archived',
            $offer->convention_id !== null => 'reserved',
            ! $offer->is_public => 'not_public',
            $offer->isDraft() => 'draft',
            default => '',
        };
        $clubs = [];
        if ($reason === '' && Route::has('site.purchase')) {
            foreach ($branches->names($allowed) as $id => $branchName) {
                $sold = array_filter($directory->publicForBranch($id, $locale), fn ($o): bool => $o->offerPublicId === $offer->public_id);
                if ($sold !== []) {
                    $clubs[$id] = $branchName;
                }
            }
            $reason = $clubs === [] ? 'not_public' : '';
        }
        $club = $this->club !== null && isset($clubs[$this->club]) ? $this->club : (array_key_first($clubs));
        $card = $club !== null ? collect($branches->directory())->firstWhere('id', $club) : null;
        $url = $card !== null ? route('site.purchase', ['club' => mb_strtolower($card->code), 'offer' => $offer->public_id]) : '';

        return view('catalog::livewire.offer-showcase', [
            'offer' => $offer,
            'offerName' => $offer->name->in($locale),
            'main' => $main,
            'mainName' => $name($main),
            'others' => $others,
            'canManage' => Gate::allows('catalog.manage_offers') && ! $offer->trashed(),
            'max' => NormalizeOffer::HIGHLIGHTS_MAX,
            'pitchMax' => NormalizeOffer::DESCRIPTION_MAX,
            'lineMax' => NormalizeOffer::HIGHLIGHT_MAX,
            'reason' => $reason,
            'clubs' => $clubs,
            // « club » est déjà une propriété publique (le choix, nul au départ) : la vue reçoit le club retenu.
            'clubId' => $club,
            'clubName' => $club !== null ? $clubs[$club] : '',
            'url' => $url,
            'shortUrl' => (string) preg_replace('#^https?://#', '', $url),
            'posterUrl' => $card !== null ? route('catalog.offers.poster', ['offer' => $offer->public_id, 'club' => mb_strtolower($card->code)]) : '',
        ]);
    }

    private function offer(): Offer
    {
        return Offer::withTrashed()->where('public_id', $this->offerId)->firstOrFail();
    }

    private function main(): string
    {
        return (string) config('app.locale');
    }

    /**
     * @return list<string>
     */
    private function locales(): array
    {
        $locales = array_values(array_filter((array) config('app.supported_locales', ['fr']), 'is_string'));

        return in_array($this->main(), $locales, true) ? $locales : [$this->main(), ...$locales];
    }

    private function actorId(): ?int
    {
        $id = auth()->id();

        return is_int($id) ? $id : null;
    }
}
