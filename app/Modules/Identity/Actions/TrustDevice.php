<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Models\Staff;
use App\Modules\Identity\Models\TrustedDevice;
use App\Modules\Identity\Queries\TrustedDevices;
use Illuminate\Support\Str;

/**
 * Accorde la confiance à l'appareil pendant 30 jours : plus de code e-mail sur celui-ci.
 * Renvoie le jeton à poser dans le cookie ; la base n'en garde que l'empreinte.
 */
final readonly class TrustDevice
{
    public function handle(Staff $staff, ?string $userAgent): string
    {
        $token = Str::random(48);

        // On en profite pour oublier les appareils dont la confiance a expiré.
        TrustedDevice::query()->where('staff_id', $staff->id)->where('expires_at', '<=', now())->delete();

        TrustedDevice::query()->create([
            'staff_id' => $staff->id,
            'token_hash' => TrustedDevices::fingerprint($token),
            'label' => $userAgent === null ? null : mb_substr($userAgent, 0, 160),
            'last_used_at' => now(),
            'expires_at' => now()->addDays(TrustedDevices::DAYS),
        ]);

        return $token;
    }
}
