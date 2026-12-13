<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Exceptions\LoginRefused;
use App\Modules\Identity\Models\Staff;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Vérifie le code reçu par e-mail. Au 3e code faux, le code est annulé : il faut se
 * reconnecter (et recevoir un nouveau code).
 */
final readonly class VerifyLoginCode
{
    public function handle(Staff $staff, string $code): void
    {
        $key = SendLoginCode::codeKey($staff->id);
        $entry = Cache::get($key);

        if (! is_array($entry) || ! is_string($entry['hash'] ?? null) || ! is_int($entry['expires'] ?? null) || ! is_int($entry['attempts'] ?? null)) {
            throw LoginRefused::codeExpired();
        }

        if ($entry['expires'] <= now()->getTimestamp()) {
            Cache::forget($key);

            throw LoginRefused::codeExpired();
        }

        if (hash_equals($entry['hash'], SendLoginCode::fingerprint($code))) {
            Cache::forget($key);
            Cache::forget(SendLoginCode::sentKey($staff->id));

            return;
        }

        $attempts = $entry['attempts'] + 1;
        if ($attempts >= SendLoginCode::MAX_ATTEMPTS) {
            Cache::forget($key);
            Cache::forget(SendLoginCode::sentKey($staff->id));

            throw LoginRefused::codeLocked();
        }

        Cache::put($key, ['attempts' => $attempts] + $entry, CarbonImmutable::createFromTimestamp($entry['expires']));

        throw LoginRefused::codeInvalid(SendLoginCode::MAX_ATTEMPTS - $attempts);
    }
}
