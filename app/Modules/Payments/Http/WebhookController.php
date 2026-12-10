<?php

declare(strict_types=1);

namespace App\Modules\Payments\Http;

use App\Modules\Payments\Actions\HandleWebhook;
use App\Modules\Payments\Enums\Provider;
use App\Modules\Payments\Exceptions\GatewayError;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Point d'entrée des notifications des fournisseurs (sans session ni jeton CSRF).
 */
final class WebhookController
{
    public function __invoke(string $provider, Request $request, HandleWebhook $handle): JsonResponse
    {
        $target = Provider::tryFrom($provider);
        abort_if($target === null, 404);

        try {
            $accepted = $handle->handle($target, $request);
        } catch (GatewayError $e) {
            report($e);

            // Le fournisseur réessaiera plus tard.
            return response()->json(['received' => false], 503);
        }

        return response()->json(['received' => $accepted], $accepted ? 200 : 403);
    }
}
