<?php

declare(strict_types=1);

namespace App\Modules\Finance\Models;

use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Un virement ou un dépôt d'un compte vers un autre. Les lignes du registre disent où il en est :
 * parti (ligne de départ), arrivé (ligne d'arrivée), annulé (lignes inverses). Rien n'est réécrit.
 *
 * @property int $id
 * @property string $public_id
 * @property int $from_account_id
 * @property int $to_account_id
 * @property int $amount_minor
 * @property int $fee_minor
 * @property string $currency
 * @property string|null $note
 * @property int|null $created_by
 * @property CarbonImmutable $created_at
 * @property-read Account $from
 * @property-read Account $to
 */
final class Transfer extends Model
{
    use HasUlids;

    public const UPDATED_AT = null;

    protected $table = 'finance_transfers';

    protected $fillable = ['from_account_id', 'to_account_id', 'amount_minor', 'fee_minor', 'currency', 'note', 'created_by'];

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function from(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'from_account_id');
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function to(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'to_account_id');
    }

    public function amount(): Money
    {
        return Money::of($this->amount_minor, $this->currency);
    }

    protected static function booted(): void
    {
        self::updating(fn (): never => throw new LogicException('Un virement ne se modifie pas : il s\'annule.'));
        self::deleting(fn (): never => throw new LogicException('Un virement ne s\'efface pas : il s\'annule.'));
    }

    protected function casts(): array
    {
        return [
            'from_account_id' => 'integer',
            'to_account_id' => 'integer',
            'amount_minor' => 'integer',
            'fee_minor' => 'integer',
            'created_by' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }
}
