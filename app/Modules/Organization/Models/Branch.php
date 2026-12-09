<?php

declare(strict_types=1);

namespace App\Modules\Organization\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Une succursale (club). Référentiel d'organisation : pas de branch_id, pas de scope.
 *
 * @property int $id
 * @property string $public_id
 * @property string $code
 * @property string $name
 * @property string $timezone
 * @property string|null $city
 * @property string|null $address
 * @property string|null $phone
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property CarbonImmutable|null $deleted_at
 */
final class Branch extends Model
{
    use HasUlids;
    use SoftDeletes;

    protected $table = 'branches';

    protected $fillable = ['code', 'name', 'timezone', 'city', 'address', 'phone'];

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }
}
