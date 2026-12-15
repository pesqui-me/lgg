<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Catalog\Models\Offer;
use App\Modules\Catalog\Models\OfferDuration;
use Illuminate\Support\Str;

/**
 * Codes lisibles tirés du nom : « Illimité » donne ILLIMITE, ILLIMITE-3M, ILLIMITE-12M ;
 * « Carnet » donne CARNET-5, CARNET-10. Un code pris ailleurs reçoit -2, -3…
 * Personne ne les tape : ils servent au scan, aux liens d'achat et aux relances.
 */
final readonly class GenerateOfferCodes
{
    private const int BASE_MAX = 24;

    /**
     * @param  list<array{value: int|null, unit: DurationUnit|null, sessions: int|null}>  $durations
     * @return array{base: string, durations: list<string>}
     */
    public function handle(string $name, OfferKind $kind, array $durations, ?int $offerId = null): array
    {
        $base = self::base($name);
        $suffixes = array_map(fn (array $d): string => self::suffix($kind, $d['value'], $d['unit'], $d['sessions']), $durations);

        for ($n = 1; ; $n++) {
            $candidate = $n === 1 ? $base : $base.'-'.$n;
            $codes = array_map(fn (string $suffix): string => $candidate.$suffix, $suffixes);
            if (! $this->taken([$candidate, ...$codes], $offerId)) {
                return ['base' => $candidate, 'durations' => $codes];
            }
        }
    }

    /**
     * Code d'une durée ajoutée à une offre dont le code est figé.
     */
    public function forDuration(string $base, OfferKind $kind, ?int $value, ?DurationUnit $unit, ?int $sessions, int $offerId): string
    {
        $code = $base.self::suffix($kind, $value, $unit, $sessions);
        for ($n = 1; ; $n++) {
            $candidate = $n === 1 ? $code : $code.'-'.$n;
            if (! $this->taken([$candidate], $offerId)) {
                return $candidate;
            }
        }
    }

    /** ILLIMITE pour « Illimité », CARDIO-COURS pour « Cardio & cours ». */
    public static function base(string $name): string
    {
        $code = strtoupper(Str::ascii($name));
        $code = (string) preg_replace('/[^A-Z0-9]+/', '-', $code);
        $code = trim(substr(trim($code, '-'), 0, self::BASE_MAX), '-');

        return $code === '' ? 'OFFRE' : $code;
    }

    /** Rien pour 1 mois, une séance ou une découverte ; -3M, -12M ; -10 pour un carnet de 10. */
    public static function suffix(OfferKind $kind, ?int $value, ?DurationUnit $unit, ?int $sessions): string
    {
        return match ($kind) {
            OfferKind::Pass => '-'.max(1, (int) $sessions),
            OfferKind::Membership => ($value === 1 && $unit === DurationUnit::Month) || $value === null || $unit === null
                ? ''
                : '-'.$value.match ($unit) {
                    DurationUnit::Day => 'D',
                    DurationUnit::Week => 'W',
                    DurationUnit::Month => 'M',
                    DurationUnit::Year => 'Y',
                },
            OfferKind::Single, OfferKind::Trial => '',
        };
    }

    /**
     * Un code est pris s'il appartient à une autre offre ou à une durée d'une autre offre,
     * même archivée : un ancien code peut encore être scanné ou cité dans une vente.
     *
     * @param  list<string>  $codes
     */
    private function taken(array $codes, ?int $offerId): bool
    {
        $codes = array_values(array_unique($codes));

        $offers = Offer::withTrashed()->whereIn('code', $codes);
        $durations = OfferDuration::withTrashed()->whereIn('code', $codes);
        if ($offerId !== null) {
            $offers->whereKeyNot($offerId);
            $durations->where('offer_id', '!=', $offerId);
        }

        return $offers->exists() || $durations->exists();
    }
}
