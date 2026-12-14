<?php

declare(strict_types=1);

namespace App\Modules\Clients\Http\Controllers;

use App\Modules\Clients\Actions\ReceiveRelayedPhoto;
use App\Modules\Clients\Enums\RelayState;
use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Models\PhotoRelay;
use App\Modules\Clients\Support\PhotoImage;
use App\Modules\Organization\Contracts\Branding;
use App\Support\I18n\Translate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\Response;

/**
 * Côté téléphone du collègue : une page sans compte, ouverte par le QR code du poste. Elle ne
 * montre que le prénom et l'initiale du client, et ne sert qu'à envoyer une seule photo.
 */
final class RelayPhoneController
{
    public function show(string $token, Branding $branding): Response
    {
        $relay = PhotoRelay::query()->forToken($token)->first();
        $state = $relay?->state() ?? RelayState::Expired;

        return response()->view('clients::relay.phone', [
            'brand' => $branding->current(),
            'relay' => $state === RelayState::Waiting ? $relay : null,
            'state' => $state,
            'sendUrl' => route('clients.relay.send', $token),
            'maxSide' => ReceiveRelayedPhoto::MAX_SIDE,
            'minSide' => PhotoImage::MIN_SIDE,
        ], $relay === null ? 404 : 200)->withHeaders([
            'Cache-Control' => 'no-store',
            'Referrer-Policy' => 'no-referrer',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    public function store(Request $request, string $token, ReceiveRelayedPhoto $receive): JsonResponse
    {
        // Lien éteint (expiré, déjà servi ou inconnu) : le téléphone affiche « Ce lien a expiré ».
        if (PhotoRelay::query()->forToken($token)->first()?->state() !== RelayState::Waiting) {
            return response()->json(['message' => Translate::text('clients::clients.errors.relay_closed')], 410);
        }
        $request->validate(['photo' => ['required', 'file', 'max:'.intdiv(PhotoImage::MAX_BYTES, 1024)]]);
        $file = $request->file('photo');
        abort_unless($file instanceof UploadedFile, 422);

        try {
            $receive->handle($token, (string) file_get_contents($file->getRealPath()));
        } catch (ClientRefused $refused) {
            return response()->json(['message' => $refused->getMessage()], 422);
        }

        return response()->json(['ok' => true]);
    }
}
