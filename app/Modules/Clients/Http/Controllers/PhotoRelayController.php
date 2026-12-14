<?php

declare(strict_types=1);

namespace App\Modules\Clients\Http\Controllers;

use App\Modules\Clients\Actions\ClosePhotoRelay;
use App\Modules\Clients\Actions\CollectRelayedPhoto;
use App\Modules\Clients\Actions\OpenPhotoRelay;
use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Models\PhotoRelay;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * Côté poste d'accueil : ouvrir un lien photo pour le téléphone d'un collègue, suivre son état,
 * récupérer la photo arrivée, ou éteindre le lien. Chacun ne voit que ses propres liens.
 */
final class PhotoRelayController
{
    public function store(Request $request, OpenPhotoRelay $open): JsonResponse
    {
        abort_unless(Gate::allows('clients.manage'), 403);
        $data = $request->validate([
            'first_name' => ['nullable', 'string', 'max:80'],
            'last_name' => ['nullable', 'string', 'max:80'],
        ]);
        ['relay' => $relay, 'token' => $token] = $open->handle(
            $this->staffId($request),
            (string) ($data['first_name'] ?? ''),
            (string) ($data['last_name'] ?? ''),
        );

        return response()->json([
            'id' => $relay->public_id,
            'url' => route('clients.relay.phone', $token),
            'seconds' => $relay->secondsLeft(),
            'label' => $relay->client_label,
        ], 201);
    }

    public function show(Request $request, string $relay): JsonResponse
    {
        $found = $this->own($request, $relay);

        return response()->json(['state' => $found->state()->value, 'seconds' => $found->secondsLeft()])
            ->header('Cache-Control', 'no-store');
    }

    public function image(Request $request, string $relay, CollectRelayedPhoto $collect): Response
    {
        try {
            $contents = $collect->handle($this->own($request, $relay));
        } catch (ClientRefused) {
            abort(410);
        }

        return response($contents, 200, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroy(Request $request, string $relay, ClosePhotoRelay $close): Response
    {
        $close->handle($this->own($request, $relay));

        return response()->noContent();
    }

    private function own(Request $request, string $publicId): PhotoRelay
    {
        abort_unless(Gate::allows('clients.manage'), 403);

        return PhotoRelay::query()
            ->where('public_id', $publicId)
            ->where('requested_by', $this->staffId($request))
            ->firstOr(fn () => abort(404));
    }

    private function staffId(Request $request): int
    {
        $id = $request->user()?->getAuthIdentifier();
        abort_unless(is_int($id) || ctype_digit((string) $id), 403);

        return (int) $id;
    }
}
