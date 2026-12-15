<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Modules\Sales\Enums\CashGapReason;
use App\Support\Branches\BelongsToBranch;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * La fermeture d'une caisse, en ajout seul : ce qui a été compté à l'aveugle, ce qui était attendu
 * à ce moment-là, l'écart et son explication, le fond laissé et l'argent remis au gérant.
 *
 * @property int $id
 * @property string $public_id
 * @property int $cash_session_id
 * @property int $branch_id
 * @property int $counted_minor
 * @property int|null $first_counted_minor
 * @property array<string, int>|null $coins
 * @property int $expected_minor
 * @property string $currency
 * @property CashGapReason|null $gap_reason
 * @property string|null $gap_note
 * @property int $left_minor
 * @property int $handed_minor
 * @property int|null $handed_to
 * @property bool $handover
 * @property list<string>|null $checked
 * @property int|null $closed_by
 * @property CarbonImmutable $created_at
 * @property-read CashSession $session
 */
final class CashClosing extends Model
{
    use BelongsToBranch;
    use HasUlids;

    public const UPDATED_AT = null;

    protected $table = 'cash_closings';

    protected $fillable = [
        'cash_session_id', 'branch_id', 'counted_minor', 'first_counted_minor', 'coins', 'expected_minor', 'currency', 'gap_reason', 'gap_note',
        'left_minor', 'handed_minor', 'handed_to', 'handover', 'checked', 'closed_by',
    ];

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    /**
     * @return BelongsTo<CashSession, $this>
     */
    public function session(): BelongsTo
    {
        return $this->belongsTo(CashSession::class, 'cash_session_id');
    }

    public function counted(): Money
    {
        return Money::of($this->counted_minor, $this->currency);
    }

    public function expected(): Money
    {
        return Money::of($this->expected_minor, $this->currency);
    }

    /** Compté − attendu : positif quand il y a trop d'argent, négatif quand il en manque. */
    public function gap(): Money
    {
        return $this->counted()->minus($this->expected());
    }

    public function left(): Money
    {
        return Money::of($this->left_minor, $this->currency);
    }

    public function handed(): Money
    {
        return Money::of($this->handed_minor, $this->currency);
    }

    protected static function booted(): void
    {
        self::updating(fn (): never => throw new LogicException('Une fermeture de caisse ne se modifie pas.'));
        self::deleting(fn (): never => throw new LogicException('Une fermeture de caisse ne s\'efface pas.'));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'counted_minor' => 'integer',
            'first_counted_minor' => 'integer',
            'coins' => 'array',
            'expected_minor' => 'integer',
            'gap_reason' => CashGapReason::class,
            'left_minor' => 'integer',
            'handed_minor' => 'integer',
            'handover' => 'boolean',
            'checked' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }
}
