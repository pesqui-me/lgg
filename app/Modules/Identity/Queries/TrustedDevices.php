<?php

declare(strict_types=1);

namespace App\Modules\Identity\Queries;

use App\Modules\Identity\Models\TrustedDevice;

/**
 * L'appareil de la requête est-il de confiance pour ce membre du personnel ?
 */
final readonly class TrustedDevices
{
    public const string COOKIE = 'ng_device';

    public const int DAYS = 30;

    public function trusts(int $staffId, mixed $token): bool
    {
        if (! is_string($token) || $token === '') {
            return false;
        }

        $device = TrustedDevice::query()
            ->where('token_hash', self::fingerprint($token))
            ->where('staff_id', $staffId)
            ->where('expires_at', '>', now())
            ->first();

        if ($device === null) {
            return false;
        }

        $device->forceFill(['last_used_at' => now()])->save();

        return true;
    }

    public static function fingerprint(string $token): string
    {
        return hash('sha256', $token);
    }
}
