<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use App\Support\Branches\BelongsToBranch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Poste d'accueil partagé : un ordinateur ou une tablette déclaré par un admin pour une
 * succursale. L'équipe l'ouvre avec son code personnel.
 *
 * @property int $id
 * @property int $branch_id
 * @property string $name
 * @property string $token_hash
 * @property int|null $created_by
 * @property int|null $last_staff_id
 * @property CarbonImmutable|null $last_used_at
 * @property CarbonImmutable|null $revoked_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class Station extends Model
{
    use BelongsToBranch;

    protected $fillable = ['branch_id', 'name', 'token_hash', 'created_by', 'last_staff_id', 'last_used_at', 'revoked_at'];

    /**
     * @return BelongsTo<Staff, $this>
     */
    public function lastStaff(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'last_staff_id');
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_used_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
        ];
    }
}
