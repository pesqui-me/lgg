<?php

declare(strict_types=1);

namespace App\Modules\Site\Models;

use App\Support\Branches\BelongsToBranch;
use App\Support\I18n\TranslatableCast;
use App\Support\I18n\TranslatableText;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Ce que la page publique d'un club montre en plus de sa fiche : le repère, la position et
 * l'affluence (coupée par défaut).
 *
 * @property int $id
 * @property int $branch_id
 * @property TranslatableText $landmark
 * @property string|null $latitude
 * @property string|null $longitude
 * @property bool $show_crowd
 * @property int|null $updated_by
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class SiteClub extends Model
{
    use BelongsToBranch;

    protected $table = 'site_clubs';

    protected $fillable = ['branch_id', 'landmark', 'latitude', 'longitude', 'show_crowd', 'updated_by'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'landmark' => TranslatableCast::class,
            'show_crowd' => 'boolean',
            'updated_by' => 'integer',
        ];
    }
}
