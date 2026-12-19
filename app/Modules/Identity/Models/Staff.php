<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Membre du personnel (compte de gestion). Référentiel d'organisation : pas de branch_id,
 * les succursales passent par ses affectations.
 *
 * @property int $id
 * @property string $public_id
 * @property string $name
 * @property string $email
 * @property string|null $password null tant que l'invitation n'est pas acceptée
 * @property string|null $station_pin empreinte du code de poste
 * @property CarbonImmutable|null $station_pin_set_at
 * @property string|null $locale
 * @property string|null $badge_code code du badge d'équipe (EQ-…)
 * @property CarbonImmutable|null $suspended_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read Collection<int, StaffAssignment> $assignments
 */
final class Staff extends Authenticatable
{
    use HasUlids;
    use Notifiable;
    use SoftDeletes;

    protected $table = 'staff';

    protected $fillable = ['name', 'email', 'password', 'locale'];

    protected $hidden = ['password', 'remember_token', 'station_pin'];

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    /**
     * @return HasMany<StaffAssignment, $this>
     */
    public function assignments(): HasMany
    {
        return $this->hasMany(StaffAssignment::class);
    }

    public function isSuspended(): bool
    {
        return $this->suspended_at !== null;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'suspended_at' => 'immutable_datetime',
            'station_pin' => 'hashed',
            'station_pin_set_at' => 'immutable_datetime',
        ];
    }
}
