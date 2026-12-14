<?php

declare(strict_types=1);

namespace App\Modules\Clients\Models;

use App\Modules\Clients\Enums\ConsentKind;
use App\Modules\Clients\Enums\ConsentSource;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Un accord donné ou retiré, à une date. Ajout seul : l'état du jour est la dernière ligne de
 * chaque sorte, l'historique reste la preuve.
 *
 * @property int $id
 * @property int $person_id
 * @property ConsentKind $kind
 * @property bool $granted
 * @property ConsentSource $source
 * @property CarbonImmutable $recorded_at
 * @property int|null $recorded_by
 */
final class ClientConsent extends Model
{
    public $timestamps = false;

    protected $table = 'client_consents';

    protected $fillable = ['person_id', 'kind', 'granted', 'source', 'recorded_at', 'recorded_by'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => ConsentKind::class,
            'granted' => 'boolean',
            'source' => ConsentSource::class,
            'recorded_at' => 'immutable_datetime',
        ];
    }
}
