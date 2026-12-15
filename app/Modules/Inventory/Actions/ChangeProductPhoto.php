<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Actions;

use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Support\ProductPhoto;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Pose (ou retire, avec null) la photo d'un produit. L'image est refaite (carré blanc, JPEG) puis
 * rangée sur le disque privé sous un nom imprévisible ; l'ancienne est effacée.
 */
final readonly class ChangeProductPhoto
{
    public const string DISK = 'local';

    public function handle(Product $product, ?string $contents): Product
    {
        $path = null;
        if ($contents !== null) {
            $jpeg = ProductPhoto::square($contents);
            $path = 'products/photos/'.$product->public_id.'/'.Str::random(40).'.jpg';
            Storage::disk(self::DISK)->put($path, $jpeg);
        }

        $old = $product->photo_path;
        $product->forceFill(['photo_path' => $path])->save();
        if ($old !== null && $old !== $path) {
            Storage::disk(self::DISK)->delete($old);
        }

        return $product;
    }
}
