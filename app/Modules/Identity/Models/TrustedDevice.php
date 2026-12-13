<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Appareil sur lequel un membre du personnel a accepté de ne plus saisir le code e-mail.
 *
 * @property int $id
 * @property int $staff_id
 * @property string $token_hash
 * @property string|null $label
 * @property CarbonImmutable|null $last_used_at
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class TrustedDevice extends Model
{
    protected $table = 'staff_trusted_devices';

    protected $fillable = ['staff_id', 'token_hash', 'label', 'last_used_at', 'expires_at'];

    /**
     * @return BelongsTo<Staff, $this>
     */
    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_used_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
        ];
    }
}
