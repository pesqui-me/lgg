<?php

declare(strict_types=1);

namespace App\Modules\Organization\Models;

use App\Modules\Organization\Enums\SettingScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Surcharge d'un réglage à un niveau donné. L'absence de ligne = valeur héritée.
 *
 * @property int $id
 * @property SettingScope $scope
 * @property int $scope_id 0 pour l'organisation
 * @property string $key
 * @property string|int|bool $value
 * @property int|null $updated_by
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class Setting extends Model
{
    protected $table = 'settings';

    protected $fillable = ['scope', 'scope_id', 'key', 'value', 'updated_by'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'scope' => SettingScope::class,
            'scope_id' => 'integer',
            'value' => 'json',
            'updated_by' => 'integer',
        ];
    }
}
