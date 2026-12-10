<?php

declare(strict_types=1);

namespace App\Modules\Site\Models;

use App\Support\I18n\TranslatableCast;
use App\Support\I18n\TranslatableText;
use Illuminate\Database\Eloquent\Model;

/**
 * Un texte du site public, par langue.
 *
 * @property int $id
 * @property string $key
 * @property TranslatableText $content
 */
final class SiteContent extends Model
{
    protected $table = 'site_contents';

    protected $fillable = ['key', 'content'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['content' => TranslatableCast::class];
    }
}
