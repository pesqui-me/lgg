<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Http;

use App\Modules\Inventory\Actions\ChangeProductPhoto;
use App\Modules\Inventory\Models\Product;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/** Sert la photo d'un produit à l'équipe connectée (stock, caisse). Jamais en public. */
final class ProductPhotoController
{
    public function __invoke(string $product): Response
    {
        abort_unless(Gate::any(['inventory.view', 'sales.sell']), 403);
        $path = Product::withTrashed()->where('public_id', $product)->value('photo_path');
        $disk = Storage::disk(ChangeProductPhoto::DISK);
        abort_if(! is_string($path) || ! $disk->exists($path), 404);

        return response((string) $disk->get($path), 200, [
            'Content-Type' => 'image/jpeg',
            'Content-Disposition' => 'inline',
            'Cache-Control' => 'private, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
