<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use App\Modules\Identity\Enums\Role;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Rôle d'un membre du personnel dans une succursale (branch_id null = toute l'organisation).
 *
 * @property int $id
 * @property int $staff_id
 * @property int|null $branch_id
 * @property Role $role
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class StaffAssignment extends Model
{
    protected $table = 'staff_assignments';

    protected $fillable = ['staff_id', 'branch_id', 'role'];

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
            'role' => Role::class,
            'staff_id' => 'integer',
            'branch_id' => 'integer',
        ];
    }
}
