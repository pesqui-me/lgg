<?php

declare(strict_types=1);

namespace App\Modules\Clients\Models;

use App\Modules\Clients\Enums\RelayState;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Une photo attendue du téléphone d'un collègue (lien à usage unique, valable 10 minutes).
 *
 * @property int $id
 * @property string $public_id
 * @property string $token_hash
 * @property int $requested_by
 * @property string $client_label
 * @property string $staff_label
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $received_at
 * @property string|null $photo_path
 * @property CarbonImmutable|null $collected_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class PhotoRelay extends Model
{
    use HasUlids;

    protected $table = 'photo_relays';

    protected $fillable = ['token_hash', 'requested_by', 'client_label', 'staff_label', 'expires_at'];

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeForToken(Builder $query, string $token): Builder
    {
        return $query->where('token_hash', self::hashToken($token));
    }

    public function state(?CarbonImmutable $now = null): RelayState
    {
        $now ??= CarbonImmutable::now();

        return match (true) {
            $this->collected_at !== null => RelayState::Collected,
            $this->received_at !== null => RelayState::Received,
            $this->expires_at->lessThanOrEqualTo($now) => RelayState::Expired,
            default => RelayState::Waiting,
        };
    }

    /** Secondes restantes avant que le lien s'éteigne (0 s'il est éteint). */
    public function secondsLeft(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();

        return max(0, (int) ceil($now->diffInSeconds($this->expires_at, false)));
    }

    protected function casts(): array
    {
        return [
            'expires_at' => 'immutable_datetime',
            'received_at' => 'immutable_datetime',
            'collected_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
