<?php

declare(strict_types=1);

namespace App\Modules\Access\Actions;

use App\Modules\Access\Enums\PointKind;
use App\Modules\Access\Exceptions\AccessRefused;
use App\Modules\Access\Models\AccessPoint;
use Carbon\CarbonImmutable;

/**
 * Un nouveau code pour appairer la tablette d'une borne (tablette changée, perdue ou volée).
 * L'ancienne tablette est aussitôt détachée : elle ne fait plus entrer personne.
 */
final readonly class RenewPairing
{
    public const int MINUTES = 30;

    /** Sans 0/O ni 1/I/L : se tape sans erreur sur une tablette. */
    private const string ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    public function handle(AccessPoint $point): AccessPoint
    {
        if ($point->kind !== PointKind::Kiosk) {
            throw AccessRefused::because('not_a_kiosk');
        }
        do {
            $code = '';
            for ($i = 0; $i < 8; $i++) {
                $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
        } while (AccessPoint::query()->withoutGlobalScope('branch')->where('pairing_code', $code)->exists());

        $point->forceFill([
            'pairing_code' => $code,
            'pairing_expires_at' => CarbonImmutable::now()->addMinutes(self::MINUTES),
            'device_hash' => null,
            'paired_at' => null,
        ])->save();

        return $point;
    }
}
