<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Modules\Catalog\Data\DurationInput;
use App\Modules\Catalog\Data\OfferInput;
use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Catalog\Enums\OfferStatus;
use App\Modules\Catalog\Exceptions\InvalidOffer;
use App\Modules\Catalog\Models\Offer;
use App\Support\I18n\Translate;
use Illuminate\Support\Facades\DB;

/**
 * Le catalogue de départ d'une installation neuve : les offres que la plupart des salles
 * proposent, créées en brouillon et sans prix. La direction met ses prix, puis les met en vente.
 */
final readonly class CreateStarterCatalog
{
    /** Les modèles proposés, dans l'ordre de la liste ; les quatre premiers sont cochés d'office. */
    public const array TEMPLATES = ['membership', 'pass', 'single', 'trial', 'coaching'];

    public const array PICKED = ['membership', 'pass', 'single', 'trial'];

    public function __construct(private CreateOffer $create) {}

    /**
     * @param  list<string>  $templates  modèles choisis (TEMPLATES)
     * @return list<Offer>
     *
     * @throws InvalidOffer
     */
    public function handle(array $templates, ?int $by = null): array
    {
        $picked = array_values(array_intersect(self::TEMPLATES, $templates));
        if ($picked === []) {
            throw InvalidOffer::because('starter_empty', 'starter');
        }

        return DB::transaction(function () use ($picked, $by): array {
            // Une seule fois : dès qu'une offre existe, on crée les suivantes avec l'assistant.
            if (Offer::query()->lockForUpdate()->exists()) {
                throw InvalidOffer::because('starter_not_empty', 'starter');
            }

            return array_map(fn (string $template): Offer => $this->create->handle($this->input($template), $by), $picked);
        });
    }

    private function input(string $template): OfferInput
    {
        $locale = (string) config('app.locale');
        $name = [$locale => Translate::text('catalog::catalog.starter.templates.'.$template.'.name', [], $locale)];
        $months = fn (int $count): DurationInput => new DurationInput($count, DurationUnit::Month);
        $sessions = fn (int $count): DurationInput => new DurationInput(2, DurationUnit::Month, $count);

        return match ($template) {
            'membership' => new OfferInput($name, OfferKind::Membership, [$months(1), $months(3), $months(6), $months(12)], status: OfferStatus::Draft),
            'pass' => new OfferInput($name, OfferKind::Pass, [$sessions(5), $sessions(10), $sessions(20)], status: OfferStatus::Draft),
            'trial' => new OfferInput($name, OfferKind::Trial, [new DurationInput(1, DurationUnit::Week)], status: OfferStatus::Draft),
            // Une entrée et une séance de coaching se paient sur place : au comptoir seulement.
            default => new OfferInput($name, OfferKind::Single, [new DurationInput], isPublic: false, status: OfferStatus::Draft),
        };
    }
}
