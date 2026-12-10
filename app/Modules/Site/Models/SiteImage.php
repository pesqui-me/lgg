<?php

declare(strict_types=1);

namespace App\Modules\Site\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Une image du site, déjà déclinée en plusieurs largeurs.
 *
 * @property int $id
 * @property string $key
 * @property array<int|string, string> $variants
 * @property int $width
 * @property int $height
 * @property int|null $updated_by
 */
final class SiteImage extends Model
{
    protected $table = 'site_images';

    protected $fillable = ['key', 'variants', 'width', 'height', 'updated_by'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['variants' => 'array', 'width' => 'integer', 'height' => 'integer'];
    }
}
