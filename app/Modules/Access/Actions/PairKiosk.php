<?php

declare(strict_types=1);

namespace App\Modules\Access\Actions;

use App\Modules\Access\Exceptions\AccessRefused;
use App\Modules\Access\Models\AccessPoint;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * La tablette tape le code affiché dans Réglages › Accès : elle devient la borne de ce point
 * d'accès. Elle garde un jeton secret (cookie) ; NOGYM n'en garde que l'empreinte.
 */
final readonly class PairKiosk
{
    /**
     * @return array{0: AccessPoint, 1: string}
     */
    public function handle(string $code): array
    {
        $code = strtoupper(preg_replace('/[\s-]+/', '', $code) ?? '');
        $point = $code === '' ? null : AccessPoint::query()->withoutGlobalScope('branch')->where('pairing_code', $code)->first();
        if ($point === null || $point->pairing_expires_at === null || $point->pairing_expires_at->isPast() || ! $point->isActive()) {
            throw AccessRefused::because('pairing_code');
        }
        $token = Str::random(48);
        $point->forceFill([
            'device_hash' => hash('sha256', $token),
            'pairing_code' => null,
            'pairing_expires_at' => null,
            'paired_at' => CarbonImmutable::now(),
            'last_seen_at' => CarbonImmutable::now(),
        ])->save();

        return [$point, $token];
    }
}
