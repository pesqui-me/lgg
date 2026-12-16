<?php

declare(strict_types=1);

namespace App\Modules\Finance\Models;

use App\Modules\Finance\Enums\EntryKind;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Une ligne du registre de trésorerie (règle 5 : ajout seul). Une erreur se corrige en ajoutant
 * l'opération inverse, jamais en modifiant ou en effaçant.
 *
 * @property int $id
 * @property int $account_id
 * @property int|null $branch_id
 * @property EntryKind $kind
 * @property int $amount_minor
 * @property string $currency
 * @property CarbonImmutable $occurred_at
 * @property string|null $source_type
 * @property int|null $source_id
 * @property string|null $label
 * @property string|null $note
 * @property string|null $group
 * @property int|null $created_by
 * @property CarbonImmutable $created_at
 * @property-read Account $account
 */
final class LedgerEntry extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'ledger_entries';

    protected $fillable = ['account_id', 'branch_id', 'kind', 'amount_minor', 'currency', 'occurred_at', 'source_type', 'source_id', 'label', 'note', 'group', 'created_by'];

    /**
     * @return BelongsTo<Account, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function amount(): Money
    {
        return Money::of($this->amount_minor, $this->currency);
    }

    protected static function booted(): void
    {
        self::updating(fn (): never => throw new LogicException('Le registre de trésorerie est en ajout seul.'));
        self::deleting(fn (): never => throw new LogicException('Le registre de trésorerie est en ajout seul.'));
    }

    protected function casts(): array
    {
        return [
            'account_id' => 'integer',
            'branch_id' => 'integer',
            'kind' => EntryKind::class,
            'amount_minor' => 'integer',
            'occurred_at' => 'immutable_datetime',
            'source_id' => 'integer',
            'created_by' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }
}
