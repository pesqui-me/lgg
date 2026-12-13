<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Exceptions\LoginRefused;
use App\Modules\Identity\Mail\LoginCodeMail;
use App\Modules\Identity\Models\Staff;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

/**
 * Envoie un code de connexion à 6 chiffres par e-mail : valable 10 minutes, 3 essais,
 * un nouvel envoi au plus toutes les 60 secondes. Seule son empreinte est gardée.
 */
final readonly class SendLoginCode
{
    public const int VALID_MINUTES = 10;

    public const int MAX_ATTEMPTS = 3;

    public const int RESEND_SECONDS = 60;

    public function handle(Staff $staff): void
    {
        $sentKey = self::sentKey($staff->id);
        $last = Cache::get($sentKey);
        if (is_int($last) && $last + self::RESEND_SECONDS > now()->getTimestamp()) {
            throw LoginRefused::codeTooSoon($last + self::RESEND_SECONDS - now()->getTimestamp());
        }

        $code = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);
        $expires = now()->addMinutes(self::VALID_MINUTES);

        Cache::put(self::codeKey($staff->id), [
            'hash' => self::fingerprint($code),
            'attempts' => 0,
            'expires' => $expires->getTimestamp(),
        ], $expires);
        Cache::put($sentKey, now()->getTimestamp(), now()->addSeconds(self::RESEND_SECONDS));

        Mail::to($staff->email, $staff->name)
            ->locale($staff->locale ?? app()->getLocale())
            ->send(new LoginCodeMail($staff->name, $code, self::VALID_MINUTES));
    }

    public static function codeKey(int $staffId): string
    {
        return 'identity:login-code:'.$staffId;
    }

    public static function sentKey(int $staffId): string
    {
        return 'identity:login-code-sent:'.$staffId;
    }

    public static function fingerprint(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }
}
