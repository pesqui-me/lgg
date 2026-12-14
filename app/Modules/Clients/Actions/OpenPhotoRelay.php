<?php

declare(strict_types=1);

namespace App\Modules\Clients\Actions;

use App\Modules\Clients\Models\PhotoRelay;
use App\Modules\Identity\Contracts\StaffDirectory;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Ouvre un lien à usage unique pour qu'un collègue prenne la photo avec son téléphone, sans
 * compte. Le jeton n'est rendu qu'une fois : la base n'en garde que l'empreinte. Un membre n'a
 * qu'un lien à la fois ; les liens oubliés depuis plus d'une heure sont effacés, photo comprise.
 */
final readonly class OpenPhotoRelay
{
    public const int MINUTES = 10;

    /** Délai au-delà duquel un lien éteint est effacé, avec sa photo si elle n'a pas été récupérée. */
    private const int PURGE_AFTER_MINUTES = 60;

    public function __construct(
        private StaffDirectory $staff,
        private ClosePhotoRelay $close,
    ) {}

    /**
     * @return array{relay: PhotoRelay, token: string}
     */
    public function handle(int $staffId, string $firstName = '', string $lastName = ''): array
    {
        $now = CarbonImmutable::now();
        $stale = PhotoRelay::query()
            ->where('requested_by', $staffId)
            ->orWhere('expires_at', '<', $now->subMinutes(self::PURGE_AFTER_MINUTES))
            ->get();
        foreach ($stale as $relay) {
            $this->close->handle($relay);
        }

        $token = Str::random(40);
        $relay = DB::transaction(fn (): PhotoRelay => PhotoRelay::query()->create([
            'token_hash' => PhotoRelay::hashToken($token),
            'requested_by' => $staffId,
            'client_label' => self::shortName($firstName.' '.$lastName),
            'staff_label' => self::shortName((string) $this->staff->contact($staffId)?->name),
            'expires_at' => $now->addMinutes(self::MINUTES),
        ]));

        return ['relay' => $relay, 'token' => $token];
    }

    /** « Awa Dossou » devient « Awa D. » : assez pour reconnaître, pas plus. */
    public static function shortName(string $name): string
    {
        $parts = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if ($parts === []) {
            return '';
        }
        $first = mb_substr($parts[0], 0, 40);
        if (count($parts) === 1) {
            return $first;
        }

        return $first.' '.mb_strtoupper(mb_substr((string) end($parts), 0, 1)).'.';
    }
}
