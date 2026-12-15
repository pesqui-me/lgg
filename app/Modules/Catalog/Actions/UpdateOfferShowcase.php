<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Modules\Catalog\Enums\OfferEventKind;
use App\Modules\Catalog\Exceptions\InvalidOffer;
use App\Modules\Catalog\Models\Offer;
use Illuminate\Support\Facades\DB;

/**
 * La vitrine d'une offre : son accroche et ses points forts, dans chaque langue du site.
 * Une langue laissée vide affiche la langue principale aux visiteurs qui la lisent.
 * L'historique note les langues modifiées.
 */
final readonly class UpdateOfferShowcase
{
    public function __construct(
        private NormalizeOffer $normalize,
        private RecordOfferEvent $history,
    ) {}

    /**
     * @param  array<string, string>  $pitch  accroche, par langue
     * @param  array<string, list<string>>  $highlights  points forts, par langue et dans l'ordre
     *
     * @throws InvalidOffer
     */
    public function handle(Offer $offer, array $pitch, array $highlights, ?int $by = null): Offer
    {
        if ($offer->trashed()) {
            throw InvalidOffer::because('showcase_archived', 'offer');
        }
        $locales = (array) config('app.supported_locales', ['fr']);
        $pitch = array_intersect_key($pitch, array_flip($locales));
        $highlights = array_intersect_key($highlights, array_flip($locales));
        $newPitch = $this->normalize->pitch($pitch);
        $newHighlights = $this->normalize->highlights($highlights);

        $changed = [];
        foreach ($locales as $locale) {
            if (! is_string($locale)) {
                continue;
            }
            if (($offer->description->values[$locale] ?? null) !== ($newPitch->values[$locale] ?? null)
                || ($offer->highlights->values[$locale] ?? null) !== ($newHighlights->values[$locale] ?? null)) {
                $changed[] = $locale;
            }
        }
        if ($changed === []) {
            return $offer;
        }

        return DB::transaction(function () use ($offer, $newPitch, $newHighlights, $changed, $by): Offer {
            $offer->fill(['description' => $newPitch, 'highlights' => $newHighlights])->save();
            $this->history->handle($offer->id, OfferEventKind::ShowcaseChanged, ['locales' => $changed], $by);

            return $offer;
        });
    }
}
