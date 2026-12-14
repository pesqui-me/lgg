<?php

declare(strict_types=1);

namespace App\Modules\Clients\Actions;

use App\Modules\Clients\Enums\RelayState;
use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Models\PhotoRelay;
use App\Modules\Clients\Support\PhotoImage;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Reçoit la photo envoyée par le téléphone. Une seule photo par lien, tant qu'il est valable.
 * L'image est réduite et réencodée ici ; le poste la vérifie et la recadre ensuite.
 */
final readonly class ReceiveRelayedPhoto
{
    /** Assez pour recadrer un visage sans flou, assez léger pour arriver vite au poste. */
    public const int MAX_SIDE = 1600;

    private const int QUALITY = 85;

    public function handle(string $token, string $contents): PhotoRelay
    {
        [$source, $width, $height] = PhotoImage::open($contents);
        $scale = min(1, self::MAX_SIDE / max($width, $height));
        $jpeg = PhotoImage::jpeg($source, 0, 0, $width, $height, (int) round($width * $scale), (int) round($height * $scale), self::QUALITY);

        return DB::transaction(function () use ($token, $jpeg): PhotoRelay {
            $relay = PhotoRelay::query()->forToken($token)->lockForUpdate()->first();
            if ($relay === null || $relay->state() !== RelayState::Waiting) {
                throw ClientRefused::because('relay_closed');
            }
            $path = 'clients/relays/'.$relay->public_id.'/'.Str::random(40).'.jpg';
            Storage::disk(ChangeClientPhoto::DISK)->put($path, $jpeg);
            $relay->forceFill(['photo_path' => $path, 'received_at' => CarbonImmutable::now()])->save();

            return $relay;
        });
    }
}
